<?php
declare(strict_types=1);

require_once __DIR__.'/../Support/ApiIntegration.php';
require_once __DIR__.'/../Support/ZynkoSecrets.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/InfrastructureMonitor.php';

final class IntegrationWebhooks
{
    public const EVENTS=['request.recorded','request.acknowledged','message.status','email.status'];
    private const MAX_ATTEMPTS=12;

    public function __construct(private PDO $db,private array $env,private string $root) {}

    public static function record(PDO $db,int $tenant,int $integration,int $channel,int $message,string $operation,?string $receipt): void
    {
        $db->prepare('INSERT INTO integration_event_sources
            (message_id,tenant_id,integration_id,channel_id,operation,receipt_key,recorded_at)
            VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([$message,$tenant,$integration,$channel,$operation,$receipt]);
    }

    public function destination(string $url): array
    {
        $parts=parse_url($url);
        $host=strtolower($parts['host']??'');
        if(strlen($url)>500||!filter_var($url,FILTER_VALIDATE_URL)||($parts['scheme']??'')!=='https'
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])
            ||(isset($parts['port'])&&$parts['port']!==443)||preg_match('~[[:cntrl:] \\\\]~',$url)
            ||!str_contains($host,'.')||filter_var($host,FILTER_VALIDATE_IP)
            ||!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)){
            throw new DomainException('Indique un destino HTTPS público válido en el puerto 443.');
        }
        $ip=ZynkoInfrastructureMonitor::resolvePublicAddress($host,$this->env,$this->root);
        if(!$ip)throw new DomainException('El destino debe resolver únicamente a direcciones públicas autorizadas.');
        return [$host,$ip];
    }

    private function emailEnvironments(array $binding): array
    {
        if((int)$binding['channel_id']!==0)return [];
        $tenant=(int)$binding['tenant_id'];
        $plan=zynkoPlanContext($this->db,$tenant,false);
        if(!zynkoPlanAllowsModule($plan,'api')||!zynkoPlanAllowsModule($plan,'email')||!zynkoPlanAllowsModule($plan,'integrations'))return [];
        $q=$this->db->prepare("SELECT k.scopes_json FROM api_keys k
            JOIN api_client_policies p ON p.api_key_id=k.id AND p.tenant_id=k.tenant_id
            JOIN tenants t ON t.id=k.tenant_id
            WHERE k.tenant_id=? AND COALESCE(k.integration_id,k.id)=? AND k.channel_id IS NULL
            AND k.revoked_at IS NULL AND (k.expires_at IS NULL OR k.expires_at>NOW()) AND p.active=1
            AND t.status NOT IN ('suspended','closed')");
        $q->execute([$tenant,$binding['integration_id']]);
        $allowed=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $encoded){
            $scopes=json_decode($encoded,true)?:[];
            if(!in_array('email:read',$scopes,true)||!in_array('webhooks:subscribe',$scopes,true))continue;
            foreach(['test','production'] as $environment)if(in_array('email:'.$environment,$scopes,true))$allowed[$environment]=$environment;
        }
        return array_values($allowed);
    }

    private function collectEmail(array $binding): void
    {
        $environments=$this->emailEnvironments($binding);
        if(!$environments||!in_array('email.status',json_decode($binding['events_json'],true)?:[],true))return;
        $params=implode(',',array_fill(0,count($environments),'?'));
        $q=$this->db->prepare("SELECT e.state,e.occurred_at,r.request_id,r.environment,
            SHA2(CONCAT(? ,':email:',e.id),256) event_id FROM email_api_events e
            JOIN email_api_requests r ON r.id=e.request_row_id
            WHERE r.tenant_id=? AND r.integration_id=? AND e.occurred_at>=? AND r.environment IN ($params)
            AND NOT EXISTS (SELECT 1 FROM outgoing_webhook_deliveries d WHERE d.webhook_id=?
                AND d.event_id=CONVERT(SHA2(CONCAT(?,':email:',e.id),256) USING ascii))
            ORDER BY e.id LIMIT 50");
        $q->execute([$binding['uuid'],$binding['tenant_id'],$binding['integration_id'],$binding['starts_at'],...$environments,$binding['webhook_id'],$binding['uuid']]);
        $insert=$this->db->prepare('INSERT INTO outgoing_webhook_deliveries(webhook_id,event_id,body_json,available_at)
            VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id');
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
            $body=['version'=>1,'event_id'=>$row['event_id'],'type'=>'email.status','operation'=>'v1/email/send',
                'tenant_id'=>(int)$binding['tenant_id'],'integration_id'=>(int)$binding['integration_id'],
                'environment'=>$row['environment'],'request_id'=>$row['request_id'],'status'=>$row['state'],
                'observed_at'=>(new DateTimeImmutable($row['occurred_at'],new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z')];
            $insert->execute([$binding['webhook_id'],$row['event_id'],json_encode($body,JSON_THROW_ON_ERROR)]);
        }
    }

    public function allowedOperations(array $binding): array
    {
        $tenant=(int)$binding['tenant_id'];
        $channel=(int)$binding['channel_id'];
        if($channel===0)return $this->emailEnvironments($binding)?['v1/email/send']:[];
        $integration=(int)$binding['integration_id'];
        $q=$this->db->prepare("SELECT c.type,k.scopes_json,k.delivery_mode
            FROM api_keys k JOIN api_client_policies p ON p.api_key_id=k.id AND p.tenant_id=k.tenant_id
            JOIN channels c ON c.id=? AND c.tenant_id=k.tenant_id JOIN tenants t ON t.id=k.tenant_id
            WHERE k.tenant_id=? AND COALESCE(k.integration_id,k.id)=?
                AND (k.channel_id IS NULL OR k.channel_id=c.id) AND k.revoked_at IS NULL
                AND (k.expires_at IS NULL OR k.expires_at>NOW()) AND p.active=1
                AND t.status NOT IN ('suspended','closed')");
        $q->execute([$channel,$tenant,$integration]);
        $plan=zynkoPlanContext($this->db,$tenant,false);
        if(!zynkoPlanAllowsModule($plan,'api')||!zynkoPlanAllowsModule($plan,'integrations'))return [];
        $allowed=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
            if(!zynkoPlanAllowsChannel($plan,$row['type']))continue;
            $scopes=json_decode($row['scopes_json'],true)?:[];
            if(!in_array('webhooks:subscribe',$scopes,true))continue;
            foreach(ApiIntegration::STATUS_SCOPES as $operation=>$required){
                if($operation==='v1/whatsapp/send'&&$row['type']!=='whatsapp')continue;
                if($operation==='v1/messages/receive'&&($row['delivery_mode']==='independent'||($plan['plan_code']??'')==='api_only'))continue;
                if(array_intersect($required,$scopes))$allowed[$operation]=$operation;
            }
        }
        return array_values($allowed);
    }

    public function run(): void
    {
        if(!(int)$this->db->query("SELECT GET_LOCK(CONCAT('zynko.out.',SHA1(DATABASE())),0)")->fetchColumn())return;
        try{
            $subscriptions=$this->db->query('SELECT b.*,w.uuid,w.events_json FROM outgoing_webhook_bindings b
                JOIN outgoing_webhooks w ON w.id=b.webhook_id AND w.tenant_id=b.tenant_id WHERE w.active=1');
            foreach($subscriptions->fetchAll(PDO::FETCH_ASSOC) as $binding)$this->collect($binding);
            $jobs=$this->db->query("SELECT d.*,b.tenant_id,b.integration_id,b.channel_id,w.url,w.secret_ciphertext,w.events_json,w.active
                FROM outgoing_webhook_deliveries d JOIN outgoing_webhook_bindings b ON b.webhook_id=d.webhook_id
                JOIN outgoing_webhooks w ON w.id=b.webhook_id AND w.tenant_id=b.tenant_id
                WHERE d.state='queued' AND d.available_at<=UTC_TIMESTAMP() AND w.active=1 ORDER BY d.available_at,d.id LIMIT 5");
            foreach($jobs->fetchAll(PDO::FETCH_ASSOC) as $job)$this->deliver($job);
        }finally{
            $this->db->query("SELECT RELEASE_LOCK(CONCAT('zynko.out.',SHA1(DATABASE())))");
        }
    }

    private function collect(array $binding): void
    {
        if((int)$binding['channel_id']===0){$this->collectEmail($binding);return;}
        $operations=$this->allowedOperations($binding);
        if(!$operations)return;
        $wanted=array_intersect(['request.recorded','request.acknowledged','message.status'],json_decode($binding['events_json'],true)?:[]);
        foreach($wanted as $type){
            $isMessage=$type==='message.status';
            $observations=$isMessage
                ? ["m.status", "t.status"]
                : [$type==='request.recorded'?"'recorded'":"'acknowledged'"];
            foreach($observations as $index=>$state){
                $trace=$isMessage&&$index===1;
                $join=$trace?' JOIN inbox_message_delivery t ON t.tenant_id=s.tenant_id AND t.message_id=s.message_id':'';
                $join.=" LEFT JOIN api_idempotency r ON r.tenant_id=s.tenant_id AND r.idempotency_key=s.receipt_key";
                $filter=$isMessage?" AND $state IS NOT NULL":" AND s.receipt_key IS NOT NULL";
                if($type==='request.acknowledged')$filter.=" AND r.http_status<>409";
                $subject=$isMessage?'m.uuid':'s.receipt_key';
                $places=implode(',',array_fill(0,count($operations),'?'));
                $when=$trace?'t.observed_utc':'s.recorded_at';
                $sql="SELECT DISTINCT SHA2(CONCAT(?,':',?,':',$subject,':',$state),256) event_id,
                    $state state,$when occurred_at,s.operation,s.receipt_key,m.uuid
                    FROM integration_event_sources s JOIN messages m ON m.id=s.message_id AND m.tenant_id=s.tenant_id
                    $join WHERE s.tenant_id=? AND s.integration_id=? AND s.channel_id=? AND s.recorded_at>=?
                    AND s.operation IN ($places)$filter
                    AND NOT EXISTS (SELECT 1 FROM outgoing_webhook_deliveries d WHERE d.webhook_id=?
                        AND d.event_id=CONVERT(SHA2(CONCAT(?,':',?,':',$subject,':',$state),256) USING ascii))
                    ORDER BY occurred_at,event_id LIMIT 50";
                // Request batches share the receipt and event ID. The unique key joins their observations.
                $query=$this->db->prepare($sql);
                $query->execute([$binding['uuid'],$type,$binding['tenant_id'],$binding['integration_id'],$binding['channel_id'],
                    $binding['starts_at'],...$operations,$binding['webhook_id'],$binding['uuid'],$type]);
                $insert=$this->db->prepare('INSERT INTO outgoing_webhook_deliveries(webhook_id,event_id,body_json,available_at)
                    VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id');
                foreach($query->fetchAll(PDO::FETCH_ASSOC) as $row){
                    $body=['version'=>1,'event_id'=>$row['event_id'],'type'=>$type,
                        "observed_at"=>gmdate('Y-m-d\TH:i:s\Z',$trace?strtotime($row['occurred_at'].' UTC'):time()),
                        'tenant_id'=>(int)$binding['tenant_id'],'integration_id'=>(int)$binding['integration_id'],
                        'channel_id'=>(int)$binding['channel_id'],'operation'=>$row['operation'],
                        'request_id'=>ApiIntegration::requestId($row['receipt_key']),'status'=>$row['state']];
                    if($isMessage)$body['message_uuid']=$row['uuid'];
                    $insert->execute([$binding['webhook_id'],$row['event_id'],json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)]);
                }
            }
        }
    }

    private function deliver(array $job): void
    {
        $current=$this->db->prepare('SELECT w.active,w.events_json,w.url,w.secret_ciphertext FROM outgoing_webhooks w
            WHERE w.id=? AND w.tenant_id=?');
        $current->execute([$job['webhook_id'],$job['tenant_id']]);
        $subscription=$current->fetch(PDO::FETCH_ASSOC);
        if(!$subscription||!(int)$subscription['active'])return;
        $job=array_replace($job,$subscription);
        $body=json_decode($job['body_json'],true,flags:JSON_THROW_ON_ERROR);
        $events=json_decode($job['events_json'],true)?:[];
        if(!in_array($body['type'],$events,true)||!in_array($body['operation'],$this->allowedOperations($job),true)
            ||($body['type']==='email.status'&&!in_array($body['environment'],$this->emailEnvironments($job),true))){
            $this->finish($job,'blocked',null,'authorization',0);
            return;
        }
        $attempt=(int)$job['attempts']+1;
        if($attempt>self::MAX_ATTEMPTS){
            $this->finish($job,'failed',null,'retry_exhausted',0);
            return;
        }
        try{
            [$host,$ip]=$this->destination($job['url']);
        }catch(DomainException){
            // A DNS outage or blocked answer can recover. In either case no connection was attempted.
            $this->retry($job,$attempt,null,'destination');
            return;
        }
        $secret=ZynkoSecrets::open($job['secret_ciphertext'],$this->env,'webhook');
        if($secret===''){
            $this->finish($job,'blocked',null,'signing_secret',0);
            return;
        }
        $at=time();
        $signature=self::signature($secret,$at,$job['event_id'],$job['body_json']);
        $this->db->prepare('UPDATE outgoing_webhook_deliveries SET attempts=?,available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)
            WHERE id=?')->execute([$attempt,$job['id']]);
        $http=$this->post($job['url'],$host,$ip,$job['body_json'],[
            'Content-Type: application/json','X-Zynko-Event-Id: '.$job['event_id'],
            'X-Zynko-Timestamp: '.$at,'X-Zynko-Signature: '.$signature,
        ]);
        if($http>=200&&$http<300){$this->finish($job,'delivered',$http,'accepted',0);return;}
        if(!$http||$http>=500||in_array($http,[408,425,429],true)){$this->retry($job,$attempt,$http?:null,'temporary');return;}
        $this->finish($job,'failed',$http,'rejected',0);
    }

    public static function signature(string $secret,int $timestamp,string $event,string $body): string
    {
        return 'v1='.hash_hmac('sha256',$timestamp.'.'.$event.'.'.$body,$secret);
    }

    private function post(string $url,string $host,string $ip,string $body,array $headers): int
    {
        $handle=curl_init($url);
        if(!$handle)return 0;
        $selected=str_contains($ip,':')?'['.$ip.']':$ip;
        $received=0;
        if(!curl_setopt_array($handle,[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RESOLVE=>[$host.':443:'.$selected],
            CURLOPT_CONNECTTIMEOUT_MS=>1500,CURLOPT_TIMEOUT_MS=>4500,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use(&$received):int{
                $received+=strlen($chunk);
                return $received<=16384?strlen($chunk):0;
            },
        ]))return 0;
        return curl_exec($handle)===false?0:(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
    }

    private function retry(array $job,int $attempt,?int $http,string $reason): void
    {
        $this->db->prepare('UPDATE outgoing_webhook_deliveries SET attempts=? WHERE id=?')->execute([$attempt,$job['id']]);
        $exhausted=$attempt>=self::MAX_ATTEMPTS;
        $this->finish($job,$exhausted?'failed':'queued',$http,$exhausted?'retry_exhausted':$reason,min(21600,60*(2**($attempt-1))));
    }

    private function finish(array $job,string $state,?int $http,string $reason,int $seconds): void
    {
        $this->db->prepare("UPDATE outgoing_webhook_deliveries SET state=?,last_http=?,last_result=?,
            available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND),finished_at=IF(?='queued',NULL,UTC_TIMESTAMP()) WHERE id=?")
            ->execute([$state,$http,$reason,$seconds,$state,$job['id']]);
    }
}
