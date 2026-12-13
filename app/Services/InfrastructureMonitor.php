<?php
declare(strict_types=1);
require_once __DIR__.'/IncidentCenter.php';
require_once __DIR__.'/../Support/WebSocketProbe.php';
require_once __DIR__.'/../Support/RuntimeRequirements.php';
require_once __DIR__.'/../Support/InfrastructureProtocolProbe.php';

final class ZynkoInfrastructureMonitor
{
    public function __construct(private PDO $db,private array $environment,private int $tenant,private string $root){}

    public function targets():array
    {
        $configured=json_decode((string)($this->environment['ZYNKO_MONITOR_TARGETS']??''),true);
        if(!is_array($configured))return [];
        return array_filter($configured,static fn($entry,$key)=>is_string($key)&&preg_match('/^[a-z0-9_-]{1,64}$/D',$key)
            &&is_array($entry)&&is_string($entry['type']??null)&&(isset(InfrastructureProtocolProbe::PORTS[$entry['type']])
                ||in_array($entry['type'],['http','tcp','tls','dns','websocket','heartbeat','sftp'],true)),ARRAY_FILTER_USE_BOTH);
    }

    public static function targetType(?array $target):string
    {
        if(($target['type']??'')==='heartbeat'&&($target['metric']??'')==='icmp_reachable')return 'icmp';
        return (string)($target['variant']??$target['type']??'');
    }

    public function catalogs():array
    {
        $q=$this->db->prepare('SELECT * FROM infrastructure_monitor_catalog WHERE tenant_id=? AND archived_at IS NULL ORDER BY kind,name');
        $q->execute([$this->tenant]);
        $rows=['product'=>[],'category'=>[],'group'=>[]];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$rows[$row['kind']][(int)$row['id']]=$row;
        return $rows;
    }

