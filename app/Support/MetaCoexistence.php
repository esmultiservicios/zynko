<?php
declare(strict_types=1);

require_once __DIR__.'/ChannelIdentity.php';
require_once __DIR__.'/MetaGraph.php';

final class MetaCoexistence
{
    public const PHONE = '50489136844';
    public const INTENT = 'existing_business_app';
    public const FINISH_EVENT = 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';

    public static function requireSyncSchema(PDO $pdo): void
    {
        $pdo->query('SELECT event_offset FROM meta_coexistence_inbox WHERE 1=0');
        $pdo->query('SELECT meta_coexistence_changed_at,meta_coexistence_revoked FROM messages WHERE 1=0');
    }

    /** Restore a missing institutional channel only after the caller verifies the authorized Meta assets. */
    public static function recoverInstitutionalChannel(PDO $pdo,int $tenant,string $account,string $phone,string $appId,string $cipher,?int $expiry,callable $subscribe): int
    {
        if($tenant<=0||$tenant!==zynkoNamedPlatformTenantId($pdo)||$cipher==='')throw new RuntimeException('Invalid recovery scope.');
        $assetLock=false;
        $numberLock=false;
        $pdo->beginTransaction();
        try {
            $q=$pdo->prepare("SELECT id FROM tenants WHERE id=? AND status NOT IN ('closed','suspended') FOR UPDATE");
            $q->execute([$tenant]);
            if(!$q->fetchColumn())throw new RuntimeException('Company is unavailable.');
            $assetLock=(int)$pdo->query("SELECT GET_LOCK('zynko_channel_assets',10)")->fetchColumn()===1;
            if(!$assetLock)throw new RuntimeException('Asset lock unavailable.');
            $numberLock=(int)$pdo->query("SELECT GET_LOCK('zynko_verified_wa_numbers',5)")->fetchColumn()===1;
            if(!$numberLock)throw new RuntimeException('Number lock unavailable.');
            self::requireUnclaimedNumber($pdo);
            $conflict=$pdo->prepare("SELECT 1 FROM channels WHERE type='whatsapp' AND
                (external_phone_id=? OR (tenant_id<>? AND (external_account_id=?
                 OR JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.business_id'))=?))) LIMIT 1");
            $conflict->execute([$phone,$tenant,$account,$account]);
            if($conflict->fetchColumn())throw new RuntimeException('The Meta asset is already assigned.');
            $plan=zynkoPlanContext($pdo,$tenant,true);
            zynkoPlanRequireConnection($pdo,$tenant,$plan,'whatsapp');
            $subscribe();
            $settings=json_encode([
                'provider_mode'=>'meta_coexistence','meta_app_id'=>$appId,'business_id'=>$account,
                'embedded_signup'=>true,'webhook_subscribed'=>true,'webhook_scope'=>'app',
                'verified_phone'=>self::PHONE,'attention_mode'=>'human','campaign_default'=>false,
                'coexistence_sync'=>(object)[],
            ],JSON_THROW_ON_ERROR);
            $q=$pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,external_account_id,
                external_phone_id,display_address,token_ciphertext,token_expires_at,settings_json,status)
                VALUES(?,UUID(),'whatsapp','WhatsApp Business · 6844',?,?,?,?,?,?,'connected')");
            $q->execute([$tenant,$account,$phone,'+'.self::PHONE,$cipher,$expiry===null?null:date('Y-m-d H:i:s',$expiry),$settings]);
            $id=(int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO channel_verified_phones(phone,channel_id,tenant_id) VALUES(?,?,?)')
                ->execute([self::PHONE,$id,$tenant]);
            $pdo->commit();
            return $id;
        } finally {
            if($pdo->inTransaction())$pdo->rollBack();
            if($numberLock)$pdo->query("SELECT RELEASE_LOCK('zynko_verified_wa_numbers')");
            if($assetLock)$pdo->query("SELECT RELEASE_LOCK('zynko_channel_assets')");
        }
    }

    /** Start both one-shot requests only after the new channel can receive callbacks. */
    public static function chooseImport(PDO $pdo,callable $graph,int $tenant,int $channel,array $cfg,array $form):string
    {
        require_once __DIR__.'/Plan.php';
        if(zynkoInstitutional($pdo,$tenant)||!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tenant),'whatsapp'))throw new RuntimeException();
        $q=$pdo->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp' AND status='connected'");
        $q->execute([$tenant,$channel]);$ch=$q->fetch();
        if(!$ch||ChannelSecurity::mode($ch)!=='meta_coexistence'||ChannelIdentity::phone((string)$ch['display_address'])===self::PHONE)throw new RuntimeException();
        $s=ChannelSecurity::settings($ch);
        $choice=$form['choice']??'';
        $types=$choice==='continue'?array_values(array_intersect(['smb_app_state_sync','history'],(array)($form['imports']??[]))):[];
        if(!in_array($choice,['start_empty','skip','continue'],true)||($choice==='continue'&&!$types))throw new RuntimeException();
        $phone=(string)$ch['external_phone_id'];
        if($types){
            self::requireSyncSchema($pdo);
            $token=ChannelSecurity::secret($ch['token_ciphertext'],$cfg);
            if(!$token||empty($cfg['META_APP_SECRET'])||empty($s['webhook_subscribed'])||empty($s['embedded_signup'])
                ||($s['meta_app_id']??null)!==$cfg['META_APP_ID']||!ctype_digit($phone)||!empty($s['coexistence_sync'])
                ||($ch['token_expires_at']&&strtotime($ch['token_expires_at'])<=time())
                ||(in_array('history',$types,true)&&($s['coexistence_history_sharing']??'')==='declined'))throw new RuntimeException();
        }
        $save=$pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,'$.import_choice',?,'$.import_decided_at',UNIX_TIMESTAMP())
           WHERE tenant_id=? AND id=? AND status='connected' AND external_phone_id=? AND CAST(settings_json AS CHAR)=?
           AND JSON_EXTRACT(settings_json,'$.import_choice') IS NULL
           AND JSON_EXTRACT(settings_json,'$.import_until')>UNIX_TIMESTAMP()");
        $save->execute([$types?implode(',',$types):$choice,$tenant,$channel,$phone,$ch['settings_json']]);
        if(!$save->rowCount())throw new RuntimeException();
        if(!$types)return 'Importación omitida. Se conservan los mensajes existentes.';
        $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$cfg['META_APP_SECRET'])];
        $states=self::requestInitialSync($pdo,$graph,$tenant,$channel,$phone,$token,$proof,$types);
        return array_diff($states,['accepted'])?'Resultado sin confirmar. Revise el progreso antes de continuar.':'Solicitudes aceptadas. Consulte el progreso en Canales.';
    }

    public static function requestInitialSync(PDO $pdo, callable $graph, int $tenant, int $channel, string $phone, string $token, array $proof,array $types=[]): array
    {
        require_once __DIR__.'/Plan.php';
        if(!$types||array_diff($types,['history','smb_app_state_sync'])||zynkoInstitutional($pdo,$tenant)||!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tenant),'whatsapp'))throw new RuntimeException('Se requiere consentimiento en Canales.');
        if ($pdo->inTransaction()) {
            throw new LogicException('Coexistence requires a committed channel before synchronization.');
        }
        self::requireSyncSchema($pdo);
        $statuses = [];
        foreach ($types as $type) {
            $path = '$.coexistence_sync.'.$type;
            $identity = [$channel, $tenant, $phone];
            // Claim before the network call. A crash or ambiguous response must never cause a second POST.
            $claim = $pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json, ?, JSON_OBJECT('state','requested','requested_at',UNIX_TIMESTAMP()))
                WHERE id=? AND tenant_id=? AND external_phone_id=? AND type='whatsapp' AND status='connected'
                AND JSON_UNQUOTE(JSON_EXTRACT(settings_json, '$.provider_mode'))='meta_coexistence'
                AND JSON_TYPE(JSON_EXTRACT(settings_json, '$.coexistence_sync'))='OBJECT'
                AND FIND_IN_SET(?,JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.import_choice')))>0
                AND JSON_EXTRACT(settings_json,'$.import_until')>UNIX_TIMESTAMP()
                AND JSON_EXTRACT(settings_json, ?) IS NULL");
            $claim->execute([$path, ...$identity, $type,$path]);
            if ($claim->rowCount() !== 1) {
                $statuses[$type] = 'already_attempted';
                continue;
            }
            $requestId = '';
            try {
                $result = $graph($phone.'/smb_app_data', $proof, $token, 'POST', [
                    'messaging_product' => 'whatsapp',
                    'sync_type' => $type,
                ]);
                $requestId = (string)($result['request_id'] ?? '');
            } catch (RuntimeException) {
                // Keep the attempt for reconciliation. Meta may have accepted it before the response was lost.
            }
            $state = preg_match('/^[A-Za-z0-9._:-]{1,180}$/D', $requestId) ? 'accepted' : 'unconfirmed';
            $save = $pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json, ?, ?, ?, ?) WHERE id=? AND tenant_id=? AND external_phone_id=?");
            $save->execute([$path.'.state', $state, $path.'.request_id', $state === 'accepted' ? $requestId : null, ...$identity]);
            $statuses[$type] = $state;
        }
        return $statuses;
    }

    public static function configId(array $env): string
    {
        $id = trim((string)($env['META_COEXISTENCE_CONFIG_ID'] ?? ''));
        return preg_match('/^[0-9]{5,30}$/D', $id) ? $id : '';
    }

    public static function ready(array $env): bool
    {
        return self::configId($env) !== ''
            && preg_match('/^[0-9]{5,30}$/D', trim((string)($env['META_APP_ID'] ?? '')))
            && trim((string)($env['META_APP_SECRET'] ?? '')) !== ''
            && (trim((string)($env['META_WEBHOOK_VERIFY_TOKEN'] ?? '')) !== ''
                || trim((string)($env['META_VERIFY_TOKEN'] ?? '')) !== '');
    }

    public static function requireNumber(string $display): void
    {
        if (ChannelIdentity::phone($display) !== self::PHONE) {
            throw new RuntimeException('Selecciona en Meta el número de ES MULTISERVICIOS terminado en 6844.');
        }
    }

    /** Read-only validation shared with the same Graph version and asset rules used by signup. */
    public static function diagnose(callable $graph, string $version, string $appId, #[\SensitiveParameter] string $secret,
        #[\SensitiveParameter] string $token, string $phone, string $waba, string $expectedNumber): array
    {
        $stage='local_configuration';
        $result=['graph_version'=>$version,'authorization_verified'=>false,'identity_verified'=>false,
            'webhook_subscription_verified'=>false,'messaging_verified'=>false];
        if (!preg_match('/^\d{5,30}$/D',$phone)||!preg_match('/^\d{5,30}$/D',$waba)||$phone===$waba) {
            return [false,'Revisa los identificadores guardados de WABA y número de teléfono.',$result+['stage'=>$stage]];
        }
        if (!preg_match('/^\d{5,30}$/D',$appId)||$secret===''||$token==='') {
            return [false,'Falta la autorización de Meta guardada para este canal.',$result+['stage'=>$stage]];
        }
        $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$secret)];
        $probe=static function(string $path,array $parameters,string $bearer)use(&$stage,&$result,$graph,$phone,$waba):array{
            $stage=match($path){
                'debug_token'=>'token_permissions',
                $phone=>'phone_capabilities',
                $waba.'/phone_numbers'=>'waba_phone_numbers',
                $waba.'/subscribed_apps'=>'webhook_subscription',
            };
            $data=$graph($path,$parameters,$bearer);
            if($path===$phone&&(string)($data['id']??'')===$phone&&is_bool($data['is_on_biz_app']??null)){
                $result['business_app_link']=$data['is_on_biz_app'];
            }
            return $data;
        };
        try {
            self::validateToken($probe,$appId,$secret,$token,$waba);
            $result['authorization_verified']=true;
            $asset=self::findAuthorizedPhone($probe,$waba,$phone,$token,$proof);
            $number=ChannelIdentity::phone((string)($asset['display_phone_number']??''));
            if ($number===''||($expectedNumber!==''&&$number!==$expectedNumber)) {
                return [false,'El número devuelto por Meta no coincide con el canal guardado.',$result+['stage'=>$stage]];
            }
            self::validatePhone($probe,$token,$phone,$proof,$number);
            $result['identity_verified']=true;
            if (!self::webhookSubscribed($probe,$appId,$waba,$token,$proof)) {
                return [false,'La app no está suscrita al webhook de esta WABA.',$result+['stage'=>$stage,'subscription_missing'=>true]];
            }
            $result['webhook_subscription_verified']=true;
            return [true,'Meta confirmó la autorización, el número y la suscripción. Consulta la actividad de mensajería por separado.',$result];
        } catch (ZynkoMetaGraphError $error) {
            return [false,$error->getMessage(),$result+['stage'=>$stage,'meta_error'=>$error->diagnostic()]];
        } catch (RuntimeException $error) {
            return [false,$error->getMessage(),$result+['stage'=>$stage]];
        }
    }

    public static function matchesRecovery(array $channel,int $tenantId,int $channelId,string $waba,string $phone,string $appId): bool
    {
        $settings=ChannelSecurity::settings($channel);
        return $channelId>0&&(int)($channel['id']??0)===$channelId&&(int)($channel['tenant_id']??0)===$tenantId
            &&($channel['type']??'')==='whatsapp'&&ChannelSecurity::mode($channel)==='meta_coexistence'
            &&ChannelIdentity::phone((string)($channel['display_address']??''))===self::PHONE
            &&($channel['external_account_id']??'')===$waba&&($channel['external_phone_id']??'')===$phone
            &&($settings['meta_app_id']??$appId)===$appId;
    }

    /** Meta can return the WABA without a phone number ID for app onboarding. */
    public static function findAuthorizedPhone(callable $graph, string $waba, string $phone, string $token, array $proof): array
    {
        $after = '';
        $found = null;
        $params = ['fields' => 'id,display_phone_number,verified_name', 'limit' => 100] + $proof;
        for ($page = 0; $page < 20; $page++) {
            $result = $graph($waba.'/phone_numbers', $params + ($after !== '' ? ['after' => $after] : []), $token);
            foreach ($result['data'] ?? [] as $item) {
                $id = (string)($item['id'] ?? '');
                if ($phone !== '' && $id === $phone) {
                    return $item;
                }
                if ($phone === '' && preg_match('/^[0-9]{5,30}$/D', $id)
                    && ChannelIdentity::phone((string)($item['display_phone_number'] ?? '')) === self::PHONE) {
                    if ($found && (string)$found['id'] !== $id) {
                        throw new RuntimeException('Meta devolvió más de un identificador para el 6844.');
                    }
                    $found = $item;
                }
            }
            if (empty($result['paging']['next'])) {
                if ($found !== null) {
                    return $found;
                }
                break;
            }
            $next = (string)($result['paging']['cursors']['after'] ?? '');
            if ($next === '' || $next === $after) {
                break;
            }
            $after = $next;
        }
        throw new RuntimeException('El número no pertenece a la cuenta autorizada o no es accesible.');
    }

    /** Confirm Coexistence independently of the browser completion event. No send, registration or import. */
    public static function validateAssets(callable $graph, string $appId, string $appSecret, string $token, string $phone, string $waba, array $proof, string $expectedNumber=self::PHONE): ?int
    {
        $deadline=self::validateToken($graph,$appId,$appSecret,$token,$waba);
        self::validatePhone($graph,$token,$phone,$proof,$expectedNumber);
        return $deadline;
    }

    private static function validateToken(callable $graph,string $appId,#[\SensitiveParameter] string $appSecret,
        #[\SensitiveParameter] string $token,string $waba): ?int
    {
        $debug = $graph('debug_token', ['input_token' => $token], $appId.'|'.$appSecret)['data'] ?? [];
        $scopes = $debug['scopes'] ?? [];
        if (($debug['is_valid'] ?? false) !== true) {
            throw new RuntimeException('Meta informa que la autorización guardada no es válida.');
        }
        if ((string)($debug['app_id'] ?? '') !== $appId) {
            throw new RuntimeException('La autorización corresponde a una aplicación de Meta distinta.');
        }
        if (!is_array($scopes) || array_diff(['whatsapp_business_management', 'whatsapp_business_messaging'], $scopes)) {
            throw new RuntimeException('Meta debe autorizar whatsapp_business_management y whatsapp_business_messaging para esta app.');
        }
        foreach ($debug['granular_scopes'] ?? [] as $grant) {
            $scope = $grant['scope'] ?? '';
            $targets = $grant['target_ids'] ?? [];
            if ($scope === 'whatsapp_business_management' && $targets !== [] && !in_array($waba, array_map('strval', $targets), true)) {
                throw new RuntimeException('El permiso de administración de Meta no incluye la cuenta de WhatsApp seleccionada.');
            }
        }

        $deadlines = array_filter([(int)($debug['expires_at'] ?? 0), (int)($debug['data_access_expires_at'] ?? 0)], fn (int $value): bool => $value > 0);
        $deadline = $deadlines ? min($deadlines) : null;
        if ($deadline !== null && $deadline <= time()) {
            throw new RuntimeException('La autorización de Meta venció. Abre nuevamente la vinculación.');
        }
        return $deadline;
    }

    private static function validatePhone(callable $graph,#[\SensitiveParameter] string $token,string $phone,
        #[\SensitiveParameter] array $proof,string $expectedNumber): void
    {
        $asset = $graph($phone, ['fields' => 'id,display_phone_number,is_on_biz_app,platform_type'] + $proof, $token);
        if ((string)($asset['id'] ?? '') !== $phone || ($asset['is_on_biz_app'] ?? false) !== true
            || ($asset['platform_type'] ?? '') !== 'CLOUD_API') {
            throw new RuntimeException('Meta aún no confirma el uso simultáneo de WhatsApp Business y Cloud API para este número.');
        }
        $number=ChannelIdentity::phone((string)($asset['display_phone_number']??''));
        if($number===''||($expectedNumber!==''&&!hash_equals($expectedNumber,$number))){
            throw new RuntimeException('El número devuelto por Meta no coincide con el canal guardado.');
        }
    }

    public static function ensureWebhook(callable $graph, string $appId, string $waba, string $token, array $proof): void
    {
        $edge = $waba.'/subscribed_apps';
        if (self::webhookSubscribed($graph,$appId,$waba,$token,$proof)) return;
        if (($graph($edge, $proof, $token, 'POST')['success'] ?? false) !== true
            || !self::webhookSubscribed($graph,$appId,$waba,$token,$proof)) {
            throw new RuntimeException('Meta no confirmó la suscripción de la app de ZYNKO al webhook de la WABA.');
        }
    }

    public static function webhookSubscribed(callable $graph,string $appId,string $waba,string $token,array $proof): bool
    {
            $edge=$waba.'/subscribed_apps';
            $after = '';
            for ($page = 0; $page < 20; $page++) {
                $result = $graph($edge, $proof + ($after !== '' ? ['after' => $after] : []), $token);
                foreach ($result['data'] ?? [] as $app) {
                    if ((string)($app['whatsapp_business_api_data']['id'] ?? $app['id'] ?? '') === $appId) {
                        return true;
                    }
                }
                $next = !empty($result['paging']['next']) ? (string)($result['paging']['cursors']['after'] ?? '') : '';
                if ($next === '' || $next === $after) {
                    return false;
                }
                $after = $next;
            }
            throw new RuntimeException('No se pudo comprobar la lista completa de apps suscritas a la WABA.');
    }

    /** Run under the asset and verified-number locks, before creating a channel. */
    public static function requireUnclaimedNumber(PDO $pdo, int $existingChannel = 0): void
    {
        $q = $pdo->prepare('SELECT channel_id FROM channel_verified_phones WHERE phone=?');
        $q->execute([self::PHONE]);
        $registered = (int)$q->fetchColumn();
        if ($registered !== $existingChannel) {
            throw new RuntimeException('El número ya pertenece a un canal de ZYNKO. No se reemplazó ninguna conexión.');
        }
        $rows = $pdo->query("SELECT id,display_address,settings_json FROM channels WHERE type='whatsapp' AND status<>'disconnected'");
        foreach ($rows as $row) {
            if ((int)$row['id'] === $existingChannel) {
                continue;
            }
            $settings = ChannelSecurity::settings($row);
            if (ChannelIdentity::phone((string)($settings['verified_phone'] ?? '')) === self::PHONE
                || ChannelIdentity::phone((string)($row['display_address'] ?? '')) === self::PHONE) {
                throw new RuntimeException('El número ya figura en un canal de ZYNKO. Confirma cuál es la conexión antes de continuar.');
            }
        }
    }
}
