<?php
declare(strict_types=1);

final class InboxMessageTrace
{
    private const PROVIDER_ID = '/^wamid\.[A-Za-z0-9_+\/.=:-]{1,184}$/D';

    public static function record(PDO $db, int $tenant, int $message, array $trace=[]): void
    {
        $utc = gmdate('Y-m-d H:i:s',self::eventEpoch((int)($trace['timestamp']??0))??time());
        $providerQuote = (string)($trace['quote']??'');
        $db->prepare('INSERT INTO inbox_message_trace
            (tenant_id,message_id,sent_utc,origin,source_name,template_name,historical,quoted_provider_id,inbound_name)
            VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE message_id=message_id')->execute([
                $tenant,$message,$utc,$trace['origin']??null,
                mb_substr(trim((string)($trace['name']??'')),0,160)?:null,
                mb_substr(trim((string)($trace['template']??'')),0,160)?:null,
                !empty($trace['historical'])?1:0,(preg_match(self::PROVIDER_ID,$providerQuote)||($trace['origin']??'')==='messenger_live'&&preg_match('/^[A-Za-z0-9_+.=:\/-]{1,190}$/D',$providerQuote))?$providerQuote:null,
                mb_substr(trim((string)($trace['inbound_name']??'')),0,160)?:null,
            ]);
    }

    public static function delivery(PDO $db,int $tenant,int $message,string $status,int $timestamp=0): void
    {
        if(!in_array($status,['sent','delivered','read','failed'],true))return;
        $utc=gmdate('Y-m-d H:i:s',self::eventEpoch($timestamp)??time());
        $db->prepare('INSERT IGNORE INTO inbox_message_delivery(tenant_id,message_id,status,observed_utc) VALUES(?,?,?,?)')
            ->execute([$tenant,$message,$status,$utc]);
    }

    public static function zone(PDO $db,int $tenant): DateTimeZone
    {
        $q=$db->prepare('SELECT timezone FROM tenants WHERE id=?');
        $q->execute([$tenant]);
        try{return new DateTimeZone((string)$q->fetchColumn());}
        catch(Exception){return new DateTimeZone('America/Tegucigalpa');}
    }

    public static function format(?string $utc, DateTimeZone $zone): ?string
    {
        return $utc ? (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d H:i:s') : null;
    }

    public static function eventEpoch(int $timestamp): ?int
    {
        return $timestamp>0 && $timestamp<=time()+300 ? $timestamp : null;
    }

    /** Legacy civil time is for display and approximate ordering only. */
    public static function orderEpoch(?string $utc, ?string $civil, DateTimeZone $zone): int
    {
        if(!$utc&&!$civil)return 0;
        return (new DateTimeImmutable($utc?:$civil,$utc?new DateTimeZone('UTC'):$zone))->getTimestamp();
    }

    public static function quoteForSend(PDO $db,int $tenant,int $conversation,int $message): ?string
    {
        $q=$db->prepare("SELECT COALESCE((SELECT r.provider_id FROM channel_message_receipts r
                    WHERE r.tenant_id=m.tenant_id AND r.message_id=m.id AND r.channel_id=c.channel_id LIMIT 1),m.external_message_id)
            FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
            WHERE m.tenant_id=? AND m.conversation_id=? AND m.id=? AND m.meta_coexistence_revoked=0");
        $q->execute([$tenant,$conversation,$message]);
        $id=(string)$q->fetchColumn();
        return preg_match(self::PROVIDER_ID,$id)?$id:null;
    }

    public static function window(PDO $db,int $tenant,int $conversation,string $channel='whatsapp'): array
    {
        $q=$db->prepare("SELECT MAX(t.sent_utc) FROM conversations selected
            JOIN conversations thread ON thread.tenant_id=selected.tenant_id AND thread.channel_id=selected.channel_id
                AND thread.contact_id=selected.contact_id AND thread.deleted_at IS NULL
            JOIN messages m ON m.tenant_id=thread.tenant_id AND m.conversation_id=thread.id AND m.direction='in'
            JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
            WHERE selected.tenant_id=? AND selected.id=? AND selected.deleted_at IS NULL
            AND t.origin=? AND t.historical=0");
        $q->execute([$tenant,$conversation,$channel.'_live']);
        $utc=$q->fetchColumn();
        $now=time();
        if(!$utc)return ['state'=>'unknown','expires_at'=>null,'server_epoch'=>$now];
        $expires=self::orderEpoch((string)$utc,null,new DateTimeZone('UTC'))+86400;
        return ['state'=>$expires>$now?'open':'closed','expires_at'=>$expires,'server_epoch'=>$now];
    }

    public static function projection(): string
    {
        // SHA2 returns text in the connection collation on MariaDB. Compare it
        // in the indexed receipt column's charset and collation on both engines.
        return 'tr.sent_utc,tr.origin,tr.source_name,tr.template_name,tr.historical,tr.inbound_name,
            m.meta_coexistence_changed_at AS edited_epoch,m.meta_coexistence_revoked AS revoked,
            (SELECT qm.id FROM messages qm WHERE qm.tenant_id=m.tenant_id AND qm.conversation_id=m.conversation_id
                 AND qm.external_message_id=tr.quoted_provider_id
             UNION
             SELECT qm.id FROM channel_message_receipts r JOIN messages qm ON qm.id=r.message_id AND qm.tenant_id=r.tenant_id
                 WHERE r.tenant_id=m.tenant_id AND qm.conversation_id=m.conversation_id
                 AND r.provider_key=CONVERT(SHA2(tr.quoted_provider_id,256) USING ascii) COLLATE ascii_bin
                 AND r.provider_id=tr.quoted_provider_id LIMIT 1) AS quote_id';
    }

    public static function presentation(array $message,bool $english): array
    {
        $text=static fn(string $es,string $en):string=>$english?$en:$es;
        $label=trim((string)($message['source_name']??''));
        $template=trim((string)($message['template_name']??''));
        $sender=trim((string)($message['sender_name']??''));
        [$title,$detail,$icon]=match($message['origin']??null){
            'messenger_echo'=>['Messenger',$text('Desde Messenger','From Messenger'),'fa-comments'],
            'whatsapp_business'=>['WhatsApp Business',$text('Desde WhatsApp Business','From WhatsApp Business'),'fa-mobile-screen'],
            'flow'=>['Flow'.($label!==''?' · '.$label:''),$text('Flujo automático','Automated flow'),'fa-diagram-project'],
            'nivo'=>[$text('NIVO IA','NIVO AI'),$text('Asistente automático','Automated assistant'),'fa-robot'],
            'automation'=>[$text('Automatización','Automation'),$text('Regla automática','Automated rule'),'fa-bolt'],
            'api'=>[$label?:'API',$text('Enviado mediante API','Sent through API'),'fa-code'],
            'campaign'=>[$text('Campaña','Campaign').($label!==''?' · '.$label:''),$text('Campaña comercial','Campaign message'),'fa-bullhorn'],
            default=>match($message['sender_type']??''){
                'bot'=>[$text('Respuesta automática','Automated reply'),'','fa-robot'],
                'user'=>[$text('Agente','Agent').($sender!==''?' · '.$sender:''),$text('Desde ZYNKO','From ZYNKO'),'fa-display'],
                default=>['','','fa-user'],
            },
        };
        if(!empty($message['historical'])){
            $title=$title?:'WhatsApp Business';
            $detail=$text('Historial importado','Imported history');
            $icon='fa-clock-rotate-left';
        }
        if($template!==''){
            $title=$title?:$text('Plantilla','Template').' · '.$template;
            $detail.=($detail!==''?' · ':'').$text('Plantilla oficial','Approved template').' · '.$template;
        }
        return ['title'=>$title,'detail'=>$detail,'icon'=>$icon];
    }

    /** Escape the original content before applying the small WhatsApp formatting vocabulary. */
    public static function whatsappHtml(string $body): string
    {
        $parts=preg_split('/(```[\s\S]*?```|(?<!`)`[^`\n]+`(?!`))/', $body,-1,PREG_SPLIT_DELIM_CAPTURE)?:[$body];
        foreach($parts as $i=>&$part){
            if($i%2){
                $width=str_starts_with($part,"```")?3:1;
                $part='<code>'.htmlspecialchars(substr($part,$width,-$width),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</code>';
                continue;
            }
            $part=htmlspecialchars($part,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            foreach(['*'=>'strong','_'=>'em','~'=>'del'] as $mark=>$tag){
                $literal=preg_quote($mark,'/');
                $part=preg_replace('/(?<![\p{L}\p{N}'.$literal.'])'.$literal.'(?=\S)([^'.$literal.'\n]*?\S)'.$literal.'(?![\p{L}\p{N}'.$literal.'])/u','<'.$tag.'>$1</'.$tag.'>',$part)??$part;
            }
        }
        unset($part);
        return implode('',$parts);
    }

    public static function displayBody(array $message): string
    {
        $body=(string)($message['body']??'');
        if($message['direction']==='out'&&$message['sender_type']!=='bot'){
            $body=str_replace('\\n',"\n",$body);
            $body=trim(preg_replace('/^\*\*(?:Agente|Agent)\s*[-·:]\s*[^\n]+\*\*\s*\n?/iu','',$body)??$body);
        }
        return $body;
    }
}
