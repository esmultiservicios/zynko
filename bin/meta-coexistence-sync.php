<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('', ['account:','phone:','onboarded-at:','confirm-unrequested','recover']);
$recover=array_key_exists('recover',$options);
if(!$recover){fwrite(STDERR,"Importación institucional omitida. Utilice Canales para nuevos clientes.\n");exit(2);}
$account=$options['account']??'';
$phone=$options['phone']??'';
$onboarded=$options['onboarded-at']??'';
if(!is_string($account)||!preg_match('/^[0-9]{5,30}$/D',$account)
    ||!is_string($phone)||!preg_match('/^[0-9]{5,30}$/D',$phone)
    ||(!$recover&&(!is_string($onboarded)||!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/D',$onboarded)
    ||!array_key_exists('confirm-unrequested',$options)))){
    fwrite(STDERR,"Usage: php bin/meta-coexistence-sync.php --account=ID --phone=ID [--onboarded-at=ISO8601 --confirm-unrequested | --recover < token-input]\n");
    exit(2);
}
$stage='local_preflight';
try {
    $root=dirname(__DIR__);
    require_once $root.'/app/Support/DeploymentWriterGate.php';
    ZynkoDeploymentWriterGate::enter($root);
    require_once $root.'/app/Support/MaintenanceMode.php';
    require_once $root.'/app/Support/Environment.php';
    require_once $root.'/app/Support/DeploymentHealth.php';
    require_once $root.'/app/Support/MetaCoexistence.php';
    require_once $root.'/app/Support/ChannelSecurity.php';
    require_once $root.'/app/Support/Plan.php';
    $env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    if(!is_array($env)||(!$recover&&!ChannelSecurity::enabled($env,'META_COEXISTENCE_INITIAL_SYNC'))
        ||ZynkoMaintenanceMode::active($root))throw new RuntimeException();
    $timestamp=$recover?null:(new DateTimeImmutable($onboarded))->getTimestamp();
    if($timestamp!==null&&($timestamp>time()||time()-$timestamp>=86400))throw new RuntimeException();
    $pdo=ZynkoDeploymentHealth::database($env);
    MetaCoexistence::requireSyncSchema($pdo);
    $tenant=zynkoNamedPlatformTenantId($pdo);
    if($tenant<=0)throw new RuntimeException();
    if($recover){
        if(!MetaCoexistence::ready($env))throw new RuntimeException();
        $channel=[];
        $token=trim((string)stream_get_contents(STDIN,8193));
        $secret=(string)$env['META_APP_SECRET'];
        if(!preg_match('/^[A-Za-z0-9_+\/.=-]{1,8192}$/D',$token))throw new RuntimeException();
    }else{
    $q=$pdo->prepare("SELECT c.* FROM channels c JOIN channel_verified_phones v
        ON v.channel_id=c.id AND v.tenant_id=c.tenant_id
        JOIN tenants t ON t.id=c.tenant_id
        WHERE c.tenant_id=? AND c.external_account_id=? AND c.external_phone_id=? AND v.phone=?
        AND t.status NOT IN ('closed','suspended') AND c.type='whatsapp' AND c.status='connected'");
    $q->execute([$tenant,$account,$phone,MetaCoexistence::PHONE]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)!==1||ChannelSecurity::mode($rows[0])!=='meta_coexistence')throw new RuntimeException();
    $channel=$rows[0];
    $token=ChannelSecurity::secret((string)$channel['token_ciphertext'],$env);
    $secret=ChannelSecurity::metaSecret($channel,$env);
    }
    $appId=(string)($env['META_APP_ID']??'');
    if($token===''||$secret===''||!preg_match('/^[0-9]{5,30}$/D',$appId))throw new RuntimeException();
    $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$secret)];
    $graph=static function(string $path,array $params,string $bearer,string $method='GET',array $body=[])use($env):array {
        $ch=curl_init('https://graph.facebook.com/'.ChannelSecurity::version($env,'v27.0').'/'.$path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
        curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$bearer,'Content-Type: application/json']]);
        if($method==='POST')curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
        $raw=curl_exec($ch);
        $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        $data=json_decode(is_string($raw)?$raw:'',true);
        if($status<200||$status>=300||!is_array($data)||isset($data['error']))throw new RuntimeException();
        return $data;
    };
    $stage='graph_authorization';
    MetaCoexistence::findAuthorizedPhone($graph,$account,$phone,$token,$proof);
    $expiry=MetaCoexistence::validateAssets($graph,$appId,$secret,$token,$phone,$account,$proof);
    if($recover){
        $stage='recover_channel';
        $channelId=MetaCoexistence::recoverInstitutionalChannel($pdo,$tenant,$account,$phone,$appId,
            ChannelSecurity::encrypt($token,$env),$expiry,
            static fn()=>MetaCoexistence::ensureWebhook($graph,$appId,$account,$token,$proof));
        echo json_encode(['channel_id'=>$channelId,'authorization'=>'verified','sync'=>'not_requested'],JSON_THROW_ON_ERROR),PHP_EOL;
        exit(0);
    }
    if(time()-$timestamp>=86400)throw new RuntimeException();
    $stage='webhook_and_sync';
    MetaCoexistence::ensureWebhook($graph,$appId,$account,$token,$proof);
    $pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,'$.coexistence_sync',JSON_OBJECT())
        WHERE id=? AND tenant_id=? AND external_account_id=? AND external_phone_id=? AND status='connected'
        AND JSON_EXTRACT(settings_json,'$.coexistence_sync') IS NULL")
        ->execute([$channel['id'],$tenant,$account,$phone]);
    $results=MetaCoexistence::requestInitialSync($pdo,$graph,$tenant,(int)$channel['id'],$phone,$token,$proof);
    echo json_encode($results,JSON_THROW_ON_ERROR),PHP_EOL;
    exit($results===['smb_app_state_sync'=>'accepted','history'=>'accepted']?0:4);
} catch(Throwable) {
    fwrite(STDERR,'Coexistence: '.$stage." no confirmado.\n");
    exit(1);
}
