<?php
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/../Support/ChannelSecurity.php';

final class NivoAttention
{
    public const FLAGS=['enabled','welcome','outside','pause','transfer','flows','knowledge','ai','context'];
    public static function defaults():array
    {
        return ['mode'=>'hybrid','zone'=>'America/Tegucigalpa','days'=>[1,2,3,4,5],'start'=>'08:00','end'=>'17:00',
            'exceptions'=>'','welcome_text'=>'','away_text'=>'','welcome_en'=>'','away_en'=>'','resume'=>0,'enabled'=>false,'welcome'=>true,'outside'=>true,
            'pause'=>true,'transfer'=>true,'flows'=>true,'knowledge'=>true,'ai'=>false,'context'=>true];
    }

    public static function parse(array $input):array
    {
        $p=self::defaults();
        foreach(self::FLAGS as $key)$p[$key]=!empty($input[$key]);
        foreach(['zone','mode','start','end','welcome_text','away_text','welcome_en','away_en','exceptions'] as $key){
            $p[$key]=trim((string)($input[$key]??''));
            if(mb_strlen($p[$key])>($key==='exceptions'?4000:600))throw new InvalidArgumentException('Texto demasiado largo.');
        }
        $p['days']=array_values(array_unique(array_map('intval',(array)($input['days']??[]))));
        $p['resume']=filter_var($input['resume']??0,FILTER_VALIDATE_INT);
        $clock='(?:[01]\d|2[0-3]):[0-5]\d';
        if(!in_array($p['zone'],DateTimeZone::listIdentifiers(),true)||!in_array($p['mode'],['always','hybrid','outside','human'],true)
            ||array_diff($p['days'],range(1,7))||!preg_match("/^$clock-$clock$/D",$p['start'].'-'.$p['end'])||$p['start']>=$p['end']
            ||$p['resume']===false||$p['resume']<0||$p['resume']>10080)throw new InvalidArgumentException('Revise el modo, horario y minutos de reactivación.');
        $seen=[];
        foreach(preg_split('/\R/u',$p['exceptions'],-1,PREG_SPLIT_NO_EMPTY) as $line){
            if(!preg_match("/^(\d{4}-\d\d-\d\d)(?: ($clock)-($clock))?$/D",trim($line),$m)
                ||DateTimeImmutable::createFromFormat('!Y-m-d',$m[1])?->format('Y-m-d')!==$m[1]
                ||isset($seen[$m[1]])||(isset($m[2])&&$m[2]>=$m[3]))throw new InvalidArgumentException('Fecha u horario de excepción no válido.');
            $seen[$m[1]]=true;
        }
        return $p;
    }

    public static function schedule(array $p,?DateTimeImmutable $at=null):array
    {
        $local=($at??new DateTimeImmutable())->setTimezone(new DateTimeZone($p['zone']));
        $day=in_array((int)$local->format('N'),$p['days'],true);
        [$start,$end]=[$p['start'],$p['end']];
        foreach(preg_split('/\R/u',$p['exceptions']) as $line){
            [$date,$hours]=array_pad(explode(' ',trim($line),2),2,'');
            if($date!==$local->format('Y-m-d'))continue;
            $day=$hours!=='';
            if($day)[$start,$end]=explode('-',$hours);
        }
        $open=$day&&$local->format('H:i')>=$start&&$local->format('H:i')<$end;
        $allow=$p['enabled']&&match($p['mode']){
            'always'=>true,'hybrid'=>$open||$p['outside'],'outside'=>!$open,default=>false
        };
        return ['allowed'=>$allow,'open'=>$open];
    }

    public static function policies(PDO $db,int $tid):array
    {
        $q=$db->prepare('SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=?');
        $q->execute([$tid]);
        return json_decode($q->fetchColumn()?:'{}',true,64,JSON_THROW_ON_ERROR)['attention']??[];
    }

