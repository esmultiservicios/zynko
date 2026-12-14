<?php
declare(strict_types=1);
require_once __DIR__.'/ChannelProviderGateway.php';
final class CampaignDispatcher
{
    public static function dispatch(PDO $pdo,string $root,int $tenantId,int $campaignId,int $limit=100): array
    {
        $lockName = 'zynko_campaign_'.$tenantId.'_'.$campaignId;
        $lock = $pdo->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('La campaña ya está procesando un lote.');
        try {
            return self::dispatchBatch($pdo,$root,$tenantId,$campaignId,$limit);
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    private static function dispatchBatch(PDO $pdo,string $root,int $tenantId,int $campaignId,int $limit): array
    {
        $q=$pdo->prepare("SELECT * FROM outbound_campaigns WHERE id=? AND tenant_id=? LIMIT 1");$q->execute([$campaignId,$tenantId]);$campaign=$q->fetch();if(!$campaign)throw new RuntimeException('Campaña no encontrada.');
        $q=$pdo->prepare("SELECT * FROM channels WHERE tenant_id=? AND type='whatsapp' AND status='connected'
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.campaign_default')),'true')<>'false'
            ORDER BY id DESC LIMIT 1");$q->execute([$tenantId]);$channel=$q->fetch();if(!$channel)throw new RuntimeException('No hay un canal WhatsApp conectado para despachar la campaña.');
        $select=$pdo->prepare("SELECT id,contact_id,destination FROM campaign_recipients WHERE tenant_id=? AND campaign_id=? AND status IN('pending','queued') ORDER BY id LIMIT ".max(1,min(500,$limit)));
        $pdo->beginTransaction();
        try {
            $lock=$pdo->prepare('SELECT status FROM outbound_campaigns WHERE tenant_id=? AND id=? FOR UPDATE');
            $lock->execute([$tenantId,$campaignId]);
            $priorStatus=$lock->fetchColumn();
            if (!in_array($priorStatus,['draft','scheduled','running','paused'],true)) throw new RuntimeException('La campaña no admite despachos.');
            $select->execute([$tenantId,$campaignId]);
            $rows=$select->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows && $priorStatus!=='running') throw new RuntimeException('No hay destinatarios pendientes de envío.');
            $pdo->prepare("UPDATE outbound_campaigns SET status='running' WHERE tenant_id=? AND id=?")->execute([$tenantId,$campaignId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        $gateway=new ChannelProviderGateway($pdo,$root);
        $sent=$failed=0;
        // Persist the uncertain state before I/O. A process interruption must never repeat delivery.
        $claim=$pdo->prepare("UPDATE campaign_recipients SET status='uncertain',error_message=NULL WHERE tenant_id=? AND campaign_id=? AND id=? AND status IN ('pending','queued')");
        $finish=$pdo->prepare("UPDATE campaign_recipients SET status=?,error_message=? WHERE tenant_id=? AND campaign_id=? AND id=? AND status='uncertain'");
        foreach ($rows as $row) {
            $ids=[$tenantId,$campaignId,$row['id']];
            $claim->execute($ids);
            if ($claim->rowCount()!==1) continue;
            $result=$gateway->dispatchWhatsAppCampaign($channel,(string)$row['destination'],(string)$campaign['message_body'],$campaign['template_name']?:null);
            $state=$result[0]?'sent':(($result[2]['delivery_state']??'uncertain')==='uncertain'?'uncertain':'failed');
            $finish->execute([$state,$result[0]?null:mb_substr((string)$result[1],0,500),...$ids]);
            if ($state==='sent') {
                $sent++;
                $provider=(string)($result[2]['messages'][0]['id']??'');
                if(preg_match('/^wamid\.[A-Za-z0-9_+\/.=:-]{1,184}$/D',$provider)){
                    try{self::recordInboxDelivery($pdo,$tenantId,$channel,$row,$campaign,$provider);}
                    catch(Throwable){error_log('ZYNKO: campaña aceptada por Meta, sin traza de Bandeja.');}
                }
            }
            if ($state==='failed') $failed++;
        }
        $stats=$pdo->prepare("SELECT COUNT(*) total,SUM(status='sent') sent,SUM(status='delivered') delivered,SUM(status='failed') failed,SUM(status='uncertain') uncertain,SUM(status IN('pending','queued')) pending FROM campaign_recipients WHERE tenant_id=? AND campaign_id=?");
        $stats->execute([$tenantId,$campaignId]);
        $st=$stats->fetch(PDO::FETCH_ASSOC);
        $status=(int)$st['pending']>0?'running':((int)$st['uncertain']>0?'paused':'completed');
        $pdo->prepare('UPDATE outbound_campaigns SET status=?,total_recipients=?,sent_count=?,delivered_count=?,failed_count=? WHERE id=? AND tenant_id=?')->execute([$status,$st['total'],$st['sent'],$st['delivered'],$st['failed'],$campaignId,$tenantId]);
        return ['sent'=>$sent,'failed'=>$failed,'uncertain'=>(int)$st['uncertain'],'remaining'=>(int)$st['pending'],'status'=>$status];
    }

    private static function recordInboxDelivery(PDO $db,int $tenant,array $channel,array $row,array $campaign,string $provider): void
    {
        $db->beginTransaction();
        try{
            $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
            $q=$db->prepare("SELECT c.id FROM conversations c JOIN contact_identities i
                ON i.contact_id=c.contact_id AND i.channel_id=c.channel_id AND i.tenant_id=c.tenant_id
                WHERE c.tenant_id=? AND c.channel_id=? AND c.contact_id=? AND i.external_id=?
                AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL AND c.status IN ('open','pending')
                ORDER BY c.id DESC LIMIT 1");
            $q->execute([$tenant,$channel['id'],$row['contact_id'],ChannelIdentity::phone((string)$row['destination'])]);
            $conversation=(int)$q->fetchColumn();
            $q=$db->prepare('UPDATE campaign_recipients SET provider_message_id=? WHERE id=? AND tenant_id=? AND status=\'sent\'');
            $q->execute([$provider,$row['id'],$tenant]);
            if($conversation){
                $q=$db->prepare('SELECT id FROM messages WHERE tenant_id=? AND external_message_id=?');
                $q->execute([$tenant,$provider]);
                if(!$q->fetchColumn()){
                    $db->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,type,body,status,sent_at)
                        VALUES(?,?,UUID(),?,'out','system',?,?,'sent',NOW())")->execute([
                            $tenant,$conversation,$provider,$campaign['template_name']?'structured':'text',
                            $campaign['template_name']?null:$campaign['message_body'],
                        ]);
                    $message=(int)$db->lastInsertId();
                    $db->prepare("INSERT INTO channel_outbox(message_id,tenant_id,conversation_id,channel_id,state)
                        VALUES(?,?,?,?,'sent')")->execute([$message,$tenant,$conversation,$channel['id']]);
                    $db->prepare('INSERT INTO channel_message_receipts(channel_id,tenant_id,provider_key,provider_id,destination,message_id)
                        VALUES(?,?,?,?,?,?)')->execute([$channel['id'],$tenant,hash('sha256',$provider),$provider,$row['destination'],$message]);
                    InboxMessageTrace::delivery($db,$tenant,$message,'sent');
                    zynkoRealtimePublishMessage($db,$tenant,$message,['channel'=>'whatsapp','trace'=>[
                        'origin'=>'campaign','name'=>$campaign['name'],'template'=>$campaign['template_name']]]);
                    $db->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$conversation,$tenant]);
                }
            }
            $db->commit();
        }catch(Throwable $error){
            if($db->inTransaction())$db->rollBack();
            throw $error;
        }
    }
}
