<?php
declare(strict_types=1);
require_once __DIR__.'/NivoFlowGraph.php';
require_once __DIR__.'/IntegrationConnections.php';
require_once __DIR__.'/../Support/Environment.php';

final class NivoFlowCatalog
{
    public function __construct(private PDO $db,private int $tenant,private int $actor=0) {}

    private function integrations(): IntegrationConnections
    {
        $root=dirname(__DIR__,2);
        $path=zynkoEnvFile($root);
        return new IntegrationConnections($this->db,$this->tenant,$this->actor,$root,
            is_readable($path)?(parse_ini_file($path,false,INI_SCANNER_RAW)?:[]):[]);
    }

    private function query(string $sql,array $params=[]): PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute([$this->tenant,...$params]);
        return $q;
    }

    public function listing(array $plan): array
    {
        $flows=$this->query('SELECT f.id,f.name,f.revision,(SELECT MAX(v.number) FROM nivo_flow_versions v WHERE v.tenant_id=f.tenant_id AND v.flow_id=f.id) latest FROM nivo_flows f WHERE f.tenant_id=? AND f.archived_at IS NULL ORDER BY f.name,f.id')->fetchAll(PDO::FETCH_ASSOC);
        $channels=$this->query("SELECT c.id,c.name,c.type,c.status,c.settings_json,x.flow_id,x.version FROM channels c LEFT JOIN nivo_flow_channels x ON x.tenant_id=c.tenant_id AND x.channel_id=c.id WHERE c.tenant_id=? AND c.type IN ('webchat','whatsapp','messenger','instagram','telegram','x') ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
        require_once __DIR__.'/../Support/Plan.php';
        $plan=zynkoPlanContext($this->db,$this->tenant);
        $channels=array_values(array_filter($channels,fn($channel)=>zynkoPlanAllowsChannel($plan,$channel['type'])));
        $policy=$this->query('SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=?')->fetchColumn();
        $rules=json_decode((string)$policy,true)?:[];
        foreach($channels as &$channel){
            $settings=ChannelSecurity::settings($channel);
            $channel['mode']=ChannelSecurity::mode($channel);
            $channel['unavailable']=match(true){
                !zynkoPlanAllowsChannel($plan,$channel['type'])=>'plan',
                !in_array($channel['type'],(array)($rules['channels']??['webchat','whatsapp','messenger','instagram','telegram','x']),true)=>'policy',
                ($settings['attention_mode']??'nivo')!=='nivo'=>($settings['attention_mode']==='external_agent'?'external':'human'),
                !empty($settings['phone_conflict'])=>'identity',
                default=>null,
            };
            $channel['templates']=$channel['type']==='whatsapp'&&in_array($channel['mode'],['meta_cloud','meta_coexistence'],true);
            unset($channel['settings_json']);
        }
        unset($channel);
        require_once __DIR__.'/../Support/WebchatSurvey.php';
        $surveySites=[];
        if(zynkoPlanAllowsChannel($plan,'webchat')){
            try{
                $sites=$this->query('SELECT i.id,i.domain,i.label,i.survey_questions,w.experience_json FROM webchat_installations i
                    JOIN webchat_widgets w ON w.id=i.widget_id AND w.tenant_id=i.tenant_id
                    WHERE i.tenant_id=? AND i.enabled=1 AND w.enabled=1 ORDER BY i.domain,i.id')->fetchAll(PDO::FETCH_ASSOC);
                foreach($sites as $site){
                    $experience=json_decode((string)$site['experience_json'],true)?:[];
                    $surveySites[]=['id'=>(int)$site['id'],'name'=>$site['label']?:$site['domain'],
                        'questions'=>($experience['survey_enabled']??true)===false?null:
                            (WebchatSurvey::questions($site['survey_questions'])??WebchatSurvey::defaults(zynkoLanguage()==='en'))];
                }
            }catch(PDOException $error){
                if(!in_array($error->errorInfo[0]??'',['42S02','42S22'],true))throw $error;
            }
        }
        return ['flows'=>$flows,'channels'=>$channels,'keys'=>$this->keys(),'surveySites'=>$surveySites,
            'managedConnections'=>$this->actor>0?$this->integrations()->nivoOperations($this->actor):[]];
    }

    public function keys(?int $id=null): array
    {
        $params=$id===null?[]:[$id];
        return $this->query("SELECT id,name,channel_id FROM api_keys WHERE tenant_id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW()) AND delivery_mode='inbox' AND JSON_CONTAINS(scopes_json,JSON_QUOTE('nivo:context'))".($id===null?'':' AND id=?').' ORDER BY name',$params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function detail(int $id): array
    {
        $flow=$this->query('SELECT id,name,draft_json,revision FROM nivo_flows WHERE tenant_id=? AND id=? AND archived_at IS NULL',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$flow)throw new DomainException('missing');
        $flow['graph']=json_decode($flow['draft_json'],true,64,JSON_THROW_ON_ERROR);
        unset($flow['draft_json']);
        $flow['versions']=$this->query('SELECT number,published_at FROM nivo_flow_versions WHERE tenant_id=? AND flow_id=? ORDER BY number DESC LIMIT 50',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $flow['history']=$this->query('SELECT message_id,conversation_id,version,day,outcome,steps FROM nivo_flow_turns WHERE tenant_id=? AND flow_id=? ORDER BY message_id DESC LIMIT 30',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $flow['statistics']=$this->query("SELECT COUNT(DISTINCT conversation_id) conversations,SUM(state='completed') completed,SUM(state='handoff') handoff,SUM(state='waiting') waiting FROM nivo_flow_runs WHERE tenant_id=? AND flow_id=?",[$id])->fetch(PDO::FETCH_ASSOC);
        $flow['usage']=$this->query('SELECT day,turns,steps FROM nivo_flow_usage WHERE tenant_id=? AND flow_id=? ORDER BY day DESC LIMIT 14',[$id])->fetchAll(PDO::FETCH_ASSOC);
        return $flow;
    }

    public function change(string $operation,array $data,int $actor,array $plan): int
    {
        $id=(int)($data['id']??0);
        $this->db->beginTransaction();
        try{
            $current=$id>0?$this->query('SELECT revision,draft_json FROM nivo_flows WHERE tenant_id=? AND id=? AND archived_at IS NULL FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC):null;
            if($id>0&&!$current)throw new DomainException('missing');
            if($current&&(int)$current['revision']!==(int)($data['revision']??0))throw new DomainException('conflict');
            if($operation==='save'){
                $name=trim((string)($data['name']??''));
                if($name===''||mb_strlen($name)>120)throw new DomainException('name');
                $graph=NivoFlowGraph::encode(NivoFlowGraph::validate((array)($data['graph']??[]),false));
                if($id){
                    $this->db->prepare('UPDATE nivo_flows SET name=?,draft_json=?,revision=revision+1 WHERE tenant_id=? AND id=?')->execute([$name,$graph,$this->tenant,$id]);
                }else{
                    $this->query('INSERT INTO nivo_flows(tenant_id,name,draft_json) VALUES(?,?,?)',[$name,$graph]);
                    $id=(int)$this->db->lastInsertId();
                }
            }elseif(!$current){
                throw new DomainException('missing');
            }elseif($operation==='restore'){
                $version=$this->query('SELECT graph_json FROM nivo_flow_versions WHERE tenant_id=? AND flow_id=? AND number=?',[$id,(int)($data['version']??0)])->fetchColumn();
                if($version===false)throw new DomainException('missing');
                $this->db->prepare('UPDATE nivo_flows SET draft_json=?,revision=revision+1 WHERE tenant_id=? AND id=?')->execute([$version,$this->tenant,$id]);
            }elseif($operation==='archive'){
                $this->query('DELETE FROM nivo_flow_channels WHERE tenant_id=? AND flow_id=?',[$id]);
                $this->query('UPDATE nivo_flows SET archived_at=NOW(),revision=revision+1 WHERE tenant_id=? AND id=?',[$id]);
            }elseif($operation==='publish'){
                $this->publish($id,$actor,$plan,$current['draft_json'],(array)($data['channels']??[]));
            }
            $this->db->commit();
            return $id;
        }catch(Throwable $error){
            $this->db->rollBack();
            throw $error;
        }
    }

    private function publish(int $id,int $actor,array $plan,string $draft,array $selected): void
    {
        $graph=NivoFlowGraph::validate(json_decode($draft,true,64,JSON_THROW_ON_ERROR),true);
        $valid=array_column($this->listing($plan)['channels'],null,'id');
        $selected=array_values(array_unique(array_map('intval',$selected)));
        if(!$selected||array_diff($selected,array_keys($valid)))throw new DomainException('channel');
        foreach($selected as $channel){
            if($valid[$channel]['unavailable'])throw new DomainException('channelUnavailable');
            if(!empty($valid[$channel]['flow_id'])&&(int)$valid[$channel]['flow_id']!==$id)throw new DomainException('channelUsed');
        }
        foreach($graph['nodes'] as $node){
            if($node['type']==='template'){
                foreach($selected as $channel){
                    if(!$valid[$channel]['templates'])throw new DomainException('templateChannel');
                }
            }
            if($node['type']==='integration'){
                if(!empty($node['managedOperation']))throw new DomainException('integrationPrivateOnly');
                $apiPlan=zynkoPlanContext($this->db,$this->tenant,false);
                if(empty($apiPlan['has_plan'])||!zynkoPlanAllowsModule($apiPlan,'api'))throw new DomainException('integrationPlan');
                $key=$this->keys((int)$node['reference'])[0]??null;
                if(!$key||(!empty($key['channel_id'])&&$selected!==[(int)$key['channel_id']]))throw new DomainException('integrationKey');
            }
        }
        $version=1+(int)$this->query('SELECT COALESCE(MAX(number),0) FROM nivo_flow_versions WHERE tenant_id=? AND flow_id=?',[$id])->fetchColumn();
        $this->query('INSERT INTO nivo_flow_versions(tenant_id,flow_id,number,graph_json,published_by) VALUES(?,?,?,?,?)',[$id,$version,NivoFlowGraph::encode($graph),$actor]);
        $this->query('DELETE FROM nivo_flow_channels WHERE tenant_id=? AND flow_id=?',[$id]);
        foreach($selected as $channel){
            $this->query('INSERT INTO nivo_flow_channels(tenant_id,channel_id,flow_id,version) VALUES(?,?,?,?)',[$channel,$id,$version]);
        }
        $this->query('UPDATE nivo_flows SET revision=revision+1 WHERE tenant_id=? AND id=?',[$id]);
    }

    public function simulate(array $data): array
    {
        $graph=NivoFlowGraph::validate((array)($data['graph']??[]),true);
        $channel=(string)($data['channel']??'webchat');
        if(!in_array($channel,['webchat','whatsapp','messenger','instagram','telegram','x'],true))throw new DomainException('channel');
        $inputs=(array)($data['inputs']??[]);
        if(count($inputs)>20)throw new DomainException('length');
        $waiting=null;$variables=[];$result=[];
        foreach($inputs as $input){
            if(!is_string($input)||mb_strlen($input)>2000)throw new DomainException('length');
            $turn=$this->simulateTurn($graph,$channel,$input,$waiting,$variables);
            $result[]=['outputs'=>$turn['outputs'],'trace'=>$turn['trace'],'state'=>$turn['state'],'node'=>$turn['node'],'variables'=>$turn['variables'],'decisions'=>$turn['decisions']??[]];
            $waiting=$turn['node'];$variables=$turn['variables'];
            if($turn['state']!=='waiting')break;
        }
        return $result;
    }
    public static function hasAgent(PDO $db,int $tenant,int $team=0): bool
    {
        $query=$db->prepare("SELECT 1 FROM agent_presence ap
            JOIN users u ON u.id=ap.user_id AND u.status='active'
            JOIN tenant_users tu ON tu.tenant_id=ap.tenant_id AND tu.user_id=ap.user_id
            WHERE ap.tenant_id=? AND ap.status='online' AND ap.updated_at>=DATE_SUB(NOW(),INTERVAL 120 SECOND)
              AND tu.role_code IN ('owner','admin','supervisor','agent')
              AND (?=0 OR tu.team_id=? OR EXISTS(
                  SELECT 1 FROM department_members dm
                  WHERE dm.tenant_id=ap.tenant_id AND dm.user_id=ap.user_id AND dm.team_id=? AND dm.enabled=1
              )) LIMIT 1");
        $query->execute([$tenant,$team,$team,$team]);
        return (bool)$query->fetchColumn();
    }

    public function simulateTurn(array $graph,string $channel,string $input,?string $waiting,array $variables): array
    {
        if(!in_array($channel,['webchat','whatsapp','messenger','instagram','telegram','x'],true))throw new DomainException('channel');
        if(mb_strlen($input)>2000)throw new DomainException('length');
        $settings=$this->db->prepare('SELECT t.name,t.timezone,b.business_hours_json,b.handoff_rules_json,b.channel_policy_json,b.knowledge_enabled,b.tenant_id AS profile_tenant FROM tenants t LEFT JOIN bot_profiles b ON b.tenant_id=t.id WHERE t.id=? LIMIT 1');
        $settings->execute([$this->tenant]);
        $company=$settings->fetch(PDO::FETCH_ASSOC)?:[];
        $now=NivoFlowGraph::companyTime(new DateTimeImmutable(),$company['timezone']??'');
        $hours=json_decode($company['business_hours_json']??'{}',true)?:[];
        $handoff=json_decode($company['handoff_rules_json']??'{}',true)?:[];
        $policy=json_decode($company['channel_policy_json']??'{}',true)?:[];
        $plan=zynkoPlanContext($this->db,$this->tenant,false);
        $allowed=zynkoPlanAllowsChannel($plan,$channel)&&in_array($channel,(array)($policy['channels']??['webchat','whatsapp','messenger','instagram','telegram','x']),true);
        return NivoFlowGraph::turn($graph,$waiting,$variables,
            ['message'=>$input,'channel'=>$channel,'contact'=>zynkoLanguage()==='en'?'Visitor':'Visitante',
             'company'=>$company['name']??'NIVO','now'=>$now,'company_hours'=>$hours,'simulation'=>true,'english'=>zynkoLanguage()==='en',
             'human_requested'=>NivoEngine::flowHumanRequested($input,$handoff),
             'has_agent'=>fn()=>self::hasAgent($this->db,$this->tenant)],
            fn($query,$instructions,$solution,$topic)=>isset($company['profile_tenant'])
                ?NivoEngine::approvedKnowledge($this->db,$this->tenant,$query,$company['name'],$handoff,$solution,$topic,$instructions,
                    !empty($company['knowledge_enabled']),$allowed,zynkoLanguage()==='en')
                :['reply'=>'','query'=>$query,'status'=>'unconfigured','sources'=>[],'matches'=>0,'consulted'=>0,'provider'=>'not_called'],
            function(array $node,array $vars)use($allowed):array {
                $failed=['state'=>'failed','value'=>''];
                if(!$allowed||$this->actor<1||($node['managedOperation']??'')!=='izzy:billing-help:read')return $failed;
                $id=(int)$node['reference'];
                if(!in_array($id,array_column($this->integrations()->nivoOperations($this->actor),'id'),true))return $failed;
                $module=(int)$this->query("SELECT m.id FROM nivo_solution_modules m JOIN nivo_solutions s
                    ON s.id=m.solution_id AND s.tenant_id=m.tenant_id AND s.active=1
                    WHERE m.tenant_id=? AND m.active=1 AND s.name='IZZY' AND m.name='Facturación'")->fetchColumn();
                $question=trim(mb_substr(NivoFlowGraph::render($node['text']?:'{{message}}',$vars),0,500));
                if(!$module||$question==='')return $failed;
                $result=NivoEngine::approvedKnowledge($this->db,$this->tenant,$question,'',[],'IZZY','','',true,true,zynkoLanguage()==='en',false,$module);
                return empty($result['sources'])||empty($result['reply'])?$failed:['state'=>'completed','value'=>(string)$result['reply']];
            });
    }

}