    public static function save(PDO $db,int $tid,int $channel,?array $policy):void
    {
        $db->beginTransaction();
        try{
            $db->prepare('INSERT INTO bot_profiles(tenant_id) VALUES(?) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)')->execute([$tid]);
            $q=$db->prepare('SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=? FOR UPDATE');
            $q->execute([$tid]);
            $data=json_decode($q->fetchColumn()?:'{}',true,64,JSON_THROW_ON_ERROR);
            $scope='channel_'.$channel;
            if($policy===null)unset($data['attention'][$scope]);
            else $data['attention'][$scope]=$policy;
            $db->prepare('UPDATE bot_profiles SET channel_policy_json=? WHERE tenant_id=?')->execute([json_encode((object)$data,JSON_THROW_ON_ERROR),$tid]);
            $db->commit();
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    public static function state(PDO $db,int $tid,int $cid,bool $lock=false):array
    {
        $q=$db->prepare("SELECT c.channel_id,c.assigned_user_id,c.status,c.api_only,c.archived_at
            FROM conversations c WHERE c.tenant_id=? AND c.id=? AND c.deleted_at IS NULL".($lock?' FOR UPDATE':''));
        $q->execute([$tid,$cid]);$row=$q->fetch(PDO::FETCH_ASSOC);
        $off=['allowed'=>false,'configured'=>false,'paused'=>false,'policy'=>[],'open'=>false,'bot'=>false,'after'=>0];
        if(!$row)return $off;
        $q=$db->prepare("SELECT reason,after_message_id,until_utc,(until_utc IS NULL OR until_utc>UTC_TIMESTAMP()) held
            FROM nivo_attention_state WHERE tenant_id=? AND conversation_id=?".($lock?' FOR UPDATE':''));
        $q->execute([$tid,$cid]);
        $row+=($q->fetch(PDO::FETCH_ASSOC)?:['reason'=>'','after_message_id'=>0,'held'=>0]);
        $q=$db->prepare("SELECT ch.type,ch.status AS channel_status,ch.settings_json,b.enabled,b.channel_policy_json
            FROM channels ch LEFT JOIN bot_profiles b ON b.tenant_id=ch.tenant_id WHERE ch.tenant_id=? AND ch.id=?");
        $q->execute([$tid,$row['channel_id']]);$channel=$q->fetch(PDO::FETCH_ASSOC);
        if(!$channel)return $off;
        $row+=$channel;
        $plan=zynkoPlanContext($db,$tid,false);
        if(!zynkoPlanAllowsChannel($plan,$row['type']))return $off;
        $base=json_decode($row['channel_policy_json']?:'{}',true,64,JSON_THROW_ON_ERROR);
        $p=$base['attention']['channel_'.$row['channel_id']]??$base['attention']['channel_0']??null;
        $mode=ChannelSecurity::settings($row)['attention_mode']??null;
        $paused=$row['reason']&&$row['held'];
        $bot=zynkoPlanAllowsModule($plan,'chatbot')&&$row['enabled']&&in_array($row['type'],$base['channels']??[$row['type']],true);
        $schedule=$p?self::schedule($p):['allowed'=>$mode==='nivo'||($mode===null&&(empty($plan['institutional'])||$row['type']==='webchat')),'open'=>true];
        $canAnswer=($row['channel_status']==='connected'||$row['type']==='webchat')&&$schedule['allowed']&&!$row['archived_at']&&!$row['api_only']
            &&in_array($row['status'],['open','pending'],true)&&$mode!=='external_agent'&&($p?$bot:($bot||zynkoPlanAllowsModule($plan,'automations')));
        $eligible=$canAnswer&&!$row['assigned_user_id'];
        return ['allowed'=>$eligible&&!$paused,'eligible'=>$eligible,'can_answer'=>$canAnswer,'assigned'=>(int)$row['assigned_user_id'],'configured'=>!!$p,'paused'=>$paused,'policy'=>$p??[],'open'=>$schedule['open'],'bot'=>$bot,'transfer'=>$row['reason']==='transfer','after'=>(int)$row['after_message_id']];
    }

    /** Claim an inbound event in the same transaction as its automated output. */
    public static function claim(PDO $db,int $tid,int $cid,int $message):bool
    {
        if(!$db->inTransaction())throw new LogicException('Attention requires a transaction.');
        self::lockConversation($db,$tid,$cid);

        $q=$db->prepare("INSERT INTO nivo_attention_events(tenant_id,message_id)
            SELECT tenant_id,id FROM messages WHERE tenant_id=? AND conversation_id=? AND id=?
            AND direction='in' AND sender_type='contact' AND meta_coexistence_revoked=0");
        try{
            $q->execute([$tid,$cid,$message]);
            return $q->rowCount()===1;
        }catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)===1062)return false;
            throw $error;
        }
    }

    /** Serialize dispatch authorization with intervention, without holding locks during HTTP. */
    public static function lockConversation(PDO $db,int $tid,int $cid):void
    {
        $q=$db->prepare('SELECT id FROM conversations WHERE tenant_id=? AND id=? FOR UPDATE');
        $q->execute([$tid,$cid]);
    }

    public static function hold(PDO $db,int $tid,int $cid,string $reason):void
    {
        self::lockConversation($db,$tid,$cid);
        $state=self::state($db,$tid,$cid,true);
        $auto=in_array($reason,['agent','external'],true);
        if(!$state['configured']||($auto&&!$state['policy']['pause']))return;
        if(!in_array($reason,['','manual','agent','external','transfer'],true))throw new InvalidArgumentException('Estado inválido.');
        $minutes=$auto?(int)$state['policy']['resume']:0;
        $until=$minutes?gmdate('Y-m-d H:i:s',time()+60*$minutes):null;
        $db->prepare("INSERT INTO nivo_attention_state(tenant_id,conversation_id,reason,until_utc,after_message_id)
            SELECT ?,?,?,?,COALESCE(MAX(id),0) FROM messages WHERE tenant_id=? AND conversation_id=?
            ON DUPLICATE KEY UPDATE until_utc=IF(reason IN ('manual','transfer') AND VALUES(reason) IN ('agent','external'),NULL,VALUES(until_utc)),
            reason=IF(reason IN ('manual','transfer') AND VALUES(reason) IN ('agent','external'),reason,VALUES(reason)),after_message_id=VALUES(after_message_id)")
            ->execute([$tid,$cid,$reason,$until,$tid,$cid]);
        if($reason==='')return;
        $db->prepare("UPDATE channel_outbox o JOIN messages m ON m.id=o.message_id AND m.tenant_id=o.tenant_id
            SET o.state='failed',o.last_error='Respuesta cancelada por intervención en la conversación.',
                m.status=IF(m.status IN ('queued','retrying'),'failed',m.status)
            WHERE o.tenant_id=? AND o.conversation_id=? AND m.sender_type='bot' AND o.state IN ('queued','retrying')")
            ->execute([$tid,$cid]);
    }
}
