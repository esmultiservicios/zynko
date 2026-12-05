<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Services/ChannelIngress.php';
if (!getenv('ZYNKO_TEST_DSN')) {
    echo "SKIP Define ZYNKO_TEST_DSN para una base aislada.\n";
    exit;
}
$db=new PDO(getenv('ZYNKO_TEST_DSN'),getenv('ZYNKO_TEST_DB_USER')?:'root',getenv('ZYNKO_TEST_DB_PASS')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
]);
if(!str_ends_with((string)$db->query('SELECT DATABASE()')->fetchColumn(),'_lab'))throw new RuntimeException('Se requiere una base aislada.');
$exec=static function(string $sql,array $args=[])use($db): int {
    $db->prepare($sql)->execute($args);
    return (int)$db->lastInsertId();
};
$assert=static function(bool $valid,string $message):void {
    if(!$valid)throw new RuntimeException($message);
    echo "OK $message\n";
};
$uuid=static fn()=>ChannelIngress::uuid();
$tenant=$exec("INSERT INTO tenants(uuid,name,slug,status) VALUES(?,'Regression',?,'active')",[$uuid(),$uuid()]);
$exec("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
    SELECT ?,id,'active',NOW() FROM subscription_plans WHERE code='pro'",[$tenant]);
$channel=$exec("INSERT INTO channels(tenant_id,uuid,type,name,status,settings_json)
    VALUES(?,?,'whatsapp','Regression','connected',JSON_OBJECT('attention_mode','human'))",[$tenant,$uuid()]);
$contact=$exec("INSERT INTO contacts(tenant_id,uuid,name,phone) VALUES(?,?,'Contact','15555550102')",[$tenant,$uuid()]);
$exec("INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,'15555550102')",[$tenant,$contact,$channel]);
$make=static fn(int $mode)=>$exec("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,api_only,last_message_at)
    VALUES(?,?,?,?,'open',?,NOW())",[$tenant,$uuid(),$channel,$contact,$mode]);
$visible=$make(0);
$hidden=$make(1);
$exec('UPDATE conversations SET last_message_at=NOW()+INTERVAL 1 MINUTE,unread_count=8 WHERE id=?',[$hidden]);
$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
    VALUES(?,?,?,'out','user','Hello customer','sent',NOW())",[$tenant,$visible,$uuid()]);
$configuration=['id'=>$channel,'tenant_id'=>$tenant,'type'=>'whatsapp','status'=>'connected','settings_json'=>'{"attention_mode":"human"}'];
$ingress=new ChannelIngress($db,dirname(__DIR__));
$incoming=ChannelWebhookEvents::message('15555550102','Hello ZYNKO','wamid.reconcile.'.$uuid());
$count=$ingress->handle($configuration,[$incoming,$incoming]);
$q=$db->prepare("SELECT c.id,c.api_only,c.unread_count,COUNT(m.id) AS messages FROM conversations c
    LEFT JOIN messages m ON m.conversation_id=c.id AND m.tenant_id=c.tenant_id WHERE c.tenant_id=? GROUP BY c.id ORDER BY c.id");
$q->execute([$tenant]);$rows=$q->fetchAll();
$assert($count===1 && (int)$rows[0]['id']===$visible && (int)$rows[0]['messages']===2 && (int)$rows[1]['unread_count']===8,
    'El entrante y el saliente quedan en la conversación omnicanal aun cuando la conversación API es más reciente.');

$out=$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
    VALUES(?,?,?,'out','system','Independent delivery','delivered',NOW())",[$tenant,$hidden,$uuid()]);
$provider='wamid.independent.'.$uuid();
$exec("INSERT INTO channel_message_receipts(channel_id,tenant_id,provider_key,provider_id,destination,message_id)
    VALUES(?,?,?,?,'15555550102',?)",[$channel,$tenant,hash('sha256',$provider),$provider,$out]);
$quoted=ChannelWebhookEvents::message('15555550102','Reply to independent API','wamid.reply.'.$uuid());
$quoted['reply_to']=$provider;
$ingress->handle($configuration,[$quoted]);
$q=$db->prepare("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in'");
$q->execute([$tenant,$hidden]);
$assert((int)$q->fetchColumn()===1,'Una cita explícita a un envío independiente conserva su conversación y su alcance.');
