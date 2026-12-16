<?php
declare(strict_types=1);
require_once __DIR__.'/NivoAttention.php';
require_once __DIR__.'/OmniIdentity.php';
require_once __DIR__.'/NivoFlowCatalog.php';
require_once __DIR__.'/ChannelProviderGateway.php';
require_once __DIR__.'/NivoEngine.php';

final class NivoFlowRuntime
{
    public function __construct(private PDO $db,private string $root) {}

    private function query(string $sql,array $params): PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    /** Persist the turn, replies and delivery intent together. A missing route uses the existing NIVO behavior. */
    public function receive(int $tenant,int $conversation,int $message,string $contact,string $company,int $visitor=0,?array $publicSite=null,?bool $siteEnglish=null): ?array
    {
        try{
            $route=$this->query('SELECT 1 FROM conversations c LEFT JOIN nivo_flow_channels x ON x.tenant_id=c.tenant_id AND x.channel_id=c.channel_id LEFT JOIN nivo_flow_runs r ON r.tenant_id=c.tenant_id AND r.conversation_id=c.id WHERE c.tenant_id=? AND c.id=? AND (x.flow_id IS NOT NULL OR r.flow_id IS NOT NULL)',[$tenant,$conversation])->fetchColumn();
        }catch(PDOException $error){
            if(($error->errorInfo[0]??null)==='42S02')return null;
            throw $error;
        }
        if(!$route)return null;
        $db=$this->db;
        $db->beginTransaction();
        try{
            $record=$this->query("SELECT c.assigned_user_id,c.team_id AS conversation_team,c.status AS conversation_status,ch.*,m.body AS input,b.enabled AS bot_enabled,b.knowledge_enabled,b.channel_policy_json,b.handoff_rules_json,b.business_hours_json,t.timezone,t.name AS tenant_name
                FROM conversations c JOIN channels ch ON ch.tenant_id=c.tenant_id AND ch.id=c.channel_id
                JOIN tenants t ON t.id=c.tenant_id
                JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id AND m.id=? AND m.direction='in'
                LEFT JOIN bot_profiles b ON b.tenant_id=c.tenant_id
                WHERE c.tenant_id=? AND c.id=? AND c.deleted_at IS NULL AND c.archived_at IS NULL AND c.api_only=0 FOR UPDATE",
                [$message,$tenant,$conversation])->fetch(PDO::FETCH_ASSOC);
            $plan=zynkoPlanContext($db,$tenant,false);
            $channel=(string)($record['type']??'');
            if($channel==='webchat')$publicSite??=['solution'=>0,'ids'=>[],'guides'=>true];
            $settings=ChannelSecurity::settings($record?:[]);
            $policy=json_decode($record['channel_policy_json']??'{}',true)?:[];
            $attention=NivoAttention::state($db,$tenant,$conversation);
            if(!$record||empty($record['bot_enabled'])||!$attention['allowed']||$attention['after']>=$message||!($attention['policy']['flows']??true)||
                ($channel!=='webchat'&&$record['status']!=='connected')||!empty($settings['phone_conflict'])||
                !zynkoPlanAllowsModule($plan,'chatbot')||!zynkoPlanAllowsChannel($plan,$channel)||
                !in_array($channel,(array)($policy['channels']??['webchat','whatsapp','messenger','instagram','telegram','x']),true)){
                $db->rollBack();return null;
            }

            $done=$this->query('SELECT outcome FROM nivo_flow_turns WHERE tenant_id=? AND message_id=?',[$tenant,$message])->fetchColumn();
            $result=['source'=>'nivo:flow','reply'=>null,'handoff'=>false,'outputs'=>[]];
            if($done||$record['assigned_user_id']||!in_array($record['conversation_status'],['open','pending'],true)){
                $db->commit();
                return $result+['duplicate'=>(bool)$done];
            }
            if(!NivoAttention::claim($db,$tenant,$conversation,$message)){
                $db->commit();
                return $result+['duplicate'=>true];
            }
            $run=$this->query('SELECT flow_id,version,node_id,state,variables_json FROM nivo_flow_runs WHERE tenant_id=? AND conversation_id=?',[$tenant,$conversation])->fetch(PDO::FETCH_ASSOC);
            if($run&&$run['state']!=='waiting'){
                $db->commit();
                $result['handoff']=$run['state']==='handoff';
                return $result;
            }
            $version=$run?:$this->query('SELECT flow_id,version FROM nivo_flow_channels WHERE tenant_id=? AND channel_id=?',[$tenant,$record['id']])->fetch(PDO::FETCH_ASSOC);
            if(!$version){$db->rollBack();return null;}
            $flow=(int)$version['flow_id'];$number=(int)$version['version'];
            $json=$this->query('SELECT graph_json FROM nivo_flow_versions WHERE tenant_id=? AND flow_id=? AND number=?',[$tenant,$flow,$number])->fetchColumn();
            $graph=json_decode((string)$json,true,64,JSON_THROW_ON_ERROR);
            $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$day=$now->format('Y-m-d');
            $this->query('INSERT INTO nivo_flow_usage(tenant_id,flow_id,day) VALUES(?,?,?) ON DUPLICATE KEY UPDATE turns=turns',[$tenant,$flow,$day]);
            $used=(int)$this->query('SELECT turns FROM nivo_flow_usage WHERE tenant_id=? AND flow_id=? AND day=? FOR UPDATE',[$tenant,$flow,$day])->fetchColumn();
            if($used>=(int)$graph['dailyLimit']){
                $this->recordTurn($tenant,$flow,$number,$conversation,$message,$day,'limited',[]);
                $this->query("UPDATE conversations SET status='pending' WHERE tenant_id=? AND id=?",[$tenant,$conversation]);
                $db->commit();
                $result['handoff']=true;
                return $result;
            }

            $settings=json_decode($record['handoff_rules_json']??'{}',true)?:[];
            $hours=json_decode($record['business_hours_json']??'{}',true)?:[];
            $localNow=NivoFlowGraph::companyTime($now,$record['timezone']??'');
            $variables=json_decode($run['variables_json']??'{}',true,64,JSON_THROW_ON_ERROR);
            $nodes=array_column($graph['nodes'],null,'id');
            $start=$nodes['start'];
            $step=$nodes[$run['node_id']??$start['next']]??null;
            $waitingForSelection=($step['type']??'')==='menu'&&($step['menuMode']??'')==='required';
            $english=$siteEnglish??(preg_match('/\b(what|which|how|tell me|features|please)\b/i',(string)$record['input'])===1);
            if($attention['configured'])$policy['business_hours_only']=false;
            $contact=OmniIdentity::personal($contact);
            $blocked=NivoEngine::flowRequiresHuman((string)$record['input'],$policy,$settings,$hours,$localNow,empty($start['handoff'])&&!$waitingForSelection);
            $cap=max(0,min(10000,(int)($policy['max_auto_replies']??0)));
            if($cap>0&&!$blocked){
                $sent=(int)$this->query("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot'",[$tenant,$conversation])->fetchColumn();
                $blocked=$sent>=$cap;
            }
            $turn=$blocked?['node'=>null,'variables'=>$variables,'state'=>'handoff','outputs'=>[],'trace'=>[]]:
                NivoFlowGraph::turn($graph,$run['node_id']??null,$variables,
                ['message'=>(string)$record['input'],'contact'=>$contact,'company'=>$company,'channel'=>$channel,'now'=>$localNow,'company_hours'=>$hours,'english'=>$english,
                 'human_requested'=>NivoEngine::flowHumanRequested((string)$record['input'],$settings),
                 'has_agent'=>fn()=>NivoFlowCatalog::hasAgent($db,$tenant,(int)$record['conversation_team'])],
                fn($query,$instructions,$solution,$topic)=>NivoEngine::approvedKnowledge($db,$tenant,$query,(string)$record['tenant_name'],$settings,$solution,$topic,$instructions,
                    !empty($record['knowledge_enabled'])&&($attention['policy']['knowledge']??true),true,$english,publicSite:$publicSite),
                fn($node,$variables,$resuming)=>$channel==='webchat'?['state'=>'failed','value'=>'']:
                    $this->job($tenant,$conversation,(int)$record['id'],$message,$node,$variables,$resuming));
            $this->query('INSERT INTO nivo_flow_runs(tenant_id,conversation_id,flow_id,version,node_id,variables_json,state) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE node_id=VALUES(node_id),variables_json=VALUES(variables_json),state=VALUES(state)',[$tenant,$conversation,$flow,$number,$turn['node'],NivoFlowGraph::encode($turn['variables']),$turn['state']]);
            $this->recordTurn($tenant,$flow,$number,$conversation,$message,$day,$turn['state'],$turn['trace']);
            $this->query('UPDATE nivo_flow_usage SET turns=turns+1,steps=steps+? WHERE tenant_id=? AND flow_id=? AND day=?',[count($turn['trace']),$tenant,$flow,$day]);
            $result['handoff']=$turn['state']==='handoff'&&($attention['policy']['transfer']??true);
            $result['end_requested']=!empty($turn['end_requested']);
            if($result['handoff']){
                if($attention['configured'])NivoAttention::hold($db,$tenant,$conversation,'transfer');
                $this->query("UPDATE conversations SET status='pending' WHERE tenant_id=? AND id=?",[$tenant,$conversation]);
                zynkoRealtimePublish($db,$tenant,'conversation.updated',['conversation_id'=>$conversation,'reason'=>'handoff','channel'=>$channel],'conversation',(string)$conversation);
            }
            $gateway=new ChannelProviderGateway($db,$this->root);$texts=[];
            $flowName=(string)$this->query('SELECT name FROM nivo_flows WHERE tenant_id=? AND id=?',[$tenant,$flow])->fetchColumn();
            foreach($turn['outputs'] as $output){
                $payload=null;
                if(isset($output['template'])){
                    $payload=ChannelStructuredMessage::build($record,['kind'=>'template','template_id'=>$output['template'],'values'=>$output['values']]);
                }
                $text=$payload?ChannelStructuredMessage::body($payload):$output['text'];
                $this->query("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,UUID(),'out','bot',?,?,?,NOW())",
                    [$tenant,$conversation,$payload?'structured':'text',$text,$channel==='webchat'?'sent':'queued']);
                $replyId=(int)$db->lastInsertId();
                if($payload)$this->query('INSERT INTO channel_structured_outbox(message_id,tenant_id,channel_id,payload_json) VALUES(?,?,?,?)',[$replyId,$tenant,$record['id'],NivoFlowGraph::encode($payload)]);
                if($channel!=='webchat')$gateway->enqueue($tenant,$conversation,$replyId);
                zynkoRealtimePublishMessage($db,$tenant,$replyId,['channel'=>$channel,'sender'=>'bot','visitor_id'=>$visitor,
                    'trace'=>['origin'=>'flow','name'=>$flowName]]);
                $result['outputs'][]=$replyId;$texts[]=$text;
            }
            if($texts){
                $result['reply']=implode("\n",$texts);
                $this->query('UPDATE conversations SET last_message_at=NOW() WHERE tenant_id=? AND id=?',[$tenant,$conversation]);
                zynkoRealtimePublish($db,$tenant,'conversation.updated',['conversation_id'=>$conversation,'channel'=>$channel,'reason'=>'bot_reply'],'conversation',(string)$conversation);
            }
            $db->commit();
            return $result;
        }catch(Throwable $error){
            if($db->inTransaction())$db->rollBack();
            throw $error;
        }
    }

