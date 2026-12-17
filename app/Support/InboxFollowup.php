<?php
declare(strict_types=1);
require_once __DIR__.'/ClientDirectory.php';
require_once __DIR__.'/Realtime.php';
require_once __DIR__.'/Plan.php';

final class InboxFollowup
{
    public static function save(PDO $db,int $tenant,int $actor,array $data,bool $manageAll=false): int
    {
        $cid=(int)($data['conversation_id']??0);
        $contact=(int)($data['contact_id']??0);
        $replace=(int)($data['followup_id']??0);
        $key=isset($data['request_key'])?ClientDirectory::requestKey($data['request_key']):bin2hex(random_bytes(16));
        $clients=new ClientDirectory($db,$tenant);
        if($cid){
            $linked=$clients->query('SELECT contact_id FROM conversations WHERE tenant_id=? AND id=? AND deleted_at IS NULL AND api_only=0',[$tenant,$cid])->fetchColumn();
            if(!$linked||($contact&&$contact!==(int)$linked)||!zynkoInboxConversation($db,$tenant,$cid))throw new DomainException('Conversación no disponible.');
            $contact=(int)$linked;
        }
        $zone=InboxMessageTrace::zone($db,$tenant);
        $input=isset($data['follow_up_date'],$data['follow_up_time'])
            ? (string)$data['follow_up_date'].'T'.(string)$data['follow_up_time']
            : (string)($data['follow_up_at']??'');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$input,$zone);
        if(!$date||$date->format('Y-m-d\TH:i')!==$input)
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
            $record=$clients->contact($contact,true);
            $replay=$clients->query('SELECT id,contact_id,created_by FROM conversation_followups WHERE tenant_id=? AND request_key=?',[$tenant,$key])->fetch(PDO::FETCH_ASSOC);
            if($replay){
                if((int)$replay['contact_id']!==$contact||(int)$replay['created_by']!==$actor)throw new DomainException('La solicitud pertenece a otro seguimiento.');
                $db->commit();return (int)$replay['id'];
            }
            if($date->getTimestamp()<=time())throw new DomainException('Seleccione una fecha futura válida.');
            if($record['commercial_archived_at'])throw new DomainException('Restaure el cliente antes de programar un seguimiento.');
            $assigned=$cid?$clients->query('SELECT assigned_user_id FROM conversations WHERE tenant_id=? AND id=? AND contact_id=? AND deleted_at IS NULL AND api_only=0 FOR UPDATE',[$tenant,$cid,$contact])->fetchColumn():null;
            if($cid&&$assigned===false)throw new DomainException('Conversación no disponible.');
            $uid=(int)($data['responsible']??($assigned?:$actor));
            $clients->responsible($uid);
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
            if(!$replace&&$cid)$replace=(int)$clients->query("SELECT id FROM conversation_followups WHERE tenant_id=? AND conversation_id=? AND status='pending' ORDER BY id DESC LIMIT 1",[$tenant,$cid])->fetchColumn();
            if($replace){
                $previous=self::transition($clients,$tenant,$replace,$contact,$actor,$manageAll,'cancelled');
                if((int)$previous['conversation_id']!==$cid)throw new DomainException('La conversación del seguimiento cambió.');
            }
            $note=mb_substr(trim((string)($data['follow_up_note']??'')),0,500);
            $db->prepare('INSERT INTO conversation_followups(tenant_id,conversation_id,contact_id,scheduled_zone,request_key,replaces_id,follow_up_at,note,created_by,commercial_context)
                VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$cid?:null,$contact,$zone->getName(),$key,$replace?:null,$date->format('Y-m-d H:i:s'),$note,$actor,json_encode($commercial,JSON_THROW_ON_ERROR)]);
            $id=(int)$db->lastInsertId();
            $insert=$db->prepare('INSERT INTO conversation_followup_delivery(followup_id,tenant_id,user_id,due_utc,medium) VALUES(?,?,?,?,?)');
            foreach($media as $medium)$insert->execute([$id,$tenant,$uid,gmdate('Y-m-d H:i:s',$date->getTimestamp()),$medium]);
            if($cid)self::audit($db,$tenant,$cid,$actor,['id'=>$id,'responsible'=>$uid,'media'=>$media]);
            $clients->activity($contact,$actor,$replace?'followup_rescheduled':'followup_scheduled',($replace?'#'.$replace.' → ':'').'#'.$id.' · '.$date->format('Y-m-d H:i').' '.$zone->getName().' · '.$note);
            $db->commit();
            return $id;
        }catch(Throwable $e){$db->rollBack();throw $e;}
    }

    private static function transition(ClientDirectory $clients,int $tenant,int $id,int $contact,int $actor,bool $manageAll,string $state): array
    {
        $row=$clients->query("SELECT f.*,COALESCE(f.contact_id,c.contact_id) client_id,d.user_id FROM conversation_followups f
            LEFT JOIN conversations c ON c.tenant_id=f.tenant_id AND c.id=f.conversation_id
            LEFT JOIN conversation_followup_delivery d ON d.tenant_id=f.tenant_id AND d.followup_id=f.id AND d.medium='internal'
            WHERE f.tenant_id=? AND f.id=? FOR UPDATE",[$tenant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$row||(int)$row['client_id']!==$contact||(!$manageAll&&(int)$row['created_by']!==$actor&&(int)$row['user_id']!==$actor))
            throw new DomainException('Seguimiento no disponible.');
        if($row['status']==='done'&&$state==='done')return $row;
        if($row['status']!=='pending')throw new DomainException('El seguimiento ya cambió de estado.');
        if($clients->query("SELECT 1 FROM conversation_followup_delivery WHERE tenant_id=? AND followup_id=? AND state='processing' FOR UPDATE",[$tenant,$id])->fetchColumn())
            throw new DomainException('El recordatorio se está procesando. Intente al terminar el envío.');
        $clients->query("UPDATE conversation_followup_delivery SET state='cancelled',updated_utc=UTC_TIMESTAMP()
            WHERE tenant_id=? AND followup_id=? AND state IN ('pending','ready')",[$tenant,$id]);
        $clients->query('UPDATE conversation_followups SET status=? WHERE tenant_id=? AND id=?',[$state,$tenant,$id]);
        return $row;
    }

    public static function complete(PDO $db,int $tenant,int $contact,int $id,int $actor,bool $manageAll): void
    {
        $clients=new ClientDirectory($db,$tenant);
        $db->beginTransaction();
        try{
            $clients->contact($contact,true);
            $row=self::transition($clients,$tenant,$id,$contact,$actor,$manageAll,'done');
            if($row['status']!=='done')$clients->activity($contact,$actor,'followup_completed','#'.$id);
            $db->commit();
        }catch(Throwable $error){$db->rollBack();throw $error;}
    }

    public static function agenda(PDO $db,int $tenant,int $actor,bool $manageAll,string $bucket,int $page,?int $contact=null,bool $withKpis=false): array
    {
        $clients=new ClientDirectory($db,$tenant);
        $zone=InboxMessageTrace::zone($db,$tenant);
        $now=new DateTimeImmutable('now',$zone);
        $tomorrow=$now->modify('tomorrow')->setTime(0,0);
        $source=" FROM conversation_followups f LEFT JOIN conversations c ON c.id=f.conversation_id AND c.tenant_id=f.tenant_id
            JOIN contacts ct ON ct.tenant_id=f.tenant_id AND ct.id=COALESCE(f.contact_id,c.contact_id)
            LEFT JOIN conversation_followup_delivery d ON d.tenant_id=f.tenant_id AND d.followup_id=f.id AND d.medium='internal'
            LEFT JOIN users u ON u.id=COALESCE(d.user_id,f.created_by)
            WHERE f.tenant_id=? AND (f.conversation_id IS NULL OR (c.deleted_at IS NULL AND c.api_only=0))";
        $params=[$tenant];
        if($contact!==null){$source.=' AND ct.id=?';$params[]=$contact;}
        if(!$manageAll){$source.=' AND (COALESCE(d.user_id,f.created_by)=? OR f.created_by=?)';array_push($params,$actor,$actor);}
        $kpis=[];
        if($withKpis){
            $nowUtc=gmdate('Y-m-d H:i:s',$now->getTimestamp());$nowLocal=$now->format('Y-m-d H:i:s');
            $tomorrowUtc=gmdate('Y-m-d H:i:s',$tomorrow->getTimestamp());$tomorrowLocal=$tomorrow->format('Y-m-d H:i:s');
            $kpis=$clients->query("SELECT
                SUM(f.status='pending' AND COALESCE(d.due_utc>=?,f.follow_up_at>=?) AND COALESCE(d.due_utc<?,f.follow_up_at<?)) today,
                SUM(f.status='pending' AND COALESCE(d.due_utc>=?,f.follow_up_at>=?)) upcoming,
                SUM(f.status='pending' AND COALESCE(d.due_utc<?,f.follow_up_at<?)) overdue,
                SUM(f.status='done') completed".$source,
                [$nowUtc,$nowLocal,$tomorrowUtc,$tomorrowLocal,$tomorrowUtc,$tomorrowLocal,$nowUtc,$nowLocal,...$params])->fetch(PDO::FETCH_ASSOC);
        }
        if($bucket==='done')$source.=" AND f.status='done'";
        elseif($bucket!=='history'){
            $source.=" AND f.status='pending'";
            $bounds=match($bucket){'late'=>[['<',$now]],'next'=>[['>=',$tomorrow]],'today'=>[['>=',$now],['<',$tomorrow]],default=>[]};
            foreach($bounds as [$op,$time]){
                $source.=" AND (d.due_utc $op ? OR (d.due_utc IS NULL AND f.follow_up_at $op ?))";
                array_push($params,gmdate('Y-m-d H:i:s',$time->getTimestamp()),$time->format('Y-m-d H:i:s'));
            }
        }
        $total=(int)$clients->query('SELECT COUNT(*)'.$source,$params)->fetchColumn();
        $pages=max(1,(int)ceil($total/20));$page=max(1,min($pages,$page));$offset=($page-1)*20;
        $order=in_array($bucket,['history','done'],true)?'f.id DESC':'COALESCE(d.due_utc,f.follow_up_at),f.id';
        $rows=$clients->query("SELECT f.*,ct.id client_id,ct.name client_name,d.due_utc,d.user_id,u.name responsible_name
            $source ORDER BY $order LIMIT 20 OFFSET $offset",$params)->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row){
            $row['zone']=$row['scheduled_zone']?:$zone->getName();
            $row['display_at']=$row['follow_up_at'];
            $row['overdue']=$row['status']==='pending'&&($row['due_utc']?$row['due_utc']<gmdate('Y-m-d H:i:s'):$row['follow_up_at']<$now->format('Y-m-d H:i:s'));
            $row['delivery']=$clients->query('SELECT medium,state FROM conversation_followup_delivery WHERE tenant_id=? AND followup_id=?',[$tenant,$row['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        $result=compact('rows','total','page','pages');
        if($withKpis)$result['kpis']=$kpis;
        return $result;
    }

    public static function appointment(PDO $db,int $tenant,int $actor,bool $manageAll,int $id): ?array
    {
        $clients=new ClientDirectory($db,$tenant);
        $row=$clients->query("SELECT f.*,COALESCE(f.contact_id,c.contact_id) client_id,COALESCE(d.user_id,f.created_by) user_id,d.due_utc
            FROM conversation_followups f LEFT JOIN conversations c ON c.id=f.conversation_id AND c.tenant_id=f.tenant_id
            LEFT JOIN conversation_followup_delivery d ON d.tenant_id=f.tenant_id AND d.followup_id=f.id AND d.medium='internal'
            WHERE f.tenant_id=? AND f.id=? AND f.status='pending' AND (f.conversation_id IS NULL OR (c.deleted_at IS NULL AND c.api_only=0))",[$tenant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$row||(!$manageAll&&(int)$row['user_id']!==$actor&&(int)$row['created_by']!==$actor))return null;
        $clients->contact((int)$row['client_id']);
        $zone=InboxMessageTrace::zone($db,$tenant);
        $row['display_at']=$row['due_utc']?(new DateTimeImmutable($row['due_utc'],new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d H:i:s'):$row['follow_up_at'];
        $row['delivery']=$clients->query('SELECT medium,state FROM conversation_followup_delivery WHERE tenant_id=? AND followup_id=?',[$tenant,$id])->fetchAll(PDO::FETCH_KEY_PAIR);
        return $row;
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
            $job=$db->query("SELECT d.*,f.conversation_id,f.contact_id,f.status,f.commercial_context FROM conversation_followup_delivery d JOIN conversation_followups f ON f.id=d.followup_id AND f.tenant_id=d.tenant_id WHERE d.state='pending' AND d.due_utc<=UTC_TIMESTAMP() ORDER BY d.due_utc,d.followup_id LIMIT 1 FOR UPDATE")->fetch();
            if(!$job){$db->commit();break;}
            $tenant=(int)$job['tenant_id'];$user=(int)$job['user_id'];$cid=(int)$job['conversation_id'];
            $key=[$tenant,$job['followup_id'],$job['medium']];
            $update=$db->prepare('UPDATE conversation_followup_delivery SET state=?,updated_utc=UTC_TIMESTAMP() WHERE tenant_id=? AND followup_id=? AND medium=? AND state=?');
            $update->execute(['processing',...$key,'pending']);
            $db->commit();
            $state='blocked';
            try{
                $q=$db->prepare("SELECT u.email,u.email_verified_at,ct.id contact_id,ct.phone,ct.email AS prospect_email,
                    EXISTS(SELECT 1 FROM contact_identities ci JOIN channels ch ON ch.tenant_id=ci.tenant_id AND ch.id=ci.channel_id AND ch.type='email'
                        WHERE ci.tenant_id=ct.tenant_id AND ci.contact_id=ct.id AND LOWER(TRIM(ci.external_id))=LOWER(TRIM(u.email))) AS prospect_email_alias
                    FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id AND t.status IN ('active','trial')
                    JOIN conversation_followups f ON f.tenant_id=tu.tenant_id AND f.id=? AND f.status='pending'
                    LEFT JOIN conversations c ON c.tenant_id=f.tenant_id AND c.id=f.conversation_id
                    JOIN contacts ct ON ct.tenant_id=f.tenant_id AND ct.id=COALESCE(f.contact_id,c.contact_id) AND ct.commercial_archived_at IS NULL
                    WHERE tu.tenant_id=? AND tu.user_id=? AND u.status='active' AND tu.role_code IN ('owner','admin','supervisor','agent')
                    AND (f.conversation_id IS NULL OR (c.id IS NOT NULL AND c.deleted_at IS NULL AND c.api_only=0))");
                $q->execute([$job['followup_id'],$tenant,$user]);
                $recipient=$q->fetch();
                $plan=zynkoPlanContext($db,$tenant);
                if($recipient&&zynkoPlanAllowsModule($plan,'inbox')&&(!$cid||zynkoInboxConversation($db,$tenant,$cid))){
                    if($job['medium']==='internal')$state='ready';
                    elseif(self::enabled('email')&&$job['medium']==='email'&&$recipient['email_verified_at']&&!$recipient['prospect_email_alias']&&strcasecmp(trim($recipient['email']),trim((string)$recipient['prospect_email']))!==0){
                        $result=(new NotificationService($db,$root))->send($tenant,'message',$recipient['email'],'Seguimiento pendiente','Revise su seguimiento privado en ZYNKO.',
                            ['dedupe_key'=>'followup:'.$job['followup_id'],'followup_conversation'=>$cid,'followup_contact'=>(int)$recipient['contact_id']]);
                        $state=!empty($result['success'])?'accepted':'blocked';
                    }elseif($job['medium']==='whatsapp'&&self::enabled('whatsapp')&&zynkoPlanAllowsChannel($plan,'whatsapp')&&($grant=self::grant($db,$tenant,$user))){
                        $context=json_decode((string)$job['commercial_context'],true)?:[];
                        $sender=(int)($context['whatsapp_sender']??$grant['channel']);
                        $q=$db->prepare("SELECT * FROM channels WHERE tenant_id=? AND id=? AND type='whatsapp' AND status='connected'");
                        $q->execute([$tenant,$sender===(int)$grant['channel']?$sender:0]);
                        $ch=$q->fetch();
                        $phone=preg_replace('/\D/','',(string)$recipient['phone']);
                        $peers=$db->prepare('SELECT external_id FROM contact_identities WHERE tenant_id=? AND contact_id=?');
                        $peers->execute([$tenant,$recipient['contact_id']]);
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
            if($cid)self::audit($db,$tenant,$cid,$user,['id'=>$job['followup_id'],'medium'=>$job['medium'],'state'=>$state]);
            elseif(!empty($job['contact_id']))(new ClientDirectory($db,$tenant))->activity((int)$job['contact_id'],$user,'followup_delivery','#'.$job['followup_id'].' · '.$job['medium'].' · '.$state);
            $db->commit();
            echo $job['medium'].' '.$state.PHP_EOL;
        }
    }
}
