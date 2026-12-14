<?php
// Only invoked by inbox-http.py inside its ephemeral installation.
if(PHP_SAPI!=='cli'||!getenv('ZYNKO_ENV_FILE'))exit(2);
set_exception_handler(static function(Throwable $error){
    fwrite(STDERR,get_class($error).' '.basename($error->getFile()).':'.$error->getLine().' '.($error instanceof LogicException?$error->getMessage():$error->getCode()).PHP_EOL);
    exit(1);
});
require_once 'app/Support/DeploymentHealth.php';
require_once 'app/Support/Plan.php';
require_once 'app/Support/ChannelSecurity.php';
require_once 'app/Support/MetaCoexistence.php';
require_once 'app/Services/MessengerLink.php';
$cfg=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if($cfg['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$cfg['DB_DATABASE']))exit(2);
$db=ZynkoDeploymentHealth::database($cfg);
function check(bool $ok):void{if(!$ok)throw new LogicException('QA assertion at '.debug_backtrace()[0]['line']);}
require_once 'app/Services/NivoEngine.php';
require_once 'app/Support/DeploymentMigrations.php';
function releaseRead(string $path):string{return file_get_contents($path);}
ZynkoDeploymentMigrations::verifyAttention($db);
if(is_file('../previous/database/schema.sql')){
    check(ZynkoDeploymentMigrations::plan($db,getcwd(),dirname(getcwd()).'/previous','2.31.191',false)===[]);
    echo "OK release manifest and manual delta\n";
}
if(in_array('--manifest-only',$argv,true))exit(0);
$cid=(int)$db->query("SELECT id FROM conversations WHERE tenant_id=1 AND channel_id=4 LIMIT 1")->fetchColumn();
$identity=OmniIdentity::find($db,1,$cid);
check($identity&&!OmniIdentity::find($db,2,$cid));
check(OmniIdentity::personal($identity['external_id'])==='');
check(!OmniIdentity::refresh($db,1,$cid,$cfg,static function(){throw new RuntimeException('403');}));
check(!OmniIdentity::refresh($db,1,$cid,$cfg,static function(){throw new LogicException('cache bypass');}));
$expire=fn()=>$db->exec("UPDATE contact_identities SET profile_json=JSON_OBJECT() WHERE id=".(int)$identity['id']);
$expire();
$lookup=fn($id)=>['id'=>$id,'first_name'=>'Ana','last_name'=>'Prueba'];
check(OmniIdentity::refresh($db,1,$cid,$cfg,$lookup));
$name=fn()=>$db->query('SELECT name FROM contacts WHERE id='.(int)$identity['contact_id'])->fetchColumn();
check($name()==='Ana Prueba');
$db->exec("UPDATE contacts SET name='Nombre de agente',custom_fields=JSON_OBJECT('agent_named',1) WHERE id=".(int)$identity['contact_id']);
$expire();
check(OmniIdentity::refresh($db,1,$cid,$cfg,$lookup)&&$name()==='Nombre de agente');
echo "OK Messenger profile contract, access denied, cache, custom identity\n";
$p=NivoAttention::defaults();
$p['enabled']=true;$p['outside']=false;$p['exceptions']="2026-12-25\n2026-12-26 08:00-12:00";
foreach(['always'=>[true,true,true,true],'hybrid'=>[true,false,false,true],'outside'=>[false,true,true,false],'human'=>[false,false,false,false]] as $mode=>$expect){
    $policy=NivoAttention::parse(array_replace($p,['mode'=>$mode]));
    foreach(['24 15','24 04','25 16','26 16'] as $k=>$date)
        check(NivoAttention::schedule($policy,new DateTimeImmutable("2026-12-$date:00 UTC"))['allowed']===$expect[$k]);
}
$db->exec("INSERT INTO bot_profiles(tenant_id,enabled,mode,knowledge_enabled,channel_policy_json) VALUES(1,1,'rules',1,JSON_OBJECT('sensitive_data_guard',true)),(2,1,'rules',1,JSON_OBJECT()) ON DUPLICATE KEY UPDATE enabled=1,mode='rules',channel_policy_json=VALUES(channel_policy_json)");
$db->exec("INSERT INTO nivo_rules(tenant_id,name,keywords,response) VALUES(1,'QA','entrega','Entrega Alfa'),(2,'QA','entrega','Entrega Beta')");
$p['mode']='always';$p['welcome_text']='Bienvenida Alfa';
NivoAttention::save($db,1,0,$p);
NivoAttention::save($db,2,0,array_replace($p,['welcome_text'=>'Bienvenida Beta','zone'=>'UTC']));
check(NivoAttention::state($db,1,1)['allowed']&&NivoAttention::state($db,2,3)['allowed']);
check(!NivoAttention::state($db,2,1)['allowed']);
NivoAttention::save($db,1,1,array_replace($p,['enabled'=>false]));
check(!NivoAttention::state($db,1,1)['allowed']&&NivoAttention::state($db,1,2)['allowed']);
NivoAttention::save($db,1,1,null);
check(NivoAttention::state($db,1,1)['allowed']);
foreach(['manual','agent','external','transfer'] as $reason){
    NivoAttention::hold($db,1,1,$reason);
    check(NivoAttention::state($db,1,1)['paused']&&!NivoAttention::state($db,1,1)['allowed']);
    NivoAttention::hold($db,1,1,'');
    check(NivoAttention::state($db,1,1)['allowed']);
}
$turn=fn($t,$c,$text)=>NivoEngine::evaluate($db,$t,$c,$text,'webchat','28905653072447291','QA')['reply']??'';
$a=$turn(1,2,'Hola, necesito entrega');$b=$turn(2,3,'Hola, necesito entrega');
check(str_contains($a,'Entrega Alfa')&&!str_contains($a,'Beta')&&!str_contains($a,'protegido'));
check(str_contains($b,'Entrega Beta')&&!str_contains($b,'Alfa'));
check(str_contains($turn(2,3,'hola 👋'),'Bienvenida Beta'));
check(!str_contains($turn(1,2,'hola'),'protegido'));
$db->exec("INSERT INTO knowledge_sources(tenant_id,name,source_type,content,status,approval_status) VALUES
 (1,'Catálogo de embalaje','text','WhatsApp Business permite consultar el catálogo de embalaje Alfa de esta empresa.','ready','approved'),
 (2,'Catálogo de embalaje','text','Consulte el catálogo de embalaje Beta en la oficina de su empresa.','ready','approved')");
foreach([[1,2,'Alfa','Beta'],[2,3,'Beta','Alfa']] as [$t,$c,$yes,$no]){
    $answer=$turn($t,$c,'Catálogo de embalaje');
    check(str_contains($answer,$yes)&&!str_contains($answer,$no)&&!str_contains($answer,'fragmentos'));
}
check(str_contains($turn(1,2,'hello'),'help'));
check(str_contains($turn(1,2,'quiero hablar con un agente'),'humana'));
$db->exec("UPDATE bot_profiles SET mode='hybrid' WHERE tenant_id=1");
NivoAttention::save($db,1,0,array_replace($p,['ai'=>true]));
check(str_contains($turn(1,2,'necesito entrega'),'Entrega Alfa'));
$ai=new OpenAIProviderService($db,getcwd());
$ai->saveGlobal(['enabled'=>1,'api_key'=>'qa-placeholder'],1);
$ai->saveTenant(1,['enabled'=>1,'channels'=>['webchat'],'redact_sensitive'=>1],1,zynkoPlanContext($db,1));
$vars=['https_proxy'=>'http://127.0.0.1:1','HTTPS_PROXY'=>'http://127.0.0.1:1','NO_PROXY'=>'','no_proxy'=>''];
$previous=[];
foreach($vars as $key=>$value){$previous[$key]=getenv($key);putenv($key.'='.$value);}
try{
    check(str_contains($turn(1,2,'necesito entrega'),'Entrega Alfa'));
    check((int)$db->query("SELECT COUNT(*) FROM ai_usage_logs WHERE tenant_id=1 AND conversation_id=2 AND status='error'")->fetchColumn()>=1);
}finally{
    foreach($previous as $key=>$value)putenv($value===false?$key:$key.'='.$value);
    $db->exec("UPDATE ai_provider_settings SET enabled=0,api_key_ciphertext=NULL WHERE id=1");
    $db->exec("DELETE FROM tenant_ai_settings WHERE tenant_id=1");
}
NivoAttention::save($db,1,0,$p);
$db->exec("UPDATE bot_profiles SET mode='rules' WHERE tenant_id=1");
echo "OK refused provider transport uses local rules without external traffic\n";
echo "OK language, local fallback without provider, handoff and approved knowledge isolation\n";
$db->exec("UPDATE tenant_subscriptions SET plan_id=(SELECT id FROM subscription_plans WHERE code='api_only') WHERE tenant_id=2");
check(!NivoAttention::state($db,2,3)['allowed']&&$turn(2,3,'entrega')==='');
echo "OK modes, exceptions, scopes, pause/resume, rules, greeting, tenant and API-only isolation\n";
for($i=1;$i<=27;$i++){
    $db->exec("INSERT INTO contacts(tenant_id,uuid,name) VALUES(1,UUID(),'Paginación QA $i')");
    $db->exec("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at) VALUES(1,UUID(),2,LAST_INSERT_ID(),'open','2021-01-01')");
}
