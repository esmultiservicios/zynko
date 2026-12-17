<?php
declare(strict_types=1);

require_once __DIR__.'/ChannelIngress.php';

/** Store only events already authenticated and assigned to a single channel. */
final class MetaCoexistenceInbox
{
    private array $enqueuedAt=[];

    public function __construct(private PDO $pdo, private string $root, private array $env) {}

    public function enqueue(array $channel, array $batch): void
    {
        if (ChannelSecurity::mode($channel)!=='meta_coexistence'
            || $batch['account']==='' || $batch['account']!==(string)$channel['external_account_id']
            || (isset($batch['asset'])&&$batch['asset']!==(string)$channel['external_phone_id'])) {
            throw new LogicException('Coexistence callback does not match the authorized channel.');
        }
        if (!$batch['events']) return;
        $q = $this->pdo->prepare("INSERT INTO meta_coexistence_inbox
            (tenant_id,channel_id,account_id,phone_id,topic,event_key,payload_ciphertext,available_at)
            VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id");
        $this->pdo->beginTransaction();
        try {
            foreach (array_chunk($batch['events'],100) as $events) {
                $payload = json_encode($events, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $q->execute([
                    $channel['tenant_id'], $channel['id'], $batch['account'], $channel['external_phone_id'], $batch['topic'],
                    hash('sha256', $batch['topic']."\0".$payload), ChannelSecurity::encrypt($payload, $this->env),
                ]);
                if($batch['topic']==='smb_message_echoes' && $q->rowCount()===1){
                    $this->enqueuedAt[(int)$this->pdo->lastInsertId()]=hrtime(true);
                }
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function run(int $budget = 100, bool $immediate = false): array
    {
        if($immediate&&!$this->enqueuedAt)return [];
        $wait=$immediate?1:0;
        if ((int)$this->pdo->query("SELECT GET_LOCK('zynko_meta_coexistence_inbox',$wait)")->fetchColumn() !== 1) {
            return [];
        }
        $totals = ['processed'=>0,'retried'=>0,'blocked'=>0];
        try {
            $ingress = new ChannelIngress($this->pdo, $this->root);
            $filter=$immediate?" AND (topic='account_update' OR (topic='smb_message_echoes' AND id IN (".
                implode(',',array_keys($this->enqueuedAt)).")))":'';
            $jobs = $this->pdo->query("SELECT *,TIMESTAMPDIFF(MICROSECOND,available_at,UTC_TIMESTAMP(6)) AS ready_us
                FROM meta_coexistence_inbox WHERE state='queued' $filter
                AND available_at<=UTC_TIMESTAMP() ORDER BY (topic='account_update') DESC,
                (topic='smb_message_echoes') DESC,available_at,id LIMIT 20")->fetchAll();
            $loaded=hrtime(true);
            foreach ($jobs as $job) {
                $started=hrtime(true);
                if ($budget <= 0 || ($immediate && $started-$loaded>1000000000)) break;
                try {
                    $channel = $this->channel($job);
                    if (!$channel) {
                        $this->finish((int)$job['id'], 'blocked');
                        $totals['blocked']++;
                        continue;
                    }
                    $events = json_decode(ChannelSecurity::secret($job['payload_ciphertext'], $this->env), true, 512, JSON_THROW_ON_ERROR);
                    $offset = (int)$job['event_offset'];
                    $slice = array_slice($events, $offset, min($budget, 50));
                    $echoDiagnostics=[];
                    $echoSaved=0;
                    foreach ($slice as $event) {
                        if ($job['topic'] === 'account_update') {
                            $this->applyLifecycle($job, $event);
                        } elseif ($event['kind'] === 'coexistence_progress') {
                            $this->progress($job, $event);
                        } elseif ($event['kind'] === 'coexistence_mutation') {
                            $this->mutate($job, $event);
                        } elseif (!empty($event['historical']) && !empty($event['media'][0]['provider_id'])
                            && $this->completeHistoricalMedia($job, $event)) {
                            // The original placeholder already owns this provider message ID.
                        } else {
                            $details = [];
                            $saved=$ingress->handle($channel, [$event], $details);
                            if($job['topic']==='smb_message_echoes'){
                                $echoSaved+=$saved;
                                foreach($details as $stage=>$counters){
                                    foreach($counters as $reason=>$count){
                                        $echoDiagnostics[$stage][$reason]=($echoDiagnostics[$stage][$reason]??0)+$count;
                                    }
                                }
                            }
                            if (array_sum($details['rejected'] ?? []) > 0) {
                                throw new RuntimeException('Coexistence event rejected by channel policy.');
                            }
                        }
                        $this->pdo->prepare('UPDATE meta_coexistence_inbox SET event_offset=?,attempts=0 WHERE id=?')
                            ->execute([++$offset,$job['id']]);
                        $totals['processed']++;
                        $budget--;
                    }
                    if($echoDiagnostics)$ingress->recordWebhook($channel,200,'echo_processed',count($slice),$echoSaved,
                        ['topic'=>'smb_message_echoes','queue_id'=>(int)$job['id'],
                         'worker'=>$immediate?'webhook':'monitor',
                         'queue_ms'=>isset($this->enqueuedAt[$job['id']])?round(($started-$this->enqueuedAt[$job['id']])/1e6,2):null,
                         'ready_ms_approx'=>(int)round($job['ready_us']/1000+($started-$loaded)/1e6),
                         'processing_ms'=>round((hrtime(true)-$started)/1e6,2)]+$echoDiagnostics);
                    if ($offset >= count($events)) $this->finish((int)$job['id'], 'done');
                } catch (Throwable $error) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    $this->pdo->prepare("UPDATE meta_coexistence_inbox
                        SET state=IF(attempts>=7,'blocked','queued'),attempts=attempts+1,
                            available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE id=?")
                        ->execute([$job['id']]);
                    $totals['retried']++;
                    error_log('ZYNKO coexistence inbox: '.get_class($error));
                }
            }
            return $totals;
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('zynko_meta_coexistence_inbox')");
        }
    }

    private function channel(array $job): array|false
    {
        $q = $this->pdo->prepare("SELECT ch.* FROM channels ch JOIN tenants t ON t.id=ch.tenant_id
            WHERE ch.id=? AND ch.tenant_id=? AND ch.external_account_id=? AND ch.external_phone_id=?
            AND ch.type='whatsapp' AND t.status NOT IN ('closed','suspended')
            AND JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode'))='meta_coexistence'");
        $q->execute([$job['channel_id'],$job['tenant_id'],$job['account_id'],$job['phone_id']]);
        return $q->fetch(PDO::FETCH_ASSOC);
    }

    private function finish(int $id, string $state): void
    {
        $this->pdo->prepare("UPDATE meta_coexistence_inbox SET state=?,
            payload_ciphertext=IF(?='done',NULL,payload_ciphertext) WHERE id=?")->execute([$state,$state,$id]);
    }

    private function applyLifecycle(array $job, array $event): void
    {
        // A reconnection notification does not validate the stored token.
        $status = $event['event'] === 'ACCOUNT_RECONNECTED' ? 'warning' : 'disconnected';
        $this->pdo->prepare("UPDATE channels SET status=?,settings_json=JSON_SET(settings_json,
            '$.coexistence_lifecycle',JSON_OBJECT('event',?,'time',CAST(? AS UNSIGNED),'reason',?,'initiated_by',?))
            WHERE id=? AND tenant_id=? AND external_account_id=? AND external_phone_id=?
            AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.coexistence_lifecycle.time')) AS UNSIGNED),0)<?
            AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.coexistence_reauthorized_at')) AS UNSIGNED),0)<=?")
            ->execute([$status,$event['event'],$event['time'],$event['reason'],$event['initiated_by'],
                $job['channel_id'],$job['tenant_id'],$job['account_id'],$job['phone_id'],$event['time'],$event['time']]);
    }

    private function progress(array $job, array $event): void
    {
        $this->pdo->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,
            '$.coexistence_history_progress',CAST(? AS UNSIGNED),
            '$.coexistence_history_phase',CAST(? AS UNSIGNED),
            '$.coexistence_history_chunk',CAST(? AS UNSIGNED))
            WHERE id=? AND tenant_id=? AND external_account_id=? AND external_phone_id=?
            AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.coexistence_history_progress')) AS UNSIGNED),0)<=?")
            ->execute([$event['progress'],$event['phase'],$event['chunk'],$job['channel_id'],$job['tenant_id'],
                $job['account_id'],$job['phone_id'],$event['progress']]);
    }

    private function mutate(array $job, array $event): void
    {
        $q=$this->pdo->prepare("SELECT DISTINCT m.id,m.conversation_id FROM messages m
            JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
            JOIN contact_identities ci ON ci.contact_id=c.contact_id AND ci.tenant_id=c.tenant_id AND ci.channel_id=c.channel_id
            WHERE c.channel_id=? AND m.tenant_id=? AND m.direction=? AND ci.external_id=?
            AND (m.external_message_id=? OR EXISTS(SELECT 1 FROM channel_message_receipts r
                WHERE r.tenant_id=m.tenant_id AND r.channel_id=c.channel_id AND r.message_id=m.id
                AND r.provider_key=? AND r.provider_id=?)) LIMIT 2");
        $q->execute([$job['channel_id'],$job['tenant_id'],$event['echo']?'out':'in',$event['from'],
            $event['target'],hash('sha256',$event['target']),$event['target']]);
        $matches=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($matches)!==1)throw new RuntimeException('Original Coexistence message is not available.');
        $original=$matches[0];
        $id=(int)$original['id'];$tenant=(int)$job['tenant_id'];$conversation=(int)$original['conversation_id'];
        $this->pdo->beginTransaction();
        try{
            $revoked=$event['change']==='revoke';
            if($revoked){
                $q=$this->pdo->prepare("UPDATE messages SET body='[Mensaje revocado]',media_json=NULL,type='text',
                    meta_coexistence_changed_at=GREATEST(meta_coexistence_changed_at,?),meta_coexistence_revoked=1
                    WHERE id=? AND tenant_id=? AND meta_coexistence_revoked=0");
                $q->execute([$event['timestamp'],$id,$tenant]);
            }else{
                $q=$this->pdo->prepare("UPDATE messages SET body=?,meta_coexistence_changed_at=?
                    WHERE id=? AND tenant_id=? AND meta_coexistence_revoked=0 AND meta_coexistence_changed_at<?");
                $q->execute([$event['text'],$event['timestamp'],$id,$tenant,$event['timestamp']]);
            }
            if($q->rowCount()){
                $reason=$revoked?'whatsapp_message_revoked':'whatsapp_message_edited';
                $this->pdo->prepare("INSERT INTO system_event_logs(tenant_id,level,module,message,context_json)
                    VALUES(?,'info','channel_provider',?,JSON_OBJECT('conversation_id',?,'message_id',?))")
                    ->execute([$tenant,$reason,$conversation,$id]);
                zynkoRealtimePublish($this->pdo,$tenant,'conversation.updated',
                    ['conversation_id'=>$conversation,'message_id'=>$id,'reason'=>$reason],'conversation',(string)$conversation);
            }
            $this->pdo->commit();
        }catch(Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }
    }

    private function completeHistoricalMedia(array $job, array $event): bool
    {
        $q=$this->pdo->prepare("SELECT m.id,m.type,m.meta_coexistence_revoked FROM messages m
            JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
            WHERE c.channel_id=? AND m.tenant_id=? AND m.external_message_id=? LIMIT 1");
        $q->execute([$job['channel_id'],$job['tenant_id'],$event['external']]);
        $original=$q->fetch(PDO::FETCH_ASSOC);
        if(!$original)return false;
        if($original['type']!=='media_placeholder'||$original['meta_coexistence_revoked'])return true;
        $media=$event['media'];
        foreach($media as $index=>&$file){
            if(!empty($file['provider_id']))$file['url']='channel-media.php?message_id='.$original['id'].'&index='.$index;
        }
        unset($file);
        $this->pdo->prepare("UPDATE messages SET type='media',media_json=?,body=IF(meta_coexistence_changed_at=0,?,body)
            WHERE id=? AND tenant_id=? AND type='media_placeholder' AND meta_coexistence_revoked=0")
            ->execute([json_encode($media, JSON_THROW_ON_ERROR),$event['text'],$original['id'],$job['tenant_id']]);
        return true;
    }
}
