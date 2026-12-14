<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/DeploymentHealth.php';
require_once __DIR__.'/../app/Services/ChannelWebhookEvents.php';
require_once __DIR__.'/../app/Support/InboxMessageTrace.php';
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

try {
    $options=getopt('', ['tenant:','channel:','event-file:','signature-file:','only-id:','apply','ids:','message:','from:','to:','estimate-utc:','confirm:']);
    $tenant=filter_var($options['tenant']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $channelId=filter_var($options['channel']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$tenant||!$channelId)throw new DomainException('Se requieren --tenant y --channel.');
    $root=dirname(__DIR__);
    $only=null;
    if(isset($options['only-id'])){
        $only=filter_var($options['only-id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$only||isset($options['ids'])||isset($options['message']))throw new DomainException('Use --only-id=ID únicamente con el evento firmado.');
    }
    $apply=array_key_exists('apply',$options);
    if($apply)ZynkoDeploymentWriterGate::enter($root);
    $env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    if(!is_array($env))throw new DomainException('Configuración privada no disponible.');
    $db=ZynkoDeploymentHealth::database($env);
    if(isset($options['ids'])||isset($options['message'])){
        require_once $root.'/app/Support/InboxRecovery.php';
        echo json_encode(InboxRecovery::review($db,$tenant,$channelId,$options),JSON_THROW_ON_ERROR),PHP_EOL;
        exit;
    }
    if(!$tenant||!$channelId||empty($options['event-file'])||empty($options['signature-file'])){
        throw new DomainException('Usa --tenant=ID --channel=ID --event-file=RUTA --signature-file=RUTA [--apply].');
    }
    $raw=@file_get_contents($options['event-file'],false,null,0,18*1024*1024+1);
    $signature=trim((string)@file_get_contents($options['signature-file'],false,null,0,256));
    if(!is_string($raw)||strlen($raw)>18*1024*1024)throw new DomainException('Archivo de evento inválido.');
    $q=$db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp'");
    $q->execute([$tenant,$channelId]);
    $channel=$q->fetch(PDO::FETCH_ASSOC);
    if(!$channel||!in_array(ChannelSecurity::mode($channel),['meta_cloud','meta_coexistence'],true)||
        !ChannelSecurity::verifiesMeta($raw,$signature,ChannelSecurity::metaSecret($channel,$env))){
        throw new DomainException('Canal o firma del evento no verificable.');
    }
    $events=ChannelWebhookEvents::meta(json_decode($raw,true,64,JSON_THROW_ON_ERROR));
    $db->beginTransaction();
    $lookup=$db->prepare("SELECT m.id,t.sent_utc FROM messages m
        JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id
        LEFT JOIN inbox_message_trace t ON t.tenant_id=m.tenant_id AND t.message_id=m.id
        WHERE m.tenant_id=? AND c.channel_id=? AND m.direction=?
          AND (m.external_message_id IN (?,?) OR EXISTS(SELECT 1 FROM channel_message_receipts r
              WHERE r.tenant_id=m.tenant_id AND r.channel_id=c.channel_id AND r.message_id=m.id
                AND r.provider_key=? AND r.provider_id=?)) FOR UPDATE");
    $results=[];
    foreach($events as $batch){
        if($batch['type']!=='whatsapp'||$batch['asset']!==(string)$channel['external_phone_id']||
            $batch['account']!==(string)$channel['external_account_id'])continue;
        foreach($batch['events'] as $event){
            $stamp=InboxMessageTrace::eventEpoch((int)($event['timestamp']??0));
            $external=(string)($event['external']??'');
            if(($event['kind']??null)!=='message'||$stamp===null||$external===''||strlen($external)>512)continue;
            $lookup->execute([$tenant,$channelId,empty($event['echo'])?'in':'out',$external,
                ChannelSecurity::externalKey($channel,$external,(string)$event['from']),hash('sha256',$external),$external]);
            $matches=$lookup->fetchAll(PDO::FETCH_ASSOC);
            if(count($matches)!==1){$results[]=['result'=>count($matches)?'ambiguous':'missing'];continue;}
            $match=$matches[0];$message=(int)$match['id'];
            if($only!==null&&$message!==$only)continue;
            $utc=gmdate('Y-m-d H:i:s',$stamp);
            $result=$match['sent_utc']===null?($apply?'recovered':'eligible'):($match['sent_utc']===$utc?'verified':'conflict');
            if($result==='recovered'){
                InboxMessageTrace::record($db,$tenant,$message,['timestamp'=>$stamp,'historical'=>!empty($event['historical'])]);
                require_once $root.'/app/Support/InboxRecovery.php';
                InboxRecovery::audit($db,$tenant,$message,'verified',['channel'=>$channelId,'utc'=>$utc,'proof'=>hash('sha256',$raw)]);
            }
            $results[]=['message_id'=>$message,'result'=>$result,'evidence_utc'=>$utc];
        }
    }
    if($apply){$db->commit();}else{$db->rollBack();}
    echo json_encode(['applied'=>$apply,'results'=>$results],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $error){
    if(isset($db)&&$db->inTransaction())$db->rollBack();
    fwrite(STDERR,get_class($error)." ".basename($error->getFile()).":".$error->getLine()." ".($error->errorInfo[1]??"").PHP_EOL);
    fwrite(STDERR,($error instanceof DomainException?$error->getMessage():'No se pudo verificar o aplicar la recuperación de fechas.').PHP_EOL);
    exit(1);
}
