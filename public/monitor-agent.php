<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));

header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
function monitorAgentReply(int $status,array $body):never{
    http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;
}
$root=dirname(__DIR__);
require_once $root.'/app/Support/Environment.php';
try{
    $envPath=zynkoEnvFile($root);
    $env=is_file($envPath)?parse_ini_file($envPath,false,INI_SCANNER_RAW):false;
    if(!is_array($env))monitorAgentReply(503,['ok'=>false]);
    $https=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
    $local=($env['APP_ENV']??'')==='local'&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
    if(!$https&&!$local)monitorAgentReply(403,['ok'=>false]);
    $method=$_SERVER['REQUEST_METHOD']??'';
    if(!in_array($method,['GET','POST'],true))monitorAgentReply(405,['ok'=>false]);
    $code=(string)($_SERVER['HTTP_X_ZYNKO_AGENT']??'');
    if(!preg_match('/^[a-z0-9_-]{1,64}$/D',$code))monitorAgentReply(401,['ok'=>false]);
    $agents=json_decode((string)($env['ZYNKO_MONITOR_AGENTS']??''),true);
    $agent=$agents[$code]??[];
    $tenant=(int)($agent['tenant_id']??0);
    $key=(string)($agent['key']??'');
    $stamp=(string)($_SERVER['HTTP_X_ZYNKO_TIMESTAMP']??'');
    $raw=file_get_contents('php://input',false,null,0,4097);
    $signature=(string)($_SERVER['HTTP_X_ZYNKO_SIGNATURE']??'');
    if($tenant<1||!preg_match('/^[a-f0-9]{64}$/D',$key)||!preg_match('/^\d{10}$/D',$stamp)
        ||abs(time()-(int)$stamp)>60||strlen($raw)>4096)monitorAgentReply(401,['ok'=>false]);
    $expected=hash_hmac('sha256',$method."\n".$code."\n".$stamp."\n".$raw,$key);
    if(!hash_equals($expected,$signature))monitorAgentReply(401,['ok'=>false]);
    if($method==='GET'){
        if(empty($agent['read_cron']))monitorAgentReply(403,['ok'=>false]);
        $heartbeat=$root.'/storage/service-monitor.heartbeat';
        $age=is_file($heartbeat)?max(0,time()-filemtime($heartbeat)):null;
        $live=$age!==null&&$age<=180;
        monitorAgentReply($live?200:503,['ok'=>$live,'heartbeat_age_seconds'=>$age]);
    }
    $metrics=json_decode($raw,true);
    if(!is_array($metrics)||array_is_list($metrics))monitorAgentReply(422,['ok'=>false]);
    $allowed=['disk_free_bytes','disk_total_bytes','memory_free_bytes','memory_total_bytes','cpu_percent','backup_age_seconds','restore_age_seconds','inodes_total','inodes_free',
        'service_running','task_running','task_last_ok','task_last_run_age_seconds','icmp_reachable'];
    foreach($metrics as $name=>$value){
        if(!in_array($name,$allowed,true)||!is_int($value)||$value<0||
            ($name==='cpu_percent'&&$value>100)||(in_array($name,['task_running','task_last_ok','service_running','icmp_reachable'],true)&&$value>1))monitorAgentReply(422,['ok'=>false]);
    }
    $dsn='mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??3306).';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4';
    $db=new PDO($dsn,(string)($env['DB_USERNAME']??''),(string)($env['DB_PASSWORD']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $q=$db->prepare('INSERT INTO infrastructure_agent_status(tenant_id,agent_code,reported_epoch,received_at,metrics_json)
        SELECT id,?,?,UTC_TIMESTAMP(),? FROM tenants WHERE id=? AND status=\'active\'
        ON DUPLICATE KEY UPDATE received_at=IF(VALUES(reported_epoch)>reported_epoch,VALUES(received_at),received_at),
        metrics_json=IF(VALUES(reported_epoch)>reported_epoch,VALUES(metrics_json),metrics_json),
        reported_epoch=GREATEST(reported_epoch,VALUES(reported_epoch))');
    $q->execute([$code,(int)$stamp,json_encode($metrics,JSON_THROW_ON_ERROR),$tenant]);
    if(!$q->rowCount())monitorAgentReply(409,['ok'=>false]);
    monitorAgentReply(200,['ok'=>true]);
}catch(Throwable $error){
    error_log('ZYNKO agent: '.get_class($error));
    monitorAgentReply(503,['ok'=>false]);
}
