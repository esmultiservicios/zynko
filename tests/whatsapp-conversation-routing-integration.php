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
if(($argv[1]??'')==='--worker'){
    [$configuration,$event]=json_decode((string)base64_decode($argv[2]??'',true),true,32,JSON_THROW_ON_ERROR);
    echo (new ChannelIngress($db,dirname(__DIR__)))->handle($configuration,[$event]),"\n";
    exit;
}
$exec=static function(string $sql,array $args=[])use($db): int {
    $db->prepare($sql)->execute($args);
    return (int)$db->lastInsertId();
};
$assert=static function(bool $valid,string $message):void {
    if(!$valid)throw new RuntimeException($message);
    echo "OK $message\n";
};
$uuid=static fn()=>ChannelIngress::uuid();
$platform=$exec("INSERT INTO tenants(uuid,name,slug,status) VALUES(?,'ES MULTISERVICIOS',?,'active')",[$uuid(),$uuid()]);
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

$quotedOutbound=$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
    VALUES(?,?,?,'out','user','Closed Inbox send','sent',NOW())",[$platform,$platformVisible,$uuid()]);
$exec("INSERT INTO channel_outbox(message_id,tenant_id,conversation_id,channel_id,state)
    VALUES(?,?,?,?,'sent')",[$quotedOutbound,$platform,$platformVisible,$platformChannel]);
$agent=$exec("INSERT INTO users(uuid,name,email,password_hash,status) VALUES(?,'QA agent','routing-qa@example.invalid',?,'active')",
    [$uuid(),password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
$exec("INSERT INTO tenant_users(tenant_id,user_id,role_code) VALUES(?,?,'agent')",[$platform,$agent]);
$provider='wamid.closed.'.$uuid();
$exec("INSERT INTO channel_message_receipts(channel_id,tenant_id,provider_key,provider_id,destination,message_id)
    VALUES(?,?,?,?,'15555550102',?)",[$platformChannel,$platform,hash('sha256',$provider),$provider,$quotedOutbound]);
$exec("UPDATE conversations SET archived_at=NOW(),assigned_user_id=? WHERE tenant_id=? AND id=?",[$agent,$platform,$platformVisible]);
$exec("UPDATE conversations SET status='closed' WHERE tenant_id=? AND id=?",[$platform,$platformHidden]);
$payload=['object'=>'whatsapp_business_account','entry'=>[['id'=>'9988','changes'=>[[
    'field'=>'messages','value'=>['metadata'=>['phone_number_id'=>'112233'],'messages'=>[[
        'id'=>'wamid.document.'.$uuid(),'from'=>'15555550102','type'=>'document',
        'context'=>['id'=>$provider],'document'=>['id'=>'4444','filename'=>'qa.pdf','mime_type'=>'application/pdf'],
    ]]],
]]]]];
$document=ChannelWebhookEvents::meta($payload)[0]['events'][0];
$status=['kind'=>'status','external'=>$provider,'status'=>'delivered','from'=>'15555550102'];
$cursor=(int)zynkoInboxNotificationFeed($db,$platform,null)['cursor'];
$ingress->handle($platformConfig,[$status,$document,$document]);
$check=$db->prepare("SELECT c.status,c.archived_at,c.assigned_user_id,m.conversation_id,m.media_json
    FROM conversations c JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
    WHERE c.tenant_id=? AND m.direction='in' AND m.body='[document]'");
$check->execute([$platform]);$documents=$check->fetchAll();
$assert(count($documents)===1&&(int)$documents[0]['conversation_id']===$platformVisible
    &&$documents[0]['status']==='open'&&$documents[0]['archived_at']===null&&(int)$documents[0]['assigned_user_id']===$agent
    &&(int)$db->query("SELECT COUNT(*) FROM conversations WHERE tenant_id=$platform")->fetchColumn()===2,
    'La cita de Meta reabre el hilo resuelto, conserva su asignación y persiste el PDF duplicado una sola vez.');
$media=json_decode($documents[0]['media_json'],true);
$assert($media[0]['name']==='qa.pdf'&&str_starts_with($media[0]['url'],'channel-media.php?message_id='),
    'El adjunto queda asociado al mensaje original con la ruta protegida.');
$after=zynkoInboxNotificationFeed($db,$platform,$cursor);
$assert(count($after['events'])===1&&(int)$after['events'][0]['data']['message']['conversation_id']===$platformVisible
    &&zynkoInboxSnapshot($db,$tenant,$platformVisible)===null,
    'El evento de Bandeja apunta al hilo que se reabrió y queda aislado de la otra empresa.');
$delivery=$db->prepare('SELECT status FROM messages WHERE tenant_id=? AND id=?');
$delivery->execute([$platform,$quotedOutbound]);
$assert($delivery->fetchColumn()==='delivered','El estado de entrega actualiza el saliente original.');

$sameQuoteOtherTenant=ChannelWebhookEvents::message('15555550102','QA otra empresa','wamid.foreign.'.$uuid());
$sameQuoteOtherTenant['reply_to']=$provider;
$ingress->handle($configuration,[$sameQuoteOtherTenant]);
$q->execute([$tenant,$sameQuoteOtherTenant['text']]);
$assert((int)$q->fetchColumn()===$hidden,'La referencia de otro tenant no desvia un entrante del canal solo API.');

$concurrent=ChannelWebhookEvents::message('15555550102','QA duplicado concurrente','wamid.race.'.$uuid());
$concurrent['reply_to']=$provider;
$arguments=[PHP_BINARY,__FILE__,'--worker',base64_encode(json_encode([$platformConfig,$concurrent],JSON_THROW_ON_ERROR))];
$workers=[];
for($i=0;$i<2;$i++){
    $process=proc_open($arguments,[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('No se pudo iniciar el proceso de QA.');
    $workers[]=[$process,$pipes];
}
$processed=0;
foreach($workers as [$process,$pipes]){
    $output=trim(stream_get_contents($pipes[1]));$error=trim(stream_get_contents($pipes[2]));
    fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0||!ctype_digit($output))throw new RuntimeException('Falló el proceso de QA: '.$error);
    $processed+=(int)$output;
}
$dupes=$db->prepare('SELECT COUNT(*),MIN(conversation_id) FROM messages WHERE tenant_id=? AND body=?');
$dupes->execute([$platform,$concurrent['text']]);[$copies,$thread]=$dupes->fetch(PDO::FETCH_NUM);
$assert($processed===1&&(int)$copies===1&&(int)$thread===$platformVisible,
    'Dos procesos entregan una sola vez el mismo evento de entrada y conservan el hilo.');

$institutionalChannel=$exec("INSERT INTO channels(tenant_id,uuid,type,name,status,settings_json)
    VALUES(?,?,'whatsapp','Regression Coexistence','connected',
        JSON_OBJECT('attention_mode','human','provider_mode','meta_coexistence'))",[$platform,$uuid()]);
$institutionalConfig=array_replace($platformConfig,['id'=>$institutionalChannel,
    'settings_json'=>'{"attention_mode":"human","provider_mode":"meta_coexistence"}']);
$firstMessage=ChannelWebhookEvents::message('15555550103','First institutional message','wamid.coex.'.$uuid());
$checkMode=$db->prepare("SELECT c.api_only FROM conversations c JOIN messages m
    ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
    WHERE c.tenant_id=? AND c.channel_id=? AND m.body=?");
$ingress->handle($institutionalConfig,[$firstMessage],$details);
$assert($details['routing']===['api_new'=>1],'Un canal Coexistence sin número institucional verificado conserva el alcance API.');
$exec('INSERT INTO channel_verified_phones(phone,channel_id,tenant_id) VALUES(?,?,?)',
    [MetaCoexistence::PHONE,$institutionalChannel,$platform]);
$verifiedMessage=ChannelWebhookEvents::message('15555550104','First verified message','wamid.coex.'.$uuid());
$ingress->handle($institutionalConfig,[$verifiedMessage,$verifiedMessage],$details);
$checkMode->execute([$platform,$institutionalChannel,$verifiedMessage['text']]);
$assert($checkMode->fetchAll(PDO::FETCH_COLUMN)===[0]&&$details['routing']===['inbox_new'=>1]
    &&$details['ignored']===['duplicate'=>1],
    'El 6844 verificado crea un solo hilo visible en Bandeja aun cuando el plan institucional sea solo API.');

$q=$db->prepare('SELECT id,conversation_id,external_message_id FROM messages WHERE tenant_id=? AND body=?');
$q->execute([$platform,$verifiedMessage['text']]);
[$original,$thread,$providerId]=$q->fetch(PDO::FETCH_NUM);
$assert(InboxMessageTrace::quoteForSend($db,$platform,(int)$thread,(int)$original)===$providerId
    &&InboxMessageTrace::quoteForSend($db,$tenant,(int)$thread,(int)$original)===null,
    'Las citas se resuelven solo dentro de la conversación y empresa autorizadas.');
$reply=$exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,sent_at)
    VALUES(?,?,?,'out','bot','text','QA quoted',NOW())",[$platform,$thread,$uuid()]);
InboxMessageTrace::record($db,$platform,$reply,['origin'=>'flow','name'=>'QA Flow','quote'=>$providerId]);
$exec('INSERT INTO inbox_message_stars(tenant_id,user_id,message_id) VALUES(?,?,?)',[$platform,$agent,$reply]);
$enriched=zynkoInboxMessages($db,$platform,(int)$thread,$agent,$reply)[0];
$assert($enriched['source_name']==='QA Flow'&&(int)$enriched['quote_id']===(int)$original&&$enriched['starred']
    &&!zynkoInboxMessages($db,$platform,(int)$thread,$agent+1,$reply)[0]['starred'],
    'El origen Flow y la cita sobreviven al historial. El destacado pertenece al usuario.');
InboxMessageTrace::delivery($db,$platform,$reply,'sent',time()-3);
InboxMessageTrace::delivery($db,$platform,$reply,'sent',time()-3);
$assert((int)$db->query("SELECT COUNT(*) FROM inbox_message_delivery WHERE message_id=$reply")->fetchColumn()===1,
    'Repetir el mismo estado de entrega no duplica el seguimiento.');
$db->exec("DELETE FROM messages WHERE id=$reply");
$assert((int)$db->query("SELECT COUNT(*) FROM inbox_message_stars WHERE message_id=$reply")->fetchColumn()===0,
    'Eliminar una fila por retención elimina también su destacado.');
$format=InboxMessageTrace::whatsappHtml('*hola* _sí_ ~antes~ `<img src=x onerror=alert(1)>`');
$assert(str_contains($format,'<strong>hola</strong>')&&str_contains($format,'<em>sí</em>')
    &&str_contains($format,'<del>antes</del>')&&str_contains($format,'<code>&lt;img')&&!str_contains($format,'<img'),
    'El formato de WhatsApp escapa el HTML del remitente.');
