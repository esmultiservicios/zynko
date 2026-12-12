<?php
declare(strict_types=1);
require_once __DIR__ . '/Environment.php';
require_once __DIR__.'/WebSocketProbe.php';
require_once __DIR__.'/RuntimeRequirements.php';
require_once __DIR__.'/WebSocketRuntime.php';


final class ZynkoServerHealth
{
    private string $root;
    private array $env;
    private PDO $pdo;
    private int $tenantId;

    public function __construct(string $root, PDO $pdo, array $env, int $tenantId)
    {
        $this->root = rtrim($root, '/');
        $this->pdo = $pdo;
        $this->env = $env;
        $this->tenantId = $tenantId;
    }

    public function report(): array
    {
        $items = [];
        $add = static function(array &$items, string $key, string $label, string $status, string $value, string $detail, string $group='Servidor'): void {
            $items[] = compact('key','label','status','value','detail','group');
        };

        $appUrl = rtrim((string)($this->env['APP_URL'] ?? ''), '/');
        $appHost = (string)(parse_url($appUrl, PHP_URL_HOST) ?: '');
        $isHttps = str_starts_with(strtolower($appUrl), 'https://');
        $add($items,'app_url','APP_URL',$appUrl !== '' && $appHost !== '' ? ($isHttps?'ok':'warning') : 'error',$appUrl ?: 'No configurada',$isHttps?'URL pública HTTPS válida.':'En producción se recomienda HTTPS.','Aplicación');

        $envPath = zynkoEnvFile($this->root);
        $envOk = is_file($envPath) && is_readable($envPath);
        $envWritable = $envOk && is_writable($envPath);
        $add($items,'env','.env',$envOk?($envWritable?'ok':'warning'):'error',$envOk?($envWritable?'Legible y escribible':'Solo lectura'):'No disponible',$envOk?'ZYNKO puede leer la configuración'.($envWritable?' y crear respaldos antes de editar.':'.'): 'No se encontró el archivo de entorno.','Aplicación');

        $serverNow = new DateTimeImmutable('now');
        $tz = date_default_timezone_get();
        $dbNow = '';
        try {
            $dbNow = (string)($this->pdo->query('SELECT NOW()')->fetchColumn() ?: '');
        } catch (Throwable $e) {}
        $timeDetail = $dbNow !== ''
            ? 'PHP: '.$serverNow->format('Y-m-d H:i:s').' · DB: '.$dbNow.'. Si estas horas no coinciden con tu operación, revisa la zona horaria de PHP/MySQL.'
            : 'Hora PHP: '.$serverNow->format('Y-m-d H:i:s').'. No se pudo leer NOW() de la base de datos.';
        $add($items,'server_time','Hora / zona horaria','ok',$tz,$timeDetail,'Servidor');

        try {
            $this->pdo->query('SELECT 1')->fetchColumn();
            $dbOk = true;
        } catch (Throwable $e) {
            $dbOk = false;
        }
        $dbHost = (string)($this->env['DB_HOST'] ?? '127.0.0.1');
        $dbPort = (int)($this->env['DB_PORT'] ?? 3306);
        $add($items,'db','Base de datos',$dbOk?'ok':'error',$dbHost.':'.$dbPort,$dbOk?'Conexión PDO operativa.':'La aplicación no pudo ejecutar SELECT 1.','Base de datos');

        $wsHost = trim((string)($this->env['WS_HOST'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $wsPort = (int)($this->env['WS_PORT'] ?? 8080);
        $wsHostStatus = $wsHost === 'localhost' ? 'warning' : 'ok';
        $wsHostDetail = $wsHost === 'localhost'
            ? 'Evita localhost en producción: puede resolver a IPv6 (::1) mientras Apache usa 127.0.0.1.'
            :  'Dirección interna usada por el servicio WebSocket. El servicio es el proceso que mantiene abierta la comunicación en tiempo real.';
        $add($items,'ws_host','WS_HOST',$wsHostStatus,$wsHost,$wsHostDetail,'Tiempo real');

        $checkHost=match($wsHost){'localhost'=>'127.0.0.1','::1'=>'[::1]',default=>$wsHost};
        $key=(string)($this->env['APP_KEY']??'');
        $loopback=in_array($checkHost,['127.0.0.1','[::1]'],true);
        $operation=ZynkoWebSocketRuntime::operation($this->root);
        $operationPending=$operation!==null;
        $progress=match($operation){'restart'=>'Reiniciando…','start'=>'Iniciando…','stop'=>'Deteniendo…',default=>'Operación en curso'};
        $internal=$loopback&&!$operationPending?ZynkoWebSocketProbe::check('ws://'.$checkHost.':'.$wsPort.'/',$key):['state'=>'invalid','http'=>0];
        $tcp=$internal['state']==='authenticated';
        $add($items,'ws_internal','WebSocket interno',$operationPending?'pending':($tcp?'ok':'error'),$wsHost.':'.$wsPort,$operationPending?$progress:ZynkoWebSocketProbe::detail($internal),'Tiempo real');

        $pidFile=$this->root.'/storage/websocket.pid';
        $pid=is_readable($pidFile)?trim((string)file_get_contents($pidFile)):'';
        $proc=ctype_digit($pid)?'/proc/'.$pid:'';
        $pidConfirmed=false;
        $executable='';
        if($proc!==''&&function_exists('posix_geteuid')&&is_readable($proc.'/cmdline')&&fileowner($proc)===posix_geteuid()){
            $command=explode("\0",rtrim((string)file_get_contents($proc.'/cmdline'),"\0"));
            $pidConfirmed=count($command)===2&&realpath($command[1])===realpath($this->root.'/websocket/server.php')
                && preg_match('/^(?:ea-php[0-9]+|php(?:-cgi)?[0-9.]*)$/D',basename($command[0]))===1;
            if($pidConfirmed){
                $path=@readlink($proc.'/exe');
                $version=$path?ZynkoRuntimeRequirements::probeCommand([$proc.'/exe','-n','-r','echo PHP_VERSION;']):'';
                $executable=($path?:'Ejecutable sin verificar').' · '.($version!==''?'PHP '.$version:'versión sin verificar');
            }
        }
        $add($items,'ws_pid','Proceso WebSocket',$operationPending?'pending':($pidConfirmed?'ok':'warning'),$operationPending?$progress:($pidConfirmed?$pid.' · '.$executable:'Identidad no comprobada'),
            $pidConfirmed?'Confirmado por PID, propietario y ruta de ejecución.':'Comprueba el proceso como usuario cPanel con bash bin/manage-websocket.sh status.','Tiempo real');

        $disabledFns=array_filter(array_map('trim',explode(',',strtolower((string)ini_get('disable_functions')))));
        $controlFns=['exec','proc_open','shell_exec','system','passthru','popen'];
        $availableControl=array_values(array_filter($controlFns,static fn(string $fn): bool => function_exists($fn) && !in_array($fn,$disabledFns,true)));
        $controlOk=PHP_OS_FAMILY!=='Windows'&&is_executable('/bin/bash')&&!empty($availableControl);
        $add($items,'ws_runtime_control','Control desde panel',$controlOk?'ok':'warning',$controlOk?implode(', ',$availableControl):'Bloqueado por hosting',$controlOk? 'El panel dispone de al menos un método permitido por el hosting para iniciar, detener o reiniciar el servicio WebSocket.': 'PHP web no dispone de control de procesos persistentes. Ejecuta bash bin/manage-websocket.sh desde Terminal de cPanel como usuario del servicio.','Tiempo real');

        $marker = $this->root.'/storage/websocket.restart.marker';
        $markerTime = is_file($marker) ? (int)@filemtime($marker) : 0;
        $add($items,'ws_last_restart','Último arranque WebSocket',$markerTime?'ok':'warning',
            $markerTime?gmdate('Y-m-d H:i:s',$markerTime).' UTC':'Sin registro',
            'El marcador se actualiza al confirmar un inicio nuevo. Para revisar errores operativos consulta storage/logs/websocket.log.','Tiempo real');
        $runtime=ZynkoWebSocketRuntime::read($this->root);
        $recorded=$tcp&&$pidConfirmed&&(int)$pid===(int)($runtime['pid']??0)&&is_string($runtime['fingerprint']??null);
        $restartRecommended=$recorded&&!$operationPending&&!hash_equals($runtime['fingerprint'],ZynkoWebSocketRuntime::fingerprint($this->root,$this->env));
        $restartDetail=match(true){
            $operationPending=>'Hay una operación de WebSocket en curso.',
            !$tcp=>'Consulta primero el estado del handshake interno. Esta comprobación no recomienda un reinicio por cambios de archivos.',
            !$recorded=>'El servicio responde. La huella y el origen quedarán disponibles después del siguiente arranque verificado.',
            $restartRecommended=>'Cambió el código o la configuración que carga el daemon. Reinicia WebSocket para aplicar el cambio.',
            default=>'El código y la configuración del daemon coinciden con su arranque. Origen: '.($runtime['source']??'sin registro').'.',
        };
        $add($items,'ws_restart_recommended','Reinicio recomendado',$operationPending?'pending':($restartRecommended?'warning':'ok'),$operationPending?$progress:($restartRecommended?'Sí':($recorded?'No':'Sin referencia')),$restartDetail,'Tiempo real');

        $publicUrl = trim((string)($this->env['WS_PUBLIC_URL'] ?? ''));
        if ($publicUrl === '') {
            $scheme = strtolower(trim((string)($this->env['WS_PUBLIC_SCHEME'] ?? ($isHttps?'wss':'ws'))));
            if (!in_array($scheme,['ws','wss'],true)) $scheme = $isHttps?'wss':'ws';
            $host = preg_replace('/:\\d+$/','',(string)($this->env['WS_PUBLIC_HOST'] ?? $appHost));
            $port = (int)($this->env['WS_PUBLIC_PORT'] ?? $wsPort);
            $publicUrl = $scheme.'://'.$host.($scheme==='ws'?':'.$port:'').'/ws';
        }
        $publicCheck=$operationPending?['state'=>'pending','http'=>0]:ZynkoWebSocketProbe::check($publicUrl,$key);
        $publicStatus=$publicCheck['state']==='authenticated'?'ok':($publicCheck['state']==='auth_required'?'warning':'error');
        $publicValue=$publicCheck['http']?'HTTP '.$publicCheck['http']:$publicCheck['state'];
        $publicDetail=$operationPending?$progress:ZynkoWebSocketProbe::detail($publicCheck);
        $add($items,'ws_public','WebSocket público',$operationPending?'pending':$publicStatus,$operationPending?$progress:$publicValue,$publicDetail,'Tiempo real');
        $add($items,'ws_state','Estado WebSocket',$operationPending?'pending':($tcp?$publicStatus:'error'),
            $operationPending?$progress:($tcp?($publicStatus==='ok'?'Operativo':'Proxy público sin confirmar'):'Handshake interno sin confirmar'),
            $operationPending||$tcp?$publicDetail:ZynkoWebSocketProbe::detail($internal),'Tiempo real');
        $proxyStatus=$publicCheck['state']==='authenticated'?'ok':($publicCheck['state']==='auth_required'?'warning':'error');
        $add($items,'ws_proxy_alignment','Ruta Apache / servicio',$operationPending?'pending':$proxyStatus,$operationPending?$progress:$publicValue,
            $publicDetail.' Se sondea la ruta efectiva, incluido un proxy de VirtualHost externo al repositorio.','Tiempo real');

        $storage = $this->root.'/storage';
        $storageOk = is_dir($storage) && is_writable($storage);
        $add($items,'storage','Storage',$storageOk?'ok':'error',$storageOk?'Escribible':'No escribible',$storageOk?'Logs, PID, sesiones y archivos operativos pueden guardarse.':'Corrige permisos de storage antes de operar en producción.','Servidor');

        $extensions = ['pdo_mysql','curl','openssl','mbstring','json'];
        $missing = array_values(array_filter($extensions, static fn(string $ext): bool => !extension_loaded($ext)));
        $add($items,'php','PHP / extensiones',$missing?'error':'ok',PHP_VERSION,$missing?'Faltan: '.implode(', ',$missing):'Extensiones críticas disponibles: '.implode(', ',$extensions).'.','Servidor');

        try {
            $mail=$this->pdo->prepare("SELECT metodo_envio,server,port,graph_user,estado FROM correo WHERE tenant_id=? AND is_default=1 ORDER BY correo_id DESC LIMIT 1");
            $mail->execute([$this->tenantId]);$mailRow=$mail->fetch(PDO::FETCH_ASSOC)?:[];
            if($mailRow){
                $method=strtoupper((string)($mailRow['metodo_envio']??''));
                if($method==='SMTP'){
                    $smtpHost=trim((string)($mailRow['server']??''));$smtpPort=(int)($mailRow['port']??0);$smtpOk=$smtpHost!==''&&$smtpPort>0&&$this->tcp($smtpHost,$smtpPort,1.2);
                    $add($items,'mail','Correo SMTP',$smtpOk?'ok':'warning',$smtpHost.':'.$smtpPort,$smtpOk?'El servidor SMTP acepta conexión TCP.':'No se pudo confirmar conexión TCP al SMTP configurado.','Correo');
                } elseif($method==='GRAPH') {
                    $graphUser=trim((string)($mailRow['graph_user']??''));
                    $add($items,'mail','Microsoft Graph',$graphUser!==''?'ok':'warning',$graphUser?:'Sin buzón',$graphUser!==''?'Perfil Graph configurado. Usa la prueba de correo para validar credenciales OAuth.':'Falta el buzón Graph.','Correo');
                }
            }
        } catch (Throwable $e) {}

        $channelRows=[];$channelDetails=[];
        try {
            $q=$this->pdo->prepare("SELECT id,name,type,status,display_address,external_account_id,external_phone_id,token_ciphertext,settings_json,last_event_at FROM channels WHERE tenant_id=? ORDER BY type,name,id");
            $q->execute([$this->tenantId]);
            $channelDetails=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            $summary=[];foreach($channelDetails as $r){$k=(string)$r['type'].'|'.(string)$r['status'];$summary[$k]=($summary[$k]??0)+1;}
            foreach($summary as $k=>$total){[$type,$status]=explode('|',$k,2);$channelRows[]=['type'=>$type,'status'=>$status,'total'=>$total];}
        } catch (Throwable $e) {}
        $channelValue = $channelRows ? implode(' · ',array_map(static fn(array $r): string => ucfirst((string)$r['type']).' '.(string)$r['status'].' x'.(int)$r['total'],$channelRows)) : 'Sin canales';
        $add($items,'channels','Canales',$channelRows?'ok':'warning',$channelValue,$channelRows?'Estado registrado por los conectores de ZYNKO.':'Todavía no hay canales registrados.','Omnicanal');
        foreach($channelDetails as $channel){
            $settings=json_decode((string)($channel['settings_json']??''),true)?:[];$type=(string)($channel['type']??'');$status=(string)($channel['status']??'pending');
            $provider=(string)($settings['provider_mode']??($type==='whatsapp'?'meta_cloud':$type));$checks=[];
            if($type==='webchat'){$checks[]='canal interno';}
            elseif($type==='whatsapp'&&$provider==='qr'){$checks[]='bridge '.(!empty($settings['bridge_url'])?'configurado':'pendiente');$checks[]='sesión '.(!empty($settings['session_id'])?'configurada':'pendiente');}
            elseif(in_array($type,['whatsapp','messenger','instagram'],true)){$checks[]='token '.(!empty($channel['token_ciphertext'])?'configurado':'pendiente');$checks[]='cuenta '.(!empty($channel['external_account_id'])||!empty($channel['external_phone_id'])?'configurada':'pendiente');}
            elseif($type==='telegram'){$checks[]='token '.(!empty($channel['token_ciphertext'])?'configurado':'pendiente');}
            $ok=$status==='connected';$detail='Proveedor: '.$provider.($checks?' · '.implode(' · ',$checks):'').(!empty($channel['last_event_at'])?' · último evento '.$channel['last_event_at']:'');
            $add($items,'channel_'.$channel['id'],'Canal · '.((string)($channel['name']?:ucfirst($type))),$ok?'ok':($status==='warning'?'warning':'error'),ucfirst($type).' · '.$status,$detail,'Canales externos');
        }

        $counts=['ok'=>0,'warning'=>0,'error'=>0];
        foreach($items as $item){$counts[$item['status']] = ($counts[$item['status']]??0)+1;}
        $overall = $counts['error']>0?'error':($counts['warning']>0?'warning':($operationPending?'pending':'ok'));
        return ['overall'=>$overall,'counts'=>$counts,'items'=>$items,'ws_operation'=>$operation,'checked_at'=>date('Y-m-d H:i:s')];
    }

    private function tcp(string $host,int $port,float $timeout): bool
    {
        if ($host==='' || $port<1 || $port>65535) return false;
        $target = str_contains($host,':') ? '['.$host.']' : $host;
        $errno=0;$errstr='';
        $fp=@stream_socket_client('tcp://'.$target.':'.$port,$errno,$errstr,$timeout,STREAM_CLIENT_CONNECT);
        if(!is_resource($fp)) return false;
        fclose($fp);return true;
    }

}
