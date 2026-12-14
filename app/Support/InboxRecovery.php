<?php
declare(strict_types=1);

/** CLI only. No delivery, replay or mutation of provider identifiers. */
final class InboxRecovery
{
    public static function audit(PDO $db,int $tenant,int $id,string $operation,array $data):void
    {
        $data['operator']=getenv('USER')?:getenv('USERNAME')?:'cli';
        $db->prepare("INSERT INTO audit_logs(tenant_id,action,entity_type,entity_id,metadata_json)
            VALUES(?,?,'message',?,?)")->execute([$tenant,'inbox.recovery.'.$operation,$id,json_encode($data,JSON_THROW_ON_ERROR)]);
    }

    public static function review(PDO $db,int $tenant,int $channel,array $options):array
    {
        $query=static function(string $sql,array $args)use($db){
            $q=$db->prepare($sql);
            $q->execute($args);
            return $q->fetchAll(PDO::FETCH_ASSOC);
        };
        $apply=array_key_exists('apply',$options);
        foreach(['message','from','to'] as $name){
            if(isset($options[$name])&&!filter_var($options[$name],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))
                throw new DomainException('Identificador inválido.');
        }
        $db->beginTransaction();
        $query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
        $ch=$query("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp' FOR UPDATE",[$tenant,$channel])[0]??null;
        if(!$ch)throw new DomainException('Canal no encontrado.');
        if(isset($options['ids'])){
            if($apply||!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,49}$/D',$options['ids']))throw new DomainException('Consulta de IDs inválida.');
            $report=$query("SELECT m.id,c.id conversation_id,m.sent_at,m.created_at,t.sent_utc,t.origin,
                EXISTS(SELECT 1 FROM contact_identities i JOIN channel_event_receipts r
                    ON r.tenant_id=i.tenant_id AND r.channel_id=i.channel_id
                    AND r.event_key=CONVERT(SHA2(CONCAT(BINARY 'message|',m.direction,'|',i.external_id,'|',m.external_message_id),256) USING ascii) COLLATE ascii_bin
                    WHERE i.tenant_id=m.tenant_id AND i.contact_id=c.contact_id AND i.channel_id=c.channel_id) event_receipt,
                (SELECT MAX(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.message.sent_utc'))) FROM realtime_events e
                    WHERE e.tenant_id=m.tenant_id AND e.event_type='message.created' AND e.entity_type='message'
                    AND CAST(e.entity_id AS BINARY)=CAST(m.id AS BINARY) AND JSON_EXTRACT(e.payload_json,'$.message.id')=m.id) realtime_utc_hint,
                (SELECT COUNT(*) FROM channel_message_receipts r WHERE r.tenant_id=m.tenant_id AND r.channel_id=c.channel_id AND r.message_id=m.id) receipts,
                (SELECT MIN(d.observed_utc) FROM inbox_message_delivery d WHERE d.message_id=m.id AND d.tenant_id=m.tenant_id) first_observation_utc,
                (SELECT MAX(a.created_at) FROM audit_logs a WHERE a.tenant_id=m.tenant_id AND a.entity_type='message' AND CAST(a.entity_id AS BINARY)=CAST(m.id AS BINARY)) last_audit,
                (SELECT JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.estimate')) FROM audit_logs a WHERE a.tenant_id=m.tenant_id AND a.entity_type='message' AND CAST(a.entity_id AS BINARY)=CAST(m.id AS BINARY) AND a.action='inbox.recovery.estimate' ORDER BY a.id DESC LIMIT 1) estimate_utc
                FROM messages m JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id
                LEFT JOIN inbox_message_trace t ON t.tenant_id=m.tenant_id AND t.message_id=m.id
                WHERE c.tenant_id=? AND c.channel_id=? AND m.id IN (".$options['ids'].") ORDER BY m.id",[$tenant,$channel]);
            $db->rollBack();
            return $report;
        }
        if(isset($options['estimate-utc'])&&(isset($options['from'])||isset($options['to'])))
            throw new DomainException('Separa la estimación del traslado.');
        $id=(int)$options['message'];
        $m=$query("SELECT m.*,t.origin,t.sent_utc,t.historical,t.quoted_provider_id FROM messages m
            JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
            LEFT JOIN inbox_message_trace t ON t.tenant_id=m.tenant_id AND t.message_id=m.id
            WHERE m.id=? AND m.tenant_id=? AND c.channel_id=? FOR UPDATE",[$id,$tenant,$channel])[0]??null;
        if(!$m)throw new DomainException('Mensaje fuera de alcance.');
        $plan=['tenant'=>$tenant,'channel'=>$channel,'message'=>$id];
        if(isset($options['estimate-utc'])){
            $estimate=$options['estimate-utc'];
            $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$estimate,new DateTimeZone('UTC'));
            if(!$date||$date->format('Y-m-d H:i:s')!==$estimate||$m['sent_utc']!==null||!InboxMessageTrace::eventEpoch($date->getTimestamp()))
                throw new DomainException('Se requiere fecha UTC válida y mensaje sin traza.');
            $operation='estimate';
            $plan['estimate']=$estimate;
            $prior=$query("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.estimate')) estimate FROM audit_logs
                WHERE tenant_id=? AND entity_type='message' AND entity_id=? AND action='inbox.recovery.estimate' ORDER BY id DESC LIMIT 1",[$tenant,(string)$id]);
            if(($prior[0]['estimate']??null)===$estimate){$db->rollBack();return ['result'=>'unchanged'];}
        }else{
            $operation='move';
            $from=(int)($options['from']??0);
            $to=(int)($options['to']??0);
            $plan+=['from'=>$from,'to'=>$to,'sent_utc'=>$m['sent_utc']];
            $rows=$query("SELECT id,contact_id,api_only,status,archived_at FROM conversations
                WHERE tenant_id=? AND channel_id=? AND deleted_at IS NULL AND id IN (?,?) ORDER BY id FOR UPDATE",[$tenant,$channel,$from,$to]);
            $threads=array_column($rows,null,'id');
            $provider=(string)$m['external_message_id'];
            if(ChannelSecurity::mode($ch)!=='meta_coexistence'||count($rows)!==2||!$threads[$from]['api_only']||$threads[$to]['api_only']
                ||$threads[$to]['archived_at']||$threads[$from]['contact_id']!=$threads[$to]['contact_id']
                ||$m['direction']!=='out'||$m['sender_type']!=='system'||$m['origin']!=='whatsapp_business'||$m['historical']
                ||!str_starts_with($provider,'wamid.'))throw new DomainException('Origen o destino incompatible.');
            $identities=$query("SELECT i.external_id FROM contact_identities i JOIN contacts p ON p.id=i.contact_id AND p.tenant_id=i.tenant_id
                JOIN channel_event_receipts r ON r.tenant_id=i.tenant_id AND r.channel_id=i.channel_id
                    AND r.event_key=CONVERT(SHA2(CONCAT('message|out|',i.external_id,'|',?),256) USING ascii) COLLATE ascii_bin
                WHERE i.tenant_id=? AND i.channel_id=? AND i.contact_id=? FOR UPDATE",[$provider,$tenant,$channel,$threads[$to]['contact_id']]);
            if(count($identities)!==1)throw new DomainException('No hay recibo de evento inequívoco del destinatario.');
            $peer=$identities[0]['external_id'];
            foreach($query('SELECT * FROM channel_message_receipts WHERE (channel_id=? AND provider_key=?) OR message_id=? FOR UPDATE',[$channel,hash('sha256',$provider),$id]) as $r){
                if($r['tenant_id']!=$tenant||$r['channel_id']!=$channel||$r['message_id']!=$id||$r['provider_id']!==$provider||$r['destination']!==$peer)
                    throw new DomainException('Recibo incompatible.');
            }
            if((int)$m['conversation_id']===$to){$db->rollBack();return ['result'=>'unchanged'];}
            if((int)$m['conversation_id']!==$from)throw new DomainException('Hilo de origen incorrecto.');
            foreach(['api_message_history','channel_outbox','nivo_flow_turns','nivo_flow_jobs'] as $table){
                if($query("SELECT message_id FROM $table WHERE message_id=? FOR UPDATE",[$id]))throw new DomainException('Referencia operativa incompatible.');
            }
            if($query("SELECT m.id FROM messages m JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
                WHERE m.tenant_id=? AND m.conversation_id=? AND (t.quoted_provider_id=? OR m.external_message_id=?) FOR UPDATE",
                [$tenant,$from,$provider,$m['quoted_provider_id']]))throw new DomainException('Hay citas vinculadas al hilo técnico.');
        }
        $proof=hash('sha256',json_encode([$plan,$m,$threads??null,$peer??null,$prior??null],JSON_THROW_ON_ERROR));
        if(!$apply){
            $db->rollBack();
            return $plan+['result'=>'preview','confirm'=>$proof];
        }
        if(!hash_equals($proof,(string)($options['confirm']??'')))throw new DomainException('Simule primero y confirme el mismo plan.');
        if($operation==='move'){
            $db->prepare('UPDATE messages SET conversation_id=? WHERE tenant_id=? AND id=? AND conversation_id=?')->execute([$to,$tenant,$id,$from]);
            $zone=InboxMessageTrace::zone($db,$tenant);
            foreach([$from,$to] as $thread){
                $dates=$query('SELECT MAX(t.sent_utc) latest_utc, MAX(CASE WHEN t.sent_utc IS NULL THEN m.sent_at END) civil
                    FROM messages m LEFT JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
                    WHERE m.tenant_id=? AND m.conversation_id=?',[$tenant,$thread])[0];
                $last=InboxMessageTrace::orderEpoch($dates['latest_utc'],null,$zone)>InboxMessageTrace::orderEpoch(null,$dates['civil'],$zone)
                    ?InboxMessageTrace::format($dates['latest_utc'],$zone):$dates['civil'];
                $db->prepare('UPDATE conversations SET last_message_at=? WHERE tenant_id=? AND id=?')->execute([$last,$tenant,$thread]);
            }
        }
        self::audit($db,$tenant,$id,$operation,$plan+['proof'=>$proof]);
        $db->commit();
        return $plan+['result'=>'applied'];
    }
}
