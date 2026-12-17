<?php
declare(strict_types=1);

require __DIR__.'/../app/Support/MetaCoexistence.php';
require_once __DIR__.'/../app/Support/ChannelSecurity.php';

function verify(bool $condition,string $label): void
{
    if(!$condition)throw new RuntimeException($label);
    echo "OK $label\n";
}

$app='100000001';
$phone='100000002';
$waba='100000003';
$number='15555550102';
$secret='qa-synthetic-secret';
$token='qa-synthetic-token';
$proof=hash_hmac('sha256',$token,$secret);
$calls=[];
$bound=['id'=>4,'tenant_id'=>9,'type'=>'whatsapp','display_address'=>'+'.MetaCoexistence::PHONE,
    'external_phone_id'=>$phone,'external_account_id'=>$waba,
    'settings_json'=>json_encode(['provider_mode'=>'meta_coexistence','meta_app_id'=>$app])];
verify(MetaCoexistence::matchesRecovery($bound,9,4,$waba,$phone,$app),'recovery matches original assets and channel');
foreach([[8,4,$waba,$phone,$app],[9,5,$waba,$phone,$app],[9,4,'100000006',$phone,$app],
    [9,4,$waba,'100000006',$app],[9,4,$waba,$phone,'100000006']] as $other){
    verify(!MetaCoexistence::matchesRecovery($bound,...$other),'recovery rejects a changed tenant, channel or Meta asset');
}
verify(!MetaCoexistence::matchesRecovery([],9,4,$waba,$phone,$app),'recovery cannot create a missing channel');
$reply=static function(string $path,array $params,string $bearer)use(&$calls,$app,$phone,$waba,$number,$secret,$token,$proof):array{
    $calls[]=$path;
    if($path==='debug_token'){
        verify($params['input_token']===$token&&$bearer===$app.'|'.$secret,'token integrity checked for the bound app');
        return ['data'=>['is_valid'=>true,'app_id'=>$app,'scopes'=>['whatsapp_business_management','whatsapp_business_messaging'],
            'granular_scopes'=>[['scope'=>'whatsapp_business_management','target_ids'=>[$waba]]]]];
    }
    verify($params['appsecret_proof']===$proof&&$bearer===$token,'asset request uses proof');
    return match($path){
        $waba.'/phone_numbers'=>['data'=>[['id'=>$phone,'display_phone_number'=>$number]]],
        $phone=>['id'=>$phone,'display_phone_number'=>$number,'is_on_biz_app'=>true,'platform_type'=>'CLOUD_API'],
        $waba.'/subscribed_apps'=>['data'=>[['whatsapp_business_api_data'=>['id'=>$app]]]],
    };
};
[$ok,,$details]=MetaCoexistence::diagnose($reply,'v27.0',$app,$secret,$token,$phone,$waba,$number);
verify($ok&&$details['authorization_verified']&&$details['identity_verified']&&$details['webhook_subscription_verified']
    &&!$details['messaging_verified']&&$calls===['debug_token',$waba.'/phone_numbers',$phone,$waba.'/subscribed_apps'],
    'validation confirms real asset, bounds Graph reads, does not claim messaging');

$reject=static function(string $path,array $params,string $bearer)use($reply,$phone,$token,$secret,$proof):array{
    if($path!==$phone)return $reply($path,$params,$bearer);
    throw ZynkoMetaGraphError::fromResponse(400,[
        'code'=>100,'error_subcode'=>33,'fbtrace_id'=>'ExampleTrace123',
        'message'=>'Unsupported request for object ID 100000002. Bearer '.$token,
        'error_user_msg'=>'Check phone permissions. appsecret_proof='.$proof.' secret '.$secret,
    ],[$token,$secret,$proof]);
};
[$ok,,$details]=MetaCoexistence::diagnose($reject,'v27.0',$app,$secret,$token,$phone,$waba,$number);
$error=$details['meta_error'];
$visible=json_encode($error,JSON_THROW_ON_ERROR);
verify(!$ok&&$details['stage']==='phone_capabilities'&&$error['http']===400&&$error['code']===100&&$error['error_subcode']===33
    &&$error['fbtrace_id']==='ExampleTrace123'&&str_contains($error['message'],'Unsupported request')&&str_contains($error['error_user_msg'],'Check phone permissions')
    &&!str_contains($visible,$proof)&&!str_contains($visible,$token)&&!str_contains($visible,$secret)&&!str_contains($visible,$phone),
    'HTTP 400 keeps diagnostic stage, code, subcode, trace and sanitized text');

$calls=[];
[$ok,,$details]=MetaCoexistence::diagnose($reply,'v27.0',$app,$secret,$token,$phone,$waba,'15555550103');
verify(!$ok&&$details['stage']==='waba_phone_numbers'&&$calls===['debug_token',$waba.'/phone_numbers'],'another phone is rejected before capability or subscription checks');
[$ok,,$details]=MetaCoexistence::diagnose($reply,'v27.0',$app,$secret,$token,$phone,$phone,$number);
verify(!$ok&&$details['stage']==='local_configuration','duplicated WABA and phone IDs rejected locally');

$noLink=static function(string $path,array $args,string $bearer)use($reply,$phone):array{
    $data=$reply($path,$args,$bearer);
    if($path===$phone)$data['is_on_biz_app']=false;
    return $data;
};
[$ok,,$details]=MetaCoexistence::diagnose($noLink,'v27.0',$app,$secret,$token,$phone,$waba,$number);
verify(!$ok&&$details['authorization_verified']&&$details['business_app_link']===false&&$details['stage']==='phone_capabilities',
    'provider reports missing Business App capability with a valid token');
