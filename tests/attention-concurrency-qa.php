<?php
if(PHP_SAPI!=='cli'||!getenv('ZYNKO_ENV_FILE'))exit(2);
set_exception_handler(static function(Throwable $error){
    fwrite(STDERR,get_class($error).' '.basename($error->getFile()).':'.$error->getLine().' '.$error->getMessage().PHP_EOL);
    exit(1);
});
require_once 'app/Support/DeploymentHealth.php';
require_once 'app/Services/NivoAttention.php';
require_once 'app/Services/ChannelProviderGateway.php';
require_once 'app/Services/NivoFlowRuntime.php';
$config=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if($config['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$config['DB_DATABASE']))exit(2);
$db=ZynkoDeploymentHealth::database($config);
$event=(int)($argv[1]??0);
$gateway=new ChannelProviderGateway($db,getcwd());
if(($argv[2]??'')==='flow'){
    $result=(new NivoFlowRuntime($db,getcwd()))->receive(1,2,$event,'QA','QA');
    if($result===null)exit(4);
    echo count($result['outputs']);
    exit;
}
if(($argv[2]??'')==='pause'){
    $db->beginTransaction();
    NivoAttention::hold($db,1,1,'agent');
    $db->query('SELECT GET_LOCK(CONCAT(DATABASE(),":qa_hold"),0)');
    usleep(800000);
    $db->commit();
    echo 'paused';
    exit;
}
if(($argv[2]??'')==='dispatch'){
    $id=(int)$db->query("SELECT MAX(id) FROM messages WHERE tenant_id=1 AND conversation_id=1 AND body='QA claimed reply'")->fetchColumn();
    $delivery=$gateway->dispatchQueued(1,$id,1);
    if($delivery[0]||$delivery[2]['delivery_state']!=='failed'||!str_contains($delivery[1],'cancelada'))exit(3);
    echo 'cancelled';
    exit;
}
$db->beginTransaction();
$winner=NivoAttention::claim($db,1,1,$event);
if(($argv[2]??'')==='interrupt'){
    $db->rollBack();
    echo $winner?'rolled back':'duplicate';
    exit;
}
if($winner){
    $db->exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at)
        VALUES (1,1,UUID(),'out','bot','text','QA claimed reply','queued',NOW())");
    $gateway->enqueue(1,1,(int)$db->lastInsertId());
    usleep(350000);
}
$db->commit();
echo $winner?'winner':'duplicate';
