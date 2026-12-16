<?php
declare(strict_types=1);

final class InboxViews
{
    private const LIMIT=30;
    public const EXTRA=['accounts','team','agent','stage','opportunity','follow'];
    public const CHOICES=[
        'assignment'=>['all','mine','unassigned'], 'priority'=>['all','low','normal','high','urgent'],
        'state'=>['active','resolved','archived'], 'attention'=>['all','unread','followup','waiting','unanswered'],
        'opportunity'=>['','open','proposal','won','lost'], 'follow'=>['','today','overdue','upcoming'],
    ];

    public readonly int $team;
    public readonly bool $admin;

    public function __construct(private PDO $db,private int $tenant,private int $user)
    {
        $member=$this->query(
            'SELECT tu.role_code,tu.is_owner,t.id FROM tenant_users tu LEFT JOIN teams t ON t.id=tu.team_id AND t.tenant_id=tu.tenant_id AND t.active=1 WHERE tu.tenant_id=? AND tu.user_id=?',
            [$tenant,$user])->fetch(PDO::FETCH_ASSOC);
        $this->team=(int)($member['id']??0);
        $this->admin=$member&&($member['is_owner']||in_array($member['role_code'],['owner','admin'],true));
    }

    private function query(string $sql,array $params): PDOStatement
    {
        $q=$this->db->prepare($sql);$q->execute($params);return $q;
    }

