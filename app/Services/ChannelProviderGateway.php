<?php
declare(strict_types=1);
require_once __DIR__.'/NivoAttention.php';
require_once __DIR__.'/OmniIdentity.php';
require_once dirname(__DIR__).'/Support/ConversationAttachment.php';
require_once __DIR__ . '/../Support/Environment.php';

require_once __DIR__.'/../Support/ChannelSecurity.php';
require_once __DIR__.'/../Support/AttachmentMime.php';
require_once __DIR__.'/../Support/Realtime.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/../Support/ChannelIdentity.php';
require_once __DIR__.'/ChannelTemplateComponents.php';
require_once __DIR__.'/ChannelStructuredMessage.php';

/** An explicit retryable refusal is different from an unknown delivery result. */
final class ChannelDispatchException extends RuntimeException
{
    public function __construct(string $message,public string $deliveryState='failed',public int $retryAfter=60){parent::__construct($message);}
}

final class ChannelProviderGateway
{
    private array $env;
    private array $instagramPages=[];
    public function __construct(private PDO $pdo,private string $root){$e=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);$this->env=is_array($e)?$e:[];}
    public function enqueue(int $tenantId,int $conversationId,int $messageId): bool
    {
        $q=$this->pdo->prepare("INSERT IGNORE INTO channel_outbox(message_id,tenant_id,conversation_id,channel_id) SELECT m.id,m.tenant_id,c.id,c.channel_id FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE m.id=? AND m.tenant_id=? AND c.id=? AND m.direction='out' AND ch.type NOT IN ('webchat','email')");$q->execute([$messageId,$tenantId,$conversationId]);return $q->rowCount()>0;
    }
    public function dispatchByConversation(int $tenantId,int $conversationId,int $messageId): array
    {
        $this->enqueue($tenantId,$conversationId,$messageId);return $this->dispatchQueued($tenantId,$messageId,$conversationId);
    }
    public function dispatch(array $channel,string $destination,string $body,array $media=[],?int $messageId=null): array
    {
        if(!zynkoPlanAllowsChannel(zynkoPlanContext($this->pdo,(int)$channel['tenant_id'],false),(string)$channel['type']))return [false,'Canal no incluido en el plan.'];
        if($messageId){$q=$this->pdo->prepare('SELECT m.conversation_id FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id WHERE m.id=? AND m.tenant_id=? AND c.channel_id=?');$q->execute([$messageId,(int)$channel['tenant_id'],(int)$channel['id']]);$cid=(int)$q->fetchColumn();if(!$cid)return [false,'Mensaje no pertenece al canal.'];return $this->dispatchByConversation((int)$channel['tenant_id'],$cid,$messageId);}
        if($channel['type']==='messenger'){
            $thread=$this->pdo->prepare("SELECT c.id FROM conversations c JOIN contact_identities ci ON ci.tenant_id=c.tenant_id AND ci.channel_id=c.channel_id AND ci.contact_id=c.contact_id
                WHERE c.tenant_id=? AND c.channel_id=? AND ci.external_id=? AND c.deleted_at IS NULL LIMIT 1");
            $thread->execute([$channel['tenant_id'],$channel['id'],$destination]);
            if(InboxMessageTrace::window($this->pdo,(int)$channel['tenant_id'],(int)$thread->fetchColumn(),'messenger')['state']!=='open')
                return [false,'Messenger requiere una interacción reciente confirmada.'];
        }
        try{$responses=$this->sendParts($channel,$destination,$body,$media);return [true,'Mensaje aceptado por el proveedor.',end($responses)?:[]];}catch(Throwable $e){return [false,$e instanceof ChannelDispatchException?$e->getMessage():'No se pudo despachar el mensaje.',['delivery_state'=>$e instanceof ChannelDispatchException?$e->deliveryState:'uncertain']];}
    }
    public function dispatchQueued(int $tenantId,int $messageId,?int $conversationId=null): array
    {
        $lookup=$this->pdo->prepare('SELECT conversation_id FROM channel_outbox WHERE tenant_id=? AND message_id=?');
        $lookup->execute([$tenantId,$messageId]);
        $outboxConversation=(int)$lookup->fetchColumn();
        $this->pdo->beginTransaction();
        try{
            NivoAttention::lockConversation($this->pdo,$tenantId,$outboxConversation);
            $params=[$messageId,$tenantId];$where='message_id=? AND tenant_id=?';if($conversationId!==null){$where.=' AND conversation_id=?';$params[]=$conversationId;}
            $q=$this->pdo->prepare("UPDATE channel_outbox SET state='sending',attempts=attempts+1,claimed_at=NOW() WHERE $where AND state IN ('queued','retrying') AND next_attempt_at<=NOW()");$q->execute($params);
            if(!$q->rowCount()){$this->pdo->commit();$q=$this->pdo->prepare("SELECT state,last_error FROM channel_outbox WHERE $where");$q->execute($params);$r=$q->fetch();$state=(string)($r['state']??'failed');return [in_array($state,['sent','queued','retrying','sending'],true),$r['last_error']??'Estado: '.$state,['delivery_state'=>$state]];}
        }catch(Throwable $error){$this->pdo->rollBack();throw $error;}
        $state='failed';$detail='No se pudo enviar el mensaje.';$retry=60;$accepted=0;$attempts=1;
        try{
            $q=$this->pdo->prepare("SELECT ch.*,m.id AS local_message_id,m.body,m.media_json,m.sender_type,tr.origin,c.assigned_user_id,c.id AS local_conversation_id,o.attempts,ci.external_id AS destination FROM channel_outbox o JOIN messages m ON m.id=o.message_id AND m.tenant_id=o.tenant_id JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id AND c.id=o.conversation_id AND c.channel_id=o.channel_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id JOIN contact_identities ci ON ci.contact_id=c.contact_id AND ci.channel_id=ch.id AND ci.tenant_id=c.tenant_id LEFT JOIN inbox_message_trace tr ON tr.tenant_id=m.tenant_id AND tr.message_id=m.id WHERE o.message_id=? AND o.tenant_id=? AND m.direction='out' AND c.deleted_at IS NULL ORDER BY ci.id LIMIT 1");$q->execute([$messageId,$tenantId]);$row=$q->fetch();if(!$row)throw new ChannelDispatchException('Mensaje o destino no disponible.');$attempts=(int)$row['attempts'];$plan=zynkoPlanContext($this->pdo,$tenantId,false);if(!zynkoPlanAllowsChannel($plan,(string)$row['type']))throw new ChannelDispatchException('Canal no incluido en el plan.');if($row['sender_type']==='bot'&&!zynkoPlanAllowsModule($plan,'chatbot')&&!zynkoPlanAllowsModule($plan,'automations'))throw new ChannelDispatchException('La IA y automatización no están incluidas en este plan.');if($row['sender_type']==='bot'){
                $attention=NivoAttention::state($this->pdo,$tenantId,(int)$row['local_conversation_id'],true);
                $required=match($row['origin']){
                    'nivo','flow'=>'chatbot',
                    'automation'=>'automations',
                    default=>null,
                };
                if(($required!==null&&!zynkoPlanAllowsModule($plan,$required))
                    ||($row['origin']==='flow'&&!($attention['policy']['flows']??true))){
                    throw new ChannelDispatchException('La automatización dejó de estar autorizada.');
                }
                $notice=!empty($attention['transfer'])&&$attention['after']<$messageId&&!empty($attention['eligible'])&&$attention['bot']&&!$row['assigned_user_id'];
                if(!$notice&&(!$attention['allowed']||$attention['after']>=$messageId))throw new ChannelDispatchException('La conversación pasó a atención humana o externa.');
            }
            $prior=$this->pdo->prepare('SELECT COUNT(*) FROM channel_message_receipts WHERE tenant_id=? AND message_id=?');$prior->execute([$tenantId,$messageId]);if((int)$prior->fetchColumn()>0)throw new ChannelDispatchException('Existe un envío previo; no se repetirá automáticamente.','uncertain');
            $media=json_decode((string)($row['media_json']??''),true)?:[];
            
            $sq=$this->pdo->prepare('SELECT payload_json FROM channel_structured_outbox WHERE message_id=? AND tenant_id=? AND channel_id=?');$sq->execute([$messageId,$tenantId,(int)$row['id']]);$structured=$sq->fetchColumn();
            $payload=$structured!==false?json_decode((string)$structured,true,32,JSON_THROW_ON_ERROR):null;
            if(isset($payload['api_destination'])){
                $destination=ChannelIdentity::phone((string)$payload['api_destination']);
                $check=$this->pdo->prepare('SELECT 1 FROM contact_identities ci JOIN conversations c ON c.contact_id=ci.contact_id AND c.tenant_id=ci.tenant_id AND c.channel_id=ci.channel_id WHERE c.id=? AND ci.tenant_id=? AND ci.channel_id=? AND ci.external_id=?');$check->execute([(int)$row['local_conversation_id'],$tenantId,(int)$row['id'],$destination]);
                if($row['type']!=='whatsapp'||$destination===''||!$check->fetchColumn())throw new ChannelDispatchException('El destinatario original de la API ya no está asociado a esta conversación.');
                $row['destination']=$destination;
                unset($payload['api_destination']);
            }
            $record=function(array $response,?int $attachmentIndex=null)use($row,$messageId,&$accepted){$accepted++;$external=$this->providerId($response);if($external==='')throw new ChannelDispatchException('El proveedor no devolvió un identificador de mensaje.','uncertain');$this->rememberReceipt($row,$messageId,$external,(string)$row['destination'],$attachmentIndex);};
            $official=$row['type']==='whatsapp'&&in_array(ChannelSecurity::mode($row),['meta_cloud','meta_coexistence'],true);
            if($row['type']==='messenger'&&InboxMessageTrace::window($this->pdo,$tenantId,(int)$row['local_conversation_id'],'messenger')['state']!=='open'){
                throw new ChannelDispatchException('Messenger requiere una interacción reciente confirmada.');
            }
            if($official&&($payload['kind']??'')!=='template'
                &&InboxMessageTrace::window($this->pdo,$tenantId,(int)$row['local_conversation_id'])['state']==='closed'){
                throw new ChannelDispatchException('La ventana de atención cerró. Usa una plantilla aprobada.');
            }
            // Persist the authorized dispatch before any provider I/O. Subsequent holds cancel only unsent work.
            $this->pdo->commit();
            if($payload&&($payload['kind']??'')!=='api_send'){$record($this->sendStructured($row,(string)$row['destination'],$payload,$messageId));}
            else {
                $ref=$this->pdo->prepare('SELECT quoted_provider_id FROM inbox_message_trace WHERE tenant_id=? AND message_id=?');
                $ref->execute([$tenantId,$messageId]);
                $quote=$official?(string)$ref->fetchColumn():'';
                $row['adapt_text']=($payload['kind']??'')!=='api_send'&&$row['origin']!=='api';
                $this->sendParts($row,(string)$row['destination'],(string)($row['body']??''),$media,$record,$quote);
            }
            $state='sent';$detail='Mensaje aceptado por el proveedor.';
        }catch(Throwable $e){$state=$e instanceof ChannelDispatchException?$e->deliveryState:'uncertain';$detail=$e instanceof ChannelDispatchException?$e->getMessage():'Resultado del proveedor no verificable.';$retry=$e instanceof ChannelDispatchException?$e->retryAfter:60;if($accepted>0){$state='partial';$detail='El proveedor aceptó parte del mensaje. No se reenviará automáticamente.';}elseif($state==='retrying'&&$attempts>=5){$state='failed';$detail='Se agotaron los reintentos de envío.';}}
        if($this->pdo->inTransaction())$this->pdo->commit();
        $this->pdo->prepare("UPDATE channel_outbox SET state=?,last_error=?,next_attempt_at=DATE_ADD(NOW(),INTERVAL ? SECOND),claimed_at=NULL WHERE message_id=? AND tenant_id=?")->execute([$state,$state==='sent'?null:mb_substr($detail,0,500),max($retry,min(900,30*(2**$attempts))),$messageId,$tenantId]);
        // Do not regress a status which a webhook has already advanced.
        $this->pdo->prepare("UPDATE messages SET status=? WHERE id=? AND tenant_id=? AND COALESCE(status,'') NOT IN ('delivered','read')")->execute([$state,$messageId,$tenantId]);
        if(in_array($state,['sent','failed'],true))InboxMessageTrace::delivery($this->pdo,$tenantId,$messageId,$state);
        if($state==='sent')$this->aggregateReceipts($tenantId,$messageId);
        $msg=zynkoRealtimeMessage($this->pdo,$tenantId,$messageId);if($msg)zynkoRealtimePublishSafe($this->pdo,$tenantId,'message.status',['conversation_id'=>(int)$msg['conversation_id'],'message_id'=>$messageId,'message'=>$msg],'message',(string)$messageId);
        return [in_array($state,['sent','retrying'],true),$detail,['delivery_state'=>$state]];
    }
    public function processQueue(int $limit=30): array
    {
        $limit=max(1,min(100,$limit));$this->pdo->exec("UPDATE channel_outbox o JOIN messages m ON m.id=o.message_id AND m.tenant_id=o.tenant_id SET o.state='uncertain',o.last_error='Proceso interrumpido; revisar antes de reenviar.',m.status=IF(m.status IN ('delivered','read','sent'),m.status,'uncertain') WHERE o.state='sending' AND o.claimed_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
        $q=$this->pdo->query("SELECT tenant_id,message_id FROM channel_outbox WHERE state IN ('queued','retrying') AND next_attempt_at<=NOW() ORDER BY next_attempt_at,message_id LIMIT $limit");$stats=[];foreach($q->fetchAll() as $r){$x=$this->dispatchQueued((int)$r['tenant_id'],(int)$r['message_id']);$s=$x[2]['delivery_state']??'failed';$stats[$s]=($stats[$s]??0)+1;}return $stats;
    }
    private function providerId(array $r): string {return (string)($r['messages'][0]['id']??$r['message_id']??$r['result']['message_id']??$r['data']['dm_event_id']??'');}
    private function receiptKey(array $ch,string $id,string $destination): string {return hash('sha256',$id.(($ch['type']??'')==='telegram'?'|'.$destination:''));}
    private function rememberReceipt(array $ch,int $mid,string $id,string $destination,?int $attachmentIndex=null): void
    {
        $key=$this->receiptKey($ch,$id,$destination);$tid=(int)$ch['tenant_id'];$cid=(int)$ch['id'];
        $this->pdo->prepare("INSERT INTO channel_message_receipts(channel_id,tenant_id,provider_key,provider_id,destination,message_id,attachment_index) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE provider_id=VALUES(provider_id)")->execute([$cid,$tid,$key,$id,$destination,$mid,$attachmentIndex]);
        $p=$this->pdo->prepare('SELECT delivery_status FROM channel_pending_status WHERE tenant_id=? AND channel_id=? AND provider_key=?');$p->execute([$tid,$cid,$key]);if($st=$p->fetchColumn())$this->applyStatus($ch,$id,(string)$st,$destination);
    }
    public function registerBusinessEcho(array $channel,int $message,string $providerId,string $destination,int $timestamp): void
    {
        InboxMessageTrace::delivery($this->pdo,(int)$channel['tenant_id'],$message,'sent',$timestamp);
        $this->rememberReceipt($channel,$message,$providerId,$destination);
    }
    public function applyStatus(array $ch,string $id,string $status,string $destination='',int $errorCode=0,int $timestamp=0): void
    {
        if($id===''||!in_array($status,['sent','delivered','read','failed'],true))return;$tid=(int)$ch['tenant_id'];$cid=(int)$ch['id'];$key=$this->receiptKey($ch,$id,$destination);
        $q=$this->pdo->prepare('SELECT message_id,delivery_status FROM channel_message_receipts WHERE tenant_id=? AND channel_id=? AND provider_key=?');$q->execute([$tid,$cid,$key]);$r=$q->fetch();
        if(!$r){$p=$this->pdo->prepare('SELECT delivery_status FROM channel_pending_status WHERE tenant_id=? AND channel_id=? AND provider_key=?');$p->execute([$tid,$cid,$key]);$status=ChannelSecurity::nextStatus((string)($p->fetchColumn()?:''),$status);$this->pdo->prepare('INSERT INTO channel_pending_status(channel_id,tenant_id,provider_key,delivery_status) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE delivery_status=VALUES(delivery_status)')->execute([$cid,$tid,$key,$status]);return;}
        if($timestamp>0 || $status!==$r['delivery_status'])InboxMessageTrace::delivery($this->pdo,$tid,(int)$r['message_id'],$status,$timestamp);
        $old=(string)$r['delivery_status'];$next=ChannelSecurity::nextStatus($old,$status);$this->pdo->prepare('UPDATE channel_message_receipts SET delivery_status=? WHERE tenant_id=? AND channel_id=? AND provider_key=? AND delivery_status=?')->execute([$next,$tid,$cid,$key,$old]);$this->pdo->prepare('DELETE FROM channel_pending_status WHERE tenant_id=? AND channel_id=? AND provider_key=?')->execute([$tid,$cid,$key]);if($next==='failed'&&$errorCode>0){$detail=match($errorCode){131030=>'Destinatario no autorizado en la lista de prueba.',131047=>'Ventana de atención cerrada. Use una plantilla aprobada.',131026=>'Mensaje no entregable.',default=>'El proveedor reportó un fallo de entrega.'};$this->pdo->prepare('UPDATE channel_outbox SET last_error=? WHERE tenant_id=? AND channel_id=? AND message_id=?')->execute(['Meta '.$errorCode.': '.$detail,$tid,$cid,(int)$r['message_id']]);}$this->aggregateReceipts($tid,(int)$r['message_id']);
    }
    public function applyWatermark(array $ch,string $destination,int $watermark,string $status): void
    {
        if(($ch['type']??'')!=='messenger'||$destination===''||$watermark<1000000000000||!in_array($status,['read','delivered'],true))return;
        $at=gmdate('Y-m-d H:i:s',intdiv($watermark,1000));
        $q=$this->pdo->prepare("SELECT r.provider_id FROM channel_message_receipts r
            JOIN inbox_message_trace t ON r.message_id=t.message_id AND r.tenant_id=t.tenant_id
            WHERE r.tenant_id=? AND r.channel_id=? AND r.destination=? AND t.sent_utc<=? AND r.delivery_status IN ('sent','delivered')");$q->execute([(int)$ch['tenant_id'],(int)$ch['id'],$destination,$at]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$this->applyStatus($ch,(string)$id,$status,$destination);
    }
    private function aggregateReceipts(int $tid,int $mid): void
    {
        $q=$this->pdo->prepare('SELECT delivery_status FROM channel_message_receipts WHERE tenant_id=? AND message_id=?');$q->execute([$tid,$mid]);$states=$q->fetchAll(PDO::FETCH_COLUMN);if(!$states)return;
        $q=$this->pdo->prepare("SELECT 1 FROM messages m
            LEFT JOIN channel_outbox o ON o.tenant_id=m.tenant_id AND o.message_id=m.id
            LEFT JOIN inbox_message_trace t ON t.tenant_id=m.tenant_id AND t.message_id=m.id
            WHERE m.tenant_id=? AND m.id=? AND m.direction='out'
              AND (o.state='sent' OR (o.message_id IS NULL AND t.origin IN ('whatsapp_business','messenger_echo','instagram_echo')))");
        $q->execute([$tid,$mid]);if(!$q->fetchColumn())return;
        $status=in_array('failed',$states,true)?(count(array_unique($states))===1?'failed':'partial'):(count(array_filter($states,fn($v)=>$v==='read'))===count($states)?'read':(count(array_filter($states,fn($v)=>in_array($v,['delivered','read'],true)))===count($states)?'delivered':'sent'));
        $this->pdo->prepare('UPDATE messages SET status=? WHERE tenant_id=? AND id=?')->execute([$status,$tid,$mid]);$m=zynkoRealtimeMessage($this->pdo,$tid,$mid);if($m)zynkoRealtimePublishSafe($this->pdo,$tid,'message.status',['conversation_id'=>(int)$m['conversation_id'],'message_id'=>$mid,'message'=>$m],'message',(string)$mid);
    }
    public function isOwnEcho(array $channel,string $id,string $destination=''): bool
    {
        $q=$this->pdo->prepare('SELECT 1 FROM channel_message_receipts WHERE tenant_id=? AND channel_id=? AND provider_key=?');$q->execute([(int)$channel['tenant_id'],(int)$channel['id'],$this->receiptKey($channel,$id,$destination)]);return (bool)$q->fetchColumn();
    }
    private function requireConnected(array $ch): void
    {
        if(!empty(ChannelSecurity::settings($ch)['phone_conflict']))throw new ChannelDispatchException('Existe un conflicto de titularidad del número.');
        if(($ch['status']??'')!=='connected')throw new ChannelDispatchException('El canal no está conectado.');
        $q=$this->pdo->prepare('SELECT status FROM tenants WHERE id=?');$q->execute([(int)$ch['tenant_id']]);if(in_array((string)$q->fetchColumn(),['suspended','closed'],true))throw new ChannelDispatchException('La empresa no está habilitada.');
        if(!zynkoPlanAllowsChannel(zynkoPlanContext($this->pdo,(int)$ch['tenant_id']),(string)$ch['type']))throw new ChannelDispatchException('Canal no incluido en el plan activo.');
        if(ChannelSecurity::tokenExpired($ch)){$this->markWarning($ch);throw new ChannelDispatchException('La autorización venció. Vuelva a vincular o renovar el canal.');}
    }
    private function markWarning(array $ch): void {$this->pdo->prepare("UPDATE channels SET status='warning' WHERE id=? AND tenant_id=? AND status='connected'")->execute([(int)$ch['id'],(int)$ch['tenant_id']]);}
    private function sendStructured(array $ch,string $to,array $data,int $messageId): array
    {
        $this->requireConnected($ch);$p=ChannelStructuredMessage::build($ch,$data);$kind=$p['kind'];$token=$this->token($ch);if($to===''||$token==='')throw new ChannelDispatchException('Destino o autorización no disponible.');
        if($kind==='template')return $this->sendApprovedTemplate($ch,$p['template_id'],$to,$p['values'],$messageId);
        if($ch['type']==='telegram'){$r=$this->http('POST','https://api.telegram.org/bot'.$token.'/sendLocation',['chat_id'=>$to,'latitude'=>$p['latitude'],'longitude'=>$p['longitude']]);$this->check($ch,$r);if(empty($r['json']['ok']))throw new ChannelDispatchException('Telegram no confirmó el envío.');return $r['json'];}
        $wa=['messaging_product'=>'whatsapp','to'=>$to];if($kind==='location'){$wa['type']='location';$wa['location']=['latitude'=>$p['latitude'],'longitude'=>$p['longitude']];}elseif($kind==='contacts'){
            $wa['type']='contacts';
            $wa['contacts']=[['name'=>['formatted_name'=>$p['name'],'first_name'=>$p['name']],
                'phones'=>[['phone'=>$p['phone'],'type'=>'OTHER']]]];
        }else{$buttons=[];foreach($p['buttons'] as $i=>$label)$buttons[]=['type'=>'reply','reply'=>['id'=>'z_'.$messageId.'_'.($i+1),'title'=>$label]];$wa['type']='interactive';$wa['interactive']=['type'=>'button','body'=>['text'=>$p['body']],'action'=>['buttons'=>$buttons]];}
        $r=$this->sendWhatsApp($ch,$wa,$token);$this->check($ch,$r);return $r['json'];
    }
    private function sendParts(array $ch,string $to,string $body,array $media,?callable $accepted=null,string $quote=''): array
    {
        $type=(string)$ch['type'];if($type==='x'){require_once __DIR__.'/ChannelXOAuth.php';if(ChannelSecurity::enabled($this->env,'X_DM_ENABLED'))$ch=(new ChannelXOAuth($this->pdo,$this->root))->refresh($ch);}$this->requireConnected($ch);$s=ChannelSecurity::settings($ch);$mode=ChannelSecurity::mode($ch);$responses=[];
        if(trim($to)==='')throw new ChannelDispatchException('Destino no disponible.');
        if($media&&$type==='x')throw new ChannelDispatchException('Este conector aún no admite adjuntos.');
        $files=[];foreach($media as $f){$files[]=$this->localAttachment($ch,$f);} // validate all before sending any part
        $emit=function(array $response,?int $index=null)use(&$responses,$accepted){$responses[]=$response;if($accepted)$accepted($response,$index);};
        if(trim($body)!=='')$emit($this->sendPart($ch,$s,$mode,$to,$body,null,$quote));
        foreach($files as $index=>$f)$emit($this->sendPart($ch,$s,$mode,$to,'',$f,$responses?'':$quote),$index);
        if(!$responses)throw new ChannelDispatchException('Escribe un mensaje o adjunta un archivo.');return $responses;
    }
    /** A remote media link is passed to Meta; ZYNKO never downloads an arbitrary URL. */
    public static function validPublicMediaUrl(string $url): bool
    {
        if(strlen($url)>2048||preg_match('/[\x00-\x20\x7f]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))return false;
        $p=parse_url($url);if(!$p||strtolower($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||isset($p['port'])&&(int)$p['port']!==443)return false;
        $host=strtolower(trim((string)($p['host']??''),'[]'));
        if(filter_var($host,FILTER_VALIDATE_IP))return (bool)filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE);
        if(!str_contains($host,'.')||preg_match('/(?:^|\.)(localhost|local|internal|test|invalid|onion|home|lan)$/D',$host)||preg_match('/^[0-9.]+$/D',$host))return false;
        return (bool)filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME);
    }
    private function localAttachment(array $ch,array $f): array
    {
        $url=(string)($f['url']??'');$tid=(int)$ch['tenant_id'];
        if(!empty($f['remote'])){
            if(($ch['type']??'')!=='whatsapp'||!in_array(ChannelSecurity::mode($ch),['meta_cloud','meta_coexistence'],true)||!self::validPublicMediaUrl($url))throw new ChannelDispatchException('URL de adjunto no admitida para este canal.');
            $mime=(string)($f['mime']??'');$types=['image/jpeg'=>'image','image/png'=>'image','video/mp4'=>'video','audio/mpeg'=>'audio','audio/ogg'=>'audio','application/pdf'=>'document','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'document'];
            if(!isset($types[$mime]))throw new ChannelDispatchException('Formato de adjunto no admitido.');
            return ['remote'=>true,'url'=>$url,'mime'=>$mime,'name'=>basename((string)($f['name']??'archivo')),'type'=>$types[$mime]];
        }
        $path=ConversationAttachment::path($this->root,$url,$tid);
        if(!$path||filesize($path)>10*1024*1024)throw new ChannelDispatchException('Adjunto no disponible o superior a 10 MB.');
        require_once __DIR__.'/../Support/InboxSendMedia.php';
        $mime=InboxSendMedia::mime($path);if($mime==='application/octet-stream'&&!class_exists('finfo'))throw new ChannelDispatchException('Habilite la extensión PHP Fileinfo para verificar este adjunto.');$type=str_starts_with($mime,'image/')?'image':(str_starts_with($mime,'audio/')?'audio':(str_starts_with($mime,'video/')?'video':'document'));
        return ['path'=>$path,'mime'=>$mime,'name'=>basename((string)($f['name']??basename($path))),'type'=>$type,'url'=>$url,'voice'=>$mime==='audio/ogg'&&!empty($f['voice'])];
    }
    private function sendWhatsApp(array $channel, #[\SensitiveParameter] array $payload, #[\SensitiveParameter] string $token,int $timeout=45): array
    {
        $phone = ChannelSecurity::asset($channel);
        $url = $this->graph().'/'.rawurlencode($phone).'/messages';
        if (ChannelSecurity::mode($channel) !== 'meta_coexistence') {
            return $this->http('POST',$url,$payload,$this->auth($token),timeout:$timeout);
        }
        if (str_starts_with((string)($payload['to']??''),'bsuid:')) {
            $payload['recipient']=substr($payload['to'],6);
            $payload['recipient_type']='individual';
            unset($payload['to']);
        }
        return $this->withCoexistenceSendLock($phone,fn()=>$this->http('POST',$url,$payload,$this->auth($token)));
    }

    private function withCoexistenceSendLock(string $phone,callable $send): array
    {
        $key = 'zynko_coex_'.substr(hash('sha256',$phone),0,40);
        $lock = $this->pdo->prepare('SELECT GET_LOCK(?,2)');
        $lock->execute([$key]);
        if ((int)$lock->fetchColumn() !== 1) {
            throw new ChannelDispatchException('La línea de Coexistence alcanzó su ritmo de envío.','retrying',1);
        }
        try {
            return $send();
        } finally {
            // Pace requests from every local sender of this number, including retries and templates.
            usleep(50000);
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
        }
    }

    private function sendPart(array $ch,array $s,string $mode,string $to,string $text,?array $f,string $quote=''): array
    {
        $type=(string)$ch['type'];$token=$this->token($ch);if($token==='')throw new ChannelDispatchException('Falta autorización del proveedor.');
        $entities=[];
        if(!$f&&!empty($ch['adapt_text'])){
            require_once __DIR__.'/../Support/MessageFormat.php';
            if($type==='telegram')[$text,$entities]=MessageFormat::telegram($text);
            else $text=MessageFormat::encode($text,$type);
        }
        if($type==='whatsapp'&&$mode==='qr_bridge'){$base=$this->bridgeBase($ch);$payload=['to'=>$to,'text'=>$text];if($f)$payload['attachment']=['name'=>$f['name'],'mime'=>$f['mime'],'type'=>$f['type'],'data'=>base64_encode(file_get_contents($f['path']))];$r=$this->http('POST',$base.'/api/sessions/'.rawurlencode((string)$s['session_id']).'/send',$payload,$this->bridgeHeaders($ch));$this->check($ch,$r);if(empty($r['json']['ok']))throw new ChannelDispatchException('El bridge no confirmó el envío.','uncertain');return $r['json'];}
        if($type==='whatsapp'){$phone=ChannelSecurity::asset($ch);if($phone==='')throw new ChannelDispatchException('Falta Phone Number ID.');$p=['messaging_product'=>'whatsapp','to'=>$to,'type'=>'text','text'=>['body'=>$text]];if($f){if(!empty($f['remote'])){$reference=['link'=>$f['url']];}else{$up=$this->http('POST',$this->graph().'/'.rawurlencode($phone).'/media',['messaging_product'=>'whatsapp','file'=>new CURLFile($f['path'],$f['mime'],$f['name'])],$this->auth($token),true);$this->check($ch,$up,false);$id=$up['json']['id']??'';if($id==='')throw new ChannelDispatchException('Meta no devolvió el ID del adjunto.');$reference=['id'=>$id];}$p=['messaging_product'=>'whatsapp','to'=>$to,'type'=>$f['type'],$f['type']=>$reference];if($f['type']==='document')$p['document']['filename']=$f['name'];if(!empty($f['voice']))$p['audio']['voice']=true;}if($quote!=='')$p['context']=['message_id'=>$quote];$r=$this->sendWhatsApp($ch,$p,$token);$this->check($ch,$r);return $r['json'];}
        if(in_array($type,['messenger','instagram'],true)){$page=ChannelSecurity::asset($ch);if($page==='')throw new ChannelDispatchException('Falta ID de página/cuenta.');$msg=['text'=>$text];
        if($f&&$type==='instagram'){
            $format=$f['type']==='document'?'file':$f['type'];
            $extension=(InboxSendMedia::instagramFormats()[$f['type']]??[])[$f['mime']]??null;
            if($mode!=='instagram'||!$extension||($format==='image'&&filesize($f['path'])>8*1000*1000))
                throw new ChannelDispatchException('Adjunto no admitido por Instagram para esta conexión.');
            $name=preg_replace('/[^A-Za-z0-9_-]/','_',pathinfo($f['name'],PATHINFO_FILENAME));
            $payload=['recipient'=>json_encode(['id'=>$to],JSON_THROW_ON_ERROR),
                'message'=>json_encode(['attachment'=>['type'=>$format]],JSON_THROW_ON_ERROR),
                'filedata'=>new CURLFile($f['path'],$f['mime'],($name?:'archivo').'.'.$extension)];
            $page=$this->instagramAttachmentPage($ch,$page,$token);
            $reply=$this->http('POST',$this->graph().'/'.rawurlencode($page).'/messages',$payload,$this->auth($token),true);
            $this->check($ch,$reply);
            if(empty($reply['json']['message_id']))throw new ChannelDispatchException('Instagram no confirmó el adjunto.','uncertain');
            return $reply['json'];
        }
        if($f){
            $attachmentType=$f['type']==='document'?'file':$f['type'];
            $upload=$this->http('POST',$this->graph().'/'.rawurlencode($page).'/message_attachments',[
                'message'=>json_encode(['attachment'=>['type'=>$attachmentType,'payload'=>['is_reusable'=>true]]],JSON_THROW_ON_ERROR),
                'filedata'=>new CURLFile($f['path'],$f['mime'],$f['name'])
            ],$this->auth($token),true);
            $this->check($ch,$upload,false);
            $attachmentId=(string)($upload['json']['attachment_id']??'');
            if($attachmentId==='')throw new ChannelDispatchException('Meta no devolvió el ID del adjunto.');
            $msg=['attachment'=>['type'=>$attachmentType,'payload'=>['attachment_id'=>$attachmentId]]];
        }
            $p=['recipient'=>['id'=>$to],'message'=>$msg];if($type==='messenger')$p['messaging_type']='RESPONSE';$r=$this->http('POST',$this->graph().'/'.rawurlencode($page).'/messages',$p,$this->auth($token));$this->check($ch,$r);return $r['json'];}
        if($type==='telegram'){$method='sendMessage';$p=['chat_id'=>$to,'text'=>$text];if($entities)$p['entities']=$entities;if($f){$field=['image'=>'photo','audio'=>'audio','video'=>'video','document'=>'document'][$f['type']];$method='send'.ucfirst($field);$p=['chat_id'=>$to,$field=>new CURLFile($f['path'],$f['mime'],$f['name'])];}$r=$this->http('POST','https://api.telegram.org/bot'.$token.'/'.$method,$p,[],(bool)$f);$this->check($ch,$r);if(empty($r['json']['ok']))throw new ChannelDispatchException('Telegram no confirmó el envío.');return $r['json'];}
        if($type==='x'){$r=$this->http('POST','https://api.x.com/2/dm_conversations/with/'.rawurlencode($to).'/messages',['text'=>$text],$this->auth($token));$this->check($ch,$r);return $r['json'];}
        throw new ChannelDispatchException('Este canal no tiene un despachador autorizado.');
    }

    private function instagramAttachmentPage(array $channel,string $asset,#[\SensitiveParameter] string $token): string
    {
        $key=hash('sha256',$asset."\0".$token);
        if(isset($this->instagramPages[$key]))return $this->instagramPages[$key];
        $reply=$this->http('GET',$this->graph().'/me?fields=id,instagram_business_account%7Bid%7D',null,$this->auth($token));
        $this->check($channel,$reply,false);
        $page=(string)($reply['json']['id']??'');
        $instagram=(string)($reply['json']['instagram_business_account']['id']??'');
        if(!ctype_digit($page)||!ctype_digit($instagram)||!in_array($asset,[$page,$instagram],true))
            throw new ChannelDispatchException('La página autorizada no coincide con la cuenta de Instagram vinculada. Revise el token de página.');
        return $this->instagramPages[$key]=$page;
    }
    public function replyToInstagramComment(array $ch,string $commentId,string $text): array
    {
        $this->requireConnected($ch);if(($ch['type']??'')!=='instagram'||!preg_match('/^[0-9]+$/D',$commentId))throw new ChannelDispatchException('Comentario inválido.');
        $r=$this->http('POST',$this->graph().'/'.rawurlencode(ChannelSecurity::asset($ch)).'/messages',['recipient'=>['comment_id'=>$commentId],'message'=>['text'=>$text]],$this->auth($this->token($ch)));$this->check($ch,$r);return $r['json'];
    }
    public function qrStart(array $channel): array
    {
        try{if(ChannelSecurity::mode($channel)!=='qr_bridge')return [false,'Este canal no usa WhatsApp por QR.',[]];$base=$this->bridgeBase($channel);$s=ChannelSecurity::settings($channel);$r=$this->http('POST',$base.'/api/sessions/'.rawurlencode($s['session_id']).'/start',[],$this->bridgeHeaders($channel));$ok=$r['status']===200&&!empty($r['json']['ok']);return [$ok,$ok?'Sesión iniciada.':'No fue posible iniciar la sesión.',$r['json']];}catch(Throwable $e){return [false,$e instanceof ChannelDispatchException?$e->getMessage():'Bridge no disponible.',[]];}
    }
    public function qrPair(array $channel,string $phone): array
    {
        if(ChannelSecurity::mode($channel)!=='qr_bridge')throw new ChannelDispatchException('El canal no pertenece al bridge QR.');$phone=ChannelIdentity::phone($phone);if($phone==='')throw new ChannelDispatchException('Introduzca el número internacional completo.');
        $s=ChannelSecurity::settings($channel);$r=$this->http('POST',$this->bridgeBase($channel).'/api/sessions/'.rawurlencode((string)$s['session_id']).'/pair',['phone'=>$phone],$this->bridgeHeaders($channel));$this->check($channel,$r,false);$code=(string)($r['json']['code']??'');if(!preg_match('/^[A-Z0-9-]{6,16}$/D',$code))throw new ChannelDispatchException('El bridge aún no devolvió un código de vinculación.');return ['code'=>$code];
    }
    public function qrUnlink(array $channel): bool
    {
        if(ChannelSecurity::mode($channel)!=='qr_bridge')throw new ChannelDispatchException('El canal no pertenece al bridge QR.');$s=ChannelSecurity::settings($channel);$r=$this->http('DELETE',$this->bridgeBase($channel).'/api/sessions/'.rawurlencode((string)$s['session_id']),null,$this->bridgeHeaders($channel));$this->check($channel,$r,false);return !empty($r['json']['ok']);
    }
    public function dispatchWhatsAppCampaign(array $ch,string $to,string $body,?string $templateName=null,string $language='es'): array
    {
        try{$this->requireConnected($ch);if(ChannelSecurity::mode($ch)==='qr_bridge'||!$templateName)return $this->dispatch($ch,$to,$body);$r=$this->sendWhatsApp($ch,['messaging_product'=>'whatsapp','to'=>$to,'type'=>'template','template'=>['name'=>trim($templateName),'language'=>['code'=>$language]]],$this->token($ch));$this->check($ch,$r);return [true,'Plantilla aceptada por Meta.',$r['json']];}catch(Throwable $e){return [false,$e instanceof ChannelDispatchException?$e->getMessage():'No se pudo verificar el envío.',['delivery_state'=>$e instanceof ChannelDispatchException?$e->deliveryState:'uncertain']];}
    }
    public function validate(array $ch): array
    {
        try{$type=(string)$ch['type'];$s=ChannelSecurity::settings($ch);$mode=ChannelSecurity::mode($ch);$token=$this->token($ch);if($token==='')throw new ChannelDispatchException('Falta token de acceso.');if(ChannelSecurity::tokenExpired($ch))return [false,'Autorización vencida.'];
            if($mode==='qr_bridge'){$r=$this->qrStart($ch);return [$r[0]&&!empty($r[2]['connected']),$r[0]?'Estado real consultado.':$r[1],$r[2]];}
            if($type==='telegram'){$r=$this->http('GET','https://api.telegram.org/bot'.$token.'/getMe');$this->check($ch,$r,false);if(empty($r['json']['ok']))return [false,'Telegram no validó el bot.'];return [true,'Telegram validado.',$r['json']['result']??[]];}
            if($type==='x'){$r=$this->http('GET','https://api.x.com/2/users/me',null,$this->auth($token));$this->check($ch,$r,false);return [!empty($r['json']['data']['id'])&&ChannelSecurity::asset($ch)===(string)($r['json']['data']['id']??''),'Identidad X consultada.',$r['json']['data']??[]];}
            if($mode==='meta_coexistence'&&($s['verified_phone']??'')==='50489136844'){
                require_once __DIR__.'/../Support/MetaCoexistence.php';
                $app=(string)($this->env['META_APP_ID']??'');
                $secret=ChannelSecurity::metaSecret($ch,$this->env);
                if($app===''||$secret==='')return [false,'Falta la configuración oficial de Meta.'];
                $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$secret)];
                $graph=function(string $path,array $args,string $bearer)use($ch):array{
                    $response=$this->http('GET',$this->graph().'/'.$path.'?'.http_build_query($args,'','&',PHP_QUERY_RFC3986),null,$this->auth($bearer));
                    $this->check($ch,$response,false);
                    return $response['json'];
                };
                $phone=ChannelSecurity::asset($ch);$waba=$this->waba($ch);
                $asset=MetaCoexistence::findAuthorizedPhone($graph,$waba,$phone,$token,$proof);
                MetaCoexistence::validateAssets($graph,$app,$secret,$token,$phone,$waba,$proof);
                if(!MetaCoexistence::webhookSubscribed($graph,$app,$waba,$token,$proof))return [false,'La app no está suscrita al webhook de la cuenta.'];
                return [true,'Coexistence y suscripción verificadas.',$asset];
            }
            if(in_array($type,['whatsapp','messenger','instagram'],true)){$asset=ChannelSecurity::asset($ch);if($asset==='')return [false,'Falta el identificador del activo.'];$fields=$type==='whatsapp'?'id,display_phone_number,verified_name':'id';$r=$this->http('GET',$this->graph().'/'.rawurlencode($asset).'?fields='.$fields,null,$this->auth($token));$this->check($ch,$r,false);return (string)($r['json']['id']??'')===$asset ? [true,'Identidad de Meta validada.',$r['json']] : [false,'El proveedor devolvió un activo distinto. Revise el identificador y el token.'];}
            return [false,'No hay validación remota para este canal.'];
        }catch(Throwable $e){return [false,$e instanceof ChannelDispatchException?$e->getMessage():'No se pudo validar la autorización.'];}
    }
    public static function supportsTemplateCatalog(array $ch): bool
    {
        if(($ch['type']??'')!=='whatsapp'||($ch['status']??'')!=='connected'
            ||!in_array(ChannelSecurity::mode($ch),['meta_cloud','meta_coexistence'],true)
            ||empty($ch['token_ciphertext']))return false;
        try {self::waba($ch); return true;} catch(ChannelDispatchException) {return false;}
    }

    public function templates(array $ch,string $after=''): array
    {
        $waba=$this->waba($ch);$params=['fields'=>'id,name,status,category,language,components','limit'=>50];if($after!=='')$params['after']=$after;
        $r=$this->http('GET',$this->graph().'/'.$waba.'/message_templates?'.http_build_query($params),null,$this->auth($this->token($ch)));$this->check($ch,$r,false);return ['templates'=>$r['json']['data']??[],'after'=>!empty($r['json']['paging']['next'])?(string)($r['json']['paging']['cursors']['after']??''):''];
    }
    public function createTemplate(array $ch,string $name,string $language,string $category,string $body,array $examples=[],string $header='',string $footer='',array $buttons=[]): array
    {
        if(!preg_match('/^[a-z0-9_]{1,128}$/D',$name)||!preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D',$language)||!in_array($category,['UTILITY','MARKETING'],true))throw new ChannelDispatchException('Datos de plantilla inválidos.');
        $components=ChannelTemplateComponents::build($body,$examples,$header,$footer,$buttons);
        $r=$this->http('POST',$this->graph().'/'.$this->waba($ch).'/message_templates',['name'=>$name,'language'=>$language,'category'=>$category,'components'=>$components],$this->auth($this->token($ch)));$this->check($ch,$r);return $r['json'];
    }
    /** Lookup only via the tenant's WABA; prevents ID-based cross-account edit/delete. */
    public function ownedTemplate(array $ch,string $id): array
    {
        if(!preg_match('/^[0-9]{1,30}$/D',$id))throw new ChannelDispatchException('Plantilla inválida.');$cursor='';$seen=[];
        for($page=0;$page<200;$page++){$rows=$this->templates($ch,$cursor);foreach($rows['templates'] as $t){if((string)($t['id']??'')===$id)return $t;}$cursor=(string)($rows['after']??'');if($cursor===''||isset($seen[$cursor]))break;$seen[$cursor]=true;}
        throw new ChannelDispatchException('La plantilla no pertenece a la cuenta autorizada o no se encontró.');
    }
    public function updateTemplate(array $ch,string $id,string $category,string $body,array $examples=[],string $header='',string $footer='',array $buttons=[]): array
    {
        $old=$this->ownedTemplate($ch,$id);if(!in_array($category,['UTILITY','MARKETING'],true)||!in_array((string)($old['category']??''),['UTILITY','MARKETING'],true))throw new ChannelDispatchException('Categoría no disponible en el editor.');
        foreach($old['components']??[] as $c){$type=(string)($c['type']??'');if(!in_array($type,['HEADER','BODY','FOOTER','BUTTONS'],true)||($type==='HEADER'&&(($c['format']??'')!=='TEXT'||ChannelTemplateComponents::variables((string)($c['text']??'')))))throw new ChannelDispatchException('Edite componentes especiales desde Meta.');foreach($c['buttons']??[] as $b)if(!in_array($b['type']??'',['QUICK_REPLY','URL','PHONE_NUMBER'],true)||str_contains((string)($b['url']??''),'{{'))throw new ChannelDispatchException('Edite botones especiales desde Meta.');}
        $components=ChannelTemplateComponents::build($body,$examples,$header,$footer,$buttons);
        $r=$this->http('POST',$this->graph().'/'.$id,['category'=>$category,'components'=>$components],$this->auth($this->token($ch)));$this->check($ch,$r);return $r['json'];
    }
    public function deleteTemplate(array $ch,string $id): array
    {
        $old=$this->ownedTemplate($ch,$id);$name=(string)($old['name']??'');if($name==='')throw new ChannelDispatchException('No se pudo comprobar el nombre de la plantilla.');
        $r=$this->http('DELETE',$this->graph().'/'.$this->waba($ch).'/message_templates?'.http_build_query(['hsm_id'=>$id,'name'=>$name]),null,$this->auth($this->token($ch)));$this->check($ch,$r);return $r['json'];
    }
    public function sendApprovedTemplate(array $ch,string $id,string $to,array $values,?int $messageId=null): array
    {
        $this->requireConnected($ch);$t=$this->ownedTemplate($ch,$id);if(($t['status']??'')!=='APPROVED')throw new ChannelDispatchException('Meta todavía no ha aprobado la plantilla.');
        if(!preg_match('/^\+?[1-9][0-9]{6,14}$/D',$to))throw new ChannelDispatchException('Número de destino inválido.');
        $p=['name'=>$t['name'],'language'=>['code'=>$t['language']]];$components=ChannelTemplateComponents::forSend($t,$values);if($components)$p['components']=$components;
        if($messageId!==null){
            InboxMessageTrace::record($this->pdo,(int)$ch['tenant_id'],$messageId);
            $this->pdo->prepare('UPDATE inbox_message_trace SET template_name=? WHERE tenant_id=? AND message_id=?')
                ->execute([$t['name'],(int)$ch['tenant_id'],$messageId]);
        }
        $r=$this->sendWhatsApp($ch,['messaging_product'=>'whatsapp','to'=>ltrim($to,'+'),'type'=>'template','template'=>$p],$this->token($ch));$this->check($ch,$r);return $r['json'];
    }

    public function sendAccountAuthentication(array $channel,string $templateId,string $name,string $phone,#[\SensitiveParameter] string $code): void
    {
        $this->requireConnected($channel);
        if(ChannelSecurity::mode($channel)!=='meta_cloud'||!preg_match('/^[1-9][0-9]{6,14}$/D',$phone)
            ||!preg_match('/^[0-9]{6}$/D',$code))throw new ChannelDispatchException('Configuración de autenticación no válida.');
        $params=['name'=>$name,'fields'=>'id,name,status,category,language,components','limit'=>50];
        $token=$this->token($channel);
        $lookup=$this->http('GET',$this->graph().'/'.$this->waba($channel).'/message_templates?'.http_build_query($params),null,$this->auth($token),timeout:8);
        $this->check($channel,$lookup,false);
        $template=[];
        foreach($lookup['json']['data']??[] as $entry){
            if((string)($entry['id']??'')===$templateId&&($entry['name']??'')===$name){$template=$entry;break;}
        }
        $buttons=[];
        foreach($template['components']??[] as $component){
            if(($component['type']??null)==='BUTTONS')$buttons=$component['buttons']??[];
        }
        $button=$buttons[0]??[];
        $copyUrl=(string)($button['url']??'');
        $copyParameters=[];
        if(str_starts_with($copyUrl,'https://www.whatsapp.com/otp/code/?')){
            parse_str((string)parse_url($copyUrl,PHP_URL_QUERY),$copyParameters);
        }
        $copyButton=(($button['type']??null)==='OTP'&&($button['otp_type']??null)==='COPY_CODE')
            ||(($button['type']??null)==='URL'&&($copyParameters['otp_type']??null)==='COPY_CODE'
                &&($copyParameters['code_expiration_minutes']??'5')==='5');
        if(($template['category']??null)!=='AUTHENTICATION'||($template['status']??null)!=='APPROVED'
            ||count($buttons)!==1||!$copyButton)
            throw new ChannelDispatchException('Se requiere una plantilla de autenticación aprobada con botón Copiar código.');
        $parameter=[['type'=>'text','text'=>$code]];
        $result=$this->sendWhatsApp($channel,['messaging_product'=>'whatsapp','to'=>$phone,'type'=>'template','template'=>[
            'name'=>$template['name'],'language'=>['code'=>$template['language']],
            'components'=>[['type'=>'body','parameters'=>$parameter],['type'=>'button','sub_type'=>'url','index'=>'0','parameters'=>$parameter]],
        ]],$token,timeout:8);
        $this->check($channel,$result);
        if(empty($result['json']['messages'][0]['id']))throw new ChannelDispatchException('El proveedor no confirmó la aceptación.');
    }
    public function registerCloud(array $ch,string $pin): array
    {
        if(ChannelSecurity::mode($ch)!=='meta_cloud'||!preg_match('/^\d{6}$/D',$pin))throw new ChannelDispatchException('Solo números Cloud API; PIN de seis dígitos obligatorio.');
        $r=$this->http('POST',$this->graph().'/'.ChannelSecurity::asset($ch).'/register',['messaging_product'=>'whatsapp','pin'=>$pin],$this->auth($this->token($ch)));$this->check($ch,$r);return $r['json'];
    }
    public function telegramWebhookInfo(array $channel): array
    {
        $response=$this->http('GET','https://api.telegram.org/bot'.$this->token($channel).'/getWebhookInfo');
        $this->check($channel,$response,false);
        if(empty($response['json']['ok']))throw new ChannelDispatchException('Telegram no confirmó el estado del webhook.');
        return $response['json']['result']??[];
    }

    public function configureTelegramWebhook(array $ch,string $url,string $secret): bool
    {
        if(($ch['type']??'')!=='telegram'||!preg_match('/^[A-Za-z0-9_-]{1,256}$/D',$secret)||!str_starts_with($url,'https://'))return false;
        $r=$this->http('POST','https://api.telegram.org/bot'.$this->token($ch).'/setWebhook',['url'=>$url,'secret_token'=>$secret,'allowed_updates'=>['message','edited_message']]);$this->check($ch,$r,false);return !empty($r['json']['ok']);
    }
    public function downloadWhatsAppMedia(array $ch,string $id): array
    {
        if(($ch['type']??'')!=='whatsapp'||ChannelSecurity::mode($ch)==='qr_bridge'||!preg_match('/^[0-9]{1,30}$/D',$id))throw new ChannelDispatchException('Adjunto no disponible.');$token=$this->token($ch);$q=$this->http('GET',$this->graph().'/'.$id.'?phone_number_id='.rawurlencode(ChannelSecurity::asset($ch)),null,$this->auth($token));$this->check($ch,$q,false);$url=(string)($q['json']['url']??'');$u=parse_url($url);$host=strtolower((string)($u['host']??''));if(($u['scheme']??'')!=='https'||(!str_ends_with($host,'.fbsbx.com')&&!str_ends_with($host,'.fbcdn.net')&&$host!=='lookaside.fbsbx.com')||isset($u['user'])||isset($u['pass']))throw new ChannelDispatchException('Origen de adjunto inválido.');
        if((int)($q['json']['file_size']??0)>15*1024*1024)throw new ChannelDispatchException('Adjunto superior a 15 MB.');$r=$this->http('GET',$url,null,$this->auth($token),false,15*1024*1024);if($r['status']!==200)throw new ChannelDispatchException('Meta no devolvió el archivo.');return ['bytes'=>$r['body'],'mime'=>(string)($q['json']['mime_type']??'application/octet-stream')];
    }
    public function downloadProviderMedia(array $ch,string $id): array
    {
        $mode=ChannelSecurity::mode($ch);$type=(string)$ch['type'];
        if($type==='whatsapp'&&$mode!=='qr_bridge')return $this->downloadWhatsAppMedia($ch,$id);
        if($type==='whatsapp'&&$mode==='qr_bridge'){
            if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new ChannelDispatchException('Adjunto inválido.');
            $s=ChannelSecurity::settings($ch);$r=$this->http('GET',$this->bridgeBase($ch).'/api/sessions/'.rawurlencode((string)$s['session_id']).'/media/'.$id,null,$this->bridgeHeaders($ch),false,16*1024*1024);
            if($r['status']!==200)throw new ChannelDispatchException('Adjunto no disponible.');$bytes=$r['body'];
        }elseif($type==='telegram'){
            $token=$this->token($ch);$r=$this->http('POST','https://api.telegram.org/bot'.$token.'/getFile',['file_id'=>$id]);$file=(string)($r['json']['result']['file_path']??'');
            if(!preg_match('#^[a-zA-Z0-9_./-]+$#D',$file)||str_contains($file,'..'))throw new ChannelDispatchException('Adjunto no disponible.');
            $r=$this->http('GET','https://api.telegram.org/file/bot'.$token.'/'.$file,null,[],false,16*1024*1024);if($r['status']!==200)throw new ChannelDispatchException('Adjunto no disponible.');$bytes=$r['body'];
        }elseif(in_array($type,['messenger','instagram'],true)){
            if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new ChannelDispatchException('Adjunto inválido.');$tid=(int)$ch['tenant_id'];$cid=(int)$ch['id'];
            $q=$this->pdo->prepare('SELECT source_ciphertext,mime FROM channel_media_assets WHERE tenant_id=? AND channel_id=? AND asset_key=?');$q->execute([$tid,$cid,$id]);$row=$q->fetch();if(!$row)throw new ChannelDispatchException('Adjunto no disponible.');
            $dir=$this->root.'/storage/channel-media/'.$tid.'/'.$cid;$path=$dir.'/'.$id;
            if(is_file($path)&&!is_link($path)&&filesize($path)<=15*1024*1024){$bytes=file_get_contents($path);if($bytes===false)throw new ChannelDispatchException('No se pudo leer el adjunto.');}
            else{$url=ChannelSecurity::secret((string)$row['source_ciphertext'],$this->env);if(!ChannelSecurity::metaMediaUrl($url))throw new ChannelDispatchException('Origen de adjunto no autorizado.');$r=$this->http('GET',$url,null,[],false,15*1024*1024);if($r['status']!==200)throw new ChannelDispatchException('El adjunto ya no está disponible en Meta.');$bytes=$r['body'];if($bytes==='')throw new ChannelDispatchException('Adjunto vacío.');if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new ChannelDispatchException('No se pudo conservar el adjunto.');$tmp=$path.'.'.bin2hex(random_bytes(8));if(file_put_contents($tmp,$bytes,LOCK_EX)!==false){chmod($tmp,0600);rename($tmp,$path);$this->pdo->prepare('UPDATE channel_media_assets SET cached_at=NOW(),mime=? WHERE tenant_id=? AND channel_id=? AND asset_key=?')->execute([AttachmentMime::buffer($bytes),$tid,$cid,$id]);}else @unlink($tmp);}
        }else throw new ChannelDispatchException('Canal sin descarga de adjuntos.');
        return ['bytes'=>$bytes,'mime'=>AttachmentMime::buffer($bytes)];
    }
    private static function waba(array $ch): string {$s=ChannelSecurity::settings($ch);$id=trim((string)($s['business_id']??''));if($id==='')$id=(string)($ch['external_account_id']??'');if(($ch['type']??'')!=='whatsapp'||ChannelSecurity::mode($ch)==='qr_bridge'||!preg_match('/^\d{5,30}$/D',$id))throw new ChannelDispatchException('Este canal no tiene una WABA oficial configurada.');return $id;}
    private function graph(): string {return 'https://graph.facebook.com/'.ChannelSecurity::version($this->env);}
    private function token(array $ch): string {return ChannelSecurity::secret((string)($ch['token_ciphertext']??''),$this->env);}
    private function auth(string $token): array {if($token==='')throw new ChannelDispatchException('Falta token de autorización.');return ['Authorization: Bearer '.$token];}
    private function bridgeHeaders(array $ch): array {return $this->auth($this->token($ch));}
    private function bridgeBase(array $ch): string {$s=ChannelSecurity::settings($ch);$base=rtrim((string)($s['bridge_url']??''),'/');if(!ChannelSecurity::bridgeAllowed($base,$this->env)||!ChannelSecurity::sessionValid((string)($s['session_id']??'')))throw new ChannelDispatchException('El bridge o sesión no está autorizado por la plataforma.');return $base;}
    private function check(array $ch,array $r,bool $sending=true): void
    {
        $status=(int)$r['status'];$err=$r['json']['error']??[];$code=(int)($err['code']??$r['json']['error_code']??0);if($status>=200&&$status<300&&!isset($r['json']['error']))return;
        if(($ch['type']??'')==='whatsapp'&&$code===131030)throw new ChannelDispatchException('Meta 131030: destinatario no autorizado en la lista de prueba.');
        if(($ch['type']??'')==='whatsapp'&&$code===131047)throw new ChannelDispatchException('Meta 131047: ventana de atención de 24 horas cerrada. Use una plantilla aprobada.');
        if(($ch['type']??'')==='whatsapp'&&$code===131026)throw new ChannelDispatchException('Meta 131026: mensaje no entregable. Compruebe el número y las restricciones de WhatsApp.');
        if(in_array(($ch['type']??''),['messenger','instagram'],true)&&($status===403||in_array($code,[10,200],true))){
            $this->markWarning($ch);throw new ChannelDispatchException('La autorización no tiene permisos suficientes para el activo. Revise los permisos del canal.');
        }
        if($status===401||$code===190){$this->markWarning($ch);throw new ChannelDispatchException('Autorización del proveedor vencida o revocada. Vuelva a conectar el canal.');}
        if($status===429||in_array($code,[4,17,32,613,130429,131056],true))throw new ChannelDispatchException('Límite temporal del proveedor (HTTP '.$status.').','retrying',max(60,min(3600,(int)($r['json']['parameters']['retry_after']??60))));
        if($sending&&$status>=500)throw new ChannelDispatchException('El proveedor devolvió un error temporal; el resultado del envío es desconocido.','uncertain');
        throw new ChannelDispatchException('El proveedor rechazó la operación (HTTP '.$status.($code?' / código '.$code:'').').');
    }
    private function http(string $method,string $url,#[\SensitiveParameter] ?array $payload=null,#[\SensitiveParameter] array $headers=[],bool $multipart=false,int $maxBytes=4194304,int $timeout=45): array
    {
        $curl=curl_init($url);$h=array_merge(['Accept: application/json'],$headers);$body='';if($payload!==null){if(!$multipart)$h[]='Content-Type: application/json';curl_setopt($curl,CURLOPT_POSTFIELDS,$multipart?$payload:json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$h,CURLOPT_CONNECTTIMEOUT=>min(8,$timeout),CURLOPT_TIMEOUT=>$timeout,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS|CURLPROTO_HTTP,CURLOPT_WRITEFUNCTION=>function($c,string $chunk)use(&$body,$maxBytes){if(strlen($body)+strlen($chunk)>$maxBytes)return 0;$body.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$errno=curl_errno($curl);unset($curl);
        if($ok===false||$errno!==0){$safeRetry=in_array($errno,[5,6,7],true);throw new ChannelDispatchException($safeRetry?'No se pudo abrir conexión con el proveedor.':'La respuesta del proveedor no pudo confirmarse.',$safeRetry?'retrying':'uncertain');}
        $json=json_decode($body,true);return ['status'=>$status,'body'=>$body,'json'=>is_array($json)?$json:[]];
    }
}
