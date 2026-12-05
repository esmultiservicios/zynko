<?php
declare(strict_types=1);

final class IncidentCenter
{
    public const STATES=['draft'=>'Borrador','investigating'=>'En investigación','confirmed'=>'Confirmada','fixing'=>'En solución','recovering'=>'En recuperación','monitoring'=>'En monitoreo','resolved'=>'Resuelta','closed'=>'Cerrada'];
    public const ACTIVE_STATES=['investigating','confirmed','fixing','recovering','monitoring'];
    public const SEVERITIES=['info'=>'Informativa','low'=>'Baja','medium'=>'Media','high'=>'Alta','critical'=>'Crítica'];
    public const SERVICE_STATES=['unknown'=>'Desconocido','operational'=>'Operativo','degraded'=>'Degradado','partial'=>'Interrupción parcial','outage'=>'Interrupción total','maintenance'=>'Mantenimiento'];
    private const NEXT=[
        'draft'=>['investigating','confirmed','closed'],
        'investigating'=>['confirmed','fixing','resolved','closed'],
        'confirmed'=>['investigating','fixing','recovering','resolved'],
        'fixing'=>['investigating','recovering','monitoring','resolved'],
        'recovering'=>['fixing','monitoring','resolved'],
        'monitoring'=>['fixing','recovering','resolved'],
        'resolved'=>['investigating','closed'],
        'closed'=>[]
    ];

    private DateTimeZone $zone;

    public function __construct(private PDO $pdo, private int $tenantId, ?DateTimeZone $zone=null)
    {
        $this->zone=$zone??new DateTimeZone('America/Tegucigalpa');
    }

