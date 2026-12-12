<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));

require_once __DIR__.'/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/ChannelSecurity.php';
require_once __DIR__.'/../app/Support/ZynkoTransport.php';

function callOut(int $code,array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data,JSON_THROW_ON_ERROR);
    exit;
}

$env=@parse_ini_file(zynkoEnvFile(dirname(__DIR__)),false,INI_SCANNER_RAW)?:[];
if(!ZynkoTransport::isHttps($_SERVER,$env))callOut(403,['ok'=>false]);
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true))callOut(405,['ok'=>false]);
$uuid=(string)($_GET['channel']??'');
if(!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$uuid))callOut(404,['ok'=>false]);

try{
    $dsn='mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??3306).';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4';
    $db=new PDO($dsn,$env['DB_USERNAME']??'root',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $q=$db->prepare("SELECT ch.* FROM channels ch JOIN tenants t ON t.id=ch.tenant_id
        WHERE ch.uuid=? AND ch.type='whatsapp' AND ch.status<>'disconnected' AND t.status NOT IN ('closed','suspended')");
    $q->execute([$uuid]);$channel=$q->fetch(PDO::FETCH_ASSOC);
    if(!$channel||ChannelSecurity::mode($channel)==='qr_bridge')callOut(404,['ok'=>false]);

    if($method==='GET'){
        $expected=ChannelSecurity::webhookSecret($channel,$env,'verify_token');
        $supplied=$_GET['hub_verify_token']??null;
        $challenge=$_GET['hub_challenge']??null;
        if(!is_string($supplied)||!is_string($challenge)||!preg_match('/^[0-9]{1,40}$/D',$challenge))callOut(403,['ok'=>false]);
        $settings=ChannelSecurity::settings($channel);
        if(empty($settings['verify_token'])&&empty($settings['meta_app_secret_ciphertext'])){
            $app=(string)($settings['meta_app_id']??'');
            if($app===''||$app===(string)($env['META_APP_ID']??'1466181682143463'))$expected=trim((string)($env['META_WEBHOOK_VERIFY_TOKEN']??''));
        }
        if($expected===''||($_GET['hub_mode']??'')!=='subscribe'||!hash_equals($expected,$supplied))callOut(403,['ok'=>false]);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $challenge;exit;
    }

    $raw=file_get_contents('php://input',false,null,0,524289);
    if(!is_string($raw)||strlen($raw)>524288)callOut(413,['ok'=>false]);
    if(!ChannelSecurity::verifiesMeta($raw,(string)($_SERVER['HTTP_X_HUB_SIGNATURE_256']??''),ChannelSecurity::metaSecret($channel,$env)))callOut(403,['ok'=>false]);
    try{$decoded=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}
    catch(JsonException){callOut(422,['ok'=>false]);}
    if(!is_array($decoded))callOut(422,['ok'=>false]);

    $events=[];
    if(($decoded['object']??'')==='whatsapp_business_account'){
        foreach((array)($decoded['entry']??[]) as $entry){
            if(!is_array($entry))callOut(422,['ok'=>false]);
            foreach((array)($entry['changes']??[]) as $change){
                if(!is_array($change))callOut(422,['ok'=>false]);
                if(($change['field']??'')!=='calls')continue;
                $value=$change['value']??[];
                $phoneId=$value['metadata']['phone_number_id']??null;
                if(!is_scalar($phoneId)||(string)$phoneId!==ChannelSecurity::asset($channel)
                    ||empty($channel['external_phone_id']))callOut(403,['ok'=>false]);
                foreach((array)($value['calls']??[]) as $call){
                    if(!is_array($call)||!is_string($call['event']??null)||(isset($call['status'])&&!is_string($call['status'])))callOut(422,['ok'=>false]);
                    $status=match(strtolower((string)($call['event']??''))){
                        'connect'=>'ringing',
                        'terminate'=>match(strtolower((string)($call['status']??'completed'))){
                            'completed'=>'completed', 'rejected'=>'rejected', 'failed','busy','missed','no_answer','canceled','cancelled'=>'failed', default=>null,
                        },
                        default=>null,
                    };
                    $events[]=['id'=>$call['id']??null,'from'=>$call['from']??null,'status'=>$status,'timestamp'=>$call['timestamp']??null];
                }
            }
        }
    }else{
        if(!is_scalar($decoded['phone_number_id']??null)||ChannelSecurity::asset($channel)===''||(string)$decoded['phone_number_id']!==ChannelSecurity::asset($channel))callOut(403,['ok'=>false]);
        $events[]=['id'=>$decoded['call_id']??$decoded['id']??null,'from'=>$decoded['from']??$decoded['caller']??null,
            'status'=>$decoded['status']??null,'timestamp'=>$decoded['timestamp']??null];
    }

    if(!$events||count($events)>100)callOut(422,['ok'=>false]);
    foreach($events as $event){
        if(!is_string($event['id'])||!preg_match('/^[a-zA-Z0-9_.:\\-=]{1,190}$/D',$event['id'])||
            !in_array($event['status'],['ringing','answered','completed','failed','rejected'],true)||
            ($event['from']!==null&&(!is_string($event['from'])||!preg_match('/^\\+?[0-9]{1,32}$/D',$event['from']))))callOut(422,['ok'=>false]);
        if((!is_string($event['timestamp'])&&!is_int($event['timestamp']))||!preg_match('/^[0-9]{10}$/D',(string)$event['timestamp'])||
            (int)$event['timestamp']>time()+300||(int)$event['timestamp']<time()-604800)callOut(422,['ok'=>false]);
    }

    $tenant=(int)$channel['tenant_id'];$channelId=(int)$channel['id'];
    $db->beginTransaction();
    $lock=$db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$lock->execute([$tenant]);
    $profile=(int)(ChannelSecurity::callProfile($db,$tenant,$channelId)['id']??0);
    if(!$profile){$db->rollBack();callOut(409,['ok'=>false]);}

    $claim=$db->prepare('INSERT IGNORE INTO channel_event_receipts(channel_id,tenant_id,event_key) VALUES(?,?,?)');
    $find=$db->prepare('SELECT id,channel_id,status FROM whatsapp_ai_calls WHERE tenant_id=? AND external_call_id=?');
    $save=$db->prepare("INSERT INTO whatsapp_ai_calls(tenant_id,profile_id,channel_id,external_call_id,caller,status,event_json,started_at,answered_at,ended_at,updated_at)
        VALUES(?,?,?,?,?,?,NULL,NOW(),IF(?='answered',NOW(),NULL),IF(? IN('completed','failed','rejected'),NOW(),NULL),NOW())
        ON DUPLICATE KEY UPDATE status=VALUES(status),updated_at=NOW(),
        answered_at=COALESCE(answered_at,VALUES(answered_at)),ended_at=COALESCE(ended_at,VALUES(ended_at))");
    $processed=0;
    foreach($events as $event){
        $status=$event['status'];
        $claim->execute([$channelId,$tenant,hash('sha256','call|'.$event['id'].'|'.$status)]);
        if(!$claim->rowCount())continue;
        $find->execute([$tenant,$event['id']]);$prior=$find->fetch(PDO::FETCH_ASSOC);
        if($prior&&((int)$prior['channel_id']!==$channelId||
            in_array($prior['status'],['completed','failed','rejected'],true)||
            ($prior['status']==='answered'&&$status==='ringing')))continue;
        $save->execute([$tenant,$profile,$channelId,$event['id'],$event['from'],$status,$status,$status]);
        $processed++;
    }
    $db->commit();
    callOut(200,['ok'=>true,'processed'=>$processed]);
}catch(Throwable $error){
    if(isset($db)&&$db->inTransaction())$db->rollBack();
    error_log('ZYNKO call webhook: '.get_class($error));
    callOut(503,['ok'=>false]);
}
