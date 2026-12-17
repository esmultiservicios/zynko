<?php

declare(strict_types=1);

require_once __DIR__ . '/NotificationService.php';
require_once dirname(__DIR__) . '/Support/ServerHealth.php';


require_once dirname(__DIR__) . '/Support/MonitorProbeCredentials.php';

final class ZynkoServiceMonitor
{
    public function __construct(
        private PDO $pdo,
        private string $root,
        private array $env,
        private int $platformTenantId
    ) {}

    public function settings(): array
    {
        $defaults = [
            'monitor_enabled' => '1',
            'monitor_email' => '',
            'monitor_auto_recover_ws' => '1',
            'monitor_notify_recovery' => '1',
        ];
        try {
            $q = $this->pdo->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key LIKE 'monitor_%'");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $defaults[(string)$row['setting_key']] = (string)$row['setting_value'];
            }
        } catch (Throwable $e) {}
        return $defaults;
    }

    public function currentStates(): array
    {
        try {
            $q = $this->pdo->query("SELECT service_key,service_name,current_status,detail,last_checked_at,last_changed_at,last_notified_at FROM service_monitor_state ORDER BY service_name");
            return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function recentEvents(int $limit = 12): array
    {
        try {
            $limit = max(1, min(50, $limit));
            $q = $this->pdo->query("SELECT service_key,service_name,old_status,new_status,detail,created_at FROM service_monitor_events ORDER BY id DESC LIMIT {$limit}");
            return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function run(bool $sendNotifications = true, bool $allowRecovery = true): array
    {
        $lock=$this->pdo->query("SELECT GET_LOCK('zynko_service_monitor_run',0)");
        $acquired=$lock->fetchColumn();
        if($acquired===false||$acquired===null)throw new RuntimeException('No se pudo verificar el bloqueo del monitor.');
        if((int)$acquired===0){
            return ['services'=>[],'changes'=>[],'counts'=>[],'checked_at'=>null,'skipped'=>true,'alerts'=>null];
        }
        try{return $this->runLocked($sendNotifications,$allowRecovery);}
        finally{$this->pdo->query("SELECT RELEASE_LOCK('zynko_service_monitor_run')");}
    }

    private function runLocked(bool $sendNotifications,bool $allowRecovery): array
    {
        $settings = $this->settings();
        $services = $this->probeServices();
        // Un sondeo puntual puede fallar por latencia del proxy/handshake.
        // Confirmar WebSocket antes de cambiar estado o ejecutar autorrecuperación.
        // El sondeo de transporte no confirma la operación funcional de API ni Web Chat.
        $wsInitialDown = false;
        foreach ($services as $svc) {
            if ($svc['key'] === 'websocket' && $svc['status'] === 'down') {
                $wsInitialDown = true;
                break;
            }
        }
        if ($wsInitialDown) {
            usleep(700000);
            $confirmed = $this->probeServices(true);
            foreach ($confirmed as $confirmation) {
                if ($confirmation['key'] !== 'websocket') continue;
                foreach ($services as &$svc) {
                    if ($svc['key'] === 'websocket') {
                        $svc = $confirmation;
                        if ($confirmation['status'] === 'down') {
                            $svc['detail'] .= ' · Caída confirmada en dos comprobaciones.';
                        }
                        break;
                    }
                }
                unset($svc);
                break;
            }
        }
        $changes = [];

        // Primero persistimos el estado REAL observado. Esto es importante porque, si
        // WebSocket cayó y la autorrecuperación funciona en la misma ejecución, el
        // administrador debe enterarse tanto de la caída como de la recuperación.
        foreach ($services as $service) {
            $previous = $this->previousState($service['key']);
            $this->saveState($service, $previous);
            if ($previous !== null && $previous !== $service['status']) {
                $change = [
                    'key' => $service['key'],
                    'name' => $service['name'],
                    'old' => $previous,
                    'new' => $service['status'],
                    'detail' => $service['detail'],
                ];
                $changes[] = $change;
                $this->logEvent($service, $previous);
            }
        }

        // Autorrecuperación: si WebSocket está caído, intenta levantarlo y espera
        // hasta 10 segundos. Solo repite WebSocket para registrar su transición final.
        $manualStop = is_file($this->root . '/storage/websocket.manual-stop');
        if ($allowRecovery && !$manualStop && !is_file($this->root . '/storage/websocket.systemd') && ($settings['monitor_auto_recover_ws'] ?? '1') === '1') {
            $wsDown = false;
            foreach ($services as $svc) {
                if ($svc['key'] === 'websocket' && $svc['status'] === 'down') {
                    $wsDown = true;
                    break;
                }
            }

            if ($wsDown) {
                $recovery = $this->recoverWebSocket();
                if ($recovery['attempted']) {
                    $deadline = microtime(true) + 10.0;
                    do {
                        usleep(500000);
                        $after = $this->probeServices(true);
                        $wsUp = false;
                        foreach ($after as $svc) {
                            if ($svc['key'] === 'websocket' && $svc['status'] === 'up') {
                                $wsUp = true;
                                break;
                            }
                        }
                        if ($wsUp || microtime(true) >= $deadline) {
                            if($after){
                                foreach($services as &$service){
                                    if($service['key']==='websocket')$service=$after[0];
                                }
                                unset($service);
                            }
                            break;
                        }
                    } while (true);

                    foreach ($services as $service) {
                        $previous = $this->previousState($service['key']);
                        $this->saveState($service, $previous);
                        if ($previous !== null && $previous !== $service['status']) {
                            $change = [
                                'key' => $service['key'],
                                'name' => $service['name'],
                                'old' => $previous,
                                'new' => $service['status'],
                                'detail' => $service['detail'],
                            ];
                            $changes[] = $change;
                            $this->logEvent($service, $previous);
                        }
                    }
                }
            }
        }

        $alerts=null;
        if ($sendNotifications && ($settings['monitor_enabled'] ?? '1') === '1' && $changes) {
            $notifyRecovery = ($settings['monitor_notify_recovery'] ?? '1') === '1';
            $relevant = array_values(array_filter($changes, static function(array $change) use ($notifyRecovery): bool {
                if ($notifyRecovery) return true;
                return !in_array($change['new'], ['up','inactive'], true);
            }));
            if ($relevant) {
                $alerts=$this->sendSummary($services, $relevant, $settings);
            }
        }

        $counts = ['up'=>0,'degraded'=>0,'down'=>0,'inactive'=>0];
        foreach ($services as $s) $counts[$s['status']] = ($counts[$s['status']] ?? 0) + 1;
        return [
            'services' => $services,
            'changes' => $changes,
            'counts' => $counts,
            'checked_at' => date('Y-m-d H:i:s'),
            'skipped' => false,
            'alerts' => $alerts,
        ];
    }

    private function probeServices(bool $onlyWebSocket=false): array
    {
        $services = [];
        $operationPending=ZynkoWebSocketRuntime::operationPending($this->root);
        $before=ZynkoWebSocketRuntime::read($this->root);
        $health = (new ZynkoServerHealth($this->root, $this->pdo, $this->env, $this->platformTenantId))->report();
        $healthMap = [];
        foreach (($health['items'] ?? []) as $item) $healthMap[(string)($item['key'] ?? '')] = $item;

        $ws = $healthMap['ws_state'] ?? [];
        $localWs=$healthMap['ws_internal']??[];
        if(!$operationPending&&!ZynkoWebSocketRuntime::operationPending($this->root)&&$before===ZynkoWebSocketRuntime::read($this->root))$services[] = $this->service('websocket', 'WebSocket · Tiempo real',
            ($ws['status']??'')==='ok'?'up':(($localWs['status']??'')==='ok'?'degraded':'down'),
            (string)($ws['detail']??'Sin diagnóstico WebSocket.'));

        if($onlyWebSocket)return $services;

        $db = $healthMap['db'] ?? [];
        $services[] = $this->service('database', 'Base de datos', (($db['status'] ?? '') === 'ok') ? 'up' : 'down', (string)($db['detail'] ?? 'Sin diagnóstico de base de datos.'));

        array_push($services,...$this->functionalChecks());
        $backupReceipt=trim((string)($this->env['ZYNKO_BACKUP_RECEIPT']??''));
        if($backupReceipt!==''){
            require_once __DIR__.'/../Support/RecoveryBackupEvidence.php';
            $verified=ZynkoRecoveryBackupEvidence::status($backupReceipt,$this->root,
                (int)($this->env['ZYNKO_BACKUP_MAX_AGE_SECONDS']??90000));
            $services[]=$this->service('recovery_backup','Respaldo de recuperación',$verified?'up':'degraded',
                $verified?'Última copia verificada dentro de la ventana.':'Falta una copia verificada vigente.');
        }

        $nivoEnabled = $this->scalar("SELECT COUNT(*) FROM bot_profiles WHERE tenant_id=? AND enabled=1", [$this->platformTenantId]) > 0;
        $services[] = $this->service('nivo_ai', 'NIVO IA', $nivoEnabled ? 'up' : 'inactive', $nivoEnabled ? 'El asistente está habilitado en la empresa principal.' : 'NIVO IA está desactivado por configuración.');

        try {
            $q = $this->pdo->prepare("SELECT id,type,name,status FROM channels WHERE tenant_id=? AND type<>'webchat' ORDER BY id");
            $q->execute([$this->platformTenantId]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $channel) {
                $status = (string)($channel['status'] ?? 'pending');
                $mapped = $status === 'connected' ? 'up' : ($status === 'warning' ? 'degraded' : 'down');
                $services[] = $this->service('channel_' . (int)$channel['id'], 'Canal · ' . (string)$channel['name'], $mapped, 'Estado registrado: ' . $status . ' · tipo ' . (string)$channel['type'] . '.');
            }
        } catch (Throwable $e) {}

        return $services;
    }

    public function functionalChecks(): array
    {
        try{$base=rtrim(ZynkoTransport::recoveryBase($this->env),'/');}catch(RuntimeException){$base='';}
        $api=$this->httpFunctional($base,'api');
        if($api['status']==='up'){
            try{
                $configured=(new ZynkoMonitorProbeCredentials($this->pdo,$this->env,$this->platformTenantId))->effective('api');
                $query=$this->pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,NOW(),expires_at) FROM api_keys WHERE tenant_id=? AND key_hash=? AND revoked_at IS NULL');
                $query->execute([$this->platformTenantId,hash('sha256',(string)$configured['ZYNKO_MONITOR_API_KEY'])]);
                $remaining=$query->fetchColumn();
                if(is_numeric($remaining)&&(int)$remaining<=14*86400){
                    $api['status']='degraded';
                    $api['detail']=(int)$remaining<1
                        ?'La clave dedicada ya venció. Sustitúyela en Monitoreo operativo.'
                        :'Lectura funcional comprobada. La clave dedicada vence dentro de 14 días. Sustitúyela en Monitoreo operativo.';
                }
            }catch(Throwable $error){
                error_log('ZYNKO: no se pudo revisar la vigencia de la sonda API.');
            }
        }
        $widgetEnabled=$this->scalar("SELECT COUNT(*) FROM webchat_widgets WHERE tenant_id=? AND enabled=1",[$this->platformTenantId])>0;
        $webchat=$widgetEnabled?$this->httpFunctional($base,'webchat'):['status'=>'inactive','detail'=>'El Widget está desactivado por configuración.'];
        return [$api+['key'=>'api','name'=>'API de ZYNKO'],
            $webchat+['key'=>'nivo_webchat','name'=>'NIVO Web Chat']];
    }

    public function checkIntegrationApi(string $credential): array
    {
        try {
            $base=rtrim(ZynkoTransport::recoveryBase($this->env),'/');
        } catch (RuntimeException) {
            $base='';
        }
        return $this->httpFunctional($base,'api',$credential);
    }

    public function checkConfiguredProbe(string $service): array
    {
        if(!in_array($service,['api','webchat'],true))throw new InvalidArgumentException('Sondeo no admitido.');
        try {$base=rtrim(ZynkoTransport::recoveryBase($this->env),'/');} catch(RuntimeException) {$base='';}
        return $this->httpFunctional($base,$service);
    }

    public function checkNativeHelp(string $installation,string $secret,string $company): array
    {
        try {
            $base=rtrim(ZynkoTransport::recoveryBase($this->env),'/');
        } catch (RuntimeException) {
            return ['status'=>'degraded','stage'=>'configuration','detail'=>'Configura el origen HTTPS canónico para el sondeo nativo.'];
        }
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))
            return ['status'=>'degraded','stage'=>'authentication','detail'=>'La credencial nativa no está disponible.'];
        $path='v1/native/help';
        $timestamp=(string)time();
        $body=json_encode(['operation'=>'health','company'=>$company,'module'=>'facturas','permission'=>'facturas:read'],JSON_THROW_ON_ERROR);
        $signature=hash_hmac('sha256',"POST\n$path\n$installation\n$timestamp\n".$body,hex2bin($secret));
        return $this->httpFunctional($base,'native_help',null,[
            CURLOPT_POSTFIELDS=>$body,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json',
                'X-Zynko-Native-Installation: '.$installation,'X-Zynko-Native-Time: '.$timestamp,'X-Zynko-Native-Signature: '.$signature],
        ],$path);
    }

    private function service(string $key, string $name, string $status, string $detail): array
    {
        return compact('key','name','status','detail');
    }

    private function httpFunctional(string $base,string $service,?string $credential=null,array $request=[],?string $path=null): array
    {
        if($base==='')return ['status'=>'degraded','stage'=>'configuration','detail'=>'Configuración: APP_URL debe ser el origen HTTPS canónico.'];
        if(!function_exists('curl_init'))return ['status'=>'degraded','stage'=>'configuration','detail'=>'Configuración: habilita cURL en PHP CLI.'];

        $api=$service==='api';
        try {
            $probeEnv=$path===null?(new ZynkoMonitorProbeCredentials($this->pdo,$this->env,$this->platformTenantId))->effective($service):[];
        } catch (Throwable $error) {
            return ['status'=>'down','stage'=>'functional','detail'=>'No se pudo consultar la configuración privada del sondeo.'];
        }
        $token=$credential??trim((string)($probeEnv[$api?'ZYNKO_MONITOR_API_KEY':'ZYNKO_MONITOR_WEBCHAT_TOKEN']??''));
        $installation=trim((string)($probeEnv['ZYNKO_MONITOR_WEBCHAT_KEY']??''));
        $origin=rtrim(trim((string)($probeEnv['ZYNKO_MONITOR_WEBCHAT_ORIGIN']??'')),'/');
        if(!preg_match('~^https://(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?$~Di',$origin))$origin='';
        $configured=$path!==null||($api?preg_match('/^zk_[a-f0-9]{10}\\.[a-f0-9]{48}$/D',$token)===1:
            (preg_match('/^[a-f0-9]{64}$/iD',$token)===1&&preg_match('/^[a-f0-9]{40}$/Di',$installation)===1&&$origin!==''));
        $headers=['Accept: application/json'];
        if($configured){
            $headers[]='Authorization: Bearer '.$token;
            if(!$api){$headers[]='Origin: '.$origin;$headers[]='X-Zynko-Installation: '.$installation;}
        }
        $ch=curl_init($base.($path!==null?'/api.php?r='.$path:($api?'/api.php?r=v1/health/functional':'/webchat-api.php?health=1')));
        $body='';
        curl_setopt_array($ch,$request+[
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_USERAGENT=>'ZYNKO-Service-Monitor',CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $part)use(&$body):int{
                if(strlen($body)+strlen($part)>32768)return 0;
                $body.=$part;return strlen($part);
            },
        ]);
        curl_exec($ch);
        $errno=curl_errno($ch);
        $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        $elapsed=(int)round(1000*curl_getinfo($ch,CURLINFO_TOTAL_TIME));
        $tls=curl_getinfo($ch,CURLINFO_APPCONNECT_TIME_T)>0;
        $tcp=curl_getinfo($ch,CURLINFO_CONNECT_TIME_T)>0;
        $data=json_decode($body,true);
        unset($ch);
        $metrics=['elapsed_ms'=>$elapsed,'http_status'=>$code,'curl_errno'=>$errno];
        if($errno===CURLE_OPERATION_TIMEDOUT){
            $stage=$tls?($code?'response_body':'response_wait'):($tcp?'tls_handshake':'connectivity');
            $phase=match($stage){'response_body'=>'recepción del cuerpo HTTPS','response_wait'=>'espera de la respuesta HTTPS',
                'tls_handshake'=>'negociación TLS',default=>'resolución o conexión TCP'};
            return $metrics+['status'=>'down','stage'=>$stage,'detail'=>'Tiempo agotado durante '.$phase.' (cURL 28, '.$elapsed.' ms).'];
        }
        if($errno||$code===0){
            $stage=$tls?'response_body':'connectivity';
            return $metrics+['status'=>'down','stage'=>$stage,'detail'=>'No se completó el intercambio HTTPS (cURL '.$errno.', '.$elapsed.' ms).'];
        }
        if($code>=500||$code===404)return $metrics+['status'=>'down','stage'=>'functional','detail'=>'Disponibilidad funcional: HTTP '.$code.'. Revisa la ruta, PHP y las tablas requeridas.'];
        if(!$configured)return $metrics+['status'=>'degraded','stage'=>'configuration','detail'=>'HTTPS disponible (HTTP '.$code.'). Configura la credencial dedicada en Monitoreo operativo y alertas.'];
        if($code===429)return $metrics+['status'=>'degraded','stage'=>'rate_limit','detail'=>'HTTPS disponible. La API limitó las solicitudes de esta credencial (HTTP 429).'];
        if(in_array($code,[401,403],true)){
            $auth=$code===401||($data['error']['code']??'')==='NATIVE_INSTALLATION_DENIED';
            return $metrics+['status'=>'degraded','stage'=>$auth?'authentication':'permissions',
                'detail'=>$path!==null?($auth?'Firma, vigencia o IP de la instalación rechazada.':'Empresa, módulo o sitio sin autorización para el sondeo.')
                    :('HTTPS disponible. Acceso rechazado (HTTP '.$code.'). Revisa la credencial y sus permisos.')];
        }
        if($path!==null&&$code===424)return $metrics+['status'=>'degraded','stage'=>'functional','detail'=>'No hay una fuente aprobada y lista en Facturación.'];
        if($code!==200||($data['ok']??false)!==true||($data['data']['probe']??'')!==$service
            ||(int)($data['data']['tenant_id']??0)!==$this->platformTenantId){
            return $metrics+['status'=>'degraded','stage'=>'functional','detail'=>'HTTPS disponible. Resultado funcional inesperado (HTTP '.$code.'). Revisa la versión y la empresa asignada.'];
        }
        if($elapsed>=5000)return $metrics+['status'=>'degraded','stage'=>'latency','detail'=>'Autorización y lectura funcional comprobadas con latencia alta ('.$elapsed.' ms).'];
        return $metrics+['status'=>'up','stage'=>'functional','detail'=>'HTTPS válido, autorización aceptada y lectura funcional comprobada ('.$elapsed.' ms).'];
    }

    private function scalar(string $sql, array $params = []): int
    {
        try { $q = $this->pdo->prepare($sql); $q->execute($params); return (int)($q->fetchColumn() ?: 0); }
        catch (Throwable $e) { return 0; }
    }

    private function previousState(string $key): ?string
    {
        try {
            $q = $this->pdo->prepare('SELECT current_status FROM service_monitor_state WHERE service_key=? LIMIT 1');
            $q->execute([$key]);
            $value = $q->fetchColumn();
            return is_string($value) ? $value : null;
        } catch (Throwable $e) { return null; }
    }

    private function saveState(array $service, ?string $previous): void
    {
        try {
            $changed = $previous === null || $previous !== $service['status'];
            $sql = "INSERT INTO service_monitor_state(service_key,service_name,current_status,detail,last_checked_at,last_changed_at)
                    VALUES(?,?,?,?,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE service_name=VALUES(service_name),last_changed_at=IF(current_status<>VALUES(current_status),NOW(),last_changed_at),current_status=VALUES(current_status),detail=VALUES(detail),last_checked_at=NOW()";
            $this->pdo->prepare($sql)->execute([$service['key'],$service['name'],$service['status'],$service['detail']]);
        } catch (Throwable $e) {}
    }

    private function logEvent(array $service, string $previous): void
    {
        try {
            $this->pdo->prepare('INSERT INTO service_monitor_events(service_key,service_name,old_status,new_status,detail,created_at) VALUES(?,?,?,?,?,NOW())')
                ->execute([$service['key'],$service['name'],$previous,$service['status'],$service['detail']]);
        } catch (Throwable $e) {}
    }

    private function recoverWebSocket(): array
    {
        $script = $this->root . '/bin/manage-websocket.sh';
        if (!is_file($script)) return ['attempted'=>false,'ok'=>false,'detail'=>'Script de servicio no disponible.'];
        $cmd = 'ZYNKO_WS_SOURCE=monitor /bin/bash ' . escapeshellarg($script) . ' start 2>&1';
        $out = [];$code = 1;
        if (function_exists('exec')) {
            @exec($cmd, $out, $code);
        } elseif (function_exists('shell_exec')) {
            $raw = (string)@shell_exec($cmd . '; printf "\n__EXIT__%s" "$?"');
            if (preg_match('/__EXIT__(\d+)\s*$/', $raw, $m)) $code = (int)$m[1];
            $out[] = trim((string)preg_replace('/\n__EXIT__\d+\s*$/', '', $raw));
        } else {
            return ['attempted'=>false,'ok'=>false,'detail'=>'El hosting no permite ejecutar el script de recuperación desde PHP.'];
        }
        return ['attempted'=>$code!==6,'ok'=>$code===0,'detail'=>trim(implode("\n",$out))];
    }

    private function sendSummary(array $services, array $changes, array $settings): bool
    {
        $to = trim((string)($settings['monitor_email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $to = $this->platformAdminEmail();
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;

        // A run may capture a fall and recovery in its own recovery cycle.
        // Use the FINAL measured status, not a historical transition, for the
        // email headline. Keep every original transition in the body.
        $finalByKey = [];
        foreach ($services as $service) {
            $finalByKey[(string)($service['key'] ?? '')] = (string)($service['status'] ?? '');
        }
        $affectedNames = [];
        $hasFailure = false;
        $hasRecovery = false;
        foreach ($changes as $c) {
            $key = (string)($c['key'] ?? '');
            $affectedNames[$key] = (string)($c['name'] ?? 'Servicio');
            $final = $finalByKey[$key] ?? (string)($c['new'] ?? '');
            if (in_array($final, ['down', 'degraded'], true)) $hasFailure = true;
            if ($final === 'up' && in_array((string)($c['old'] ?? ''), ['down','degraded'], true)) $hasRecovery = true;
        }
        // Limit the subject for mobile Outlook; full service detail remains below.
        $label = implode(', ',array_values(array_unique($affectedNames)));
        if (strlen($label) > 115) $label = preg_replace('/^(.{0,82}).*/us', '$1…', $label) ?? $label;
        if ($hasFailure) {
            $title = 'Alerta: servicio requiere atención · ' . $label;
        } elseif ($hasRecovery) {
            $title = 'Incidente recuperado · ' . $label;
        } else {
            $title = 'Cambio de estado · ' . $label;
        }
        $lines = [];
        $lines[] = 'Cambios detectados:';
        foreach ($changes as $c) $lines[] = '• ' . $c['name'] . ': ' . strtoupper($c['old']) . ' → ' . strtoupper($c['new']) . '. ' . $c['detail'];
        $lines[] = '';
        $lines[] = 'Resumen actual:';
        foreach ($services as $s) $lines[] = '• ' . $s['name'] . ': ' . strtoupper($s['status']);
        $lines[] = '';
        $lines[] = 'Revisión: ' . date('d/m/Y H:i:s') . '.';
        try {
            $result=(new NotificationService($this->pdo, $this->root))->sendAdministrativeEvent(
                $this->platformTenantId,
                $to,
                $title,
                implode("\n", $lines),
                ['page'=>'settings','event'=>'service_monitor','changes'=>$changes]
            );
            if(empty($result['success']))return false;
            $keys = array_column($changes, 'key');
            if ($keys) {
                $marks = implode(',', array_fill(0, count($keys), '?'));
                $this->pdo->prepare("UPDATE service_monitor_state SET last_notified_at=NOW() WHERE service_key IN ($marks)")->execute($keys);
            }
            return true;
        } catch (Throwable $e) {
            error_log('ZYNKO service monitor alert: '.get_class($e));
            return false;
        }
    }

    private function platformAdminEmail(): string
    {
        try {
            $q = $this->pdo->prepare("SELECT u.email FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND u.status='active' ORDER BY tu.is_owner DESC,FIELD(tu.role_code,'owner','admin','supervisor','agent'),u.id LIMIT 1");
            $q->execute([$this->platformTenantId]);
            $value = trim((string)($q->fetchColumn() ?: ''));
            return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
        } catch (Throwable $e) { return ''; }
    }
}