    private function recordTurn(int $tenant,int $flow,int $version,int $conversation,int $message,string $day,string $state,array $trace): void
    {
        $this->query('INSERT INTO nivo_flow_turns(tenant_id,message_id,conversation_id,flow_id,version,day,steps,outcome,trace_json) VALUES(?,?,?,?,?,?,?,?,?)',
            [$tenant,$message,$conversation,$flow,$version,$day,count($trace),$state,NivoFlowGraph::encode($trace)]);
    }

    private function job(int $tenant,int $conversation,int $channel,int $message,array $node,array $variables,bool $resuming): array
    {
        if(!empty($node['managedOperation']))return ['state'=>'failed','value'=>''];
        $key=(new NivoFlowCatalog($this->db,$tenant))->keys((int)$node['reference'])[0]??null;
        if(!$key||(!empty($key['channel_id'])&&(int)$key['channel_id']!==$channel))return ['state'=>'failed','value'=>''];
        if($resuming){
            $job=$this->query("SELECT status,result_text,created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE) fresh FROM nivo_flow_jobs WHERE tenant_id=? AND conversation_id=? AND api_key_id=? AND node_id=? ORDER BY id DESC LIMIT 1",
                [$tenant,$conversation,$key['id'],$node['id']])->fetch(PDO::FETCH_ASSOC);
            if(!$job)return ['state'=>'failed','value'=>''];
            $state=$job['status']==='pending'&&!$job['fresh']?'failed':$job['status'];
            return ['state'=>$state,'value'=>(string)($job['result_text']??'')];
        }
        $input=mb_substr(NivoFlowGraph::render($node['text'],$variables),0,2000);
        $this->query('INSERT INTO nivo_flow_jobs(tenant_id,api_key_id,conversation_id,message_id,node_id,input_text) VALUES(?,?,?,?,?,?)',
            [$tenant,$key['id'],$conversation,$message,$node['id'],$input]);
        return ['state'=>'pending','value'=>''];
    }
}
