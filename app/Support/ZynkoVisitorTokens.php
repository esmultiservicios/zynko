<?php
declare(strict_types=1);

final class ZynkoVisitorTokens
{
    public static function find(PDO $db,string $token,int $tenant,int $widget,int $installation,string $origin,bool $legacy): ?array
    {
        if(!preg_match('/^[0-9a-f]{64}$/D',$token))return null;
        $digest=hash('sha256',$token);
        $q=$db->prepare('SELECT * FROM webchat_visitors WHERE tenant_id=? AND widget_id=? AND token_expires_at>UTC_TIMESTAMP()
            AND (installation_id=? OR (?=1 AND installation_id IS NULL AND origin_domain=?))
            AND (visitor_token=? OR (previous_token_digest=? AND previous_token_until>UTC_TIMESTAMP())) LIMIT 1');
        $q->execute([$tenant,$widget,$installation,(int)$legacy,$origin,$digest,$digest]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        $row['current_token']=hash_equals((string)$row['visitor_token'],$digest);
        if($row['installation_id']===null){
            if(!$row['current_token'])return null;
            $bind=$db->prepare('UPDATE webchat_visitors SET installation_id=? WHERE id=? AND tenant_id=? AND widget_id=?
                AND installation_id IS NULL AND visitor_token=? AND origin_domain=?');
            $bind->execute([$installation,$row['id'],$tenant,$widget,$digest,$origin]);
            if($bind->rowCount()!==1){
                $q->execute([$tenant,$widget,$installation,0,$origin,$digest,$digest]);
                $row=$q->fetch(PDO::FETCH_ASSOC);
                if(!$row)return null;
                $row['current_token']=hash_equals((string)$row['visitor_token'],$digest);
            }else $row['installation_id']=$installation;
        }
        return $row;
    }

    public static function create(PDO $db,int $tenant,int $widget,int $installation,string $origin): string
    {
        $token=bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO webchat_visitors(tenant_id,widget_id,installation_id,visitor_token,origin_domain,token_expires_at,token_rotated_at,token_generation)
            VALUES(?,?,?,?,?,UTC_TIMESTAMP()+INTERVAL 30 DAY,UTC_TIMESTAMP(),1)')->execute([$tenant,$widget,$installation,hash('sha256',$token),$origin]);
        return $token;
    }

    public static function recoverConversation(PDO $db,array &$visitor,int $channel): int
    {
        $conversation=(int)($visitor['conversation_id']??0);
        if ($conversation || !$visitor['current_token'] || empty($visitor['contact_id']) || $channel < 1) return $conversation;

        // The contact comes from the authenticated visitor row. Sending a name, email or
        // contact identifier from the widget never grants ownership of a conversation.
        $restore=$db->prepare("UPDATE webchat_visitors v
            JOIN conversations c ON c.tenant_id=v.tenant_id AND c.contact_id=v.contact_id AND c.channel_id=?
                AND c.deleted_at IS NULL AND c.status IN ('open','pending')
            LEFT JOIN conversations alternate ON alternate.tenant_id=c.tenant_id AND alternate.channel_id=c.channel_id
                AND alternate.contact_id=c.contact_id AND alternate.deleted_at IS NULL AND alternate.id<>c.id
                AND alternate.status IN ('open','pending')
            LEFT JOIN webchat_visitors peer ON peer.tenant_id=v.tenant_id AND peer.id<>v.id
                AND (peer.contact_id=v.contact_id OR peer.conversation_id=c.id)
            SET v.conversation_id=c.id
            WHERE v.id=? AND v.tenant_id=? AND v.widget_id=? AND v.contact_id=? AND v.conversation_id IS NULL
                AND v.visitor_token=? AND v.token_expires_at>UTC_TIMESTAMP() AND alternate.id IS NULL AND peer.id IS NULL");
        $restore->execute([$channel,$visitor['id'],$visitor['tenant_id'],$visitor['widget_id'],$visitor['contact_id'],$visitor['visitor_token']]);
        $read=$db->prepare('SELECT conversation_id FROM webchat_visitors
            WHERE id=? AND tenant_id=? AND widget_id=? AND visitor_token=? AND token_expires_at>UTC_TIMESTAMP()');
        $read->execute([$visitor['id'],$visitor['tenant_id'],$visitor['widget_id'],$visitor['visitor_token']]);
        $visitor['conversation_id']=$read->fetchColumn()?:null;
        return (int)$visitor['conversation_id'];
    }

    public static function rotate(PDO $db,array $visitor,bool $grace=false): ?string
    {
        if(!$visitor['current_token'])return null;
        $token=bin2hex(random_bytes(32));
        $previous=$grace?$visitor['visitor_token']:null;
        $q=$db->prepare('UPDATE webchat_visitors SET visitor_token=?,previous_token_digest=?,
            previous_token_until=IF(? IS NULL,NULL,UTC_TIMESTAMP()+INTERVAL 60 SECOND),token_expires_at=UTC_TIMESTAMP()+INTERVAL 30 DAY,
            token_rotated_at=UTC_TIMESTAMP(),token_generation=token_generation+1
            WHERE id=? AND tenant_id=? AND widget_id=? AND visitor_token=? AND token_expires_at>UTC_TIMESTAMP()');
        $q->execute([hash('sha256',$token),$previous,$previous,$visitor['id'],$visitor['tenant_id'],$visitor['widget_id'],$visitor['visitor_token']]);
        return $q->rowCount()===1?$token:null;
    }
}