    public function services(): array
    {
        $q=$this->pdo->prepare("SELECT s.*, (SELECT ii.impact FROM service_incident_impacts ii JOIN service_incidents i ON i.tenant_id=ii.tenant_id AND i.id=ii.incident_id WHERE ii.tenant_id=s.tenant_id AND ii.service_id=s.id AND ii.impact<>'operational' AND i.state IN ('confirmed','fixing','recovering','monitoring') ORDER BY FIELD(ii.impact,'outage','partial','degraded','maintenance'),i.id LIMIT 1) active_impact FROM incident_services s WHERE s.tenant_id=? ORDER BY s.product,s.name");
        $q->execute([$this->tenantId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveService(array $data): void
    {
        $product=$this->requiredText($data,'product',100);
        $name=$this->requiredText($data,'name',100);
        $state=(string)($data['confirmed_state']??'');
        if(!isset(self::SERVICE_STATES[$state]))throw new RuntimeException('Selecciona un estado válido.');
        $q=$this->pdo->prepare('INSERT INTO incident_services(tenant_id,product,name,confirmed_state) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE confirmed_state=VALUES(confirmed_state)');
        $q->execute([$this->tenantId,$product,$name,$state]);
    }

    public function save(array $data,int $actor): int
    {
        $id=(int)($data['incident_id']??0);
        $title=$this->requiredText($data,'title',160);
        $severity=(string)($data['severity']??'');
        $state=(string)($data['state']??'');
        if(!isset(self::STATES[$state],self::SEVERITIES[$severity]))throw new RuntimeException('Selecciona estado y severidad válidos.');
        $owner=(int)($data['owner_id']??$actor);
        $fields=[];
        foreach(['description','customer_message','resolution_message','cause','diagnosis','evidence'] as $field){
            $fields[]=mb_substr(trim((string)($data[$field]??'')),0,6000);
        }
        $rawStart=(string)($data['started_at']??'');
        $start=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$rawStart,$this->zone);
        if(!$start||$start->format('Y-m-d\TH:i')!==$rawStart)throw new RuntimeException('Indica una fecha de inicio válida.');
        return $this->transaction(function()use($id,$title,$severity,$state,$owner,$fields,$start,$actor,$data):int{
            $q=$this->pdo->prepare("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? AND tu.user_id=? AND u.status='active'");
            $q->execute([$this->tenantId,$owner]);if(!$q->fetchColumn())throw new RuntimeException('El responsable no pertenece a esta empresa.');
            $old=null;
            if($id){
                $q=$this->pdo->prepare('SELECT state FROM service_incidents WHERE tenant_id=? AND id=? FOR UPDATE');
                $q->execute([$this->tenantId,$id]);$old=$q->fetchColumn();
                if($old===false)throw new RuntimeException('Incidencia no disponible.');
                if($old!==$state&&!in_array($state,self::NEXT[$old],true))throw new RuntimeException('La transición de estado no está permitida.');
            }elseif(!in_array($state,['draft','investigating','confirmed'],true))throw new RuntimeException('Una incidencia nueva debe iniciar como borrador, en investigación o confirmada.');
            $values=[$title,$severity,$state,$owner,...$fields,$start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
            if($id){
                $resolved=in_array($state,['resolved','closed'],true)?'COALESCE(resolved_at,UTC_TIMESTAMP())':'NULL';
                $q=$this->pdo->prepare("UPDATE service_incidents SET title=?,severity=?,state=?,owner_id=?,description=?,customer_message=?,resolution_message=?,cause=?,diagnosis=?,evidence=?,started_at=?,resolved_at=$resolved WHERE tenant_id=? AND id=?");
                $q->execute([...$values,$this->tenantId,$id]);
            }else{
                $q=$this->pdo->prepare('INSERT INTO service_incidents(title,severity,state,owner_id,description,customer_message,resolution_message,cause,diagnosis,evidence,started_at,tenant_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
                $q->execute([...$values,$this->tenantId]);$id=(int)$this->pdo->lastInsertId();
            }
            $this->pdo->prepare('DELETE FROM service_incident_impacts WHERE tenant_id=? AND incident_id=?')->execute([$this->tenantId,$id]);
            $q=$this->pdo->prepare('INSERT INTO service_incident_impacts(tenant_id,incident_id,service_id,impact) SELECT tenant_id,?,id,? FROM incident_services WHERE tenant_id=? AND id=?');
            foreach((array)($data['impacts']??[]) as $service=>$effect){
                if($effect==='')continue;
                if($effect==='unknown'||!isset(self::SERVICE_STATES[$effect]))throw new RuntimeException('Impacto inválido.');
                $q->execute([$id,$effect,$this->tenantId,(int)$service]);
                if($q->rowCount()!==1)throw new RuntimeException('Servicio ajeno a la empresa.');
            }
            $this->audit($id,$actor,$old===null?'created':'updated',['previous_state'=>$old,'state'=>$state,'severity'=>$severity]);
            return $id;
        });
    }

    public function resolveMonitored(int $id,int $actor,string $check): void
    {
        $this->transaction(function()use($id,$actor,$check):void{
            $query=$this->pdo->prepare('SELECT state,TIMESTAMPDIFF(SECOND,started_at,UTC_TIMESTAMP()) FROM service_incidents WHERE tenant_id=? AND id=? FOR UPDATE');
            $query->execute([$this->tenantId,$id]);
            $incident=$query->fetch(PDO::FETCH_NUM);
            if(!$incident||!in_array('resolved',self::NEXT[$incident[0]]??[],true))return;
            $query=$this->pdo->prepare("UPDATE service_incidents SET state='resolved',resolved_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?");
            $query->execute([$this->tenantId,$id]);
            $this->audit($id,$actor,'monitor_recovered',[
                'previous_state'=>$incident[0],'state'=>'resolved','duration_seconds'=>max(0,(int)$incident[1]),'check'=>$check,
            ]);
        });
    }

    public function link(int $incident,int $conversation,?int $actor=null): void
    {
        $this->transaction(function()use($incident,$conversation,$actor):void{
            $q=$this->pdo->prepare("INSERT IGNORE INTO service_incident_conversations(tenant_id,incident_id,conversation_id,source,actor_id) SELECT i.tenant_id,i.id,c.id,?,? FROM service_incidents i JOIN conversations c ON c.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.id=? AND c.id=? AND c.api_only=0 AND c.deleted_at IS NULL");
            $q->execute([$actor?'manual':'nivo',$actor,$this->tenantId,$incident,$conversation]);
            if($q->rowCount()===1)$this->audit($incident,$actor,'conversation_linked',['conversation_id'=>$conversation]);
            else {
                $check=$this->pdo->prepare('SELECT 1 FROM service_incident_conversations WHERE tenant_id=? AND incident_id=? AND conversation_id=?');
                $check->execute([$this->tenantId,$incident,$conversation]);
                if(!$check->fetchColumn())throw new RuntimeException('La incidencia o la conversación no están disponibles.');
            }
        });
    }

    public function customerReply(int $conversationId,string $message): ?array
    {
        if($conversationId<=0)return null;
        $q=$this->pdo->prepare("SELECT i.id,i.customer_message,s.product,s.name
            FROM service_incidents i JOIN service_incident_impacts ii ON ii.tenant_id=i.tenant_id AND ii.incident_id=i.id AND ii.impact<>'operational'
            JOIN incident_services s ON s.tenant_id=ii.tenant_id AND s.id=ii.service_id

            WHERE i.tenant_id=? AND i.state IN ('confirmed','fixing','recovering','monitoring') AND i.customer_message<>'' LIMIT 101");
        $q->execute([$this->tenantId]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>100)return null;
        $normalize=static fn(string $v):string=>' '.trim(preg_replace('/[^\pL\pN]+/u',' ',mb_strtolower($v))??'').' ';
        $input=$normalize($message);
        $direct=[];
        foreach($rows as $row){
            if(mb_strlen(trim($row['product']))<3||mb_strlen(trim($row['name']))<3)continue;
            if(str_contains($input,$normalize($row['product']))&&str_contains($input,$normalize($row['name'])))$direct[$row['id']]=$row;
        }
        if(count($direct)!==1)return null;
        $row=reset($direct);
        $this->link((int)$row['id'],$conversationId);
        return ['id'=>(int)$row['id'],'message'=>$row['customer_message']];
    }

    private function filter(array $filters):array
    {
        $conditions=['i.tenant_id=?'];$params=[$this->tenantId];
        foreach(['state'=>self::STATES,'severity'=>self::SEVERITIES] as $key=>$valid){
            $value=(string)($filters[$key]??'');
            if($key==='state'&&in_array($value,['active','finished'],true)){
                $states=$value==='active'?self::ACTIVE_STATES:['resolved','closed'];
                $conditions[]='i.state IN ('.implode(',',array_fill(0,count($states),'?')).')';
                array_push($params,...$states);
            }elseif(isset($valid[$value])){
                $conditions[]="i.$key=?";
                $params[]=$value;
            }
        }
        if((int)($filters['service_id']??0)>0){
            $conditions[]='EXISTS (SELECT 1 FROM service_incident_impacts x WHERE x.tenant_id=i.tenant_id AND x.incident_id=i.id AND x.service_id=?)';$params[]=(int)$filters['service_id'];
        }
        if((int)($filters['owner_id']??0)>0){$conditions[]='i.owner_id=?';$params[]=(int)$filters['owner_id'];}
        $from=(string)($filters['since']??'');
        $localDate=DateTimeImmutable::createFromFormat('!Y-m-d',$from,$this->zone);
        if($localDate&&$localDate->format('Y-m-d')===$from){
            $conditions[]='i.started_at>=?';
            $params[]=$localDate->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        return [implode(' AND ',$conditions),$params];
    }

    public function counts(array $filters):array
    {
        [$where,$params]=$this->filter($filters);
        $q=$this->pdo->prepare('SELECT i.state,COUNT(*) FROM service_incidents i JOIN users u ON u.id=i.owner_id WHERE '.$where.' GROUP BY i.state');
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function find(int $id):?array
    {
        return $this->list([],1,0,$id)[0]??null;
    }

    public function list(array $filters,int $limit=0,int $offset=0,?int $id=null):array
    {
        [$where,$params]=$this->filter($filters);
        if($id!==null){$where.=' AND i.id=?';$params[]=$id;}
        $window=$limit>0?' LIMIT '.min(100,$limit).' OFFSET '.max(0,$offset):'';
        $q=$this->pdo->prepare('SELECT i.*,u.name owner_name,(SELECT COUNT(*) FROM service_incident_conversations l WHERE l.tenant_id=i.tenant_id AND l.incident_id=i.id) conversations,(SELECT COUNT(DISTINCT c.contact_id) FROM service_incident_conversations l JOIN conversations c ON c.tenant_id=l.tenant_id AND c.id=l.conversation_id WHERE l.tenant_id=i.tenant_id AND l.incident_id=i.id) affected_contacts FROM service_incidents i JOIN users u ON u.id=i.owner_id WHERE '.$where.' ORDER BY i.started_at DESC,i.id DESC'.$window);
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function impacts(int $incident): array
    {
        $q=$this->pdo->prepare('SELECT service_id,impact FROM service_incident_impacts WHERE tenant_id=? AND incident_id=?');
        $q->execute([$this->tenantId,$incident]);
        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function linkedConversations(int $incident): array
    {
        $q=$this->pdo->prepare("SELECT c.id,c.status,c.last_message_at,l.source,l.created_at,ct.name contact_name,ch.name channel_name,u.name agent_name
            FROM service_incident_conversations l
            JOIN conversations c ON c.tenant_id=l.tenant_id AND c.id=l.conversation_id AND c.deleted_at IS NULL
            LEFT JOIN contacts ct ON ct.tenant_id=c.tenant_id AND ct.id=c.contact_id
            LEFT JOIN channels ch ON ch.tenant_id=c.tenant_id AND ch.id=c.channel_id
            LEFT JOIN users u ON u.id=c.assigned_user_id
            WHERE l.tenant_id=? AND l.incident_id=?
            ORDER BY COALESCE(c.last_message_at,l.created_at) DESC LIMIT 100");
        $q->execute([$this->tenantId,$incident]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function history(int $incident): array
    {
        $q=$this->pdo->prepare('SELECT h.event,h.details,h.created_at,u.name FROM service_incident_history h LEFT JOIN users u ON u.id=h.actor_id WHERE h.tenant_id=? AND h.incident_id=? ORDER BY h.id DESC LIMIT 50');
        $q->execute([$this->tenantId,$incident]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private function audit(int $id,?int $actor,string $event,array $data):void
    {
        $this->pdo->prepare('INSERT INTO service_incident_history(tenant_id,incident_id,actor_id,event,details) VALUES(?,?,?,?,?)')->execute([$this->tenantId,$id,$actor,$event,json_encode($data,JSON_THROW_ON_ERROR)]);
    }

    private function transaction(callable $work):mixed
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction)$this->pdo->beginTransaction();
        try{$result=$work();if($ownsTransaction)$this->pdo->commit();return $result;}
        catch(Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function requiredText(array $data,string $field,int $max):string
    {
        $value=trim((string)($data[$field]??''));
        if($value===''||mb_strlen($value)>$max)throw new RuntimeException('Completa el nombre o título con una longitud válida.');
        return $value;
    }
}
