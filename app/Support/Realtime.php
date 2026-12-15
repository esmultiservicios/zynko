<?php
require_once __DIR__.'/InboxLocation.php';
require_once __DIR__.'/../Services/NivoAttention.php';
require_once __DIR__.'/../Services/OmniIdentity.php';
require_once __DIR__.'/InboxMessageTrace.php';
/**
 * Realtime outbox helpers.
 *
 * Messages are always persisted first. The realtime_events table is the durable
 * outbox consumed by the WebSocket daemon. When callers wrap the message insert
 * and zynkoRealtimePublishMessage() in the same DB transaction, persistence and
 * realtime delivery intent become atomic.
 */

/** Publish an event that the WebSocket daemon will broadcast to this tenant. */
function zynkoRealtimePublish(PDO $pdo, int $tenantId, string $eventType, array $payload = [], ?string $entityType = null, ?string $entityId = null): int
{
    if ($tenantId < 1) {
        throw new InvalidArgumentException('tenantId inválido.');
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $statement = $pdo->prepare(
        'INSERT INTO realtime_events(tenant_id,event_type,entity_type,entity_id,payload_json) VALUES(?,?,?,?,?)'
    );
    $statement->execute([$tenantId, $eventType, $entityType, $entityId, $json]);

    return (int) $pdo->lastInsertId();
}

/**
 * Return the canonical representation of one persisted message.
 * This exact shape is consumed by both the admin inbox and NIVO Web Chat.
 */
function zynkoRealtimeMessage(PDO $pdo, int $tenantId, int $messageId): ?array
{
    if ($tenantId < 1 || $messageId < 1) {
        return null;
    }

    $statement = $pdo->prepare(
        "SELECT
            m.id,
            m.uuid,
            m.conversation_id,
            m.direction,
            m.sender_type,
            m.sender_user_id,
            u.name AS sender_name,
            m.type,
            m.body,
            IF(m.type='location',NULL,m.media_json) AS media_json,
            m.status,
            o.last_error AS delivery_error,
            o.state AS outbox_state,
            m.sent_at,
            tr.sent_utc,
            m.created_at
         FROM messages m
         LEFT JOIN users u ON u.id=m.sender_user_id
         LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id
         LEFT JOIN inbox_message_trace tr ON tr.message_id=m.id AND tr.tenant_id=m.tenant_id
         WHERE m.tenant_id=? AND m.id=?
         LIMIT 1"
    );
    $statement->execute([$tenantId, $messageId]);
    $message = $statement->fetch(PDO::FETCH_ASSOC);

    return $message ?: null;
}

/** Resolve the Web Chat visitor attached to a conversation, when applicable. */
function zynkoRealtimeVisitorId(PDO $pdo, int $tenantId, int $conversationId): int
{
    if ($tenantId < 1 || $conversationId < 1) {
        return 0;
    }

    try {
        $statement = $pdo->prepare(
            'SELECT id FROM webchat_visitors WHERE tenant_id=? AND conversation_id=? ORDER BY id DESC LIMIT 1'
        );
        $statement->execute([$tenantId, $conversationId]);
        return (int) ($statement->fetchColumn() ?: 0);
    } catch (Throwable $error) {
        return 0;
    }
}

/**
 * Persist a durable message.created event containing the full canonical message.
 * Call this inside the same DB transaction as the message insert whenever possible.
 */
function zynkoRealtimePublishMessage(PDO $pdo, int $tenantId, int $messageId, array $extra = []): int
{
    InboxMessageTrace::record($pdo,$tenantId,$messageId,$extra['trace']??[]);
    unset($extra['trace']);
    $message = zynkoRealtimeMessage($pdo, $tenantId, $messageId);
    if (!$message) {
        throw new RuntimeException('No se pudo preparar el evento realtime del mensaje.');
    }

    $conversationId = (int) ($message['conversation_id'] ?? 0);
    $visitorId = isset($extra['visitor_id'])
        ? (int) $extra['visitor_id']
        : zynkoRealtimeVisitorId($pdo, $tenantId, $conversationId);

    $visible=$pdo->prepare('SELECT ch.type,ct.name FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.id=? AND c.api_only=0 AND c.archived_at IS NULL AND c.deleted_at IS NULL');
    $visible->execute([$tenantId,$conversationId]);
    $inbox=$visible->fetch(PDO::FETCH_ASSOC);
    $payload = array_merge([
        'conversation_id' => $conversationId,
        'visitor_id' => $visitorId,
        'inbox_visible' => (bool)$inbox,
        'channel_type' => $inbox['type']??null,
        'contact_name' => $inbox?OmniIdentity::label($inbox['type'],(string)$inbox['name']):null,
        'message_id' => (int) $message['id'],
        'message' => $message,
        'preview' => mb_substr(trim((string) ($message['body'] ?? '')), 0, 180)
    ], $extra);

    return zynkoRealtimePublish(
        $pdo,
        $tenantId,
        'message.created',
        $payload,
        'message',
        (string) $messageId
    );
}

/**
 * Bounded catch-up for browser notifications when socket delivery is interrupted.
 * Use current Inbox visibility and the saved message, never a caller-supplied tenant.
 */
function zynkoInboxNotificationFeed(PDO $pdo, int $tenantId, ?int $after): array
{
    require_once __DIR__.'/Plan.php';
    if ($after === null) {
        $q = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM realtime_events WHERE tenant_id=?');
        $q->execute([$tenantId]);
        return ['cursor'=>(string)$q->fetchColumn(),'events'=>[]];
    }
    $q = $pdo->prepare("SELECT e.id AS event_id, e.event_type, m.id, c.id AS conversation_id,
        m.body, m.type, IF(m.type='location',NULL,m.media_json) AS media_json, ch.type AS channel_type, ct.name AS contact_name
        FROM realtime_events e
        LEFT JOIN messages m ON e.event_type='message.created' AND m.tenant_id=e.tenant_id AND m.id=CAST(e.entity_id AS UNSIGNED)
        JOIN conversations c ON c.tenant_id=e.tenant_id AND c.id=CASE WHEN e.event_type='message.created'
            THEN m.conversation_id ELSE CAST(e.entity_id AS UNSIGNED) END
        JOIN channels ch ON ch.tenant_id=c.tenant_id AND ch.id=c.channel_id
        JOIN contacts ct ON ct.tenant_id=c.tenant_id AND ct.id=c.contact_id
        WHERE e.tenant_id=? AND e.id>? AND e.created_at >= NOW() - INTERVAL 15 MINUTE
          AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL
          AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.historical')),'false')<>'true'
          AND ((e.event_type='message.created' AND m.direction='in' AND m.sender_type='contact' AND m.type<>'reaction' AND m.meta_coexistence_revoked=0)
            OR (e.event_type IN ('conversation.updated','conversation.assigned') AND JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.reason'))='handoff'))
        ORDER BY e.id LIMIT 51");
    $q->execute([$tenantId,$after]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    $events=[];
    foreach(array_slice($rows,0,50) as $row){
        $after=(int)$row['event_id'];
        unset($row['event_id']);
        $plan??=zynkoPlanContext($pdo,$tenantId);
        if(!zynkoPlanAllowsChannel($plan,$row['channel_type']))continue;
        $row['contact_name']=OmniIdentity::label($row['channel_type'],(string)$row['contact_name']);
        $events[]=['id'=>(string)$after,'event'=>$row['event_type'],'data'=>[
            'conversation_id'=>$row['conversation_id'],'channel_type'=>$row['channel_type'],'contact_name'=>$row['contact_name'],
            'message'=>$row['id']?$row+['direction'=>'in']:null]];
    }
    return ['cursor'=>(string)$after,'events'=>$events,'more'=>count($rows)>50];
}

/** Reads scoped to the authenticated Inbox session. */
function zynkoInboxConversation(PDO $pdo, int $tenant, int $conversation): ?array
{
    $q=$pdo->prepare("SELECT c.id,c.status,c.archived_at,c.unread_count,c.assigned_user_id,c.priority,ct.name contact_name,ch.name channel_name,ch.type channel_type,ch.status channel_status,u.name agent_name,
           CASE WHEN ch.type='whatsapp' THEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode')),'meta_cloud') ELSE ch.type END channel_mode
        FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
        JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id
        LEFT JOIN users u ON u.id=c.assigned_user_id
        WHERE c.tenant_id=? AND c.id=? AND c.deleted_at IS NULL AND c.api_only=0");
    $q->execute([$tenant,$conversation]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)return null;
    $row['contact_name']=OmniIdentity::label($row['channel_type'],(string)$row['contact_name']);
    require_once __DIR__.'/Plan.php';
    return zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tenant),$row['channel_type'])?$row:null;
}

require_once __DIR__.'/InboxContact.php';
function zynkoInboxMessages(PDO $pdo,int $tenant,int $conversation,int $user=0,?int $message=null): array
{
    $zone=InboxMessageTrace::zone($pdo,$tenant);
    $projection=InboxMessageTrace::projection();
    $where=$message===null?'':' AND m.id=?';
    $q=$pdo->prepare("SELECT m.id,m.direction,m.sender_type,m.type,m.body,m.media_json,m.status,m.sent_at,
            u.name sender_name,o.last_error delivery_error,o.state outbox_state,
            k.name api_name,h.api_key_id,
            CASE WHEN m.direction='out' AND m.body LIKE '📍 Ubicación:%' THEN
                (SELECT so.payload_json FROM channel_structured_outbox so WHERE so.tenant_id=m.tenant_id AND so.message_id=m.id AND JSON_UNQUOTE(JSON_EXTRACT(so.payload_json,'$.kind'))='location')
            END AS outgoing_location,(s.message_id IS NOT NULL) starred,
            (m.external_message_id LIKE 'wamid.%' OR EXISTS (SELECT 1 FROM channel_message_receipts rr
                WHERE rr.tenant_id=m.tenant_id AND rr.message_id=m.id AND rr.provider_id LIKE 'wamid.%')
            OR (tr.origin IN ('threads_reply','threads_mention','threads_published_reply') AND m.external_message_id LIKE 'threads:%')) provider_replyable,
            $projection
        FROM messages m LEFT JOIN users u ON u.id=m.sender_user_id
        LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id
        LEFT JOIN inbox_message_trace tr ON tr.message_id=m.id AND tr.tenant_id=m.tenant_id
        LEFT JOIN inbox_message_stars s ON s.message_id=m.id AND s.tenant_id=m.tenant_id AND s.user_id=?
        LEFT JOIN api_message_history h ON h.message_id=m.id AND h.tenant_id=m.tenant_id
        LEFT JOIN api_keys k ON k.id=h.api_key_id AND k.tenant_id=m.tenant_id
        WHERE m.tenant_id=? AND m.conversation_id=? $where ORDER BY m.sent_at,m.id");
    $q->execute($message===null?[$user,$tenant,$conversation]:[$user,$tenant,$conversation,$message]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    $english=function_exists('zynkoLanguage')&&zynkoLanguage()==='en';
    $lookup=[];
    foreach($rows as &$row){
        // Legacy DATETIME rows have no proven offset. Keep their original civil time.
        $row['sent_at']=InboxMessageTrace::format($row['sent_utc'],$zone)??$row['sent_at'];
        $row['edited_at']=(int)$row['edited_epoch']>0?InboxMessageTrace::format(gmdate('Y-m-d H:i:s',(int)$row['edited_epoch']),$zone):null;
        $row['starred']=(bool)$row['starred'];
        $row['revoked']=(bool)$row['revoked'];
        if($row['revoked']){$row['body']=null;$row['media_json']=null;}
        if(!$row['origin']&&$row['api_key_id']){$row['origin']='api';$row['source_name']=$row['api_name'];}
        $row['source']=InboxMessageTrace::presentation($row,$english);
        $row['display_body']=InboxMessageTrace::displayBody($row);
        if($row['media_json'] && $row['type']==='media' && preg_match('/^\[(audio|video|image|imagen|document|documento)\]$/iuD',trim($row['display_body']))){
            foreach(json_decode($row['media_json'],true)?:[] as $index=>$asset){
                if(is_array($asset)&&InboxContact::mediaUrl($asset,(int)$row['id'],(int)$index)!==''){
                    $row['display_body']='';
                    break;
                }
            }
        }
        $locationType=$row['type'];
        if(!$row['revoked']&&(in_array($locationType,['location','live_location','location_unsupported'],true)||$row['outgoing_location']!==null)){
            $point=null;
            if($locationType==='location'){
                $point=InboxLocation::fixed(json_decode((string)$row['media_json'],true));
                $row['media_json']=null;
                if($point===null && preg_match('/^\[Ubicación\] (?:.* )?(-?[0-9]+(?:\.[0-9]+)?), (-?[0-9]+(?:\.[0-9]+)?)$/uD',(string)$row['body'],$legacy)){
                    $point=InboxLocation::fixed(['latitude'=>$legacy[1],'longitude'=>$legacy[2]]);
                }
            }elseif($row['outgoing_location']!==null){
                $locationType='location';
                $point=InboxLocation::fixed(json_decode($row['outgoing_location'],true));
            }
            $row['location_html']=InboxLocation::card($locationType,$point,$english);
        }
        unset($row['outgoing_location']);
        $row['whatsapp_html']=InboxMessageTrace::whatsappHtml($row['display_body']);
        if($row['direction']==='out'&&$row['origin']!=='api'&&in_array($row['sender_type'],['user','bot'],true))
            $row['plain_body']=MessageFormat::encode($row['display_body'],'plain');
        $row['order_epoch']=InboxMessageTrace::orderEpoch($row['sent_utc'],$row['sent_at'],$zone);
        unset($row['api_key_id'],$row['api_name'],$row['edited_epoch']);
        $lookup[(int)$row['id']]=[
            'name'=>$row['inbound_name']?:$row['source']['title'],
            'body'=>mb_substr($row['display_body'],0,180),
            'attachment'=>!empty($row['media_json']),'revoked'=>$row['revoked']];
    }
    unset($row);
    foreach($rows as &$row)$row['quote']=$lookup[(int)$row['quote_id']]??null;
    unset($row);
    usort($rows,static fn(array $a,array $b):int=>($a['order_epoch']<=>$b['order_epoch'])?:((int)$a['id']<=>(int)$b['id']));
    if($message===null){
        // One reacting account per direction in a direct WhatsApp thread.
        $positions=array_flip(array_column($rows,'id'));
        foreach($rows as $index=>$event){
            if($event['type']!=='reaction'||$event['revoked'])continue;
            $target=$positions[(int)$event['quote_id']]??null;
            $emoji=trim(preg_replace('/^\[Reacción\]\s*/iu','',(string)$event['body']));
            if($target!==null && isset($rows[$target]) && $rows[$target]['type']!=='reaction'){
                $side=$event['direction'];
                if($emoji==='')unset($rows[$target]['reactions'][$side]);
                elseif(!$rows[$target]['revoked'])$rows[$target]['reactions'][$side]=$emoji;
                unset($rows[$index]);
            }else{
                $hint=$english?'Original message unavailable':'Mensaje original no disponible';
                $rows[$index]['quote']=null;
                $rows[$index]['reaction_html']='<span class="inbox-reaction" title="'.$hint.'">'.htmlspecialchars($emoji?:($english?'Reaction removed':'Reacción retirada'),ENT_QUOTES,'UTF-8').'</span>';
            }
        }
        foreach($rows as &$item)if(!empty($item['reactions'])){
            $badges=[];
            foreach(array_count_values($item['reactions']) as $icon=>$count)$badges[]=$icon.($count>1?' ×'.$count:'');
            $item['reaction_badges']='<span class="inbox-reaction">'.htmlspecialchars(implode(' ',$badges),ENT_QUOTES,'UTF-8').'</span>';
        }
        unset($item);
        $rows=array_values($rows);
    }
    return $rows;
}

function zynkoInboxSnapshot(PDO $pdo, int $tenant, int $conversation, int $user=0): ?array
{
    $chat=zynkoInboxConversation($pdo,$tenant,$conversation);
    if(!$chat)return null;
    $chat['incoming_sender_name']=OmniIdentity::label($chat['channel_type'],zynkoInboxIncomingSenderName($pdo,$tenant,$conversation));
    if(zynkoPlanAllowsModule(zynkoPlanContext($pdo,$tenant),'chatbot')){
        $state=NivoAttention::state($pdo,$tenant,$conversation);
        if($state['configured'])$chat['attention']=array_intersect_key($state,['allowed'=>true,'paused'=>true]);
    }
    $now=new DateTimeImmutable('now',InboxMessageTrace::zone($pdo,$tenant));
    $window=in_array($chat['channel_mode'],['meta_cloud','meta_coexistence'],true) ? InboxMessageTrace::window($pdo,$tenant,$conversation) : null;
    return ['conversation'=>$chat,'messages'=>zynkoInboxMessages($pdo,$tenant,$conversation,$user),'today'=>$now->format('Y-m-d'),
        'yesterday'=>$now->modify('-1 day')->format('Y-m-d'),'window'=>$window];
}

/** Inbox threads have one external contact, independent of the assigned agent. */
function zynkoInboxIncomingSenderName(PDO $pdo, int $tenant, int $conversation): string
{
    $q=$pdo->prepare("SELECT TRIM(ct.name) FROM conversations c
        JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id
        WHERE c.id=? AND c.tenant_id=?
          AND NOT EXISTS (SELECT 1 FROM contact_identities ci
            WHERE ci.tenant_id=c.tenant_id AND ci.channel_id=c.channel_id AND ci.contact_id=ct.id
              AND ci.external_id=TRIM(ct.name))");
    $q->execute([$conversation,$tenant]);
    $name=trim((string)$q->fetchColumn());
    return preg_match('/^\+?[0-9][0-9 ().-]*$/D',$name)?'':$name;
}

function zynkoInboxNotificationContext(PDO $pdo, int $tenant, int $conversation, int $message): ?array
{
    $chat=zynkoInboxConversation($pdo,$tenant,$conversation);
    if(!$chat||$chat['archived_at']!==null)return null;
    $preview=zynkoRealtimeMessage($pdo,$tenant,$message);
    if(!$preview||$preview['direction']!=='in'||(int)$preview['conversation_id']!==$conversation)return null;
    $chat['preview']=mb_substr(trim((string)$preview['body']),0,1000);
    $chat['sent_utc']=$preview['sent_utc'];
    $chat['sent_at']=InboxMessageTrace::format($preview['sent_utc'],InboxMessageTrace::zone($pdo,$tenant))??$preview['sent_at'];
    return $chat;
}

function zynkoInboxQuickReplies(PDO $db, int $tenant): array
{
    $query = $db->prepare('SELECT id,shortcut,title,body,media_json FROM quick_replies WHERE tenant_id=? AND active=1 ORDER BY title,shortcut');
    $query->execute([$tenant]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function zynkoInboxCanReply(array $chat,array $plan): bool
{
    $channel=$chat['channel_type'];
    return in_array($channel,['webchat','whatsapp','messenger','instagram','telegram','x'],true)
        && in_array($chat['status'],['open','pending'],true) && zynkoPlanAllowsChannel($plan,$channel)
        && ($channel==='webchat'||$chat['channel_status']==='connected');
}

/** Publish without breaking non-message secondary flows when realtime storage is temporarily unavailable. */
function zynkoRealtimePublishSafe(PDO $pdo, int $tenantId, string $eventType, array $payload = [], ?string $entityType = null, ?string $entityId = null): int
{
    try {
        return zynkoRealtimePublish($pdo, $tenantId, $eventType, $payload, $entityType, $entityId);
    } catch (Throwable $error) {
        error_log('ZYNKO realtime publish failed: ' . get_class($error));
        return 0;
    }
}
