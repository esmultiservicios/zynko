<?php
// Only invoked by inbox-http.py inside its ephemeral installation.
if(PHP_SAPI!=='cli'||!getenv('ZYNKO_ENV_FILE'))exit(2);
require_once 'app/Support/DeploymentHealth.php';
require_once 'app/Support/Plan.php';
require_once 'app/Support/ChannelSecurity.php';
require_once 'app/Support/MetaCoexistence.php';
require_once 'app/Services/MessengerLink.php';
$cfg=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if($cfg['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$cfg['DB_DATABASE']))exit(2);
$db=ZynkoDeploymentHealth::database($cfg);
function check(bool $ok):void{if(!$ok)throw new LogicException('QA assertion at '.debug_backtrace()[0]['line']);}
function denied(callable $call):void{
    try{$call();}catch(PDOException $e){throw $e;}catch(RuntimeException){return;}
    throw new LogicException('Expected rejection');
}
function uuid4():string{return 'ac8b3b83-332f-4a1c-a0fc-9eebffa30800';}
$inst=zynkoPlanContext($db,1);
check(!empty($inst['institutional'])&&zynkoPlanAllowsChannel($inst,'new_qa')&&zynkoPlanAllowsModule($inst,'new_qa')&&zynkoPlanExternalConnectionLimit($inst)===null);
$db->exec("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at) SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='api_only'");
check(!zynkoPlanAllowsChannel(zynkoPlanContext($db,2,true),'messenger'));
$db->exec("UPDATE tenant_subscriptions SET plan_id=(SELECT id FROM subscription_plans WHERE code='pro') WHERE tenant_id=2");
$db->exec("UPDATE channel_connector_catalog SET linkable=1,visible=1,connector_ready=1 WHERE code='messenger'");
foreach(['whatsapp','messenger'] as $code){
    $db->exec("UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('$code') WHERE code='pro'");
    $plan=zynkoPlanContext($db,2,true);
    check(empty($plan['institutional'])&&zynkoPlanAllowsChannel($plan,$code)&&!zynkoPlanAllowsChannel($plan,$code==='whatsapp'?'messenger':'whatsapp'));
}
$cfg['META_APP_ID']='12345';
$owner=[2,1,'qa'];$valid=true;$fields=[];$calls=[];$page='333333';
$graph=function($path,$query=[],$token='',$method='GET',$payload=[])use(&$valid,&$fields,&$calls,&$page){
    if($path==='oauth/access_token')return ['access_token'=>'synthetic'];
    if($path==='me/accounts')return ['data'=>[['id'=>$page,'name'=>'QA Page','access_token'=>'synthetic']]];
    if($path==='debug_token')return ['data'=>['app_id'=>'12345','is_valid'=>$valid,'scopes'=>['pages_messaging','pages_manage_metadata']]];
    if($path==='me')return ['id'=>$page];
    if($path===$page.'/subscribed_apps'){
        if($method==='POST'){$fields=$payload['subscribed_fields'];return ['success'=>true];}
        return ['data'=>[['id'=>'12345','subscribed_fields'=>$fields]]];
    }
    if(str_ends_with($path,'/smb_app_data')){
        $calls[]=$payload['sync_type'];
        if($payload['sync_type']==='history')throw new RuntimeException('QA timeout');
        return ['request_id'=>'qa-confirmed'];
    }
    throw new LogicException('Unexpected call');
};
$cfg['APP_URL']='https://qa.invalid';
$authorize=function($id)use($owner,$graph,$cfg){
    parse_str(parse_url(MessengerLink::begin($cfg,$owner,$id),PHP_URL_QUERY),$params);
    MessengerLink::callback($graph,$cfg,$owner,$params+['code'=>'QA']);
};
MessengerLink::begin($cfg,$owner,0);
denied(fn()=>MessengerLink::callback($graph,$cfg,$owner,['state'=>'invalid','code'=>'QA']));
MessengerLink::begin($cfg,$owner,0);
$_SESSION['messenger_link']['until']=time()-1;
denied(fn()=>MessengerLink::callback($graph,$cfg,$owner,['state'=>$_SESSION['messenger_link']['state'],'code'=>'QA']));
$authorize(0);
$id=MessengerLink::connect($db,$graph,$cfg,$owner,$page);
check(count($fields)===5&&$db->query("SELECT token_ciphertext FROM channels WHERE id=$id")->fetchColumn()!=='synthetic');
denied(fn()=>MessengerLink::connect($db,$graph,$cfg,$owner,$page));
$authorize($id);$valid=false;denied(fn()=>MessengerLink::connect($db,$graph,$cfg,$owner,$page));
$authorize($id);$valid=true;check(MessengerLink::connect($db,$graph,$cfg,$owner,$page)===$id);
$authorize($id);denied(fn()=>MessengerLink::connect($db,$graph,$cfg,[1,1,'qa'],$page));
$page='111100000';$authorize(0);denied(fn()=>MessengerLink::connect($db,$graph,$cfg,$owner,$page));
$db->exec("UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('whatsapp') WHERE code='pro'");
denied(fn()=>MetaCoexistence::chooseImport($db,$graph,1,1,$cfg,['choice'=>'continue','imports'=>['history']]));
foreach(['skip','start_empty','history','smb_app_state_sync','expired'] as $key=>$mode){
    $opts=['provider_mode'=>'meta_coexistence','coexistence_sync'=>(object)[],'webhook_subscribed'=>true,'embedded_signup'=>true,
        'meta_app_id'=>'12345','import_until'=>time()+($mode==='expired'?-100:500)];
    $db->prepare("INSERT INTO channels(tenant_id,uuid,type,name,external_phone_id,status,settings_json,token_ciphertext) VALUES(2,UUID(),'whatsapp','QA',?,'connected',?,?)")
       ->execute(['91230'.$key,json_encode($opts),ChannelSecurity::encrypt('qa',$cfg)]);
    $id=(int)$db->lastInsertId();
    $post=['choice'=>$key<2?$mode:'continue','imports'=>[$key===4?'history':$mode]];
    $attempt=fn()=>MetaCoexistence::chooseImport($db,$graph,2,$id,$cfg,$post);
    if($key!==4)$attempt();
    denied($attempt);
}
check($calls===['history','smb_app_state_sync']);
$db->exec("UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat','whatsapp','messenger','instagram') WHERE code='pro'");
echo 'OK plans, OAuth contract, reconnection, revoked token, isolation, consent, timeout, expiration';
