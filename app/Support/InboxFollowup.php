<?php
declare(strict_types=1);

final class InboxFollowup
{
    public static function save(PDO $db,int $tenant,int $actor,array $data): void
    {
        $cid=(int)$data['conversation_id'];
        $zone=InboxMessageTrace::zone($db,$tenant);
        $input=isset($data['follow_up_date'],$data['follow_up_time'])
            ? (string)$data['follow_up_date'].'T'.(string)$data['follow_up_time']
            : (string)($data['follow_up_at']??'');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$input,$zone);
        if(!$date||$date->format('Y-m-d\TH:i')!==$input||$date->getTimestamp()<=time())
            throw new DomainException('Seleccione una fecha futura válida.');
        $start=(string)($data['commercial_start_date']??'');
        if($start!==''){
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$start,$zone);
            if(!$parsed||$parsed->format('Y-m-d')!==$start)throw new DomainException('Seleccione una fecha tentativa válida.');
        }
        $commercial=[
            'product'=>mb_substr(trim((string)($data['commercial_product']??'')),0,120),
            'start_date'=>$start,
            'next_action'=>mb_substr(trim((string)($data['commercial_next_action']??'')),0,240),
        ];
        $db->beginTransaction();
        try{
            $q=$db->prepare('SELECT assigned_user_id FROM conversations WHERE tenant_id=? AND id=? AND deleted_at IS NULL AND api_only=0 FOR UPDATE');
            $q->execute([$tenant,$cid]);
            $assigned=$q->fetchColumn();
            if($assigned===false)throw new DomainException('Conversación no disponible.');
            $uid=(int)($data['responsible']??($assigned?:$actor));
            $q=$db->prepare("SELECT u.id FROM users u JOIN tenant_users tu ON u.id=tu.user_id WHERE u.id=? AND tu.tenant_id=? AND u.status='active'");
            $q->execute([$uid,$tenant]);
            if(!$q->fetchColumn())throw new DomainException('Responsable no disponible.');
            $media=['internal'];
            foreach(['email','whatsapp'] as $medium)if(!empty($data['notify_'.$medium])){
                if(!self::enabled($medium))throw new DomainException('Canal de recordatorio no autorizado.');
                if($medium==='whatsapp'){
                    $grant=self::grant($db,$tenant,$uid);
                    $channel=(int)($data['whatsapp_sender']??($grant['channel']??0));
                    if(!$grant||$channel!==(int)$grant['channel']){
                        throw new DomainException('Seleccione el canal autorizado para el responsable.');
                    }
                    $commercial['whatsapp_sender']=$channel;
                }
                $media[]=$medium;
            }
            $db->prepare("UPDATE conversation_followup_delivery d JOIN conversation_followups f ON f.id=d.followup_id AND f.tenant_id=d.tenant_id SET d.state='cancelled',d.updated_utc=UTC_TIMESTAMP() WHERE f.tenant_id=? AND f.conversation_id=? AND d.state IN ('pending','ready')")->execute([$tenant,$cid]);
            $db->prepare("UPDATE conversation_followups SET status='cancelled' WHERE tenant_id=? AND conversation_id=? AND status='pending'")->execute([$tenant,$cid]);
            $db->prepare('INSERT INTO conversation_followups(tenant_id,conversation_id,follow_up_at,note,created_by,commercial_context) VALUES(?,?,?,?,?,?)')->execute([$tenant,$cid,$date->format('Y-m-d H:i:s'),mb_substr(trim((string)($data['follow_up_note']??'')),0,500),$actor,json_encode($commercial,JSON_THROW_ON_ERROR)]);
            $id=(int)$db->lastInsertId();
            $insert=$db->prepare('INSERT INTO conversation_followup_delivery(followup_id,tenant_id,user_id,due_utc,medium) VALUES(?,?,?,?,?)');
            foreach($media as $medium)$insert->execute([$id,$tenant,$uid,gmdate('Y-m-d H:i:s',$date->getTimestamp()),$medium]);
            self::audit($db,$tenant,$cid,$actor,['id'=>$id,'responsible'=>$uid,'media'=>$media]);
            $db->commit();
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    private static function audit(PDO $db,int $tenant,int $cid,int $actor,array $details): void
    {
        $db->prepare("INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,'followup',?)")->execute([$tenant,$cid,$actor,json_encode($details,JSON_THROW_ON_ERROR)]);
    }

    private static function config():array
    {
        static $config;
        return $config??=parse_ini_file(zynkoEnvFile(dirname(__DIR__,2)),false,INI_SCANNER_RAW)?:[];
    }
    public static function enabled(string $medium):bool
    {
        return (self::config()['ZYNKO_FOLLOWUP_'.strtoupper($medium)]??'')==='1';
    }
    public static function availability(PDO $db, string $root, int $tenant, array $agents): array
    {
        require_once __DIR__.'/../Services/NotificationService.php';
        require_once __DIR__.'/ChannelSecurity.php';
        $emailReady = self::enabled('email') && (new NotificationService($db,$root))->canSendMessageNotice($tenant);
        $whatsappReady = self::enabled('whatsapp') && zynkoPlanAllowsChannel(zynkoPlanContext($db,$tenant),'whatsapp');
        $email = $db->prepare('SELECT email_verified_at FROM users WHERE id=? AND status=?');
        $channel = $db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp' AND status='connected'");
        $result = [];
        foreach ($agents as $agent) {
            $user = (int)$agent['id'];
            $status = ['email'=>'email_config','whatsapp'=>'whatsapp_config'];
            if ($emailReady) {
                $email->execute([$user,'active']);
                $status['email'] = $email->fetchColumn() ? '' : 'email_recipient';
            }
            if ($whatsappReady) {
                $grant = self::grant($db,$tenant,$user);
                $status['whatsapp'] = 'whatsapp_recipient';
                if ($grant) {
                    $channel->execute([$tenant,$grant['channel']]);
                    $configured = $channel->fetch();
                    if($configured&&in_array(ChannelSecurity::mode($configured),['meta_cloud','meta_coexistence'],true)){
                        $status['whatsapp']='';
                        $status['sender']=['id'=>(int)$configured['id'],'name'=>$configured['name']];
                    }else $status['whatsapp']='whatsapp_config';
                }
            }
            $result[$user] = $status;
        }
        return $result;
    }

    private static function grant(PDO $db,int $tenant,int $user):?array
    {
        $q=$db->prepare("SELECT u.uuid AS agent,t.uuid AS company FROM users u JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id WHERE u.id=? AND t.id=? AND u.status='active' AND t.status='active'");
        $q->execute([$user,$tenant]);
        $identity=$q->fetch();
        if(!$identity)return null;
        $key='ZYNKO_FOLLOWUP_GRANT_'.$tenant.'_'.$user;
        $grant=json_decode((string)(self::config()[$key]??''),true);
        if(($grant['agent']??null)!==$identity['agent']||($grant['company']??null)!==$identity['company']
            ||($grant['verified']??false)!==true||($grant['authorized']??false)!==true
            ||(int)($grant['until']??0)<=time()||!is_string($grant['phone']??null)||!preg_match('/^[1-9]\d{6,14}$/D',$grant['phone']??'')
            ||empty($grant['channel'])||empty($grant['template']))return null;
        return $grant;
    }

    public static function run(PDO $db,string $root):void
    {
        $db->exec("UPDATE conversation_followup_delivery SET state='uncertain',updated_utc=UTC_TIMESTAMP() WHERE state='processing' AND updated_utc<UTC_TIMESTAMP()-INTERVAL 15 MINUTE");
        for($i=0;$i<50;$i++){
            $db->beginTransaction();
            $job=$db->query("SELECT d.*,f.conversation_id,f.status,f.commercial_context FROM conversation_followup_delivery d JOIN conversation_followups f ON f.id=d.followup_id AND f.tenant_id=d.tenant_id WHERE d.state='pending' AND d.due_utc<=UTC_TIMESTAMP() ORDER BY d.due_utc,d.followup_id LIMIT 1 FOR UPDATE")->fetch();
            if(!$job){$db->commit();break;}
            $tenant=(int)$job['tenant_id'];$user=(int)$job['user_id'];$cid=(int)$job['conversation_id'];
            $key=[$tenant,$job['followup_id'],$job['medium']];
            $update=$db->prepare('UPDATE conversation_followup_delivery SET state=?,updated_utc=UTC_TIMESTAMP() WHERE tenant_id=? AND followup_id=? AND medium=? AND state=?');
            $update->execute(['processing',...$key,'pending']);
            $db->commit();
            $state='blocked';
            try{
                $q=$db->prepare("SELECT u.email,u.email_verified_at,ct.phone,ct.email AS prospect_email FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id AND t.status='active' JOIN conversations c ON c.tenant_id=tu.tenant_id JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id JOIN conversation_followups f ON f.tenant_id=c.tenant_id AND f.conversation_id=c.id WHERE tu.tenant_id=? AND tu.user_id=? AND u.status='active' AND c.id=? AND f.id=? AND f.status='pending'");
                $q->execute([$tenant,$user,$cid,$job['followup_id']]);
                $recipient=$q->fetch();
                $plan=zynkoPlanContext($db,$tenant);
                if($recipient&&zynkoPlanAllowsModule($plan,'inbox')&&zynkoInboxConversation($db,$tenant,$cid)){
                    if($job['medium']==='internal')$state='ready';
                    elseif(self::enabled('email')&&$job['medium']==='email'&&$recipient['email_verified_at']&&strcasecmp(trim($recipient['email']),trim((string)$recipient['prospect_email']))!==0){
                        $result=(new NotificationService($db,$root))->send($tenant,'message',$recipient['email'],'Seguimiento pendiente','Revise su seguimiento privado en ZYNKO.',['dedupe_key'=>'followup:'.$job['followup_id'],'followup_conversation'=>$cid]);
                        $state=!empty($result['success'])?'accepted':'blocked';
                    }elseif($job['medium']==='whatsapp'&&self::enabled('whatsapp')&&zynkoPlanAllowsChannel($plan,'whatsapp')&&($grant=self::grant($db,$tenant,$user))){
                        $context=json_decode((string)$job['commercial_context'],true)?:[];
                        $sender=(int)($context['whatsapp_sender']??$grant['channel']);
                        $q=$db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp' AND status='connected'");
                        $q->execute([$tenant,$sender===(int)$grant['channel']?$sender:0]);
                        $ch=$q->fetch();
                        $phone=preg_replace('/\D/','',(string)$recipient['phone']);
                        $peers=$db->prepare('SELECT ci.external_id FROM contact_identities ci JOIN conversations c ON c.tenant_id=ci.tenant_id AND c.contact_id=ci.contact_id WHERE c.tenant_id=? AND c.id=?');
                        $peers->execute([$tenant,$cid]);
                        $destinations=[$phone];
                        foreach($peers->fetchAll(PDO::FETCH_COLUMN) as $peer)$destinations[]=preg_replace('/\D/','',(string)$peer);
                        if($ch&&in_array(ChannelSecurity::mode($ch),['meta_cloud','meta_coexistence'],true)&&!in_array($grant['phone'],$destinations,true)){
                            $result=(new ChannelProviderGateway($db,$root))->sendApprovedTemplate($ch,(string)$grant['template'],(string)$grant['phone'],[]);
                            $state=!empty($result['messages'][0]['id'])?'accepted':'uncertain';
                        }
                    }
                }
            }catch(Throwable $e){$state='uncertain';fwrite(STDERR,'followup '.(int)$job['followup_id'].' '.get_class($e).PHP_EOL);}
            $db->beginTransaction();
            $update->execute([$state,...$key,'processing']);
            self::audit($db,$tenant,$cid,$user,['id'=>$job['followup_id'],'medium'=>$job['medium'],'state'=>$state]);
            $db->commit();
            echo $job['medium'].' '.$state.PHP_EOL;
        }
    }
}
