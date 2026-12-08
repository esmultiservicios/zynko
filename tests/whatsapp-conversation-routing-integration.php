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
$before=(int)zynkoInboxNotificationFeed($db,$tenant,null)['cursor'];
$incoming=ChannelWebhookEvents::message('15555550102','Hello ZYNKO','wamid.reconcile.'.$uuid());
$count=$ingress->handle($configuration,[$incoming,$incoming]);
$q=$db->prepare("SELECT c.id,c.api_only,c.unread_count,COUNT(m.id) AS messages FROM conversations c
    LEFT JOIN messages m ON m.conversation_id=c.id AND m.tenant_id=c.tenant_id WHERE c.tenant_id=? GROUP BY c.id ORDER BY c.id");
$q->execute([$tenant]);$rows=$q->fetchAll();
$assert($count===1 && (int)$rows[0]['id']===$visible && (int)$rows[0]['messages']===2 && (int)$rows[1]['unread_count']===8,
    'El entrante y el saliente quedan en la conversación omnicanal aun cuando la conversación API es más reciente.');
$feed=zynkoInboxNotificationFeed($db,$tenant,$before);
$snapshot=zynkoInboxSnapshot($db,$tenant,$visible);
$assert(count($feed['events'])===1 && (int)$feed['events'][0]['data']['message']['conversation_id']===$visible
    && count($snapshot['messages']??[])===2 && zynkoInboxSnapshot($db,$tenant,$hidden)===null,
    'El duplicado no genera otro aviso y la Bandeja vuelve a leer ambos mensajes en el hilo visible.');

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

$younger=$make(0);
$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
    VALUES(?,?,?,'in','contact','Other open case','received',NOW())",[$tenant,$younger,$uuid()]);
$reply=ChannelWebhookEvents::message('15555550102','Reply to Inbox without a quote','wamid.inbox.'.$uuid());
$assert($ingress->handle($configuration,[$reply])===1,'Se procesa la respuesta sin una cita explícita.');
$q=$db->prepare("SELECT conversation_id FROM messages WHERE tenant_id=? AND body=?");
$q->execute([$tenant,$reply['text']]);
$assert((int)$q->fetchColumn()===$visible,'Un hilo visible más nuevo no desplaza al que envió el último mensaje desde Bandeja.');

$exec("INSERT IGNORE INTO subscription_plans(code,name,allowed_channels_json) VALUES('api_only','API test',JSON_ARRAY('whatsapp'))");
$exec("UPDATE tenant_subscriptions s JOIN subscription_plans p ON p.code='api_only'
    SET s.plan_id=p.id WHERE s.tenant_id=?",[$tenant]);
$apiReply=ChannelWebhookEvents::message('15555550102','Independent tenant reply','wamid.api.'.$uuid());
$assert($ingress->handle($configuration,[$apiReply])===1,'El plan exclusivo de API sigue recibiendo mensajes.');
$q->execute([$tenant,$apiReply['text']]);
$assert((int)$q->fetchColumn()===$hidden,'El plan exclusivo de API conserva su hilo independiente.');

// The platform owner can use Inbox even while the commercial subscription says API-only.
$platform=$exec("INSERT INTO tenants(uuid,name,slug,status) VALUES(?,'ES MULTISERVICIOS',?,'active')",[$uuid(),$uuid()]);
$exec("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
    SELECT ?,id,'active',NOW() FROM subscription_plans WHERE code='api_only'",[$platform]);
$platformChannel=$exec("INSERT INTO channels(tenant_id,uuid,type,name,status,settings_json)
    VALUES(?,?,'whatsapp','Regression platform','connected',JSON_OBJECT('attention_mode','human'))",[$platform,$uuid()]);
$platformContact=$exec("INSERT INTO contacts(tenant_id,uuid,name,phone) VALUES(?,?,'Contact','15555550102')",[$platform,$uuid()]);
$exec("INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,'15555550102')",[$platform,$platformContact,$platformChannel]);
$platformVisible=$exec("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,api_only)
    VALUES(?,?,?,?,'open',0)",[$platform,$uuid(),$platformChannel,$platformContact]);
$platformHidden=$exec("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,api_only)
    VALUES(?,?,?,?,'open',1)",[$platform,$uuid(),$platformChannel,$platformContact]);
$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
    VALUES(?,?,?,'out','user','Platform Inbox send','delivered',NOW())",[$platform,$platformVisible,$uuid()]);
$platformConfig=array_replace($configuration,['id'=>$platformChannel,'tenant_id'=>$platform]);
$platformReply=ChannelWebhookEvents::message('15555550102','Reply to platform Inbox','wamid.platform.'.$uuid());
$platformCursor=(int)zynkoInboxNotificationFeed($db,$platform,null)['cursor'];
$assert($ingress->handle($platformConfig,[$platformReply,$platformReply],$platformDetails)===1,'La plataforma procesa una sola vez el entrante WhatsApp.');
$q->execute([$platform,$platformReply['text']]);
$assert((int)$q->fetchColumn()===$platformVisible,'La respuesta de la plataforma queda en su Bandeja aunque la suscripción comercial sea solo API.');
$platformFeed=zynkoInboxNotificationFeed($db,$platform,$platformCursor);
$platformSnapshot=zynkoInboxSnapshot($db,$platform,$platformVisible);
$assert(count($platformFeed['events'])===1
    && (int)$platformFeed['events'][0]['data']['message']['conversation_id']===$platformVisible
    && count($platformSnapshot['messages']??[])===2
    && $platformDetails['routing']===['inbox_existing'=>1]
    && $platformDetails['ignored']===['duplicate'=>1],
    'La Bandeja de plataforma muestra ambos mensajes al recargar y ofrece un solo aviso.');

$exec("UPDATE conversations SET status='resolved' WHERE tenant_id=? AND id=?",[$platform,$platformVisible]);
$platformApiReply=ChannelWebhookEvents::message('15555550102','Platform API fallback','wamid.platform.api.'.$uuid());
$ingress->handle($platformConfig,[$platformApiReply]);
$q->execute([$platform,$platformApiReply['text']]);
$assert((int)$q->fetchColumn()===$platformHidden,'Sin Bandeja abierta, la suscripción solo API de plataforma conserva su hilo técnico.');
