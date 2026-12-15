<?php
declare(strict_types=1);
require_once __DIR__.'/NivoAttention.php';
require_once __DIR__.'/OmniIdentity.php';
require_once __DIR__ . '/../Support/Environment.php';

require_once __DIR__.'/ChannelWebhookEvents.php';
require_once __DIR__.'/ChannelProviderGateway.php';
require_once __DIR__.'/AutomationEngine.php';
require_once __DIR__.'/NivoEngine.php';
require_once __DIR__.'/NivoFlowRuntime.php';
require_once __DIR__.'/../Support/ChannelSecurity.php';
require_once __DIR__.'/../Support/ChannelIdentity.php';
require_once __DIR__.'/../Support/MetaCoexistence.php';
require_once __DIR__.'/../Support/AccessPolicy.php';

final class ChannelIngress
{
    private ChannelProviderGateway $gateway;
    public function __construct(private PDO $pdo,private string $root){$this->gateway=new ChannelProviderGateway($pdo,$root);}
    public static function uuid(): string {$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
    public function findMeta(string $type,string $asset,string $account): array
    {
        if($asset===''||!in_array($type,['whatsapp','messenger','instagram'],true))return [];
        $stmt=$this->pdo->prepare("SELECT ch.* FROM channels ch JOIN tenants t ON t.id=ch.tenant_id WHERE ch.type=? AND (ch.external_phone_id=? OR (ch.type<>'whatsapp' AND (ch.external_phone_id IS NULL OR ch.external_phone_id='') AND ch.external_account_id=?)) AND t.status NOT IN ('suspended','closed') AND ch.status IN ('connected','pending','warning')");$stmt->execute([$type,$asset,$asset]);$rows=[];
        foreach($stmt->fetchAll() as $ch){if(ChannelSecurity::mode($ch)==='qr_bridge'||ChannelSecurity::asset($ch)!==$asset||!empty(ChannelSecurity::settings($ch)['phone_conflict']))continue;$s=ChannelSecurity::settings($ch);if($type==='whatsapp'&&$account!==''){$waba=(string)($s['business_id']??'');if($waba==='')$waba=(string)($ch['external_account_id']??'');if($waba!==''&&$waba!==$account)continue;}$rows[]=$ch;}return $rows;
    }
    public function findQr(string $session): array
    {
        if(!ChannelSecurity::sessionValid($session))return [];$q=$this->pdo->prepare("SELECT ch.* FROM channels ch JOIN tenants t ON t.id=ch.tenant_id WHERE ch.type='whatsapp' AND JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode'))='qr_bridge' AND JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.session_id'))=? AND t.status NOT IN ('suspended','closed') AND ch.status<>'disconnected'");$q->execute([$session]);return $q->fetchAll();
    }
    public function recordHealth(array $ch,string $status,string $display=''): void
    {
        if(!in_array($status,['connected','pending','warning','disconnected'],true))return;if($status==='connected'&&$ch['type']==='whatsapp'&&$display!==''&&!ChannelIdentity::claim($this->pdo,$ch,$display)){$this->audit($ch,'warning','Número de WhatsApp ya asociado a otra conexión.');return;}$tid=(int)$ch['tenant_id'];$id=(int)$ch['id'];$this->pdo->prepare('UPDATE channels SET status=?,last_event_at=NOW() WHERE tenant_id=? AND id=? AND status<>\'disconnected\'')->execute([$status,$tid,$id]);

        if(($ch['status']??'')!==$status)$this->audit($ch,'info','Estado de canal actualizado: '.$status);
    }
    public function audit(array $ch,string $level,string $message): void
    {
        try{$this->pdo->prepare('INSERT INTO system_event_logs(tenant_id,level,module,message,context_json) VALUES(?,?,?,?,?)')->execute([(int)$ch['tenant_id'],$level,'channel_provider',$message,json_encode(['channel_id'=>(int)$ch['id'],'provider'=>(string)$ch['type']])]);}catch(Throwable $e){}
    }
    public function recordWebhook(array $channel,int $code,string $reason,int $received,int $processed,array $details=[]):void
    {
        try{
            $q=$this->pdo->prepare('INSERT INTO channel_webhook_health(
                tenant_id,channel_id,last_received_at,last_processed_at,last_http,last_reason,accepted_count,skipped_count,rejected_count
              ) VALUES(?,?,UTC_TIMESTAMP(),IF(? > 0,UTC_TIMESTAMP(),NULL),?,?,?,?,?)
              ON DUPLICATE KEY UPDATE last_received_at=VALUES(last_received_at),
                last_processed_at=COALESCE(VALUES(last_processed_at),last_processed_at),last_http=VALUES(last_http),last_reason=VALUES(last_reason),
                accepted_count=accepted_count+VALUES(accepted_count),skipped_count=skipped_count+VALUES(skipped_count),
                rejected_count=rejected_count+VALUES(rejected_count)');
            $rejected=array_sum($details['rejected']??[]);
            if(!$rejected&&($code>=400||$reason==='ambiguous_asset'))$rejected=max(1,$received-$processed);
            $skipped=$reason==='queued'?0:max(0,$received-$processed-$rejected);
            $tenant=(int)$channel['tenant_id'];$channelId=(int)$channel['id'];
            $q->execute([$tenant,$channelId,$processed,$code,$reason,$processed,$skipped,$rejected]);
            $batch=$this->pdo->prepare('INSERT INTO channel_webhook_batches(tenant_id,channel_id,received_at,http_status,reason,details_json)
                VALUES (?,?,UTC_TIMESTAMP(),?,?,?)');
            $batch->execute([$tenant,$channelId,$code,$reason,json_encode(
                ['total'=>$received,'accepted'=>$processed,'skipped'=>$skipped,'rejected_count'=>$rejected]+$details,JSON_THROW_ON_ERROR)]);
            $cutoff=$this->pdo->prepare('SELECT id FROM channel_webhook_batches WHERE tenant_id=? AND channel_id=? ORDER BY id DESC LIMIT 1 OFFSET 24');
            $cutoff->execute([$tenant,$channelId]);
            if($oldest=$cutoff->fetchColumn()){
                $this->pdo->prepare('DELETE FROM channel_webhook_batches WHERE tenant_id=? AND channel_id=? AND id<?')
                    ->execute([$tenant,$channelId,$oldest]);
            }
        }catch(Throwable $error){
            error_log('ZYNKO webhook diagnostics unavailable: '.get_class($error));
        }
    }

    public function handle(array $ch,array $events,?array &$details=null): int
    {
        $count=0;$tid=(int)$ch['tenant_id'];$id=(int)$ch['id'];$type=(string)$ch['type'];$plan=zynkoPlanContext($this->pdo,$tid,false);$apiOnlyTenant=($plan['plan_code']??'')==='api_only';
        $details=['received'=>[],'processed'=>[],'ignored'=>[],'rejected'=>[],'routing'=>[]];
        $record=static function(string $stage,string $key) use (&$details):void{
            $details[$stage][$key]=($details[$stage][$key]??0)+1;
        };
        foreach($events as $ev){$kind=(string)($ev['kind']??'');
            if(in_array($kind,['coexistence_history_declined','coexistence_unsupported'],true)){
                if($type==='whatsapp'&&ChannelSecurity::mode($ch)==='meta_coexistence'){
                    if($kind==='coexistence_history_declined'){
                        $this->pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,'$.coexistence_history_sharing','declined') WHERE id=? AND tenant_id=?")->execute([$id,$tid]);
                    }
                    $record('received',$kind);
                    $record('ignored',$kind);
                }
                continue;
            }
            $eventType=$kind==='message'
                ?(!empty($ev['historical'])?'history':(!empty($ev['echo'])?'echo':(!empty($ev['passive'])?'standby':'incoming')))
                :(in_array($kind,['handover','watermark','status','contact','comment'],true)?$kind:'unsupported');
            $locationType=$ev['message_type']??'';
            if(in_array($locationType,['location','location_unsupported','live_location'],true))
                $record('received',$locationType);
            $record('received',$eventType);
            if($eventType==='unsupported'){$record('ignored','unsupported');continue;}
            if(!empty(ChannelSecurity::settings($ch)['phone_conflict'])){$record('rejected','phone_conflict');continue;}
            // Observe the provider's handover without taking control or invoking automation.
            if(!zynkoPlanAllowsChannel($plan,$type)){$record('rejected','channel_plan');continue;}
            if($kind==='handover'){
                $action=(string)($ev['handover']??'');
                if(in_array($action,['pass_thread_control','take_thread_control','request_thread_control'],true)){
                    $this->audit($ch,'info','Meta · '.$action);$count++;$record('processed',$eventType);
                }
                else $record('ignored','unsupported');
                continue;
            }
            if($kind==='watermark'){$this->gateway->applyWatermark($ch,(string)($ev['from']??''),(int)($ev['watermark']??0),(string)($ev['status']??'read'));$count++;$record('processed',$eventType);continue;}if($kind==='status'){$this->gateway->applyStatus($ch,(string)($ev['external']??''),(string)($ev['status']??''),(string)($ev['from']??''),(int)($ev['error_code']??0),(int)($ev['timestamp']??0));$count++;$record('processed',$eventType);continue;}
            $from=trim((string)($ev['from']??''));if($from===''||strlen($from)>190){$record('ignored','invalid_sender');continue;}$external=trim((string)($ev['external']??''));if($kind!=='contact'&&$external===''){$record('ignored','missing_event_id');continue;}
            // A single transaction serializes contact/conversation creation and receipt claim per channel.
            $cid=0;$mid=0;$outId=0;$historical=!empty($ev['historical']);$echo=!empty($ev['echo']);$text=trim((string)($ev['text']??''));$name=mb_substr(trim((string)($ev['name']??''))?:$from,0,120);
            $this->pdo->beginTransaction();
            try{
                $this->pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);
                $plan=zynkoPlanContext($this->pdo,$tid,false);if(!zynkoPlanAllowsChannel($plan,$type)){$this->pdo->rollBack();$record('rejected','channel_plan');continue;}
                $lock=$this->pdo->prepare('SELECT status,settings_json FROM channels WHERE id=? AND tenant_id=? FOR UPDATE');$lock->execute([$id,$tid]);$current=$lock->fetch();if(!$current||$current['status']==='disconnected'||!empty(ChannelSecurity::settings($current)['phone_conflict'])){$this->pdo->rollBack();$record('rejected','channel_unavailable');continue;}
                if($kind!=='contact'){
                    if($echo&&!$historical&&!$this->gateway->isOwnEcho($ch,$external,$from)){$inflight=$this->pdo->prepare("SELECT 1 FROM channel_outbox o JOIN conversations c ON c.id=o.conversation_id AND c.tenant_id=o.tenant_id JOIN contact_identities ci ON ci.contact_id=c.contact_id AND ci.channel_id=o.channel_id AND ci.tenant_id=o.tenant_id WHERE o.tenant_id=? AND o.channel_id=? AND o.state='sending' AND o.claimed_at>DATE_SUB(NOW(),INTERVAL 2 MINUTE) AND ci.external_id=? LIMIT 1");$inflight->execute([$tid,$id,$from]);if($inflight->fetchColumn())throw new RuntimeException('Eco pendiente de confirmación del envío.');}
                    $key=hash('sha256',$kind.'|'.($echo?'out':'in').'|'.$from.'|'.$external);
                    $q=$this->pdo->prepare('INSERT IGNORE INTO channel_event_receipts(channel_id,tenant_id,event_key) VALUES(?,?,?)');$q->execute([$id,$tid,$key]);if(!$q->rowCount()){$this->pdo->commit();$record('ignored','duplicate');continue;}
                    // Preserve idempotency for messages ingested before this release.
                    $q=$this->pdo->prepare('SELECT m.id FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id WHERE c.channel_id=? AND c.tenant_id=? AND m.external_message_id IN (?,?) LIMIT 1');$q->execute([$id,$tid,$external,ChannelSecurity::externalKey($ch,$external,$from)]);if($q->fetchColumn()||($echo&&$this->gateway->isOwnEcho($ch,$external,$from))){$this->pdo->commit();$record('ignored',$echo?'echo_already_saved':'duplicate');continue;}
                }
                if($kind==='comment'){$this->pdo->commit();if($type==='instagram'&&!$historical&&!$echo)$this->comment($ch,$from,$text,$external);$count++;$record('processed',$eventType);continue;}
                $coexistence=ChannelSecurity::mode($ch)==='meta_coexistence';
                $removeContact=$coexistence&&$kind==='contact'&&($ev['contact_action']??'')==='remove';
                $contact=$removeContact?0:$this->contact($ch,$from,$name,$coexistence?(string)($ev['bsuid']??''):'');
                if($contact){
                    $q=$this->pdo->prepare('SELECT name FROM contacts WHERE tenant_id=? AND id=?');
                    $q->execute([$tid,$contact]);
                    $savedName=(string)$q->fetchColumn();
                    if($savedName===$from&&$name!==$from&&!$historical&&!$echo){
                        $this->pdo->prepare("UPDATE contacts SET name=? WHERE tenant_id=? AND id=? AND name=? AND JSON_EXTRACT(custom_fields,'$.agent_named') IS NULL")
                            ->execute([$name,$tid,$contact,$from]);
                    }else $name=$savedName?:$name;
                    if(!empty($ev['username']))$this->pdo->prepare("UPDATE contact_identities SET profile_json=JSON_SET(COALESCE(profile_json,JSON_OBJECT()),'$.username',?) WHERE tenant_id=? AND channel_id=? AND contact_id=? AND external_id=?")
                        ->execute([mb_substr((string)$ev['username'],0,120),$tid,$id,$contact,$from]);
                }
                if($kind==='contact'){
                    if($coexistence&&!empty($ev['contact_action'])){
                        $stamp=(int)($ev['timestamp']??0);
                        $this->pdo->prepare("UPDATE contact_identities SET profile_json=JSON_SET(COALESCE(profile_json,JSON_OBJECT()),
                            '$.coexistence_address_book',JSON_OBJECT('action',?,'timestamp',CAST(? AS UNSIGNED),'name',?,'username',?))
                            WHERE tenant_id=? AND channel_id=? AND (external_id=? OR contact_id=?)
                            AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(profile_json,'$.coexistence_address_book.timestamp')) AS UNSIGNED),0)<=?")
                            ->execute([$ev['contact_action'],$stamp,$removeContact?'':$name,mb_substr((string)($ev['username']??''),0,120),
                                $tid,$id,$from,$contact,$stamp]);
                    }
                    $this->pdo->commit();$count++;$record('processed',$eventType);continue;
                }
                if($text===''){$this->pdo->commit();$record('ignored','empty_content');continue;}
                $apiOnlyTenant=($plan['plan_code']??'')==='api_only';
                $whatsappIncoming=$type==='whatsapp'&&!$echo;
                $businessEcho=$type==='whatsapp'&&$coexistence&&$echo&&!$historical;
                $stamp=InboxMessageTrace::eventEpoch((int)($ev['timestamp']??0));
                $sentAt=$stamp===null?(string)$this->pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn():
                    InboxMessageTrace::format(gmdate('Y-m-d H:i:s',$stamp),InboxMessageTrace::zone($this->pdo,$tid));
                $conv=null;
                if($type==='whatsapp'&&$locationType==='reaction'&&!empty($ev['reply_to'])){
                    // Keep reactions on their original thread, including a resolved or technical one.
                    $parent=$this->pdo->prepare("SELECT c.id,c.status,c.api_only FROM conversations c
                        JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
                        WHERE c.tenant_id=? AND c.channel_id=? AND c.contact_id=? AND c.deleted_at IS NULL AND (?=0 OR c.api_only=1)
                        AND (m.external_message_id=? OR m.id IN (SELECT r.message_id FROM channel_message_receipts r
                            WHERE r.tenant_id=? AND r.channel_id=? AND r.provider_key=? AND r.provider_id=?)) LIMIT 1");
                    $ref=$ev['reply_to'];
                    $parent->execute([$tid,$id,$contact,(int)$apiOnlyTenant,$ref,$tid,$id,hash('sha256',$ref),$ref]);
                    $conv=$parent->fetch(PDO::FETCH_ASSOC)?:null;
                }
                $conv??=$this->conversation($tid,$id,$contact,$apiOnlyTenant,$historical,
                    $whatsappIncoming?(string)($ev['reply_to']??''):'',$whatsappIncoming,$stamp??time(),$businessEcho);
                $cid=(int)($conv['id']??0);
                $apiOnlyConversation=$conv?(bool)$conv['api_only']:$apiOnlyTenant;
                if(!$cid){zynkoPlanRequireChatCapacity($this->pdo,$tid,$plan,$type);$this->pdo->prepare("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at,api_only) VALUES(?,?,?,?,?,?,?)")->execute([$tid,self::uuid(),$id,$contact,$historical?'resolved':'open',$sentAt,$apiOnlyConversation?1:0]);$cid=(int)$this->pdo->lastInsertId();}
                $media=$ev['media']??[];if(in_array($type,['messenger','instagram'],true)){
                    $env=@parse_ini_file(zynkoEnvFile($this->root),false,INI_SCANNER_RAW)?:[];
                    foreach($media as $i=>&$f){$url=(string)($f['source_url']??'');unset($f['source_url']);if(!ChannelSecurity::metaMediaUrl($url))continue;$key=hash('sha256',$external.'|'.$i);$cipher=ChannelSecurity::encrypt($url,$env);$this->pdo->prepare('INSERT IGNORE INTO channel_media_assets(channel_id,tenant_id,asset_key,source_ciphertext) VALUES(?,?,?,?)')->execute([$id,$tid,$key,$cipher]);$f['provider_id']=$key;}unset($f);
                }$sender=$echo?'system':'contact';$direction=$echo?'out':'in';$status=$echo?'sent':'received';$typeStored=$media?'media':(string)($ev['message_type']??'text');
                $storedPayload=$typeStored==='location'?($ev['location']??null):($media?:null);
                $this->pdo->prepare('INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,type,body,media_json,status,sent_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$tid,$cid,self::uuid(),ChannelSecurity::externalKey($ch,$external,$from),$direction,$sender,$typeStored,$text,$storedPayload!==null?json_encode($storedPayload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR):null,$status,$sentAt]);$mid=(int)$this->pdo->lastInsertId();
                $officialWhatsApp=$type==='whatsapp'&&in_array(ChannelSecurity::mode($ch),['meta_cloud','meta_coexistence'],true);
                $origin=$echo&&$coexistence?'whatsapp_business':(!$echo&&!$historical&&$officialWhatsApp
                    &&!in_array($ev['message_type']??'',['reaction','media_placeholder'],true)
                    &&$stamp!==null&&$stamp<=time()?'whatsapp_live':null);
                if($type==='instagram'&&$echo&&!$historical)$origin='instagram_echo';
                if($type==='messenger'&&!$historical){
                    $origin=$echo?'messenger_echo':($stamp&&$stamp<=time()&&empty($ev['passive'])?'messenger_live':null);
                    $ref=(string)($ev['reply_to']??'');
                    if($ref!==''&&strlen($ref)<=512){
                        $lookup=$this->pdo->prepare('SELECT 1 FROM channel_message_receipts WHERE channel_id=? AND tenant_id=? AND destination=? AND provider_id=?');
                        $lookup->execute([$id,$tid,$from,$ref]);
                        if(!$lookup->fetchColumn())$ev['reply_to']=ChannelSecurity::externalKey($ch,$ref,$from);
                    }
                }
                InboxMessageTrace::record($this->pdo,$tid,$mid,['origin'=>$origin,'timestamp'=>$stamp,'historical'=>$historical,
                    'quote'=>$ev['reply_to']??'','inbound_name'=>$echo?'':($ev['name']??'')]);
                if(($businessEcho||in_array($origin,['messenger_echo','instagram_echo'],true))&&strlen($external)<=512)$this->gateway->registerBusinessEcho($ch,$mid,$external,$from,$stamp??0);
                if($media){foreach($media as $i=>&$f){if(!empty($f['provider_id'])&&$type==='whatsapp'&&ChannelSecurity::mode($ch)!=='qr_bridge')$f['url']='channel-media.php?message_id='.$mid.'&index='.$i;elseif(!empty($f['provider_id'])&&in_array($type,['telegram','whatsapp','messenger','instagram'],true))$f['url']='channel-media.php?message_id='.$mid.'&index='.$i;else unset($f['url']);}unset($f);$this->pdo->prepare('UPDATE messages SET media_json=? WHERE tenant_id=? AND id=?')->execute([json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$tid,$mid]);}
                if($historical||$locationType==='reaction')$this->pdo->prepare('UPDATE conversations SET last_message_at=GREATEST(COALESCE(last_message_at,?),?) WHERE id=? AND tenant_id=?')->execute([$sentAt,$sentAt,$cid,$tid]);
                else{
                    $reopen=$whatsappIncoming&&($conv['status']??'')==='resolved';
                    $this->pdo->prepare("UPDATE conversations SET last_message_at=GREATEST(COALESCE(last_message_at,?),?),
                        unread_count=unread_count+?,archived_at=NULL,status=IF(?=1 AND status='resolved','open',status)
                        WHERE id=? AND tenant_id=? AND deleted_at IS NULL")->execute([$sentAt,$sentAt,$echo?0:1,(int)$reopen,$cid,$tid]);
                }
                if($echo&&$locationType!=='reaction'&&!$historical&&!$apiOnlyConversation&&($businessEcho||in_array($type,['messenger','instagram'],true)))
                    NivoAttention::hold($this->pdo,$tid,$cid,'external');
                $publishStart=hrtime(true);
                zynkoRealtimePublishMessage($this->pdo,$tid,$mid,['channel'=>$type,'sender'=>$sender,'historical'=>$historical]);zynkoRealtimePublish($this->pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'channel'=>$type,'reason'=>$historical?'history_import':'provider_message','message_id'=>$mid],'conversation',(string)$cid);
                if($businessEcho)$details['timing']['publish_us']=intdiv(hrtime(true)-$publishStart,1000);
                $this->pdo->commit();$count++;$record('processed',$eventType);
                if(($whatsappIncoming||$businessEcho||$type==='messenger')&&!$historical){
                    $record('routing',($echo?'echo_':'').($apiOnlyConversation?'api':'inbox').($conv?'_existing':'_new'));
                }
            }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();$record('rejected',$e instanceof OverflowException?'chat_limit':'processing_failed');throw $e;}
            if(!$echo&&!$historical&&empty($ev['passive'])&&!$apiOnlyConversation&&$mid&&$kind==='message'&&!empty($media)){
                try{
                    require_once __DIR__.'/NivoMedia.php';
                    (new NivoMedia($this->pdo,$this->root))->incoming($tid,$cid,$mid,$media,$text);
                }catch(Throwable $e){error_log('NIVO multimedia enqueue: '.get_class($e));}
            }
            // Never respond to a historical message, an echo, a reaction, or media without a text caption.
            if($echo||$historical||!empty($ev['passive'])||!$mid||$kind!=='message'||in_array($ev['message_type']??'text',['reaction','location','live_location','location_unsupported','contacts'],true)||(!empty($ev['media'])&&preg_match('/^\[[^\]]+\]$/D',$text)))continue;
            if(!$apiOnlyConversation)$this->automate($ch,$cid,$mid,$text,$name);
        }
        $this->pdo->prepare('UPDATE channels SET last_event_at=NOW() WHERE id=? AND tenant_id=?')->execute([$id,$tid]);return $count;
    }
    private function conversation(int $tenant,int $channel,int $contact,bool $apiOnly,bool $historical,string $replyTo,bool $whatsappIncoming,int $epoch,bool $businessEcho): ?array
    {
        if(!$historical&&$replyTo!==''&&strlen($replyTo)<=512){
            // An authenticated quote can resume the same resolved thread. The ordinary
            // lookup below still considers only active threads for unquoted messages.
            $quoted=$this->pdo->prepare("SELECT c.id,c.api_only,c.status FROM channel_message_receipts r
                JOIN messages m ON m.id=r.message_id AND m.tenant_id=r.tenant_id AND m.direction='out'
                JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id AND c.channel_id=r.channel_id
                WHERE r.tenant_id=? AND r.channel_id=? AND c.contact_id=? AND r.provider_key=?
                    AND c.deleted_at IS NULL AND c.status IN ('open','pending','resolved') AND (?=0 OR c.api_only=1) LIMIT 1");
            $quoted->execute([$tenant,$channel,$contact,hash('sha256',$replyTo),(int)$apiOnly]);
            if($conversation=$quoted->fetch(PDO::FETCH_ASSOC))return $conversation;
        }

        $params=[$tenant,$channel,$contact,(int)$apiOnly,(int)$historical];
        $outboundOrder='';
        if(($whatsappIncoming||$businessEcho)&&!$apiOnly&&!$historical){
            // Without a quote, use the most recent Inbox send preceding the reply.
            $civil=(new DateTimeImmutable('@'.$epoch))->setTimezone(InboxMessageTrace::zone($this->pdo,$tenant));
            $outboundOrder="(SELECT CONCAT(COALESCE(t.sent_utc,TIMESTAMPADD(SECOND, ?,m.sent_at)),LPAD(m.id,20,'0')) FROM messages m
                LEFT JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
                WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id AND m.direction='out'
                    AND m.sender_type='user' AND m.status IN ('sent','delivered','read')
                    AND (t.sent_utc<=? OR (t.sent_utc IS NULL AND m.sent_at<=?))
                ORDER BY COALESCE(t.sent_utc,TIMESTAMPADD(SECOND, ?,m.sent_at)) DESC,m.id DESC LIMIT 1) DESC,";
            $params[]=-$civil->getOffset();
            $params[]=gmdate('Y-m-d H:i:s',$epoch);
            $params[]=$civil->format('Y-m-d H:i:s');
            $params[]=-$civil->getOffset();
        }
        $active=$this->pdo->prepare("SELECT c.id,c.api_only FROM conversations c
            WHERE c.tenant_id=? AND c.channel_id=? AND c.contact_id=? AND c.api_only=? AND c.deleted_at IS NULL
                AND (c.status IN ('open','pending') OR ?=1)
            ORDER BY c.archived_at IS NOT NULL, $outboundOrder c.id DESC LIMIT 1");
        $active->execute($params);
        if($conversation=$active->fetch(PDO::FETCH_ASSOC))return $conversation;

        // In mixed plans, only a recorded independent API send can hold a reply
        // outside Inbox when no operational conversation exists.
        if($apiOnly||$historical||!$whatsappIncoming)return null;
        $independent=$this->pdo->prepare("SELECT c.id,c.api_only FROM conversations c
            WHERE c.tenant_id=? AND c.channel_id=? AND c.contact_id=? AND c.api_only=1 AND c.deleted_at IS NULL
                AND c.status IN ('open','pending') AND EXISTS(
                  SELECT 1 FROM messages m JOIN api_message_history h ON h.message_id=m.id AND h.tenant_id=m.tenant_id
                  WHERE m.conversation_id=c.id AND m.tenant_id=c.tenant_id AND h.channel_id=c.channel_id
                    AND m.direction='out' AND h.delivery_mode='independent' AND m.status IN ('sent','delivered','read'))
            ORDER BY c.archived_at IS NOT NULL, c.id DESC LIMIT 1");
        $independent->execute([$tenant,$channel,$contact]);
        return $independent->fetch(PDO::FETCH_ASSOC)?:null;
    }

    private function contact(array $ch,string $from,string $name,string $bsuid=''): int
    {
        $tid=(int)$ch['tenant_id'];$id=(int)$ch['id'];$q=$this->pdo->prepare('SELECT contact_id FROM contact_identities WHERE tenant_id=? AND channel_id=? AND external_id=? LIMIT 1');$q->execute([$tid,$id,$from]);$contact=(int)$q->fetchColumn();
        if($bsuid!==''&&$bsuid!==$from){
            $q->execute([$tid,$id,$bsuid]);$alias=(int)$q->fetchColumn();
            if($contact&&$alias&&$contact!==$alias)throw new RuntimeException('Conflicto entre las identidades del contacto.');
            if($alias&&!$contact){
                $this->pdo->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id,profile_json) VALUES(?,?,?,?,JSON_OBJECT())')->execute([$tid,$alias,$id,$from]);
                $this->pdo->prepare('UPDATE contacts SET phone=COALESCE(NULLIF(phone,\'\'),?) WHERE id=? AND tenant_id=?')->execute([$from,$alias,$tid]);
                return $alias;
            }
        }
        if($contact){
            if($bsuid!==''&&$bsuid!==$from&&!$alias)$this->pdo->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,?)')->execute([$tid,$contact,$id,$bsuid]);
            return $contact;
        }
        $phone=$ch['type']==='whatsapp'&&!str_starts_with($from,'bsuid:')?$from:null;if($phone!==null){$q=$this->pdo->prepare('SELECT id FROM contacts ct WHERE tenant_id=? AND phone=? AND NOT EXISTS(SELECT 1 FROM contact_identities ci WHERE ci.tenant_id=ct.tenant_id AND ci.contact_id=ct.id) ORDER BY id LIMIT 1');$q->execute([$tid,$phone]);$contact=(int)$q->fetchColumn();}
        if(!$contact){$this->pdo->prepare('INSERT INTO contacts(tenant_id,uuid,name,phone) VALUES(?,?,?,?)')->execute([$tid,self::uuid(),$name,$phone]);$contact=(int)$this->pdo->lastInsertId();}
        $insert=$this->pdo->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id,profile_json) VALUES(?,?,?,?,JSON_OBJECT())');
        $insert->execute([$tid,$contact,$id,$from]);
        if($bsuid!==''&&$bsuid!==$from)$insert->execute([$tid,$contact,$id,$bsuid]);
        return $contact;
    }
    private function automate(array $ch,int $cid,int $mid,string $text,string $name): void
    {
        $tid=(int)$ch['tenant_id'];if($ch['status']!=='connected')return;
        $state=NivoAttention::state($this->pdo,$tid,$cid);
        if(!$state['allowed']||$state['after']>=$mid)return;
        $name=OmniIdentity::personal($name);
        try{
            $company=$this->pdo->prepare('SELECT name FROM tenants WHERE id=?');
            $company->execute([$tid]);
            $companyName=(string)($company->fetchColumn()?:'la empresa');
            $flow=(new NivoFlowRuntime($this->pdo,$this->root))->receive($tid,$cid,$mid,$name,$companyName);
            if($flow!==null){
                foreach($flow['outputs'] as $output)$this->gateway->dispatchQueued($tid,$output,$cid);
                return;
            }
            // Serializes legacy automation within one conversation. Assignment is rechecked before enqueue.
            $key='zynko_auto_'.$tid.'_'.$cid;$q=$this->pdo->prepare('SELECT GET_LOCK(?,2)');$q->execute([$key]);if((int)$q->fetchColumn()!==1)return;
            try{
                $q=$this->pdo->prepare('SELECT assigned_user_id,deleted_at FROM conversations WHERE id=? AND tenant_id=?');$q->execute([$cid,$tid]);$r=$q->fetch();if(!$r||!empty($r['assigned_user_id'])||!empty($r['deleted_at']))return;
                $auto=AutomationEngine::evaluate($this->pdo,$tid,$cid,(string)$ch['type'],$text);$usedRule=$auto&&(!empty($auto['stop'])||!empty($auto['reply']));$engine=$usedRule?$auto:NivoEngine::evaluate($this->pdo,$tid,$cid,$text,(string)$ch['type'],$name,$companyName);$reply=trim((string)($engine['reply']??''));if($reply===''&&empty($engine['handoff']))return;
                $this->pdo->beginTransaction();$q=$this->pdo->prepare('SELECT assigned_user_id,deleted_at FROM conversations WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$cid,$tid]);$r=$q->fetch();
                $current=NivoAttention::state($this->pdo,$tid,$cid,true);
                if(!$r||!$current['allowed']||$current['after']>=$mid||!NivoAttention::claim($this->pdo,$tid,$cid,$mid)){$this->pdo->rollBack();return;}
                if(!empty($engine['handoff'])&&$current['configured']&&$current['policy']['transfer']){
                    $this->pdo->prepare("UPDATE conversations SET status='pending' WHERE tenant_id=? AND id=?")->execute([$tid,$cid]);
                    NivoAttention::hold($this->pdo,$tid,$cid,'transfer');
                    zynkoRealtimePublish($this->pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'reason'=>'handoff'],'conversation',(string)$cid);
                    if(!$usedRule&&in_array($engine['source']??'',['handoff','fallback'],true)){
                        $english=(bool)preg_match('/\b(?:what|how|please|could|would|help|person|human|where|when|who)\b/i',$text);
                        $reply=trim($reply.($english?' Your request is queued for human assistance.':' Su solicitud quedó en cola para atención humana.'));
                    }
                }
                if($reply===''){
                    if(empty($current['configured']))zynkoRealtimePublish($this->pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'reason'=>'handoff'],'conversation',(string)$cid);
                    $this->pdo->commit();
                    return;
                }
                $this->pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','bot','text',?,'queued',NOW())")->execute([$tid,$cid,self::uuid(),$reply]);$out=(int)$this->pdo->lastInsertId();
                InboxMessageTrace::record($this->pdo,$tid,$out,['origin'=>$usedRule?'automation':'nivo']);
                $this->gateway->enqueue($tid,$cid,$out);$this->pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);zynkoRealtimePublishMessage($this->pdo,$tid,$out,['channel'=>$ch['type'],'sender'=>'bot']);zynkoRealtimePublish($this->pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'message_id'=>$out],'conversation',(string)$cid);$this->pdo->commit();$this->gateway->dispatchQueued($tid,$out,$cid);
            }finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);}
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->audit($ch,'warning','No se completó una respuesta automática; mensaje entrante conservado.');}
    }
    private function comment(array $ch,string $from,string $text,string $eventId): void
    {
        try{$r=$this->pdo->prepare("SELECT * FROM social_automation_rules WHERE tenant_id=? AND channel_type='instagram' AND rule_type='comment_to_dm' AND active=1 ORDER BY id");$r->execute([(int)$ch['tenant_id']]);foreach($r->fetchAll() as $rule){$match=trim((string)$rule['keywords'])==='';foreach(preg_split('/[,\n]+/u',mb_strtolower((string)$rule['keywords']))?:[] as $k){if(trim($k)!==''&&mb_strpos(mb_strtolower($text),trim($k))!==false)$match=true;}if($match){$this->gateway->replyToInstagramComment($ch,$eventId,(string)$rule['response_text']);break;}}}catch(Throwable $e){$this->audit($ch,'warning','No se autorizó la respuesta privada al comentario.');}
    }
}
