<?php
declare(strict_types=1);
require_once __DIR__.'/Environment.php';

final class ZynkoRuntimeRequirements
{
    public const MINIMUM_PHP = '8.1.0';
    public const RECOMMENDED_PHP = '8.5.0';

    public static function inspect(string $root,array $env,?PDO $db=null,bool $schema=true): array
    {
        $items=[];
        $add=static function(string $id,string $requirement,string $detected,?bool $pass,string $action,string $type='required') use(&$items):void {
            $items[$id]=[
                'requirement'=>$requirement,'detected'=>$detected,'status'=>$pass===null?'unverified':($pass?'ok':'error'),
                'action'=>$action,'type'=>$type,
            ];
        };
        $add('php',PHP_SAPI==='cli'?'PHP del preflight ≥ 8.1':'PHP web ≥ 8.1',PHP_VERSION.' / '.PHP_SAPI,
            version_compare(PHP_VERSION,self::MINIMUM_PHP,'>='),'Selecciona un PHP con soporte vigente en el VirtualHost o MultiPHP Manager. Se recomienda PHP 8.5 o una versión posterior validada.');
        foreach(['pdo_mysql','curl','openssl','mbstring','xmlwriter','json','session','fileinfo'] as $extension){
            $present=extension_loaded($extension);
            $add($extension,'PHP ext-'.$extension,$present?'Disponible':'No cargada',$present,'Habilita ext-'.$extension.' para la versión de PHP que sirve ZYNKO y para CLI.');
        }
        $argon=defined('PASSWORD_ARGON2ID')&&(bool)password_hash('zynko-runtime-check',PASSWORD_ARGON2ID,['memory_cost'=>8192,'time_cost'=>1,'threads'=>1]);
        $add('argon','Argon2id',$argon?'Disponible':'No disponible',$argon,'Instala un PHP construido con Argon2id. Es obligatorio para cambiar credenciales.');
        $aes=function_exists('openssl_get_cipher_methods')&&in_array('aes-256-gcm',openssl_get_cipher_methods(),true);
        $add('aes','AES-256-GCM',$aes?'Disponible':'No disponible',$aes,'Habilita OpenSSL con AES-256-GCM. Sin este cifrado los secretos 2FA no se pueden administrar.');
        $support=['ZynkoCredentialMigration','ZynkoPasswords','ZynkoRealtimeTicket','ZynkoSecrets','ZynkoTransport','ZynkoVisitorTokens',
            'ApiMessageReceipt','ApiIntegration','ConversationAttachment'];
        $missingSupport=[];
        foreach($support as $component){
            $path=$root.'/app/Support/'.$component.'.php';
            $handle=is_file($path)?@fopen($path,'rb'):false;
            if($handle===false){
                $missingSupport[]=$component;
                continue;
            }
            fclose($handle);
        }
        $add('security_support','Archivos de seguridad',!$missingSupport?count($support).' archivos presentes':implode(', ',$missingSupport),
            !$missingSupport,'Incluye los archivos requeridos de app/Support antes de activar el candidato.');
        $crawlerTransport=defined('CURLOPT_CONNECT_TO')&&function_exists('proc_open');
        $add('nivo_crawler_transport','Transporte del rastreador NIVO',$crawlerTransport?'Conexión fijada y resolvedor CLI disponibles':'Falta cURL CONNECT_TO o proc_open',
            $crawlerTransport,'Habilita cURL con CURLOPT_CONNECT_TO y proc_open para el resolvedor fijo de NIVO.');
        $autoload=$root.'/vendor/autoload.php';
        $lockFile=$root.'/composer.lock';
        $lock=is_file($lockFile)?json_decode((string)file_get_contents($lockFile),true):null;
        $missing=[];
        $loaded=false;
        if(is_file($autoload)&&is_array($lock)){
            try{
                require_once $autoload;
                $loaded=class_exists(\OTPHP\TOTP::class)&&class_exists(\BaconQrCode\Writer::class)&&class_exists(\Composer\InstalledVersions::class);
                foreach($lock['packages']??[] as $package){
                    $name=$package['name'];
                    if(!$loaded||!\Composer\InstalledVersions::isInstalled($name)||\Composer\InstalledVersions::getPrettyVersion($name)!==$package['version'])$missing[]=$name;
                }
            }catch(Throwable $e){$loaded=false;}
        }
        $add('composer_lock','Autoloader y versiones de composer.lock',
            $loaded&&$missing===[]?count($lock['packages']??[]).' paquetes verificados':($missing?implode(', ',$missing):'Autoloader o lock no verificable'),
            $loaded&&$missing===[],'Ejecuta composer install --no-dev --prefer-dist --no-interaction y composer check-platform-reqs --no-dev en staging.');
        $cli=self::cliBinary($env);
        $composerPaths=$cli?[dirname($cli).'/composer.phar']:[];
        $homePaths=[];
        $home=(string)getenv('HOME');
        if(preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~',$home) && $home!=='/')$homePaths[]=rtrim($home,'/\\').'/bin/composer';
        if(function_exists('posix_getpwuid')&&($owner=fileowner($root))!==false){
            $account=posix_getpwuid($owner);
            if(is_array($account)&&str_starts_with($account['dir']??'','/'))$homePaths[]=rtrim($account['dir'],'/').'/bin/composer';
        }
        $composer=self::findExecutable(PHP_OS_FAMILY==='Windows'?['composer.exe','composer.bat']:['composer'],
            [...$homePaths,...$composerPaths,'/usr/local/bin/composer',$root.'/composer.phar']);
        $cliVersion=$cli?self::probeCommand([$cli,'-r','echo PHP_SAPI," ",PHP_VERSION;']):'';
        $cliDetected=preg_match('/^cli (\d+\.\d+\.\d+)/D',$cliVersion,$versions)===1;
        $cliOk=$cliDetected&&version_compare($versions[1],self::MINIMUM_PHP,'>=');
        $composerVersion='';
        if($composer&&str_ends_with(strtolower($composer),'.bat')&&is_file(dirname($composer).'/composer.phar'))$composer=dirname($composer).'/composer.phar';
        if($composer&&$cli&&!str_ends_with(strtolower($composer),'.bat')){
            $head=(string)@file_get_contents($composer,false,null,0,100);
            $isPhp=str_ends_with(strtolower($composer),'.phar')||preg_match('~^(?:<\?php|\#![^\r\n]*\bphp[0-9.]*\b)~i',$head);
            $command=$isPhp?[$cli,$composer]:[$composer];
            $answer=self::probeCommand([...$command,'--version','--no-ansi'],512,3000);
            if(preg_match('/Composer version [0-9.]+(?:[-a-z0-9.]*)?/i',$answer,$matches))$composerVersion=$matches[0];
        }
        $add('composer','Composer (instalación)',$composerVersion!==''?$composerVersion.' · '.$composer:($composer??'No localizado'),$composerVersion!==''?true:null,'Comprueba composer --version o instala composer.phar mediante el instalador verificado. En CLI puedes usar php -d allow_url_fopen=1 composer-setup.php.','optional');
        $add('cli','PHP CLI ≥ 8.1',$cliDetected?$cliVersion.' · '.$cli:($cli??'No localizado'),$cliDetected?$cliOk:(PHP_SAPI==='cli'?false:null),'Configura ZYNKO_PHP_CLI y ejecuta bin/security-preflight.php con ese binario.');
        $recommended=version_compare(PHP_VERSION,self::RECOMMENDED_PHP,'>=')&&$cliDetected&&version_compare($versions[1],self::RECOMMENDED_PHP,'>=');
        $add('php_recommended','Versión recomendada de PHP',PHP_VERSION.' / '.PHP_SAPI.' · '.($cliDetected?$cliVersion:'CLI no verificada'),
            $recommended?true:null,'Usa PHP 8.5 o una versión posterior validada tanto en web como en CLI. Comprueba la compatibilidad antes de cambiar el runtime.','optional');
        $cliFopen=PHP_SAPI==='cli'?(ini_get('allow_url_fopen')?'1':'0'):($cli?self::probeCommand([$cli,'-r','echo ini_get("allow_url_fopen") ? "1" : "0";']):'');
        $add('url_fopen','allow_url_fopen (instalador CLI)',match($cliFopen){'1'=>'Activo en CLI','0'=>'Desactivado en CLI',default=>'No verificable'},$cliFopen==='1'?true:null,'Usa php -d allow_url_fopen=1 únicamente al ejecutar el instalador CLI verificado.','optional');
        $envPath=zynkoEnvFile($root);
        $readable=is_file($envPath)&&$env!==[];
        $secureMode=PHP_OS_FAMILY==='Windows'||!$readable||(fileperms($envPath)&0077)===0;
        $add('env','Configuración externa privada',$readable?$envPath.' · '.(PHP_OS_FAMILY==='Windows'?'revisar ACL':sprintf('%04o',fileperms($envPath)&0777)):'Archivo externo no legible',$readable&&$secureMode,
            'Mantén credenciales fuera del DocumentRoot. En Linux aplica chmod 600 al archivo externo bajo el usuario de la aplicación.');
        $missingKeys=[];
        foreach(['DB_DATABASE','DB_USERNAME','APP_URL'] as $name)if(trim((string)($env[$name]??''))==='')$missingKeys[]=$name;
        foreach(['APP_KEY','ZYNKO_TOTP_KEY'] as $name)if(!preg_match('/^[a-f0-9]{64}$/iD',(string)($env[$name]??'')))$missingKeys[]=$name;
        $add('config','Variables y formato de claves',$missingKeys?implode(', ',$missingKeys):'Presentes; valores protegidos',!$missingKeys,'Recupera la configuración del respaldo protegido. Conserva las claves existentes.');
        $disk=disk_free_space($root);
        $add('disk','Espacio disponible',$disk===false?'No medido':sprintf('%.2f GiB',$disk/1073741824),$disk!==false&&$disk>=134217728,'Libera espacio antes de copiar dependencias, migrar o restaurar un respaldo. El umbral mínimo es 128 MiB.');
        $storage=$root.'/storage';
        $storageOk=self::verifyWritableStorage($storage);
        $add('storage','Permisos de storage',$storageOk?'Escritura y limpieza comprobadas':'Sin escritura verificable',$storageOk,'Corrige propietario y permisos de storage para el usuario que ejecuta ZYNKO.');
        $ntp=is_executable('/usr/bin/timedatectl')?self::probeCommand(['/usr/bin/timedatectl','show','--property=NTPSynchronized','--value']):'';
        $add('ntp','Sincronización NTP',$ntp==='yes'?'Confirmada por el sistema':($ntp==='no'?'Sistema sin sincronizar':'No verificable desde este proceso'),
            in_array($ntp,['yes','no'],true)?$ntp==='yes':null,'Consulta timedatectl show -p NTPSynchronized --value en Linux o w32tm /query /status en Windows.','optional');
        if($db!==null){
            $add('db','Conexión de base de datos','Consulta PDO verificada',(int)$db->query('SELECT 1')->fetchColumn()===1,'Comprueba que el usuario de ZYNKO puede consultar su base de datos.');
            $version=$db->query("SELECT setting_value FROM system_settings WHERE setting_key='app_version'")->fetchColumn();
            $add('version','Versión registrada de ZYNKO',$version?(string)$version:'Sin registro',$version!==false,'Compara la versión y el manifiesto con el paquete que instalaste.');
            $lag=abs(time()-(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn());
            $add('clock','Desfase PHP/MySQL ≤ 2 s',$lag.' s',$lag<=2,'Comprueba reloj y estado NTP del host. Esta medición no certifica sincronía con una fuente externa.');
            if($schema){
                $expected=['account_authenticators'=>['secret_envelope','last_step'],'account_recovery_codes'=>['consumed_at'],
                    'account_whatsapp_methods'=>['preferred','phone_envelope'],
                    'channel_message_receipts'=>['attachment_index'],
                    'contact_categories'=>['inbox_stage'],
                    'inbox_saved_views'=>['tenant_id','owner_id','team_id','visibility','filters','position'],
                    'account_whatsapp_challenges'=>['binding_hash','nonce','digest','target_envelope','expires_at','resend_after','attempts','state'],
                    'account_recognized_devices'=>['token_hash','expires_at'],'channel_webhook_health'=>['last_received_at','last_reason'],'channel_webhook_batches'=>['received_at','details_json'],
                    'password_reset_tokens'=>['token_hash','expires_at','used_at'],
                    'api_keys'=>['key_prefix','key_hash','expires_at','revoked_at','channel_id','delivery_mode','integration_id'],
                    'api_client_policies'=>['api_key_id','tenant_id','active','require_https','allowed_origins_json','allowed_ips_json','rate_limit_per_minute'],
                    'api_rate_limits'=>['api_key_id','bucket_minute','request_count'],
                    'api_message_history'=>['tenant_id','api_key_id','channel_id','message_id'],
                    'api_idempotency'=>['tenant_id','idempotency_key','response_json','http_status'],
                    'plans'=>['distinct_external_types'],
                    'conversations'=>['api_only'],
                    'contacts'=>['commercial_archived_at','commercial_revision','commercial_request_key'],
                    'conversation_followups'=>['contact_id','scheduled_zone','request_key','replaces_id'],
                    'commercial_interests'=>['tenant_id','contact_id','solution_id'],
                    'commercial_opportunities'=>['tenant_id','contact_id','state','revision','request_key'],
                    'webchat_installations'=>['application_code','profile_json'],
                    'webchat_visitors'=>['token_expires_at','token_rotated_at','token_generation','previous_token_digest','previous_token_until','installation_id'],
                    'whatsapp_ai_call_profiles'=>['tenant_id','channel_id','voice_name','handoff_enabled'],
                    'whatsapp_ai_calls'=>['tenant_id','channel_id','external_call_id','status'],
                    'service_incidents'=>['started_at','tenant_id'],'user_sessions'=>['last_active_epoch'],
                    'realtime_events'=>['tenant_id'],'infrastructure_monitors'=>['next_check_at','target_config','notify_up','incident_alerts'],'infrastructure_monitor_catalog'=>['kind','archived_at','description','enabled','recipient_user_ids'],'infrastructure_monitor_mail'=>['state','next_attempt_at'],'infrastructure_monitor_results'=>['checked_at'],'infrastructure_agent_status'=>['reported_epoch','metrics_json']];
                $q=$db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                $missing=[];
                foreach($expected as $table=>$columns){
                    $q->execute([$table]);$found=$q->fetchAll(PDO::FETCH_COLUMN);
                    foreach(array_diff($columns,$found) as $name)$missing[]=$table.'.'.$name;
                }
                $q=$db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND INDEX_NAME='idx_monitor_due'");
                if(!(int)$q->fetchColumn())$missing[]='infrastructure_monitors.idx_monitor_due';
                $q=$db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
                    AND TABLE_NAME='api_idempotency' AND INDEX_NAME='uq_api_idem' AND NON_UNIQUE=0 AND SUB_PART IS NULL ORDER BY SEQ_IN_INDEX");
                if($q->fetchAll(PDO::FETCH_COLUMN)!==['tenant_id','idempotency_key'])$missing[]='api_idempotency.uq_api_idem';
                $q=$db->prepare('SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
                    AND TABLE_NAME=? AND INDEX_NAME=? AND SUB_PART IS NULL ORDER BY SEQ_IN_INDEX');
                $indexes=[
                    ['account_whatsapp_methods','PRIMARY',['tenant_id','user_id']],
                    ['account_whatsapp_challenges','PRIMARY',['tenant_id','user_id','purpose']],
                    ['account_whatsapp_challenges','idx_wa_challenge_expiry',['expires_at']],
                    ['account_auth_attempts','idx_account_attempts_window',['window_number']],
                    ['agent_presence','idx_agent_presence_status',['tenant_id','status','updated_at']],
                    ['conversations','idx_conv_archived',['tenant_id','archived_at']],
                    ['conversations','idx_conv_deleted',['tenant_id','deleted_at']],
                    ['quick_replies','idx_qr_tenant',['tenant_id','active']],
                    ['webchat_security_events','idx_wc_security_ip_created',['tenant_id','ip_hash','created_at']],
                    ['webchat_security_events','idx_wc_security_body_created',['tenant_id','body_hash','created_at']],
                    ['contacts','uq_commercial_contact_request',['tenant_id','commercial_request_key']],
                    ['conversation_followups','uq_followup_request',['tenant_id','request_key']],
                    ['commercial_opportunities','uq_opportunity_request',['tenant_id','request_key']],
                    ['webchat_installations','uq_widget_domain',['widget_id','domain','application_code']],
                ];
                foreach($indexes as [$table,$index,$columns]){
                    $q->execute([$table,$index]);
                    if($q->fetchAll(PDO::FETCH_COLUMN)!==$columns)$missing[]=$table.'.'.$index;
                }
                $add('schema','Estructuras verificadas de la versión',$missing?implode(', ',$missing):'Tablas, columnas e índices presentes',!$missing,'Compara el esquema, respalda y ensaya database/upgrade-omnichannel.sql antes de activar el código.');
                require_once __DIR__.'/DeploymentMigrations.php';
                require_once __DIR__.'/DeploymentHealth.php';
                try{
                    ZynkoDeploymentMigrations::verifyApiIntegration($db);
                    ZynkoDeploymentMigrations::verifyIntegrationEvents($db);
                    $add('api_integration','Identidad de integración API','Columna e índice verificados',true,'');
                }catch(Throwable $error){
                    $add('api_integration','Identidad de integración API','Columna o índice sin verificar',false,
                        'Aplica y verifica el bloque oficial de identidad de integración API antes de activar el código.');
                }
                try{
                    $db->query('SELECT request_id,state,expires_at FROM email_api_requests WHERE 1=0');
                    $db->query('SELECT template_key,version FROM email_api_templates WHERE 1=0');
                    $db->query('SELECT request_row_id,state FROM email_api_events WHERE 1=0');
                    $add('email_api','Email API','Cola, plantillas y eventos disponibles',true,'');
                }catch(Throwable $error){
                    $add('email_api','Email API','Estructura de correo incompleta',false,
                        'Aplica el bloque Email API del delta SQL oficial antes de activar el candidato.');
                }
                try{
                    ZynkoDeploymentMigrations::verifyManualInboxTrace($db);
                    ZynkoDeploymentMigrations::verifyAttention($db);
                    ZynkoDeploymentMigrations::verifyFollowups($db);
                    ZynkoDeploymentMigrations::verifyFollowupContext($db);
                    ZynkoDeploymentMigrations::verifyThreads($db);
                    $inboxCheck=ZynkoDeploymentHealth::inbox($db);
                    $add('inbox_read','Lectura de Bandeja',$inboxCheck==='message-read'?'Mensaje existente verificado':'Estructura verificada · Bandeja sin mensajes',true,'');
                }catch(Throwable $error){
                    $state=$error instanceof PDOException?(string)($error->errorInfo[0]??''):'';
                    $code=$error instanceof PDOException?(int)($error->errorInfo[1]??0):0;
                    $detected='Falló la consulta de Bandeja'.(preg_match('/^[A-Z0-9]{5}$/D',$state)?" (SQLSTATE $state, código $code)":'');
                    $add('inbox_read','Lectura de Bandeja',$detected,false,'Verifica el esquema oficial y la consulta de mensajes con la versión del servidor de base de datos.');
                }
            }
        }else{
            $add('db','Conexión de base de datos','Sin conexión de verificación',$schema?false:null,'Comprueba la configuración externa y la conectividad del usuario MySQL.');
        }
        $heartbeat=$storage.'/service-monitor.heartbeat';
        $age=is_file($heartbeat)?max(0,time()-filemtime($heartbeat)):null;
        $add('cron','Última ejecución exitosa del monitor',$age===null?'Sin registro':$age.' s atrás',$age===null?null:$age<=180,
            'Ejecuta crontab -l, confirma una sola tarea por minuto y revisa storage/logs/service-monitor.log.','optional');
        return ['checked_at'=>gmdate('c'),'items'=>$items];
    }

    private static function verifyWritableStorage(string $directory):bool
    {
        if(!is_dir($directory))return false;
        $path=$directory.'/.preflight-'.bin2hex(random_bytes(8));
        $file=@fopen($path,'x+b');
        if(!$file)return false;
        $written=fwrite($file,'zynko')===5;
        fclose($file);
        $removed=@unlink($path);
        return $written&&$removed;
    }

    public static function cliBinary(array $env): ?string
    {
        $override=getenv('ZYNKO_PHP_CLI',true);
        $candidate=trim((string)(is_string($override)&&$override!==''?$override:($env['ZYNKO_PHP_CLI']??'')));
        $binary=PHP_OS_FAMILY==='Windows'?'php.exe':'php';
        $preferred=[];
        $usable=static fn(string $path):bool=>is_file($path)&&self::probeCommand([$path,'-r',
            'if(PHP_SAPI==="cli"&&PHP_VERSION_ID>=80100&&extension_loaded("pdo_mysql")&&extension_loaded("curl"))echo "ok";'],512,3000)==='ok';
        if($candidate!==''){
            return preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~',$candidate)&&$usable($candidate)?$candidate:null;
        }
        if(PHP_OS_FAMILY!=='Windows')$preferred[]='/opt/cpanel/ea-php85/root/usr/bin/php';
        if(PHP_SAPI==='cli')$preferred[]=PHP_BINARY;
        $preferred[]=dirname(PHP_BINARY).'/'.$binary;
        if(PHP_OS_FAMILY!=='Windows'){
            $preferred[]='/opt/cpanel/ea-php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION.'/root/usr/bin/php';
            $preferred[]='/usr/local/bin/php';
        }
        $fallback=self::findExecutable([$binary],[]);
        if($fallback)$preferred[]=$fallback;
        foreach(array_unique($preferred) as $path)if($usable($path))return $path;
        return null;
    }

    /** Fixed argument probes with bounded output and no shell. */
    public static function probeCommand(array $command,int $maxOutput=512,int $timeoutMs=1000):string
    {
        if(!function_exists('proc_open'))return '';
        $pipe=[];
        try{
            $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipe,null,null,['bypass_shell'=>true]);
            if(!is_resource($process))return '';
            fclose($pipe[0]);
            $limit=hrtime(true)+$timeoutMs*1000000;
            do{
                $running=proc_get_status($process)['running'];
                if(!$running)break;
                usleep(10000);
            }while(hrtime(true)<$limit);
            if($running)proc_terminate($process);
            $output=$running?'':(string)stream_get_contents($pipe[1],$maxOutput);
            fclose($pipe[1]);fclose($pipe[2]);proc_close($process);
            return trim($output);
        }catch(Throwable $error){
            return '';
        }
    }

    private static function findExecutable(array $names,array $preferred): ?string
    {
        foreach(explode(PATH_SEPARATOR,(string)getenv('PATH')) as $dir){
            if($dir==='')continue;
            foreach($names as $name)$preferred[]=rtrim($dir,'/\\').'/'.$name;
        }
        foreach($preferred as $file)if(is_file($file))return $file;
        return null;
    }
}