    /** Use the same relations for counts, navigation and archive protection. */
    private const CATALOG_RELATIONS = "((c.kind='product' AND m.product=c.name) OR
        (c.kind='category' AND m.category_id=c.id) OR
        (c.kind='group' AND (m.group_id=c.id OR JSON_UNQUOTE(JSON_EXTRACT(m.incident_alerts,'$.group_id'))=c.id)))";

    public function catalogPage(string $kind,string $search,int $page):array
    {
        $where=' WHERE c.tenant_id=? AND c.kind=? AND c.archived_at IS NULL';
        $params=[$this->tenant,$kind];
        $q=$this->db->prepare('SELECT COUNT(*) FROM infrastructure_monitor_catalog c'.$where);
        $q->execute($params);
        $total=(int)$q->fetchColumn();
        $filtered=$total;
        if($search!==''){
            $where.=" AND (c.name LIKE ? OR c.description LIKE ? OR c.recipients LIKE ?)";
            array_push($params,'%'.$search.'%','%'.$search.'%','%'.$search.'%');
            $q=$this->db->prepare('SELECT COUNT(*) FROM infrastructure_monitor_catalog c'.$where);
            $q->execute($params);
            $filtered=(int)$q->fetchColumn();
        }
        $limit=5;
        $pages=max(1,(int)ceil($filtered/$limit));
        $page=max(1,min($pages,$page));
        $offset=($page-1)*$limit;
        $q=$this->db->prepare('SELECT c.*,(SELECT COUNT(*) FROM infrastructure_monitors m WHERE m.tenant_id=c.tenant_id
            AND m.retired_at IS NULL AND '.self::CATALOG_RELATIONS.') AS monitor_count FROM infrastructure_monitor_catalog c'
            .$where.' ORDER BY c.name,c.id LIMIT '.$limit.' OFFSET '.$offset);
        $q->execute($params);
        $entries=$q->fetchAll(PDO::FETCH_ASSOC);
        $people=$kind==='group'?$this->catalogUsers():[];
        foreach($entries as &$entry)$entry['effective_recipients']=$this->catalogRecipients($entry,$people);
        unset($entry);
        return compact('total','filtered','page','pages','limit','entries');
    }

    public function catalogUsers():array
    {
        $q=$this->db->prepare("SELECT u.id,u.name,u.email FROM tenant_users t JOIN users u ON u.id=t.user_id
            WHERE t.tenant_id=? AND u.status='active' ORDER BY u.name,u.id");
        $q->execute([$this->tenant]);
        return array_column($q->fetchAll(PDO::FETCH_ASSOC),null,'id');
    }

    public function catalogEntry(int $id):array
    {
        $q=$this->db->prepare('SELECT * FROM infrastructure_monitor_catalog WHERE tenant_id=? AND id=? AND archived_at IS NULL');
        $q->execute([$this->tenant,$id]);
        return $q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('invalid_catalog');
    }

    public function catalogRecipients(array $entry,?array $people=null):array
    {
        if(($entry['kind']??'')!=='group')return [];
        $emails=explode(',', $entry['recipients']??'');
        $ids=json_decode($entry['recipient_user_ids']??'[]',true)?:[];
        if($ids){
            $people??=$this->catalogUsers();
            foreach($ids as $id)$emails[]=$people[$id]['email']??'';
        }
        return array_values(array_unique(array_map('strtolower',array_filter($emails,static fn($email)=>filter_var($email,FILTER_VALIDATE_EMAIL)))));
    }

    private function groupRecipients(int $id):array
    {
        if(!$id)return [];
        $q=$this->db->prepare("SELECT * FROM infrastructure_monitor_catalog
            WHERE tenant_id=? AND id=? AND kind='group' AND enabled=1 AND archived_at IS NULL");
        $q->execute([$this->tenant,$id]);
        return $this->catalogRecipients($q->fetch(PDO::FETCH_ASSOC)?:[]);
    }

    private function withCatalogWrite(callable $operation):mixed
    {
        $name='zynko_infrastructure_catalog_'.$this->tenant;
        $q=$this->db->prepare('SELECT GET_LOCK(?,2)');
        $q->execute([$name]);
        if((int)$q->fetchColumn()!==1)throw new DomainException('catalog_busy');
        try{return $operation();}
        finally{
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$name]);
        }
    }

    public function saveCatalog(array $input):int
    {
        return $this->withCatalogWrite(fn()=>$this->writeCatalog($input));
    }

    private function writeCatalog(array $input):int
    {
        $kind=(string)($input['kind']??'');
        $name=trim((string)($input['name']??''));
        $description=trim((string)($input['description']??''));
        if(!in_array($kind,['product','category','group'],true)||$name===''||mb_strlen($name)>100||mb_strlen($description)>500){
            throw new DomainException('invalid_catalog_fields');
        }
        $id=(int)($input['catalog_id']??0);
        $current=$id?$this->catalogEntry($id):null;
        if($current&&$kind!==$current['kind'])throw new DomainException('invalid_catalog');
        $external='';
        $ids=[];
        if($kind==='group'){
            $external=$this->recipients((string)($input['recipients']??''));
            $ids=$input['recipient_user_ids']??[];
            if(!is_array($ids)||count($ids)>5)throw new DomainException('invalid_recipients');
            $people=$this->catalogUsers();
            foreach($ids as $value){
                if(!is_scalar($value)||!ctype_digit((string)$value)||!isset($people[(int)$value])
                    ||!filter_var($people[(int)$value]['email'],FILTER_VALIDATE_EMAIL))throw new DomainException('invalid_catalog_users');
            }
            $ids=array_values(array_unique(array_map('intval',$ids)));
            $all=$this->catalogRecipients(['kind'=>$kind,'recipients'=>$external,'recipient_user_ids'=>json_encode($ids,JSON_THROW_ON_ERROR)],$people);
            if(!$all||count($all)>5)throw new DomainException('invalid_recipients');
        }
        $fields=[$name,$description,$external,$ids?json_encode($ids,JSON_THROW_ON_ERROR):null];
        try{
            if(!$current){
                $q=$this->db->prepare('INSERT INTO infrastructure_monitor_catalog(tenant_id,kind,name,description,recipients,recipient_user_ids) VALUES(?,?,?,?,?,?)');
                $q->execute([$this->tenant,$kind,...$fields]);
                return (int)$this->db->lastInsertId();
            }
            $this->db->beginTransaction();
            $q=$this->db->prepare('UPDATE infrastructure_monitor_catalog SET name=?,description=?,recipients=?,recipient_user_ids=? WHERE id=? AND tenant_id=?');
            $q->execute([...$fields,$id,$this->tenant]);
            if($kind==='product'&&$current['name']!==$name){
                $this->db->prepare('UPDATE infrastructure_monitors SET product=? WHERE tenant_id=? AND product=? AND retired_at IS NULL')
                    ->execute([$name,$this->tenant,$current['name']]);
            }
            $this->db->commit();
            return $id;
        }catch(Throwable $error){
            if($this->db->inTransaction())$this->db->rollBack();
            if($error instanceof PDOException&&(int)($error->errorInfo[1]??0)===1062)throw new DomainException('catalog_duplicate');
            throw $error;
        }
    }

    public function setCatalogEnabled(int $id,bool $enabled):void
    {
        $this->withCatalogWrite(function()use($id,$enabled){
            $this->catalogEntry($id);
            $q=$this->db->prepare('UPDATE infrastructure_monitor_catalog SET enabled=? WHERE id=? AND tenant_id=? AND archived_at IS NULL');
            $q->execute([(int)$enabled,$id,$this->tenant]);
        });
    }

    public function retireCatalog(int $id):void
    {
        $this->withCatalogWrite(function()use($id){
            $this->catalogEntry($id);
            $q=$this->db->prepare('UPDATE infrastructure_monitor_catalog c SET archived_at=UTC_TIMESTAMP()
                WHERE c.id=? AND c.tenant_id=? AND c.archived_at IS NULL AND NOT EXISTS (
                SELECT 1 FROM infrastructure_monitors m WHERE m.tenant_id=c.tenant_id AND m.retired_at IS NULL
                AND '.self::CATALOG_RELATIONS.')');
            $q->execute([$id,$this->tenant]);
            if(!$q->rowCount())throw new DomainException('catalog_in_use');
        });
    }

    public function deleteCatalog(int $id):void
    {
        $this->withCatalogWrite(function()use($id){
            $this->catalogEntry($id);
            $q=$this->db->prepare('DELETE c FROM infrastructure_monitor_catalog c
                WHERE c.id=? AND c.tenant_id=? AND c.archived_at IS NULL AND NOT EXISTS (
                SELECT 1 FROM infrastructure_monitors m WHERE m.tenant_id=c.tenant_id AND '.self::CATALOG_RELATIONS.')');
            $q->execute([$id,$this->tenant]);
            if(!$q->rowCount())throw new DomainException('catalog_has_history');
        });
    }

    private function recipients(string $value):string
    {
        $recipients=array_values(array_unique(array_filter(array_map(static fn($email)=>strtolower(trim($email)),explode(',',$value)))));
        if(count($recipients)>5||array_filter($recipients,static fn($address)=>!filter_var($address,FILTER_VALIDATE_EMAIL)))throw new DomainException('invalid_recipients');
        return implode(',',$recipients);
    }

    /** Browser-created destinations stay on hosts authorized in external configuration. */
    private function browserTarget(array $input):array
    {
        $variant=(string)($input['target_type']??'');
        $type=in_array($variant,['https','rest'],true)?'http':$variant;
        $destination=trim((string)($input['destination']??''));
        if(!in_array($type,['http','tcp','tls','dns','websocket'],true)||$destination===''||strlen($destination)>512
            ||str_contains($destination,chr(92))||preg_match('/[[:space:][:cntrl:]]/',$destination))throw new DomainException('invalid_target');
        $url=in_array($type,['http','websocket'],true);
        $parts=parse_url($url?$destination:'tcp://'.$destination);
        $host=strtolower(trim((string)($parts['host']??''),'[]'));
        $scheme=$parts['scheme']??'';
        if($host===''||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])
            ||(!$url&&(isset($parts['path'])||isset($parts['query'])))
            ||($url&&!in_array($scheme,match($variant){'https'=>['https'],'http','rest'=>['http','https'],default=>['ws','wss']},true))
            ||($type==='tcp'&&!isset($parts['port'])))throw new DomainException('invalid_target');
        $port=(int)($parts['port']??($type==='tls'?443:0));
        if($port>65535||array_key_exists('port',$parts)&&$port<1)throw new DomainException('invalid_target');
        $allowed=explode(',',strtolower((string)($this->environment['ZYNKO_MONITOR_PUBLIC_HOSTS']??'')));
        $firstParty=strtolower((string)parse_url((string)($this->environment['APP_URL']??''),PHP_URL_HOST));
        $allowed[]=trim($firstParty,'[]');
        $development=($this->environment['APP_ENV']??'')==='local'&&in_array($host,['localhost','127.0.0.1','::1'],true);
        if(!$development&&!in_array($host,array_map('trim',$allowed),true))throw new DomainException('target_not_authorized');
        if(!$development&&$port&&($type==='http'||$type==='websocket')&&!in_array($port,[80,443],true))throw new DomainException('target_not_authorized');
        if($url&&isset($parts['query']))throw new DomainException('invalid_target');
        $result=$url?['type'=>$type,'url'=>$destination]:['type'=>$type,'host'=>$host,'port'=>$port];
        if($variant!==$type)$result['variant']=$variant;
        if($development)$result['development']=true;
        if($type==='websocket'&&$host===trim($firstParty,'[]'))$result['local_app']=true;
        return $result;
    }

    public function targetFor(array $monitor):?array
    {
        if(($monitor['target_code']??'')==='@custom'){
            $stored=json_decode((string)($monitor['target_config']??''),true);
            return is_array($stored)?$stored:$this->browserTarget($monitor);
        }
        return $this->targets()[(string)($monitor['target_code']??'')]??null;
    }

    public function notificationHistory():array
    {
        return $this->notificationHistoryPage('', '', 1, 50)['entries'];
    }

    public function notificationHistoryPage(string $search,string $status,int $page,int $limit=10):array
    {
        $query="SELECT * FROM (
            SELECT log.id,0 AS source,log.recipient,log.subject,
                CONVERT(log.status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS status,
                CONVERT(log.provider USING utf8mb4) COLLATE utf8mb4_unicode_ci AS provider,
                CONVERT('test' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS kind,log.created_at,
                NULL AS attempts,log.error_message,NULL AS monitor_id,NULL AS product,NULL AS service,NULL AS transition
            FROM notification_log log WHERE log.tenant_id=?
                AND JSON_UNQUOTE(JSON_EXTRACT(log.metadata_json,'$.event'))='infrastructure_monitor_test'
            UNION ALL
            SELECT mail.id,1,CONVERT(mail.recipient USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                CONVERT(CONCAT(JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.name')),' · ',JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.new'))) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                CONVERT(mail.state USING utf8mb4) COLLATE utf8mb4_unicode_ci,'—',
                CONVERT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.kind')),'transition') USING utf8mb4) COLLATE utf8mb4_unicode_ci,mail.created_at,
                mail.attempts,
                (SELECT l.error_message FROM notification_log l WHERE l.tenant_id=mail.tenant_id
                    AND JSON_UNQUOTE(JSON_EXTRACT(l.metadata_json,'$.monitor_mail_id'))=mail.id ORDER BY l.id DESC LIMIT 1),
                mail.monitor_id,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.product')),m.product),
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.service')),m.label),
                JSON_UNQUOTE(JSON_EXTRACT(mail.payload_json,'$.new'))
            FROM infrastructure_monitor_mail mail LEFT JOIN infrastructure_monitors m ON m.tenant_id=mail.tenant_id AND m.id=mail.monitor_id
            WHERE mail.tenant_id=?
        ) notifications";
        $params=[$this->tenant,$this->tenant];
        $conditions=[];
        if($search!==''){
            $conditions[]='(recipient LIKE ? OR subject LIKE ? OR product LIKE ? OR service LIKE ?)';
            array_push($params,...array_fill(0,4,'%'.$search.'%'));
        }
        if($status==='accepted')$conditions[]="status IN ('sent','accepted')";
        elseif(in_array($status,['failed','queued','sending','uncertain','skipped'],true)){
            $conditions[]='status=?';
            $params[]=$status;
        }
        if($conditions)$query.=' WHERE '.implode(' AND ',$conditions);
        $count=$this->db->prepare('SELECT COUNT(*) FROM ('.$query.') matches');
        $count->execute($params);
        $total=(int)$count->fetchColumn();
        $limit=max(1,min(50,$limit));
        $pages=max(1,(int)ceil($total/$limit));
        $page=max(1,min($page,$pages));
        $q=$this->db->prepare($query.' ORDER BY created_at DESC,source DESC,id DESC LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));
        $q->execute($params);
        $entries=$q->fetchAll(PDO::FETCH_ASSOC);
        return compact('total','pages','page','entries');
    }

    private function listFilter(string $state,string $search,int $catalogId,array $dimensions=[]):array
    {
        $where=' WHERE m.tenant_id=? AND m.retired_at IS NULL';
        $params=[$this->tenant];
        if(in_array($state,['up','degraded','down','unknown','maintenance','pending','inactive'],true)){
            $where.=match($state){
                'inactive'=>' AND m.enabled=0',
                'maintenance'=>' AND m.enabled=1 AND m.maintenance_until>UTC_TIMESTAMP()',
                default=>' AND m.enabled=1 AND (m.maintenance_until IS NULL OR m.maintenance_until<=UTC_TIMESTAMP()) AND m.state=?',
            };
            if(!in_array($state,['inactive','maintenance'],true))$params[]=$state;
        }
        if($search!==''){
            $where.=' AND (m.product LIKE ? OR m.label LIKE ? OR m.target_code LIKE ? OR JSON_UNQUOTE(JSON_EXTRACT(m.target_config,\'$.url\')) LIKE ?)';
            array_push($params,...array_fill(0,4,'%'.$search.'%'));
        }
        if($catalogId>0){
            $where.=' AND EXISTS (SELECT 1 FROM infrastructure_monitor_catalog c WHERE c.id=? AND c.tenant_id=m.tenant_id
                AND c.archived_at IS NULL AND '.self::CATALOG_RELATIONS.')';
            $params[]=$catalogId;
        }
        foreach(['server','environment'] as $dimension){
            $value=$dimensions[$dimension]??'';
            if($value==='')continue;
            $where.=" AND JSON_UNQUOTE(JSON_EXTRACT(m.target_config,'$._inventory.".$dimension."'))=?";
            $params[]=$value;
        }
        return [$where,$params];
    }

    public function countFiltered(string $state='',string $search='',int $catalogId=0,array $dimensions=[]):int
    {
        [$where,$params]=$this->listFilter($state,$search,$catalogId,$dimensions);
        $q=$this->db->prepare('SELECT COUNT(*) FROM infrastructure_monitors m'.$where);
        $q->execute($params);
        return (int)$q->fetchColumn();
    }

    public function list(int $page=1,string $state="",string $search="",int $limit=20,int $catalogId=0,array $dimensions=[]):array
    {
        $limit=max(1,min(30,$limit));
        $offset=(max(1,min(10000,$page))-1)*$limit;
        [$where,$params]=$this->listFilter($state,$search,$catalogId,$dimensions);
        $q=$this->db->prepare("SELECT m.*,r.checked_at,r.reason,r.response_ms,u.name AS owner_name,cat.name AS category_name,
              (SELECT ROUND(AVG(h.state IN ('up','degraded'))*100,1) FROM infrastructure_monitor_results h
                WHERE h.tenant_id=m.tenant_id AND h.monitor_id=m.id AND h.checked_at>UTC_TIMESTAMP()-INTERVAL 30 DAY
                AND h.state IN ('up','degraded','down')) AS availability
            FROM infrastructure_monitors m LEFT JOIN infrastructure_monitor_results r ON r.id=(
                SELECT h.id FROM infrastructure_monitor_results h WHERE h.tenant_id=m.tenant_id AND h.monitor_id=m.id
                    ORDER BY h.checked_at DESC,h.id DESC LIMIT 1)
            LEFT JOIN users u ON u.id=m.owner_id
            LEFT JOIN infrastructure_monitor_catalog cat ON cat.id=m.category_id AND cat.tenant_id=m.tenant_id
            ".$where." ORDER BY m.product,m.label,m.id LIMIT ".($limit+1).' OFFSET '.$offset);
        $q->execute($params);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function initializeInstitutionalMonitors(int $owner): int
    {
        if($this->tenant!==zynkoNamedPlatformTenantId($this->db))throw new DomainException('monitor_invalid_owner');
        $inventory=[
            'IZZY'=>['Producción','Demo','Contador','API'],
            'CAMI'=>['Sitio público','Sistema clínico','Laboratorio','Demo','API'],
            'ZYNKO'=>['Plataforma'],
            'WEB01'=>['HTTPS','Apache','PHP-FPM','SSH','FTP/FTPS','SMTP','DNS','SSL/TLS','CPU','RAM','Espacio en disco','Servicios críticos','Respaldos'],
            'WIN01'=>['Disponibilidad','Servicios Windows','Almacenamiento','Respaldos'],
        ];
        // API, NIVO, WebSocket and the database already have internal checks.
        return $this->withCatalogWrite(function()use($inventory,$owner):int{
            $select=$this->db->prepare('SELECT 1 FROM infrastructure_monitors WHERE tenant_id=? AND product=? AND label=? LIMIT 1');
            $insert=$this->db->prepare("INSERT INTO infrastructure_monitors
                (tenant_id,owner_id,product,label,target_code,state,notify,create_incident)
                VALUES(?,?,?,?,'@institutional-pending','pending',0,0)");
            $created=0;
            foreach($inventory as $product=>$labels){
                foreach($labels as $label){
                    $select->execute([$this->tenant,$product,$label]);
                    if($select->fetchColumn())continue;
                    $insert->execute([$this->tenant,$owner,$product,$label]);
                    ++$created;
                }
            }
            return $created;
        });
    }

    public function dimensionSummary(string $dimension): array
    {
        if(!in_array($dimension,['server','environment'],true))throw new InvalidArgumentException('Invalid dimension');
        $query=$this->db->prepare("SELECT dimension_label label,COUNT(*) total,SUM(is_operational) operational
            FROM (SELECT JSON_UNQUOTE(JSON_EXTRACT(target_config,'$._inventory.$dimension')) dimension_label,
                enabled=1 AND (maintenance_until IS NULL OR maintenance_until<=UTC_TIMESTAMP()) AND state='up' is_operational
                FROM infrastructure_monitors WHERE tenant_id=? AND retired_at IS NULL) monitors
            WHERE dimension_label IS NOT NULL AND dimension_label<>'' GROUP BY dimension_label ORDER BY dimension_label");
        $query->execute([$this->tenant]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function exportRows(string $state,string $search,int $catalogId,array $dimensions): array
    {
        [$where,$params]=$this->listFilter($state,$search,$catalogId,$dimensions);
        $query=$this->db->prepare("SELECT m.product,m.label,
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.target_config,'$._inventory.server')),''),
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.target_config,'$._inventory.environment')),''),
            CASE WHEN m.enabled=0 THEN 'inactive' WHEN m.maintenance_until>UTC_TIMESTAMP() THEN 'maintenance' ELSE m.state END,
            COALESCE(r.response_ms,''),COALESCE(r.checked_at,'')
            FROM infrastructure_monitors m LEFT JOIN infrastructure_monitor_results r ON r.id=(
                SELECT h.id FROM infrastructure_monitor_results h WHERE h.tenant_id=m.tenant_id AND h.monitor_id=m.id
                    ORDER BY h.checked_at DESC,h.id DESC LIMIT 1)
            $where ORDER BY m.product,m.label,m.id");
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_NUM);
    }

    public function productSummary(): array
    {
        $q=$this->db->prepare("SELECT product,COUNT(*) total,
            SUM(enabled=1 AND (maintenance_until IS NULL OR maintenance_until<=UTC_TIMESTAMP()) AND state='up') operational
            FROM infrastructure_monitors WHERE tenant_id=? AND retired_at IS NULL GROUP BY product ORDER BY product");
        $q->execute([$this->tenant]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hourlyAvailability(): array
    {
        $q=$this->db->prepare("SELECT m.product,DATE_FORMAT(r.checked_at,'%Y-%m-%d %H:00:00') hour_slot,
            COUNT(*) samples,SUM(r.state='down') down_samples,SUM(r.state='degraded') degraded_samples
            FROM infrastructure_monitor_results r
            JOIN infrastructure_monitors m ON m.id=r.monitor_id AND m.tenant_id=r.tenant_id
            WHERE r.tenant_id=? AND m.retired_at IS NULL
              AND r.checked_at >= DATE_FORMAT(UTC_TIMESTAMP()-INTERVAL 23 HOUR,'%Y-%m-%d %H:00:00')
              AND r.state IN ('up','degraded','down')
            GROUP BY m.product,hour_slot");
        $q->execute([$this->tenant]);
        $hours=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$hours[$row['product']][$row['hour_slot']]=$row;
        return $hours;
    }

    public function availability():?float
    {
        $q=$this->db->prepare("SELECT ROUND(AVG(r.state IN ('up','degraded'))*100,1)
            FROM infrastructure_monitor_results r JOIN infrastructure_monitors m ON m.tenant_id=r.tenant_id AND m.id=r.monitor_id
            WHERE r.tenant_id=? AND m.retired_at IS NULL AND r.checked_at>UTC_TIMESTAMP()-INTERVAL 30 DAY
            AND r.state IN ('up','degraded','down')");
        $q->execute([$this->tenant]);
        $value=$q->fetchColumn();
        return is_numeric($value)?(float)$value:null;
    }

    public function counts():array
    {
        $q=$this->db->prepare("SELECT CASE WHEN enabled=0 THEN 'inactive' WHEN maintenance_until>UTC_TIMESTAMP() THEN 'maintenance' ELSE state END state,COUNT(*) n FROM infrastructure_monitors WHERE tenant_id=? AND retired_at IS NULL GROUP BY 1");
        $q->execute([$this->tenant]);
        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function get(int $id):array
    {
        $q=$this->db->prepare('SELECT * FROM infrastructure_monitors WHERE tenant_id=? AND id=? AND retired_at IS NULL');
        $q->execute([$this->tenant,$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new RuntimeException('Monitor no disponible.');
        return $row;
    }

    public function historyPage(int $page,int $limit=20): array
    {
        $limit=max(1,min(50,$limit));
        $from=' FROM infrastructure_monitor_results r JOIN infrastructure_monitors m
                 ON m.tenant_id=r.tenant_id AND m.id=r.monitor_id WHERE r.tenant_id=?';
        $count=$this->db->prepare('SELECT COUNT(*)'.$from);
        $count->execute([$this->tenant]);
        $total=(int)$count->fetchColumn();
        $pages=max(1,(int)ceil($total/$limit));
        $page=max(1,min($pages,$page));
        $offset=($page-1)*$limit;
        $rows=$this->db->prepare('SELECT r.monitor_id,r.state,r.reason,r.response_ms,r.checked_at,m.product,m.label,m.retired_at'
            .$from.' ORDER BY r.checked_at DESC,r.id DESC LIMIT '.$limit.' OFFSET '.$offset);
        $rows->execute([$this->tenant]);
        return ['rows'=>$rows->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
    }

    public function history(int $id):array
    {
        $this->get($id);
        $q=$this->db->prepare('SELECT state,response_ms,reason,checked_at FROM infrastructure_monitor_results WHERE tenant_id=? AND monitor_id=? ORDER BY checked_at DESC,id DESC LIMIT 100');
        $q->execute([$this->tenant,$id]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(array $input,int $owner):int
    {
        return $this->withCatalogWrite(fn()=>$this->saveMonitor($input,$owner));
    }

    private function saveMonitor(array $input,int $owner):int
    {
        $id=max(0,(int)($input['monitor_id']??0));
        $current=$id?$this->get($id):[];
        $currentAlerts=json_decode($current['incident_alerts']??'[]',true)?:[];
        $target=(string)($input['target_code']??'');
        $custom=$target==='@custom'?$this->browserTarget($input):null;
        if($custom===null&&!isset($this->targets()[$target]))throw new DomainException('invalid_target');
        $catalog=$this->catalogs();
        $productId=(int)($input['product_id']??0);
        $categoryId=(int)($input['category_id']??0);
        $groupId=(int)($input['group_id']??0);
        if(($productId&&!isset($catalog['product'][$productId]))||($categoryId&&!isset($catalog['category'][$categoryId]))||($groupId&&!isset($catalog['group'][$groupId])))throw new DomainException('invalid_catalog');
        if(($productId&&empty($catalog['product'][$productId]['enabled'])&&$catalog['product'][$productId]['name']!==($current['product']??''))
            ||($categoryId&&empty($catalog['category'][$categoryId]['enabled'])&&$categoryId!==(int)($current['category_id']??0))
            ||($groupId&&empty($catalog['group'][$groupId]['enabled'])&&$groupId!==(int)($current['group_id']??0)))throw new DomainException('catalog_disabled');
        $reminder=max(0,min(10080,(int)($input['reminder_minutes']??0)));
        $escalation=max(0,min(10080,(int)($input['escalation_minutes']??0)));
        $escalationGroup=(int)($input['escalation_group_id']??0);
        if($escalation&&(!isset($catalog['group'][$escalationGroup])||
            (empty($catalog['group'][$escalationGroup]['enabled'])&&$escalationGroup!==(int)($currentAlerts['group_id']??0)))){
            throw new DomainException('invalid_escalation_group');
        }
        if(($reminder||$escalation)&&(!isset($input['notify'])||!isset($input['create_incident'])))throw new DomainException('incident_alerts_disabled');
        $owner=(int)($input['owner_id']??$owner);
        $member=$this->db->prepare("SELECT 1 FROM tenant_users t JOIN users u ON u.id=t.user_id AND u.status='active' WHERE t.tenant_id=? AND t.user_id=?");
        $member->execute([$this->tenant,$owner]);
        if(!$member->fetchColumn())throw new DomainException('invalid_owner');
        $product=$catalog['product'][$productId]['name']??mb_substr(trim((string)($input['product']??'')),0,100);
        $label=mb_substr(trim((string)($input['label']??'')),0,100);
        if($product===''||$label==='')throw new DomainException('monitor_product_service_required');
        if(!$productId&&$product!==($current['product']??'')){
            $q=$this->db->prepare("SELECT 1 FROM infrastructure_monitor_catalog WHERE tenant_id=? AND kind='product'
                AND name=? AND enabled=0 AND archived_at IS NULL");
            $q->execute([$this->tenant,$product]);
            if($q->fetchColumn())throw new DomainException('catalog_disabled');
        }
        $recipients=$this->recipients((string)($input['recipients']??''));
        $severity=(string)($input['severity']??'high');
        if(!isset(IncidentCenter::SEVERITIES[$severity]))$severity='high';
        $maintenance=trim((string)($input['maintenance_until']??''));
        if($maintenance!==''){
            $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$maintenance,new DateTimeZone('UTC'));
            if(!$date||$date->format('Y-m-d\TH:i')!==$maintenance)throw new DomainException('monitor_maintenance_date');
            $maintenance=$date->format('Y-m-d H:i:s');
        }
        $configuration=$custom??[];
        foreach(['server','environment'] as $dimension){
            $value=mb_substr(trim((string)($input['inventory_'.$dimension]??'')),0,80);
            if($value!=='')$configuration['_inventory'][$dimension]=$value;
        }
        $values=[
            'owner_id'=>$owner,'target_code'=>$target,'product'=>$product,'label'=>$label,
            'target_config'=>$configuration?json_encode($configuration,JSON_THROW_ON_ERROR):null,
            'category_id'=>$categoryId?:null,'group_id'=>$groupId?:null,
            'description'=>mb_substr((string)($input['description']??''),0,500),
            'method'=>($input['method']??'')==='HEAD'?'HEAD':'GET',
            'expected_http'=>max(200,min(599,(int)($input['expected_http']??200))),
            'expected_text'=>mb_substr((string)($input['expected_text']??''),0,160),
            'interval_seconds'=>max(60,min(86400,(int)($input['interval_seconds']??60))),
            'timeout_ms'=>max(300,min(3000,(int)($input['timeout_ms']??1500))),
            'degradation_ms'=>max(100,min(3000,(int)($input['degradation_ms']??1000))),
            'failure_threshold'=>max(1,min(10,(int)($input['failure_threshold']??2))),
            'recovery_threshold'=>max(1,min(10,(int)($input['recovery_threshold']??2))),
            'severity'=>$severity,'maintenance_until'=>$maintenance?:null,'recipients'=>$recipients,
            'enabled'=>isset($input['enabled'])?1:0,'notify'=>isset($input['notify'])?1:0,
            'create_incident'=>isset($input['create_incident'])?1:0,
            'notify_down'=>isset($input['notify_down'])||!isset($input['notification_choices'])?1:0,
            'notify_degraded'=>isset($input['notify_degraded'])||!isset($input['notification_choices'])?1:0,
            'notify_up'=>isset($input['notify_up'])||!isset($input['notification_choices'])?1:0,
            'incident_alerts'=>$reminder||$escalation?json_encode([
                'reminder_minutes'=>$reminder,'escalation_minutes'=>$escalation,'group_id'=>$escalation?$escalationGroup:0,
            ],JSON_THROW_ON_ERROR):null,
        ];
        if($values['method']==='HEAD'&&$values['expected_text']!=='')throw new DomainException('monitor_content_requires_get');
        $columns=array_keys($values);
        if($id){
            $set=implode(',',array_map(static fn($name)=>$name.'=?',$columns));
            $q=$this->db->prepare('UPDATE infrastructure_monitors SET '.$set.',next_check_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=? AND retired_at IS NULL');
            $q->execute([...array_values($values),$this->tenant,$id]);
            return $id;
        }
        $q=$this->db->prepare('INSERT INTO infrastructure_monitors(tenant_id,'.implode(',',$columns).',next_check_at) VALUES(?,'.implode(',',array_fill(0,count($values),'?')).',UTC_TIMESTAMP())');
        $q->execute([$this->tenant,...array_values($values)]);
        return (int)$this->db->lastInsertId();
    }

    public function toggle(int $id):void
    {
        $this->get($id);
        $this->db->prepare('UPDATE infrastructure_monitors SET enabled=1-enabled,next_check_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND retired_at IS NULL')
            ->execute([$id,$this->tenant]);
    }

    public function runNow(int $id):array
    {
        $lock='zynko_infrastructure_'.$this->tenant;
        $q=$this->db->prepare('SELECT GET_LOCK(?,0)');
        $q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new DomainException('monitor_busy');
        try{
            $monitor=$this->get($id);
            if($monitor['target_code']==='@institutional-pending')throw new DomainException('invalid_target');
            if(!$monitor['enabled'])throw new DomainException('monitor_disabled');
            if(!empty($monitor['maintenance_until'])&&$monitor['maintenance_until']>gmdate('Y-m-d H:i:s'))throw new DomainException('monitor_maintenance');
            $result=$this->probe($monitor);
            $this->record($monitor,$result,true);
            return $result+['id'=>$id];
        }finally{
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');
            $q->execute([$lock]);
        }
    }

    public function retire(int $id):void
    {
        $this->get($id);
        $q=$this->db->prepare("UPDATE infrastructure_monitors m SET enabled=0,state='inactive',retired_at=UTC_TIMESTAMP()
            WHERE tenant_id=? AND id=? AND retired_at IS NULL AND NOT EXISTS(
                SELECT 1 FROM service_incidents i WHERE i.tenant_id=m.tenant_id AND i.id=m.incident_id
                AND i.state IN ('confirmed','investigating','fixing','recovering','monitoring'))");
        $q->execute([$this->tenant,$id]);
        if(!$q->rowCount())throw new DomainException('monitor_incident_active');
    }

    private function address(string $host,bool $development=false):?string
    {
        if(($this->environment['APP_ENV']??'')==='local'){
            if(in_array($host,['127.0.0.1','::1'],true))return $host;
            if($development&&$host==='localhost')return '127.0.0.1';
        }
        return self::resolvePublicAddress($host,$this->environment,$this->root);
    }

    public static function resolvePublicAddress(string $host,array $environment,string $root):?string
    {
        if(filter_var($host,FILTER_VALIDATE_IP))$addresses=[$host];
        else{
            if(!preg_match('/^[a-z0-9][a-z0-9.-]{0,251}[a-z0-9]$/iD',$host))return null;
            $php=ZynkoRuntimeRequirements::cliBinary($environment);
            if($php===null)return null;
            $answer=ZynkoRuntimeRequirements::probeCommand([$php,$root.'/bin/monitor-resolve.php',$host],4096);
            $resolved=json_decode($answer,true);
            if(!is_array($resolved)||!array_is_list($resolved))return null;
            $addresses=$resolved;
        }
        if(!$addresses)return null;
        foreach($addresses as $ip)if(!self::globalAddress($ip))return null;
        return $addresses[0];
    }

    private static function globalAddress(string $ip):bool
    {
        if(defined('FILTER_FLAG_GLOBAL_RANGE')&&!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE))return false;
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return false;
        if(str_contains($ip,':')){
            $bytes=inet_pton($ip);
            return (ord($bytes[0])&0xe0)===0x20&&!str_starts_with($bytes,"\x20\x01\x0d\xb8")
                &&!str_starts_with($bytes,"\x20\x02")&&!str_starts_with($bytes,"\x20\x01\x00");
        }
        [$a,$b,$c]=array_map('intval',explode('.',$ip));
        return $a<224&&!($a===100&&$b>=64&&$b<=127)
            &&!($a===192&&in_array($b,[0,88],true))
            &&!($a===198&&in_array($b,[18,19],true))
            &&!($a===198&&$b===51&&$c===100)&&!($a===203&&$b===0&&$c===113);
    }

    public function probe(array $monitor):array
    {
        $start=hrtime(true);
        try{[$state,$reason]=$this->perform($monitor);}
        catch(DomainException $error){[$state,$reason]=['pending',$error->getMessage()];}
        $ms=(int)round((hrtime(true)-$start)/1000000);
        if($state==='up'&&$ms>(int)($monitor['degradation_ms']??1000)){
            $state='degraded';$reason='latency';
        }
        return ['state'=>$state,'reason'=>$reason,'response_ms'=>$ms];
    }

    public function connectionTest(array $input):array
    {
        $result=$this->probe($input);
        try {
            $target=$this->targetFor($input);
        } catch(DomainException $error) {
            $target=null;
        }
        $kind=self::targetType($target);
        $origin=($target['type']??'')==='heartbeat'?'agent':'server';
        $destination=$target['url']??$target['host']??$target['agent']??'';
        if(!empty($target['port']))$destination.=':'.$target['port'];
        if(!empty($target['url'])){
            $parts=parse_url($target['url']);
            $host=$parts['host']??'';
            $destination=$host!==''?($parts['scheme']??'').'://'.$host:'';
            if(!empty($parts['port']))$destination.=':'.$parts['port'];
            if(($input['target_code']??'')==='@custom')$destination.=$parts['path']??'';
        }
        return $result+[
            'check_type'=>$kind,
            'destination'=>$destination,
            'origin'=>$origin,
            'checked_epoch'=>time(),
            'expected_http'=>($target['type']??'')==='http'?(int)($input['expected_http']??200):null,
        ];
    }

    private function perform(array $monitor):array
    {
        $target=$this->targetFor($monitor);
        if(!$target)return ['pending','target_unconfigured'];
        if(($monitor['target_code']??'')==='@custom'&&!empty($monitor['target_config'])){
            $hostname=(string)($target['host']??'');
            if(str_contains($hostname,':'))$hostname='['.$hostname.']';
            $target=$this->browserTarget(['target_type'=>$target['variant']??$target['type'],'destination'=>$target['url']??($hostname.(!empty($target['port'])?':'.$target['port']:''))]);
        }
        $type=$target['type'];
        if($type==='heartbeat'){
            $q=$this->db->prepare('SELECT TIMESTAMPDIFF(SECOND,received_at,UTC_TIMESTAMP()) AS age,metrics_json FROM infrastructure_agent_status WHERE tenant_id=? AND agent_code=?');
            $q->execute([$this->tenant,(string)($target['agent']??'')]);
            $heartbeat=$q->fetch(PDO::FETCH_ASSOC);
            if(!$heartbeat||(int)$heartbeat['age']>max(60,min(86400,(int)($target['max_age_seconds']??180))))return ['down','heartbeat_missing'];
            $metrics=json_decode($heartbeat['metrics_json'],true)?:[];
            if(isset($target['metric'])){
                $metric=(string)$target['metric'];
                $value=$metrics[$metric]??null;
                if(!is_int($value))return ['unknown','metric_missing'];
                if($metric==='icmp_reachable')return $value===1?['up','icmp_verified']:['down','icmp_unreachable'];
                if((isset($target['minimum'])&&$value<(int)$target['minimum'])||
                    (isset($target['maximum'])&&$value>(int)$target['maximum']))return ['degraded','metric_threshold'];
            }
            return ['up','heartbeat_fresh'];
        }
        $url=(string)($target['url']??'');
        $parts=in_array($type,['http','websocket'],true)?parse_url($url):[];
        if(!is_array($parts)||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment']))return ['pending','invalid_target'];
        $host=trim((string)($parts['host']??$target['host']??''),'[]');
        $ip=$this->address($host,!empty($target['development']));
        if($ip===null)return ['down','dns_or_destination_not_global'];
        if($type==='dns')return ['up','dns_resolved'];
        $scheme=$parts['scheme']??'';
        $defaultPort=InfrastructureProtocolProbe::PORTS[$type]??match($type){'sftp'=>22,'tls'=>443,default=>in_array($scheme,['https','wss'],true)?443:80};
        $port=(int)($parts['port']??$target['port']??$defaultPort);
        if($port<1||$port>65535)return ['pending','invalid_target'];
        $timeout=max(300,min(3000,(int)($monitor['timeout_ms']??1500)));
        if(isset(InfrastructureProtocolProbe::PORTS[$type]))return InfrastructureProtocolProbe::check($type,$host,$ip,$port,$timeout);
        if($type==='sftp')return InfrastructureProtocolProbe::checkSftp($host,$ip,$port,$timeout,$target,$this->environment);
        if($type==='http'){
            if(!in_array($scheme,['https','http'],true))return ['pending','invalid_target'];
            $headers=[];
            if(isset($target['bearer_env'])){
                $reference=(string)$target['bearer_env'];
                if($scheme!=='https'||!preg_match('/^ZYNKO_MONITOR_TOKEN_[A-Z0-9_]+$/D',$reference))return ['pending','invalid_target'];
                $token=(string)($this->environment[$reference]??'');
                if(!preg_match('!^[A-Za-z0-9._~+/-]{1,1024}={0,2}$!D',$token))return ['pending','missing_auth'];
                $headers[]='Authorization: Bearer '.$token;
            }
            return $this->http($url,$host,$ip,$port,$timeout,$monitor,$headers);
        }
        if($type==='websocket'){
            $publicHost=strtolower((string)parse_url($this->environment['APP_URL']??'',PHP_URL_HOST));
            $firstParty=!empty($target['local_app'])&&(($scheme==='wss'&&strtolower($host)===$publicHost)
                ||(($this->environment['APP_ENV']??'')==='local'&&in_array($host,['127.0.0.1','::1'],true)));
            $probe=ZynkoWebSocketProbe::check($url,$firstParty?(string)($this->environment['APP_KEY']??''):'',$ip);
            return match($probe['state']){
                'authenticated'=>['up','ws_authenticated'],
                'auth_required'=>['unknown','ws_auth_required'],
                default=>['down','ws_'.$probe['state']],
            };
        }
        $context=stream_context_create(['ssl'=>['peer_name'=>$host,'verify_peer'=>true,'verify_peer_name'=>true,'capture_peer_cert'=>true]]);
        $destination=(str_contains($ip,':')?'['.$ip.']':$ip).':'.$port;
        $socket=@stream_socket_client(($type==='tls'?'tls':'tcp').'://'.$destination,$errno,$error,$timeout/1000,STREAM_CLIENT_CONNECT,$context);
        if(!$socket)return ['down',$type==='tls'?'tls_unverified':'tcp_unreachable'];
        $params=stream_context_get_params($socket);
        fclose($socket);
        if($type==='tls'){
            $expires=(int)(openssl_x509_parse($params['options']['ssl']['peer_certificate'])['validTo_time_t']??0);
            if($expires<time())return ['down','tls_expired'];
            if($expires-time()<1209600)return ['degraded','tls_expiring'];
        }
        return ['up',$type.'_verified'];
    }

    private function http(string $url,string $host,string $ip,int $port,int $timeout,array $monitor,array $headers):array
    {
        $ch=curl_init($url);
        $content='';$overflow=false;
        curl_setopt_array($ch,[
            CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_CONNECTTIMEOUT_MS=>$timeout,CURLOPT_TIMEOUT_MS=>$timeout,
            CURLOPT_RESOLVE=>[$host.':'.$port.':'.(str_contains($ip,':')?'['.$ip.']':$ip)],
            CURLOPT_NOBODY=>($monitor['method']??'GET')==='HEAD',
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$content,&$overflow):int{
                if(strlen($content)+strlen($chunk)>65536){$overflow=true;return 0;}
                $content.=$chunk;return strlen($chunk);
            },
        ]);
        curl_exec($ch);$errno=curl_errno($ch);
        $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        unset($ch);
        if($overflow)return ['down','response_too_large'];
        if($errno!==0)return ['down',match($errno){6=>'dns',28=>'timeout',35,51,60,77=>'tls',default=>'transport'}];
        if($code!==(int)($monitor['expected_http']??200))return ['down','http_'.$code];
        $needle=(string)($monitor['expected_text']??'');
        if($needle!==''&&!str_contains($content,$needle))return ['down','content_mismatch'];
        return ['up','http_'.$code];
    }

    public function runDue(bool $allowNotifications=true):void
    {
        $lock='zynko_infrastructure_'.$this->tenant;
        $q=$this->db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)return;
        try{
            $q=$this->db->prepare('SELECT * FROM infrastructure_monitors WHERE tenant_id=? AND enabled=1 AND retired_at IS NULL AND target_code<>\'@institutional-pending\' AND next_check_at<=UTC_TIMESTAMP() ORDER BY next_check_at,id LIMIT 12');
            $q->execute([$this->tenant]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            $deadline=hrtime(true)+18000000000;
            foreach($rows as $monitor){
                if(hrtime(true)>$deadline)break;
                $result=!empty($monitor['maintenance_until'])&&$monitor['maintenance_until']>gmdate('Y-m-d H:i:s')
                    ?['state'=>'maintenance','reason'=>'maintenance','response_ms'=>0]:$this->probe($monitor);
                $this->record($monitor,$result,$allowNotifications);
            }
            $days=max(7,min(365,(int)($this->environment['ZYNKO_MONITOR_RETENTION_DAYS']??30)));
            $q=$this->db->prepare('DELETE FROM infrastructure_monitor_results WHERE tenant_id=? AND checked_at<DATE_SUB(UTC_TIMESTAMP(), INTERVAL '.$days.' DAY) LIMIT 500');
            $q->execute([$this->tenant]);
        }finally{
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
        }
    }

    private function record(array $monitor,array $result,bool $allowNotifications):void
    {
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT * FROM infrastructure_monitors WHERE tenant_id=? AND id=? AND enabled=1 AND retired_at IS NULL FOR UPDATE');
            $q->execute([$this->tenant,$monitor['id']]);
            $current=$q->fetch(PDO::FETCH_ASSOC);
            if(!$current||$current!==$monitor){$this->db->rollBack();return;}
            $observed=$result['state'];
            if($observed==='maintenance'){
                $this->db->prepare('UPDATE infrastructure_monitors SET next_check_at=LEAST(maintenance_until,TIMESTAMPADD(SECOND,interval_seconds,UTC_TIMESTAMP())) WHERE tenant_id=? AND id=?')->execute([$this->tenant,$monitor['id']]);
                $this->db->commit();
                return;
            }
            $old=$monitor['state'];
            $down=in_array($observed,['down','degraded'],true);
            $failures=$down?min(255,(int)$monitor['failures']+1):0;
            $successes=$observed==='up'?min(255,(int)$monitor['successes']+1):0;
            $state=match(true){
                $down&&$failures<(int)$monitor['failure_threshold']=>$old,
                $observed==='up'&&($monitor['incident_id']||in_array($old,['down','degraded'],true))&&$successes<(int)$monitor['recovery_threshold']=>$old,
                default=>$observed,
            };
            $incident=$monitor['incident_id'];
            if($state!==$old&&(int)$monitor['create_incident']===1&&in_array($state,['up','down','degraded'],true))
                $incident=$this->updateIncident($monitor,$state,$result['reason']);
            $q=$this->db->prepare('INSERT INTO infrastructure_monitor_results(tenant_id,monitor_id,state,response_ms,reason,checked_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())');
            $q->execute([$this->tenant,$monitor['id'],$observed,$result['response_ms'],$result['reason']]);
            $resultId=(int)$this->db->lastInsertId();
            $q=$this->db->prepare('UPDATE infrastructure_monitors SET state_changed_at=CASE WHEN state<>? OR state_changed_at IS NULL THEN UTC_TIMESTAMP() ELSE state_changed_at END,state=?,failures=?,successes=?,incident_id=?,next_check_at=TIMESTAMPADD(SECOND,interval_seconds,UTC_TIMESTAMP()) WHERE tenant_id=? AND id=?');
            $q->execute([$state,$state,$failures,$successes,$incident,$this->tenant,$monitor['id']]);
            if($allowNotifications&&$state!==$old&&!empty($monitor['notify'])&&!empty($monitor['notify_'.$state])&&
               (in_array($state,['down','degraded'],true)||($state==='up'&&in_array($old,['down','degraded'],true)))){
                $this->queueTransition($monitor,$resultId,$old,$state,$result['reason']);
            }
            if($allowNotifications&&$state===$old&&$down&&$incident&&!empty($monitor['notify'])&&!empty($monitor['incident_alerts'])){
                $this->queueIncidentFollowUp($monitor,$resultId,(int)$incident,$state,$result['reason']);
            }
            $this->db->commit();
        }catch(Throwable $error){
            if($this->db->inTransaction())$this->db->rollBack();
            throw $error;
        }
    }

    private function queueIncidentFollowUp(array $monitor,int $resultId,int $incident,string $state,string $reason):void
    {
        $settings=json_decode($monitor['incident_alerts'],true,512,JSON_THROW_ON_ERROR);
        $q=$this->db->prepare("SELECT TIMESTAMPDIFF(SECOND,'1970-01-01 00:00:00',started_at) FROM service_incidents
            WHERE tenant_id=? AND id=? AND state IN ('investigating','confirmed','fixing','recovering','monitoring')");
        $q->execute([$this->tenant,$incident]);
        $opened=(int)$q->fetchColumn();
        if(!$opened)return;
        $q=$this->db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.kind')) AS kind,TIMESTAMPDIFF(SECOND,'1970-01-01 00:00:00',MAX(created_at))
            FROM infrastructure_monitor_mail WHERE tenant_id=? AND monitor_id=?
            AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.incident_id'))=? GROUP BY 1");
        $q->execute([$this->tenant,(int)$monitor['id'],(string)$incident]);
        $last=$q->fetchAll(PDO::FETCH_KEY_PAIR);
        $now=time();
        $delay=(int)($settings['escalation_minutes']??0);
        if($delay&&!isset($last['escalation'])&&$now-$opened>=$delay*60){
            $recipients=implode(',',$this->groupRecipients((int)($settings['group_id']??0)));
            if($recipients!==''){
                $this->queueTransition($monitor,$resultId,$state,$state,$reason,'escalation',$incident,$recipients);
                return;
            }
        }
        $delay=(int)($settings['reminder_minutes']??0);
        if($delay&&$now-max($opened,(int)($last['reminder']??0),(int)($last['escalation']??0))>=$delay*60){
            $this->queueTransition($monitor,$resultId,$state,$state,$reason,'reminder',$incident);
        }
    }

    private function queueTransition(array $monitor,int $resultId,string $old,string $state,string $reason,string $kind='transition',?int $incident=null,?string $overrideRecipients=null):void
    {
        if($overrideRecipients===null){
            $group=implode(',',$this->groupRecipients((int)($monitor['group_id']??0)));
            $overrideRecipients=(string)$monitor['recipients'].','.$group;
        }
        $recipients=array_unique(array_map('strtolower',array_filter(explode(',',$overrideRecipients))));
        if(!$recipients)return;
        $id=(int)$monitor['id'];
        $duration=!empty($monitor['state_changed_at'])?max(0,time()-(new DateTimeImmutable($monitor['state_changed_at'],new DateTimeZone('UTC')))->getTimestamp()):null;
        $change=['key'=>'infra_'.$id,'name'=>$monitor['product'].' · '.$monitor['label'],
            'product'=>$monitor['product'],'service'=>$monitor['label'],'old'=>$old,'new'=>$state,'detail'=>$reason,'recorded_at'=>gmdate('c'),'previous_duration_seconds'=>$duration,
            'kind'=>$kind,'incident_id'=>$incident];
        $payload=json_encode($change,JSON_THROW_ON_ERROR);
        $q=$this->db->prepare('INSERT IGNORE INTO infrastructure_monitor_mail(tenant_id,monitor_id,result_id,recipient,payload_json,next_attempt_at,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
        foreach($recipients as $recipient)$q->execute([$this->tenant,$id,$resultId,$recipient,$payload]);
    }

    /** Delivery runs after probes. An interrupted handoff is recorded as uncertain to avoid duplicate alerts. */
    public function deliverPending():void
    {
        $lock='zynko_infrastructure_mail_'.$this->tenant;
        $q=$this->db->prepare('SELECT GET_LOCK(?,0)');
        $q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)return;
        try{
            $this->db->prepare("UPDATE infrastructure_monitor_mail SET state='uncertain' WHERE tenant_id=? AND state='sending' AND claimed_at<UTC_TIMESTAMP()-INTERVAL 5 MINUTE")->execute([$this->tenant]);
            $this->db->prepare("DELETE FROM infrastructure_monitor_mail WHERE tenant_id=? AND state IN ('accepted','failed','uncertain')
                AND created_at<UTC_TIMESTAMP()-INTERVAL 90 DAY AND NOT (
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.kind')),'')='escalation' AND EXISTS (
                        SELECT 1 FROM infrastructure_monitors m WHERE m.tenant_id=infrastructure_monitor_mail.tenant_id
                        AND m.id=infrastructure_monitor_mail.monitor_id
                        AND m.incident_id=JSON_UNQUOTE(JSON_EXTRACT(infrastructure_monitor_mail.payload_json,'$.incident_id'))
                    )
                ) LIMIT 300")->execute([$this->tenant]);
            $q=$this->db->prepare("SELECT * FROM infrastructure_monitor_mail WHERE tenant_id=? AND state='queued' AND next_attempt_at<=UTC_TIMESTAMP() ORDER BY next_attempt_at,id LIMIT 1");
            $q->execute([$this->tenant]);$item=$q->fetch(PDO::FETCH_ASSOC);
            if(!$item)return;
            $this->db->prepare("UPDATE infrastructure_monitor_mail SET state='sending',attempts=attempts+1,claimed_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?")->execute([$this->tenant,$item['id']]);
            require_once __DIR__.'/NotificationService.php';
            $change=json_decode((string)$item['payload_json'],true,512,JSON_THROW_ON_ERROR);
            $detail=$change['detail'].' · '.$change['recorded_at'];
            if($change['previous_duration_seconds']!==null)$detail.=' · Estado anterior: '.$change['previous_duration_seconds'].' s';
            $change['detail']=$detail.' · Consulta el historial y el diagnóstico del destino en el Centro de monitoreo.';
            $subject=match($change['kind']??'transition'){
                'reminder'=>'Recordatorio · ', 'escalation'=>'Escalamiento · ', default=>'',
            };
            $result=(new NotificationService($this->db,$this->root))->sendAdministrativeEvent(
                $this->tenant,$item['recipient'],$subject.$change['name'].' · '.$change['new'],$change['detail'],
                ['page'=>'incidents','event'=>'service_monitor','monitor_id'=>(int)$item['monitor_id'],'monitor_mail_id'=>(int)$item['id'],'changes'=>[$change]]
            );
            $status=!empty($result['success'])?'accepted':'failed';
            if($status==='failed'&&(int)$item['attempts']<2&&($result['message']??'')==='No se pudo conectar SMTP')$status='queued';
            $q=$this->db->prepare('UPDATE infrastructure_monitor_mail SET state=?,next_attempt_at=UTC_TIMESTAMP()+INTERVAL 2 MINUTE WHERE tenant_id=? AND id=?');
            $q->execute([$status,$this->tenant,$item['id']]);
        }finally{
            $q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
        }
    }

    private function updateIncident(array $monitor,string $state,string $reason):?int
    {
        $existing=(int)$monitor['incident_id'];
        $center=new IncidentCenter($this->db,$this->tenant,new DateTimeZone('UTC'));
        if($state==='up'){
            if($existing)$center->resolveMonitored($existing,(int)$monitor['owner_id'],$reason);
            return null;
        }
        if($existing){
            $q=$this->db->prepare('SELECT state FROM service_incidents WHERE tenant_id=? AND id=? FOR UPDATE');
            $q->execute([$this->tenant,$existing]);
            if(in_array($q->fetchColumn(),['confirmed','fixing','recovering','monitoring','investigating'],true))return $existing;
        }
        $data=['title'=>mb_substr($monitor['product'].' · '.$monitor['label'],0,160),
            'severity'=>$monitor['severity'],'state'=>'confirmed',
            'description'=>'Resultado de Service Monitor: '.$reason,'owner_id'=>(int)$monitor['owner_id'],
            'started_at'=>gmdate('Y-m-d\TH:i')];
        $q=$this->db->prepare("INSERT INTO incident_services(tenant_id,product,name,confirmed_state) VALUES(?,?,?,'unknown') ON DUPLICATE KEY UPDATE id=id");
        $q->execute([$this->tenant,$monitor['product'],$monitor['label']]);
        $q=$this->db->prepare('SELECT id FROM incident_services WHERE tenant_id=? AND product=? AND name=?');
        $q->execute([$this->tenant,$monitor['product'],$monitor['label']]);
        $service=(int)$q->fetchColumn();
        if($service)$data['impacts']=[$service=>$state==='down'?'outage':'degraded'];
        return $center->save($data,(int)$monitor['owner_id']);
    }
}