    public function visible(): array
    {
        $rows=$this->query("SELECT * FROM inbox_saved_views WHERE tenant_id=? AND ((visibility='personal' AND owner_id=?) OR visibility='company' OR (visibility='team' AND team_id=? AND ?>0)) ORDER BY position,id",
            [$this->tenant,$this->user,$this->team,$this->team])->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row){
            $row['filters']=json_decode($row['filters'],true,16,JSON_THROW_ON_ERROR);
            $row['editable']=$this->editable($row);
        }
        return $rows;
    }

    private function editable(array $row): bool
    {
        $owner=(int)$row['owner_id']===$this->user;
        return match($row['visibility']){
            'personal'=>$owner,
            'company'=>$this->admin,
            'team'=>$this->team>0&&(int)$row['team_id']===$this->team&&($owner||$this->admin),
            default=>false,
        };
    }

    public static function normalize(array $input): array
    {
        $filters=[];
        foreach(self::CHOICES as $key=>$choices){
            $value=$input[$key]??$choices[0];
            $filters[$key]=in_array($value,$choices,true)?$value:$choices[0];
        }
        foreach(['team','agent','stage','category'] as $key)$filters[$key]=max(0,(int)($input[$key]??0));
        $filters['channel']=is_string($input['channel']??null)?substr($input['channel'],0,40):'all';
        $accounts=$input['accounts']??[];
        if(!is_array($accounts))$accounts=explode(',',(string)$accounts);
        $filters['accounts']=array_values(array_unique(array_filter(array_map('intval',array_slice($accounts,0,30)),static fn(int $id)=>$id>0)));
        return $filters;
    }

    public function stages(array $ids): void
    {
        if(!$this->admin)throw new DomainException('Solo administración puede configurar etapas.');
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id)=>$id>0)));
        $this->db->beginTransaction();
        try{
            $this->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$this->tenant]);
            if($ids&&(int)$this->query('SELECT COUNT(*) FROM contact_categories WHERE tenant_id=? AND active=1 AND id IN ('.implode(',',$ids).')',[$this->tenant])->fetchColumn()!==count($ids))
                throw new DomainException('Alguna categoría no está disponible.');
            $this->query('UPDATE contact_categories SET inbox_stage=0 WHERE tenant_id=? AND inbox_stage=1',[$this->tenant]);
            if($ids)$this->query('UPDATE contact_categories SET inbox_stage=1 WHERE tenant_id=? AND active=1 AND id IN ('.implode(',',$ids).')',[$this->tenant]);
            $this->db->commit();
        }catch(Throwable $error){$this->db->rollBack();throw $error;}
    }

    public function mutate(string $operation,array $input,array $allowedChannels): void
    {
        $id=(int)($input['view_id']??0);
        $this->db->beginTransaction();
        try{
            $this->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$this->tenant]);
            $row=$id?$this->query('SELECT * FROM inbox_saved_views WHERE tenant_id=? AND id=?',[$this->tenant,$id])->fetch(PDO::FETCH_ASSOC):null;
            if($id&&(!$row||!$this->editable($row)))throw new DomainException('No autorizado para modificar esta bandeja.');
            if($operation==='delete'&&$row){
                $this->query('DELETE FROM inbox_saved_views WHERE tenant_id=? AND id=?',[$this->tenant,$id]);
            }elseif($operation==='move'&&$row){
                $comparison=($input['direction']??'')==='up'?'<':'>';
                $order=$comparison==='<'?'DESC':'ASC';
                $neighbor=$this->query("SELECT * FROM inbox_saved_views WHERE tenant_id=? AND owner_id=? AND visibility=? AND team_id <=> ?
                    AND position $comparison ? ORDER BY position $order LIMIT 1",
                    [$this->tenant,$row['owner_id'],$row['visibility'],$row['team_id'],$row['position']])->fetch(PDO::FETCH_ASSOC);
                if($neighbor){
                    $this->query('UPDATE inbox_saved_views SET position=CASE WHEN id=? THEN ? ELSE ? END WHERE tenant_id=? AND id IN (?,?)',
                        [$id,$neighbor['position'],$row['position'],$this->tenant,$id,$neighbor['id']]);
                }
            }elseif($operation==='save'){
                $name=trim((string)($input['name']??''));
                $visibility=(string)($input['visibility']??'personal');
                if($name===''||mb_strlen($name)>80||!in_array($visibility,['personal','team','company'],true)
                    ||($visibility==='company'&&!$this->admin)||($visibility==='team'&&(!$this->team||($row&&$row['visibility']==='team'&&(int)$row['team_id']!==$this->team))))
                    throw new DomainException('Revise el nombre y la visibilidad de la bandeja.');
                if($row&&(int)$row['owner_id']!==$this->user&&$visibility!==$row['visibility'])
                    throw new DomainException('El propietario debe cambiar la visibilidad.');
                $filters=self::normalize($input);
                if(array_diff($filters['accounts'],$allowedChannels))throw new DomainException('Cuenta de canal no disponible.');
                foreach([
                    'team'=>'SELECT 1 FROM teams WHERE tenant_id=? AND id=? AND active=1',
                    'agent'=>"SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id AND u.status='active' WHERE tu.tenant_id=? AND u.id=?",
                    'category'=>'SELECT 1 FROM contact_categories WHERE tenant_id=? AND id=? AND active=1',
                    'stage'=>'SELECT 1 FROM contact_categories WHERE tenant_id=? AND id=? AND active=1 AND inbox_stage=1',
                ] as $key=>$validation){
                    if($filters[$key]&&!$this->query($validation,[$this->tenant,$filters[$key]])->fetchColumn())
                        throw new DomainException('Uno de los filtros seleccionados ya no está disponible.');
                }
                $json=json_encode($filters,JSON_THROW_ON_ERROR);
                $team=$visibility==='team'?$this->team:null;
                $scope=match($visibility){'personal'=>' AND owner_id='.(int)($row['owner_id']??$this->user),'team'=>' AND team_id='.(int)$team,default=>''};
                if($this->query('SELECT 1 FROM inbox_saved_views WHERE tenant_id=? AND visibility=? AND name=? AND id<>?'.$scope.' LIMIT 1',
                    [$this->tenant,$visibility,$name,$id])->fetchColumn())
                    throw new DomainException('Ya existe una bandeja visible con ese nombre.');
                if($id)$this->query('UPDATE inbox_saved_views SET name=?,visibility=?,team_id=?,filters=? WHERE tenant_id=? AND id=?',[$name,$visibility,$team,$json,$this->tenant,$id]);
                else{
                    $limit=$this->query('SELECT COUNT(*),COALESCE(MAX(position),0)+1 FROM inbox_saved_views WHERE tenant_id=?',[$this->tenant])->fetch(PDO::FETCH_NUM);
                    if((int)$limit[0]>=self::LIMIT)throw new DomainException('Se alcanzó el límite de bandejas de la empresa.');
                    $this->query('INSERT INTO inbox_saved_views(tenant_id,owner_id,team_id,name,visibility,filters,position) VALUES(?,?,?,?,?,?,?)',[$this->tenant,$this->user,$team,$name,$visibility,$json,$limit[1]]);
                }
            }else throw new DomainException('Operación de bandeja inválida.');
            $this->db->commit();
        }catch(Throwable $error){$this->db->rollBack();throw $error;}
    }

    public static function extraSql(array $filters,DateTimeZone $zone): string
    {
        $parts=[];
        foreach(['team'=>'team_id','agent'=>'assigned_user_id'] as $key=>$column){
            if($id=(int)$filters[$key])$parts[]="c.$column=$id";
        }
        if($id=(int)$filters['stage'])$parts[]="EXISTS(SELECT 1 FROM conversation_category_map mcs JOIN contact_categories cs ON cs.id=mcs.category_id AND cs.tenant_id=c.tenant_id AND cs.active=1 AND cs.inbox_stage=1 WHERE mcs.conversation_id=c.id AND cs.id=$id)";
        $op=$filters['opportunity'];
        if(in_array($op,self::CHOICES['opportunity'],true)&&$op!=='')
            $parts[]="EXISTS(SELECT 1 FROM commercial_opportunities o WHERE o.tenant_id=c.tenant_id AND o.contact_id=c.contact_id AND o.state='$op')";
        if($filters['follow']!==''){
            $now=new DateTimeImmutable('now',$zone);$today=$now->setTime(0,0);$tomorrow=$today->modify('+1 day');
            $civil=static fn(DateTimeImmutable $value)=>$value->format('Y-m-d H:i:s');
            $utc=static fn(DateTimeImmutable $value)=>$value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $ranges=match($filters['follow']){'today'=>[['>=',$today],['<',$tomorrow]],'upcoming'=>[['>=',$tomorrow]],default=>[['<',$now]]};
            $dates=[];
            foreach($ranges as [$operator,$boundary])$dates[]="(d.due_utc $operator '".$utc($boundary)."' OR (d.due_utc IS NULL AND f.follow_up_at $operator '".$civil($boundary)."'))";
            $parts[]="EXISTS(SELECT 1 FROM conversation_followups f LEFT JOIN conversation_followup_delivery d ON d.followup_id=f.id AND d.tenant_id=f.tenant_id AND d.medium='internal' WHERE f.tenant_id=c.tenant_id AND (f.conversation_id=c.id OR (f.conversation_id IS NULL AND f.contact_id=c.contact_id)) AND f.status='pending' AND ".implode(' AND ',$dates).')';
        }
        return $parts?' AND '.implode(' AND ',$parts):'';
    }

    public static function civilUtc(DateTimeZone $zone,string $field): string
    {
        $cases=[];
        foreach(array_reverse($zone->getTransitions(0,4102444800)?:[]) as $transition){
            $boundary=gmdate('Y-m-d H:i:s',$transition['ts']+$transition['offset']);
            $cases[]="WHEN $field>='$boundary' THEN ".(int)$transition['offset'];
        }
        $fallback=$zone->getOffset(new DateTimeImmutable('@0'));
        $seconds=$cases?'CASE '.implode(' ',$cases)." ELSE $fallback END":(string)$fallback;
        return "TIMESTAMPADD(SECOND,-($seconds),$field)";
    }

    public static function predicate(array $input,array $channels,int $user,DateTimeZone $zone): string
    {
        $f=self::normalize($input);
        $ids=[];
        foreach($channels as $channel){
            $id=(int)$channel['id'];
            if(($f['channel']==='all'||$channel['type']===$f['channel'])&&(!$f['accounts']||in_array($id,$f['accounts'],true)))$ids[]=$id;
        }
        $where='c.channel_id IN ('.(implode(',',$ids)?:'0').')';
        $where.=match($f['state']){
            'active'=>" AND c.archived_at IS NULL AND c.status IN ('open','pending')",
            'resolved'=>" AND c.archived_at IS NULL AND c.status IN ('resolved','closed')",
            default=>' AND c.archived_at IS NOT NULL',
        };
        if($f['assignment']==='mine')$where.=" AND c.assigned_user_id=$user";
        if($f['assignment']==='unassigned')$where.=' AND c.assigned_user_id IS NULL';
        if($f['priority']!=='all')$where.=" AND c.priority='".$f['priority']."'";
        if($category=$f['category'])$where.=" AND EXISTS(SELECT 1 FROM conversation_category_map cm JOIN contact_categories cc
            ON cc.id=cm.category_id AND cc.tenant_id=c.tenant_id AND cc.active=1 WHERE cm.conversation_id=c.id AND cc.id=$category)";
        if($f['attention']==='unread')$where.=' AND c.unread_count>0';
        if($f['attention']==='followup')$where.=" AND EXISTS(SELECT 1 FROM conversation_followups cf WHERE cf.tenant_id=c.tenant_id AND cf.conversation_id=c.id AND cf.status='pending')";
        if(in_array($f['attention'],['unanswered','waiting'],true)){
            $at='COALESCE(mt.sent_utc,'.self::civilUtc($zone,'lr.sent_at').')';
            $late=$f['attention']==='waiting'?" AND $at<=UTC_TIMESTAMP()-INTERVAL 15 MINUTE":'';
            $where.=" AND (SELECT lr.direction='in'$late FROM messages lr
                LEFT JOIN inbox_message_trace mt ON mt.tenant_id=lr.tenant_id AND mt.message_id=lr.id
                WHERE lr.tenant_id=c.tenant_id AND lr.conversation_id=c.id
                ORDER BY (lr.type<>'greeting') DESC,$at DESC,lr.id DESC LIMIT 1)=1";
        }
        return $where.self::extraSql($f,$zone);
    }

    public function counts(array $presets,array $channels,DateTimeZone $zone): array
    {
        if(!$presets)return [];
        $terms=[];
        foreach(array_values($presets) as $index=>$filters)$terms[]='COALESCE(SUM('.self::predicate($filters,$channels,$this->user,$zone)."),0) n$index";
        $sql='SELECT '.implode(',',$terms).' FROM conversations c WHERE c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL';
        return array_combine(array_keys($presets),array_map('intval',$this->query($sql,[$this->tenant])->fetch(PDO::FETCH_NUM)));
    }

    public function catalog(array $channels,DateTimeZone $zone,callable $translate): array
    {
        require_once __DIR__.'/ChannelIcons.php';
        $groups=[];
        $add=static function($group,$id,$es,$en,$icon,$filters,$view=null)use(&$groups,$translate){
            $groups[$group][]=['key'=>$id,'name'=>$translate($es,$en),'icon'=>$icon,'filters'=>$filters,'view'=>$view];
        };
        $add('main','all','Todas las conversaciones','All conversations','fa-solid fa-inbox',[]);
        $add('main','mine','Mis conversaciones','My conversations','fa-solid fa-user',['assignment'=>'mine']);
        $add('main','unassigned','Sin asignar','Unassigned','fa-solid fa-users',['assignment'=>'unassigned']);
        $add('main','unanswered','Sin responder','Unanswered','fa-regular fa-comment',['attention'=>'unanswered']);
        foreach(array_count_values(array_column($channels,'type')) as $type=>$quantity){
            if($quantity<2)continue;
            [$icon,$label]=channelMeta($type);
            $add('channels','channel-'.$type,$label,$label,$icon,['channel'=>$type]);
        }
        foreach($channels as $channel){
            [$icon]=channelMeta($channel['type']);
            $id=(int)$channel['id'];
            $add('channels','account-'.$id,$channel['name'],$channel['name'],$icon,['accounts'=>[$id]]);
        }
        foreach([
            'open'=>['Prospecto abierto','Open opportunity','fa-solid fa-user-plus'],
            'proposal'=>['Propuesta','Proposal','fa-solid fa-file-lines'],
            'won'=>['Venta concretada','Won','fa-solid fa-trophy'],
            'lost'=>['Oportunidad perdida','Lost opportunity','fa-solid fa-user-minus'],
        ] as $key=>[$es,$en,$icon])$add('stages','opportunity-'.$key,$es,$en,$icon,['opportunity'=>$key]);
        $stages=$this->query('SELECT id,name FROM contact_categories WHERE tenant_id=? AND active=1 AND inbox_stage=1 ORDER BY name',[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
        foreach($stages as $stage)$add('stages','stage-'.$stage['id'],$stage['name'],$stage['name'],'fa-solid fa-tag',['stage'=>(int)$stage['id']]);
        $teams=$this->query('SELECT id,name FROM teams WHERE tenant_id=? AND active=1 ORDER BY name',[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
        foreach($teams as $team)$add('teams','team-'.$team['id'],$team['name'],$team['name'],'fa-solid fa-users',['team'=>(int)$team['id']]);
        $agents=$this->query("SELECT u.id,u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id AND u.status='active' WHERE tu.tenant_id=? ORDER BY u.name",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
        foreach($agents as $agent)$add('agents','agent-'.$agent['id'],$agent['name'],$agent['name'],'fa-solid fa-user',['agent'=>(int)$agent['id']]);
        foreach(['today'=>['Hoy','Today'],'overdue'=>['Vencidos','Overdue'],'upcoming'=>['Próximos','Upcoming']] as $key=>[$es,$en])
            $add('follow','follow-'.$key,$es,$en,'fa-solid fa-calendar',['follow'=>$key]);
        foreach(['urgent'=>['Urgente','Urgent'],'high'=>['Alta','High'],'normal'=>['Normal','Normal'],'low'=>['Baja','Low']] as $key=>[$es,$en])
            $add('priority','priority-'.$key,$es,$en,'fa-solid fa-flag',['priority'=>$key]);
        foreach($this->visible() as $view)$add('custom','saved-'.$view['id'],$view['name'],$view['name'],'fa-solid fa-filter',$view['filters'],$view);
        $data=[];
        foreach($groups as $name=>$rows){
            if(in_array($name,['channels','teams','agents'],true))continue;
            foreach($rows as $row)$data[$row['key']]=$row['filters'];
        }
        $counts=$this->counts($data,$channels,$zone);
        $ids=implode(',',array_map('intval',array_column($channels,'id')))?:'0';
        $dimensionRows=$this->query("SELECT c.channel_id,c.team_id,c.assigned_user_id,COUNT(*) total
            FROM conversations c WHERE c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL
            AND c.status IN ('open','pending') AND c.channel_id IN ($ids)
            GROUP BY c.channel_id,c.team_id,c.assigned_user_id",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
        $types=array_column($channels,'type','id');
        foreach($dimensionRows as $row){
            foreach(['account-'.$row['channel_id'],'channel-'.$types[$row['channel_id']],'team-'.$row['team_id'],'agent-'.$row['assigned_user_id']] as $key)
                $counts[$key]=($counts[$key]??0)+(int)$row['total'];
        }
        foreach($groups as &$rows)foreach($rows as &$row)$row['count']=$counts[$row['key']]??0;
        return $groups;
    }
}
