<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!getenv('ZYNKO_ENV_FILE'))exit(2);
set_exception_handler(static function(Throwable $error):void{
    fwrite(STDERR,get_class($error).' '.($error instanceof LogicException?$error->getMessage():$error->getCode()).' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});
require 'app/Support/DeploymentHealth.php';
require 'app/Services/NivoEngine.php';
$env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
$db=ZynkoDeploymentHealth::database($env);
if($env['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']))exit(2);
$check=static function(bool $passed,string $label):void{if(!$passed)throw new LogicException($label);};
$db->exec("INSERT INTO bot_profiles(tenant_id,enabled,mode,knowledge_enabled,channel_policy_json, fallback_message)
    VALUES(1,1,'rules',1,JSON_OBJECT(),'Voy a comunicarle con un agente.')
    ON DUPLICATE KEY UPDATE enabled=1,mode='rules',channel_policy_json=JSON_OBJECT(),fallback_message=VALUES(fallback_message)");
$policy=NivoAttention::defaults();$policy['enabled']=true;$policy['mode']='always';$policy['resume']=5;$policy['welcome']=false;
NivoAttention::save($db,1,0,$policy);
$turn=fn($text,$cid=2,$channel='webchat')=>NivoEngine::evaluate($db,1,$cid,$text,$channel,'','QA');
$check($turn('Un gusto amiguito')['reply']==='El gusto es mío.','standalone social turn');
$check($turn('Muchas gracias 😊')['source']==='social:thanks','thanks');
$check($turn('Hasta luego')['source']==='social:farewell','farewell');
$check($turn('Entendido')['reason']==='social_silent','acknowledgement');
$check($turn('Gracias. Necesito hablar con un agente')['source']==='handoff','mixed request');
$check(!str_contains((string)$turn('xyz-unknown-qa')['reply'],'comunicarle'),'unconfirmed fallback promise');
$db->exec("INSERT INTO nivo_rules(tenant_id,name,keywords,response) VALUES(1,'QA continuidad','nivo web chat','Detalle contextual del canal')");
$db->exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at)
    VALUES(1,2,UUID(),'out','user','text','Podemos revisar NIVO Web Chat.','sent',NOW())");
$db->beginTransaction();NivoAttention::hold($db,1,2,'agent');$db->commit();
$check($turn('Un gusto amiguito')['reason']==='human_only','human pause');
$db->exec("UPDATE nivo_attention_state SET until_utc=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE tenant_id=1 AND conversation_id=2");
$check(NivoAttention::state($db,1,2)['allowed'],'reactivated under policy');
$check($turn('Un gusto amiguito')['reason']==='social_silent','human closure without interruption');
$check($turn('Cuénteme las funciones')['source']==='rule:QA continuidad','human turn remains in context');
foreach(['instagram','messenger'] as $type){
    $q=$db->prepare("INSERT INTO channels(tenant_id,uuid,type,name,status,external_account_id) VALUES(1,UUID(),?,?,'connected',?)");
    $q->execute([$type,'QA '.$type,$type==='instagram'?'17840000000987':'987654321']);$channel=(int)$db->lastInsertId();
    $db->exec("INSERT INTO contacts(tenant_id,uuid,name) VALUES(1,UUID(),'123456789')");
    $contact=(int)$db->lastInsertId();
    $db->exec("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status) VALUES(1,UUID(),$channel,$contact,'open')");
    $cid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(1,$contact,$channel,'123456789')");
    $lookup=fn($id)=>['id'=>$id,'name'=>'Nombre IG','username'=>'contacto_qa','first_name'=>'Nombre','last_name'=>'Messenger',
        'profile_pic'=>'https://scontent.xx.fbcdn.net/qa.jpg'];
    $check(!OmniIdentity::refresh($db,1,$cid,$env,$lookup),'profile without inbound');
    $db->exec("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at)
        VALUES(1,$cid,UUID(),'in','contact','text','Un gusto amiguito','received',NOW())");
    $check(!OmniIdentity::refresh($db,2,$cid,$env,$lookup),'profile across tenants');
    $check(OmniIdentity::refresh($db,1,$cid,$env,$lookup),'provider profile');
    $info=OmniIdentity::find($db,1,$cid);$profile=json_decode($info['profile_json'],true);
    $check($profile['photo']!==''&&$profile['username']===($type==='instagram'?'contacto_qa':''),'documented provider fields');
    $check($turn('Un gusto amiguito',$cid,$type)['source']==='social:pleasure','same NIVO engine per channel');

}
echo "OK social turns, human priority and reactivation, context, no false handoff, Messenger and Instagram profiles";
