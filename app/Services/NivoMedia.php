<?php
declare(strict_types=1);
require_once __DIR__.'/../Support/InboxMedia.php';
require_once __DIR__.'/ChannelProviderGateway.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/OpenAIProviderService.php';
require_once __DIR__.'/NivoAttention.php';
require_once __DIR__.'/MediaExtraction.php';

final class NivoMedia
{
    const FLAGS=['audio','video','visual','translation','summary','context'];
    private array $env;
    private OpenAIProviderService $ai;
    public function __construct(private PDO $db,private string $root){
        $this->env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
        $this->ai=new OpenAIProviderService($db,$root);
    }

    private function query(string $sql,array $args):PDOStatement{
        $q=$this->db->prepare($sql);$q->execute($args);return $q;
    }

    public function policy(int $tid):array{
        $raw=$this->query('SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=?',[$tid])->fetchColumn();
        return json_decode($raw?:'{}',true,64,JSON_THROW_ON_ERROR)['media']??['mode'=>'manual'];
    }

    public function save(int $tid,array $input):void{
        $p=['mode'=>$input['mode']??'manual','locale'=>$input['locale']??'es'];
        if(!in_array($p['mode'],['manual','auto','smart'],true)||!in_array($p['locale'],['es','en'],true))throw new DomainException();
        foreach(self::FLAGS as $flag)$p[$flag]=!empty($input[$flag]);
        if($p['mode']==='smart'&&!$p['context'])throw new DomainException();
        $this->query("INSERT INTO bot_profiles(tenant_id,channel_policy_json) VALUES(?,JSON_OBJECT('media',JSON_EXTRACT(?,'$')))
          ON DUPLICATE KEY UPDATE channel_policy_json=JSON_SET(COALESCE(channel_policy_json,JSON_OBJECT()),'$.media',JSON_EXTRACT(?,'$'))",
          [$tid,json_encode($p),json_encode($p)]);
    }

    private static function kind(array $file):string{
        $mime=InboxMedia::mime($file['mime']??'');
        if($mime)return explode('/',$mime)[0];
        return in_array(strtolower(trim($file['mime']??'')),['','application/octet-stream','binary/octet-stream'],true)&&!empty($file['provider_id'])&&in_array($file['provider_type']??'',['audio','video'],true)?$file['provider_type']:'';
    }

