<?php
declare(strict_types=1);
require 'app/Support/DeploymentHealth.php';
require 'app/Support/Plan.php';
require 'app/Services/EmailApi.php';

$env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if($env['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']))exit(2);
$db=ZynkoDeploymentHealth::database($env);
if(($argv[1]??'')==='events'){
    require 'app/Services/IntegrationWebhooks.php';
    $db->exec("INSERT INTO outgoing_webhooks(tenant_id,uuid,name,url,secret_ciphertext,events_json)
        VALUES(1,UUID(),'Email QA','https://example.invalid','fixture',JSON_ARRAY('email.status'))");
    $id=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO outgoing_webhook_bindings(webhook_id,tenant_id,integration_id,channel_id,starts_at,created_by)
        VALUES(?,1,?,0,'2000-01-01',1)")->execute([$id,(int)$argv[2]]);
    $binding=$db->query('SELECT b.*,w.uuid,w.events_json FROM outgoing_webhook_bindings b JOIN outgoing_webhooks w ON w.id=b.webhook_id')->fetch(PDO::FETCH_ASSOC);
    $outgoing=new IntegrationWebhooks($db,$env,getcwd());
    $collect=new ReflectionMethod($outgoing,'collect');
    $collect->invoke($outgoing,$binding);
    $collect->invoke($outgoing,$binding);
    $rows=$db->query('SELECT event_id,body_json FROM outgoing_webhook_deliveries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $result=[];
    foreach($rows as $row){
        $signature=IntegrationWebhooks::signature('key',123,$row['event_id'],$row['body_json']);
        if(!str_contains($signature,hash_hmac('sha256','123.'.$row['event_id'].'.'.$row['body_json'],'key')))
            throw new LogicException('Invalid shared HMAC');
        $result[]=json_decode($row['body_json'],true,512,JSON_THROW_ON_ERROR);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR);exit;
}
if(($argv[1]??'')==='work'){
    EmailApi::work($db,$env,static function(int $tenant,array $config,string $from,array $message) use($env,$argv):string{
        if($tenant!==1||$from!=='mail@example.invalid'||$message['to']!==['customer@example.invalid']
          ||!preg_match('/^[a-f0-9]{64}$/D',$message['request_id'])||$message['content']!=='<p>&lt;QA&gt;</p>'||!isset($message['attachments'][0]['base64']))
            throw new LogicException('Email QA payload mismatch');
        return $argv[2];
    });
    exit;
}
$center=new MailCenter($db,1);
$center->saveTransport(['name'=>'SMTP API QA','method'=>'SMTP','host'=>'smtp.example.invalid','port'=>587,
    'username'=>'auth@example.invalid','secret'=>'test-secret'],static fn($value)=>ZynkoSecrets::seal($value,$env,'mail'));
$transport=$center->managedIds()[0];
$key='zk_mailqa.'.bin2hex(random_bytes(20));
$foreign='zk_mailother.'.bin2hex(random_bytes(20));
$scopes=json_encode(['email:test','email:read','email:templates','email:send','email:reconcile','webhooks:subscribe'],JSON_THROW_ON_ERROR);
foreach([[$key,1],[$foreign,2]] as [$token,$tenant]){
    $q=$db->prepare('INSERT INTO api_keys(tenant_id,uuid,name,key_prefix,key_hash,scopes_json,delivery_mode)
        VALUES(?,UUID(),?,?,?,?,"independent")');
    $q->execute([$tenant,'Email API QA',explode('.',$token)[0],hash('sha256',$token),$scopes]);
    $id=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json,require_https,active)
        VALUES(?,?,JSON_ARRAY("127.0.0.1"),1,1)')->execute([$id,$tenant]);
    if($tenant===1)$integration=$id;
}
$db->exec("UPDATE tenant_subscriptions SET plan_id=(SELECT id FROM subscription_plans WHERE code='business') WHERE tenant_id=1");
$db->exec("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
    SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='business'");
$mailbox='mail@example.invalid';
$center->saveIdentity(['transport'=>$transport,'mailbox'=>$mailbox]);
$identity=$transport.'|'.$mailbox;
$center->verify($identity,static fn()=>true);
$center->grant(['application'=>$integration,'identity'=>$identity,'environment'=>'test','purpose'=>'billing','default'=>1]);
echo json_encode(['key'=>$key,'foreign'=>$foreign,'integration'=>$integration],JSON_THROW_ON_ERROR);
