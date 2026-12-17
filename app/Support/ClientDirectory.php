<?php
declare(strict_types=1);

require_once __DIR__.'/InboxContact.php';
require_once __DIR__.'/InboxMessageTrace.php';

final class ClientDirectory
{
    public const ROLES=['owner','admin','supervisor','agent'];
    public const STATES=['open','proposal','won','lost','archived'];
    private const VISIBLE='(NOT EXISTS(SELECT 1 FROM conversations cx WHERE cx.tenant_id=c.tenant_id AND cx.contact_id=c.id)
        OR EXISTS(SELECT 1 FROM conversations cv WHERE cv.tenant_id=c.tenant_id AND cv.contact_id=c.id AND cv.api_only=0 AND cv.deleted_at IS NULL))';

    public function __construct(private PDO $db,private int $tenant) {}

    public function query(string $sql,array $args=[]): PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute($args);
        return $q;
    }

    public static function requestKey(mixed $raw): string
    {
        if(!is_string($raw)||!preg_match('/^[a-f0-9]{32}$/D',$raw))throw new DomainException('Recargue el formulario antes de guardar.');
        return $raw;
    }

    public function contact(int $id,bool $lock=false): array
    {
        $row=$this->query('SELECT c.* FROM contacts c WHERE c.tenant_id=? AND c.id=? AND '.self::VISIBLE.($lock?' FOR UPDATE':''),[$this->tenant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Cliente no disponible.');
        return $row;
    }

    public function page(string $search,string $filter,int $product,int $page): array
    {
        $where='c.tenant_id=? AND '.self::VISIBLE;
        $args=[$this->tenant];
        $where.=$filter==='archived'?' AND c.commercial_archived_at IS NOT NULL':' AND c.commercial_archived_at IS NULL';
        if($search!==''){
            $needle='%'.strtr(mb_substr($search,0,120),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where.=" AND (c.name LIKE ? ESCAPE '!' OR c.email LIKE ? ESCAPE '!' OR c.phone LIKE ? ESCAPE '!')";
            array_push($args,$needle,$needle,$needle);
        }
        if($product>0){
            $where.=' AND EXISTS(SELECT 1 FROM commercial_interests i WHERE i.tenant_id=c.tenant_id AND i.contact_id=c.id AND i.solution_id=?)';
            $args[]=$product;
        }
        $total=(int)$this->query('SELECT COUNT(*) FROM contacts c WHERE '.$where,$args)->fetchColumn();
        $pages=max(1,(int)ceil($total/20));$page=max(1,min($pages,$page));$offset=($page-1)*20;
        $rows=$this->query("SELECT c.id,c.name,c.phone,c.email,c.commercial_archived_at,
            (SELECT COUNT(*) FROM commercial_opportunities o WHERE o.tenant_id=c.tenant_id AND o.contact_id=c.id AND o.state IN ('open','proposal')) open_count
            FROM contacts c WHERE $where ORDER BY c.id DESC LIMIT 20 OFFSET $offset",$args)->fetchAll(PDO::FETCH_ASSOC);
        $kpi=$this->query('SELECT COUNT(*) total,COALESCE(SUM(c.commercial_archived_at IS NOT NULL),0) archived FROM contacts c WHERE c.tenant_id=? AND '.self::VISIBLE,[$this->tenant])->fetch(PDO::FETCH_ASSOC);
        return compact('rows','total','page','pages','kpi');
    }

    public function agents(): array
    {
        return $this->query("SELECT u.id,u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id
            WHERE tu.tenant_id=? AND u.status='active' AND tu.role_code IN ('owner','admin','supervisor','agent') ORDER BY u.name,u.id",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function responsible(int $id): void
    {
        if(!$this->query("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? AND tu.user_id=?
            AND u.status='active' AND tu.role_code IN ('owner','admin','supervisor','agent')",[$this->tenant,$id])->fetchColumn())
            throw new DomainException('Responsable no disponible.');
    }

    public function products(): array
    {
        return $this->query('SELECT id,code,name,description,active FROM nivo_solutions WHERE tenant_id=? ORDER BY active DESC,name,id',[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveProduct(array $input): void
    {
        $id=(int)($input['solution_id']??0);
        $name=mb_substr(trim((string)($input['name']??'')),0,120);
        if($name==='')throw new DomainException('Indique el nombre del producto o servicio.');
        if($id){
            $item=$this->query("SELECT code FROM nivo_solutions WHERE tenant_id=? AND id=?",[$this->tenant,$id])->fetchColumn();
            if(!$item||!str_starts_with($item,'crm-'))throw new DomainException('Administre este producto en el catálogo que lo creó.');
            $this->query('UPDATE nivo_solutions SET name=?,active=? WHERE tenant_id=? AND id=?',[$name,(int)!empty($input['active']),$this->tenant,$id]);
            return;
        }
        $this->query("INSERT INTO nivo_solutions(tenant_id,name,code,active) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE id=id",
            [$this->tenant,$name,'crm-'.self::requestKey($input['request_key']??null)]);
    }

    public function activity(int $contact,int $actor,string $action,string $detail): void
    {
        $this->query('INSERT INTO contact_activity(tenant_id,contact_id,user_id,action,detail) VALUES(?,?,?,?,?)',
            [$this->tenant,$contact,$actor,$action,mb_substr($detail,0,500)]);
    }

    public function saveContact(int $actor,array $input): int
    {
        $id=(int)($input['contact_id']??0);
        $name=mb_substr(trim((string)($input['name']??'')),0,160);
        $email=trim((string)($input['email']??''));
        if($name===''||($email!==''&&(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))))throw new DomainException('Revise el nombre y correo del cliente.');
        $rawPhone=trim((string)($input['phone']??''));
        $phone=$rawPhone===''?null:InboxContact::phone($rawPhone);
        $key=self::requestKey($input['request_key']??null);
        $this->db->beginTransaction();
        try{
            if($id){
                $contact=$this->contact($id,true);
                $linked=$this->query('SELECT 1 FROM conversations WHERE tenant_id=? AND contact_id=? LIMIT 1',[$this->tenant,$id])->fetchColumn();
                $phone=$linked?$contact['phone']:$phone;
                $revision=(int)($input['revision']??0);
                if($revision!==(int)$contact['commercial_revision'])throw new DomainException('El cliente cambió. Recargue la ficha.');
                $this->query('UPDATE contacts SET name=?,email=?,phone=?,commercial_revision=commercial_revision+1 WHERE tenant_id=? AND id=?',[$name,$email?:null,$phone,$this->tenant,$id]);
            }else{
                $this->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$this->tenant]);
                $replay=$this->query('SELECT id FROM contacts WHERE tenant_id=? AND commercial_request_key=?',[$this->tenant,$key])->fetchColumn();
                if($replay){$this->db->commit();return (int)$replay;}
                $uuid=bin2hex(random_bytes(16));
                $uuid=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split($uuid,4));
                $this->query('INSERT INTO contacts(tenant_id,uuid,name,email,phone,custom_fields,commercial_request_key) VALUES(?,?,?,?,?,JSON_OBJECT(\'inbox_saved\',1),?)',[$this->tenant,$uuid,$name,$email?:null,$phone,$key]);
                $id=(int)$this->db->lastInsertId();
            }
            $this->activity($id,$actor,'contact_saved',$name);
            $this->db->commit();
            return $id;
        }catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    public function changeContact(int $id,int $actor,string $operation,array $input): void
    {
        $this->db->beginTransaction();
        try{
            $row=$this->contact($id,true);
            if((int)($input['revision']??0)!==(int)$row['commercial_revision'])throw new DomainException('El cliente cambió. Recargue la ficha.');
            if($operation==='client_interests'){
                $ids=array_values(array_unique(array_map('intval',(array)($input['products']??[]))));
                $allowed=array_column(array_filter($this->products(),static fn($item)=>(bool)$item['active']),'id');
                if(count($ids)>50||array_diff($ids,$allowed))throw new DomainException('Seleccione productos activos de la empresa.');
                $this->query('DELETE FROM commercial_interests WHERE tenant_id=? AND contact_id=?',[$this->tenant,$id]);
                foreach($ids as $product)$this->query('INSERT INTO commercial_interests(tenant_id,contact_id,solution_id) VALUES(?,?,?)',[$this->tenant,$id,$product]);
                $this->query('UPDATE contacts SET commercial_revision=commercial_revision+1 WHERE tenant_id=? AND id=?',[$this->tenant,$id]);
                $this->activity($id,$actor,'interests_updated',implode(', ',array_column(array_filter($this->products(),static fn($item)=>in_array((int)$item['id'],$ids,true)),'name')));
            }else{
                $archive=(int)($operation==='client_archive');
                $this->query('UPDATE contacts SET commercial_archived_at=IF(?,UTC_TIMESTAMP(),NULL),commercial_revision=commercial_revision+1 WHERE tenant_id=? AND id=?',[$archive,$this->tenant,$id]);
                $this->activity($id,$actor,$archive?'contact_archived':'contact_restored','');
            }
            $this->db->commit();
        }catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    public function saveOpportunity(int $contact,int $actor,array $input): int
    {
        $id=(int)($input['opportunity_id']??0);
        $key=self::requestKey($input['request_key']??null);
        $title=mb_substr(trim((string)($input['title']??'')),0,160);
        $state=(string)($input['state']??'open');
        $solution=(int)($input['solution_id']??0);
        $responsible=(int)($input['responsible']??0);
        $date=(string)($input['tentative_date']??'');
        $parsed=$date===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        $note=mb_substr(trim((string)($input['note']??'')),0,500);
        if($title===''||!in_array($state,self::STATES,true)||($date!==''&&(!$parsed||$parsed->format('Y-m-d')!==$date)))
            throw new DomainException('Revise el título, estado y fecha tentativa.');
        $this->db->beginTransaction();
        try{
            $row=$this->contact($contact,true);
            if($row['commercial_archived_at'])throw new DomainException('Restaure el cliente antes de editar la oportunidad.');
            $this->responsible($responsible);
            $product=$this->query('SELECT name,active FROM nivo_solutions WHERE tenant_id=? AND id=?',[$this->tenant,$solution])->fetch(PDO::FETCH_ASSOC);
            $old=$id?$this->query('SELECT * FROM commercial_opportunities WHERE tenant_id=? AND contact_id=? AND id=? FOR UPDATE',[$this->tenant,$contact,$id])->fetch(PDO::FETCH_ASSOC):null;
            if(!$product||(!$product['active']&&(int)($old['solution_id']??0)!==$solution))throw new DomainException('Producto no disponible.');
            $values=[$solution,$responsible,$title,$state,$date?:null,$note?:null];
            if($id){
                if(!$old||(int)($input['revision']??0)!==(int)$old['revision'])throw new DomainException('La oportunidad cambió. Recargue la ficha.');
                $this->query('UPDATE commercial_opportunities SET solution_id=?,responsible_id=?,title=?,state=?,tentative_date=?,note=?,revision=revision+1 WHERE tenant_id=? AND contact_id=? AND id=?',
                    [...$values,$this->tenant,$contact,$id]);
            }else{
                $replay=$this->query('SELECT id,contact_id FROM commercial_opportunities WHERE tenant_id=? AND request_key=?',[$this->tenant,$key])->fetch(PDO::FETCH_ASSOC);
                if($replay){if((int)$replay['contact_id']!==$contact)throw new DomainException('La solicitud pertenece a otro cliente.');$this->db->commit();return (int)$replay['id'];}
                $this->query('INSERT INTO commercial_opportunities(tenant_id,contact_id,solution_id,responsible_id,title,state,tentative_date,note,request_key) VALUES(?,?,?,?,?,?,?,?,?)',
                    [$this->tenant,$contact,...$values,$key]);
                $id=(int)$this->db->lastInsertId();
            }
            $this->activity($contact,$actor,'opportunity_'.$state,'#'.$id.' · '.$title.' · '.$product['name'].' · #'.$responsible.' · '.$date.' · '.$note);
            $this->db->commit();
            return $id;
        }catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    public function profile(int $id,int $historyPage=1): array
    {
        $contact=$this->contact($id);
        $interests=$this->query('SELECT solution_id FROM commercial_interests WHERE tenant_id=? AND contact_id=?',[$this->tenant,$id])->fetchAll(PDO::FETCH_COLUMN);
        $opportunities=$this->query('SELECT o.*,s.name product_name,u.name agent_name FROM commercial_opportunities o
            JOIN nivo_solutions s ON s.tenant_id=o.tenant_id AND s.id=o.solution_id LEFT JOIN users u ON u.id=o.responsible_id
            WHERE o.tenant_id=? AND o.contact_id=? ORDER BY o.id DESC',[$this->tenant,$id])->fetchAll(PDO::FETCH_ASSOC);
        $historyTotal=(int)$this->query('SELECT COUNT(*) FROM contact_activity WHERE tenant_id=? AND contact_id=?',[$this->tenant,$id])->fetchColumn();
        $historyPages=max(1,(int)ceil($historyTotal/20));$historyPage=max(1,min($historyPages,$historyPage));$offset=($historyPage-1)*20;
        $history=$this->query("SELECT a.*,u.name actor_name FROM contact_activity a LEFT JOIN users u ON u.id=a.user_id
            WHERE a.tenant_id=? AND a.contact_id=? ORDER BY a.id DESC LIMIT 20 OFFSET $offset",[$this->tenant,$id])->fetchAll(PDO::FETCH_ASSOC);
        $threads=$this->query('SELECT c.id,ch.name,ch.type channel_type FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
            WHERE c.tenant_id=? AND c.contact_id=? AND c.api_only=0 AND c.deleted_at IS NULL ORDER BY c.last_message_at DESC,c.id DESC LIMIT 12',[$this->tenant,$id])->fetchAll(PDO::FETCH_ASSOC);
        return compact('contact','interests','opportunities','history','historyPage','historyPages','threads');
    }
}