    private function asset(int $tid,int $mid,int $idx):array{
        $ch=$this->query("SELECT ch.*,c.id media_conversation_id,m.media_json,m.direction,m.body
            FROM messages m JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id
            JOIN channels ch ON ch.tenant_id=c.tenant_id AND ch.id=c.channel_id
            JOIN tenants t ON t.id=m.tenant_id AND t.status='active'
            WHERE m.tenant_id=? AND m.id=? AND m.meta_coexistence_revoked=0 AND c.deleted_at IS NULL AND c.api_only=0",[$tid,$mid])->fetch(PDO::FETCH_ASSOC);
        $plan=zynkoPlanContext($this->db,$tid);
        if(!$ch||!zynkoPlanAllowsModule($plan,'chatbot')||!zynkoPlanAllowsModule($plan,'inbox')||!zynkoPlanAllowsChannel($plan,$ch['type']))throw new DomainException('blocked');
        $file=json_decode($ch['media_json']?:'[]',true)[$idx]??null;
        $kind=is_array($file)?self::kind($file):'';
        if(!$kind||empty($file['provider_id'])&&!str_starts_with($file['url']??'','uploads/'))throw new DomainException('format');
        $p=$this->policy($tid);
        $tasks=[];
        if(!empty($p[$kind]))$tasks[]='text';
        if($kind==='video'&&!empty($p['visual']))$tasks[]='visual';
        if(!$tasks)throw new DomainException('blocked');
        if(!empty($p['summary']))$tasks[]='summary';
        if(!empty($p['translation'])&&in_array('text',$tasks,true))$tasks[]='translation';
        return [$ch,$file,$kind,$p,$tasks,hash('sha256',json_encode($file,JSON_THROW_ON_ERROR))];
    }

    private function result(array $job):array{
        return empty($job['result_cipher'])?[]:json_decode(ZynkoSecrets::open($job['result_cipher'],$this->env,'media'),true,32,JSON_THROW_ON_ERROR);
    }

    public function access(int $tid,int $mid,int $idx,int $uid,bool $start):array{
        [$ch,$file,$kind,$p,$tasks,$hash]=$this->asset($tid,$mid,$idx);
        $pk=[$tid,$mid,$idx];
        $cid=(int)$ch['media_conversation_id'];
        $job=$this->query('SELECT * FROM nivo_media_jobs WHERE tenant_id=? AND message_id=? AND asset_index=?',$pk)->fetch(PDO::FETCH_ASSOC);
        if($job){
            if(!hash_equals($hash,$job['asset_hash']))throw new DomainException('blocked');
            $data=$this->result($job);
            if(!in_array('text',$tasks,true))unset($data['segments'],$data['language']);
            if(array_diff(explode(',',$job['tasks']),$tasks))unset($data['translation'],$data['summary']);
            $result=array_intersect_key($data,array_flip([...$tasks,'segments','language']));
            if($uid&&$result)$this->audit($tid,$cid,$uid,$mid,'read');
            return ['state'=>$job['state'],'result'=>$result];
        }
        if(!$this->ai->mediaReady($tid,$ch['type'],in_array('text',$tasks,true)))return ['state'=>'unavailable'];
        if(!$start)return ['state'=>'ready'];
        $mode=$uid?'manual':$p['mode'];
        if(!$uid&&($mode==='manual'||$ch['direction']!=='in'))throw new DomainException('blocked');
        $insert=$this->query("INSERT INTO nivo_media_jobs(tenant_id,message_id,asset_index,asset_hash,requested_by,mode,tasks)
            VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE message_id=VALUES(message_id)",[...$pk,$hash,$uid?:null,$mode,implode(',',$tasks)]);
        if($insert->rowCount())$this->audit($tid,$cid,$uid,$mid,'queued');
        return ['state'=>'queued'];
    }

    private function audit(int $tid,int $cid,int $uid,int $mid,string $event):void{
        if(!$uid)return; // Automatic jobs retain their own mode, stage and timestamps.
        $this->query('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,?,?)',
            [$tid,$cid,$uid?:null,'media_'.$event,json_encode(['message_id'=>$mid])]);
    }

    private function smartAllowed(int $tid,int $cid):bool{
        $state=NivoAttention::state($this->db,$tid,$cid);
        return $state['allowed']&&$state['bot']&&($state['policy']['ai']??true)&&($state['policy']['context']??true);
    }

    public function incoming(int $tid,int $cid,int $mid,array $assets,string $text):void{
        $p=$this->policy($tid);
        if($p['mode']==='manual')return;
        if($p['mode']==='smart'&&(!$p['context']||!$this->smartAllowed($tid,$cid)
            ||($text!==''&&!preg_match('/^\[.+\]$|audio|video|vídeo|voz|transcri|escucha|listen|watch/iu',$text))))return;
        foreach($assets as $idx=>$file){
            if(!is_array($file)||!self::kind($file))continue;
            try{$this->access($tid,$mid,(int)$idx,0,true);}catch(DomainException){}
        }
    }

    public function context(int $tid,int $cid):array{
        if(empty($this->policy($tid)['context'])||!$this->smartAllowed($tid,$cid))return [];
        $rows=$this->query("SELECT j.* FROM messages m JOIN nivo_media_jobs j ON j.tenant_id=m.tenant_id AND j.message_id=m.id
             WHERE m.tenant_id=? AND m.conversation_id=? AND m.direction='in' AND m.meta_coexistence_revoked=0 AND j.state='done'
             ORDER BY m.id DESC LIMIT 3",[$tid,$cid]);
        $items=[];
        foreach($rows->fetchAll(PDO::FETCH_ASSOC) as $job){
            try{
                $data=$this->access($tid,(int)$job['message_id'],(int)$job['asset_index'],0,false)['result']??[];
                foreach(['text','visual'] as $field)if(!empty($data[$field]))$items[]=mb_substr($data[$field],0,1600);
            }catch(DomainException){}
        }
        return $items;
    }

    public function work():string{
        if(PHP_SAPI!=='cli')throw new LogicException();
        if(!$this->db->query("SELECT GET_LOCK(CONCAT('nivo.av.',LEFT(SHA2(DATABASE(),256),32)),0)")->fetchColumn())return 'busy';
        try{
            $this->db->exec("UPDATE nivo_media_jobs SET state='review' WHERE state='running' AND updated_at<NOW()-INTERVAL 10 MINUTE");
            $job=$this->db->query("SELECT * FROM nivo_media_jobs WHERE state='queued' ORDER BY created_at,message_id,asset_index LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if(!$job)return 'idle';
            $tid=(int)$job['tenant_id'];$mid=(int)$job['message_id'];$idx=(int)$job['asset_index'];$uid=(int)$job['requested_by'];
            $pk=[$tid,$mid,$idx];$where=' WHERE tenant_id=? AND message_id=? AND asset_index=?';
            if(!$this->query("UPDATE nivo_media_jobs SET state='running' $where AND state='queued'",$pk)->rowCount())return 'busy';
            try{
                $tasks=explode(',',$job['tasks']);
                $check=function()use($tid,$mid,$idx,$uid,$tasks,$job){
                    [$ch,$file,$kind,$p,$allowed,$hash]=$this->asset($tid,$mid,$idx);
                    if(!hash_equals($hash,$job['asset_hash'])||array_diff($tasks,$allowed)||(!$uid&&$job['mode']!==$p['mode']))throw new DomainException('blocked');
                    if($uid&&!$this->query("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE u.status='active' AND tu.tenant_id=? AND u.id=?",[$tid,$uid])->fetchColumn())throw new DomainException('blocked');
                    if($job['mode']==='smart'&&!$this->smartAllowed($tid,(int)$ch['media_conversation_id']))throw new DomainException('blocked');
                    return [$ch,$file,$kind,$p];
                };
                [$ch,$file,$kind,$p]=$check();
                $cid=(int)$ch['media_conversation_id'];
                if(!$this->ai->mediaReady($tid,$ch['type'],in_array('text',$tasks,true)))throw new DomainException('blocked');
                [$stream,,$mime]=InboxMedia::source($this->db,$this->root,$ch,$file);
                if(!str_starts_with($mime,$kind.'/'))throw new DomainException('format');
                $extract=new MediaExtraction($this->env,$stream,$mime);
                $result=[];
                foreach(['text','visual','details'] as $task){
                    $input=['locale'=>$p['locale']];
                    if($task==='details'){
                        $input['keys']=array_values(array_intersect($tasks,['summary','translation']));
                        if(isset($result['text'])&&empty($result['language']))$input['keys'][]='language';
                        if(!$input['keys'])continue;
                        $input['text']=json_encode(array_intersect_key($result,array_flip(['text','visual'])),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                    }elseif(!in_array($task,$tasks,true))continue;
                    elseif($task==='text')[$input['file'],$input['seconds']]=$extract->audio();
                    else{$input['content']=$extract->frames();$input['keys']=['visual'];}
                    $check();
                    $this->query("UPDATE nivo_media_jobs SET stage=? $where",[$task,...$pk]);
                    $result+=$this->ai->mediaStep($tid,$cid,$ch['type'],$task,$input);
                    $cipher=ZynkoSecrets::seal(json_encode($result,JSON_THROW_ON_ERROR),$this->env,'media');
                    $this->query("UPDATE nivo_media_jobs SET result_cipher=? $where",[$cipher,...$pk]);
                }
                $state='done';
            }catch(DomainException $e){$state=in_array($e->getMessage(),['format','duration','blocked'],true)?$e->getMessage():'blocked';}
            catch(Throwable $e){$state='review';error_log('NIVO media: '.get_class($e));}
            $this->query("UPDATE nivo_media_jobs SET state=? $where",[$state,...$pk]);
            if(isset($cid))$this->audit($tid,$cid,$uid,$mid,$state);
            return $state;
        }finally{$this->db->query("SELECT RELEASE_LOCK(CONCAT('nivo.av.',LEFT(SHA2(DATABASE(),256),32)))");}
    }
}
