<?php
declare(strict_types=1);

require_once __DIR__.'/../Support/ZynkoSecrets.php';
require_once __DIR__.'/../Support/AccessPolicy.php';
require_once __DIR__.'/ServiceMonitor.php';
require_once __DIR__.'/NivoNativeRegistry.php';

final class IntegrationConnections
{
    public const CATALOG=[
        'izzy_enterprise'=>['IZZY Empresarial','fa-cloud','pilot'],
        'izzy_pos'=>['IZZY POS','fa-cart-shopping','future'],
        'cami'=>['CAMI','fa-heart-pulse','future'],
        'cami_lab'=>['CAMI Laboratorio','fa-flask','future'],
        'external'=>['API externa','fa-globe','available'],
    ];

    public function __construct(private PDO $db, private int $tenant, private int $actor,
        private string $root, private array $env, private bool $apiAllowed=false) {}

    private function query(string $sql,array $params=[]): PDOStatement
    {
        $q=$this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    public function availability(): array
    {
        return $this->query('SELECT product_code,enabled FROM integration_catalog_availability')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function activity(): array
    {
        return $this->query("SELECT l.created_at,l.user_id,u.name AS actor,l.context_json
            FROM system_event_logs l LEFT JOIN users u ON u.id=l.user_id
            WHERE l.tenant_id=? AND l.module='integration_connection' ORDER BY l.created_at DESC,l.id DESC LIMIT 50",
            [$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function diagnostics(): array
    {
        return $this->query("SELECT c.id,c.label,c.status,c.test_result,c.verified_at,c.product_code,
            JSON_CONTAINS(c.operations_json,JSON_QUOTE('nivo:private')) AS native_managed,
            (k.id IS NOT NULL AND k.revoked_at IS NULL AND k.expires_at>NOW()) AS key_valid,
            COALESCE(a.enabled,1) AS catalog_enabled,
            (SELECT JSON_SET(l.context_json,'$.created_at',l.created_at) FROM system_event_logs l WHERE l.tenant_id=c.tenant_id
              AND l.module='integration_connection' AND JSON_UNQUOTE(JSON_EXTRACT(l.context_json,'$.operation'))='test'
              AND JSON_UNQUOTE(JSON_EXTRACT(l.context_json,'$.connection_id'))=CAST(c.id AS CHAR)
              ORDER BY l.created_at DESC,l.id DESC LIMIT 1) AS last_probe
            FROM tenant_integration_connections c
            LEFT JOIN api_keys k ON k.id=c.api_key_id AND k.tenant_id=c.tenant_id
            LEFT JOIN integration_catalog_availability a ON a.product_code=c.product_code
            WHERE c.tenant_id=? AND c.status NOT IN ('deleted','revoked')
            ORDER BY c.id DESC LIMIT 50",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function connections(): array
    {
        return $this->query("SELECT c.id,c.product_code,c.installation_ref,c.label,c.api_key_id,c.operations_json,c.status,c.test_result,c.verified_at,c.updated_at,
            c.credentials_ciphertext IS NOT NULL AS has_credentials,
            k.id IS NOT NULL AND k.revoked_at IS NULL AND (k.expires_at IS NULL OR k.expires_at>NOW()) AS key_valid
            FROM tenant_integration_connections c LEFT JOIN api_keys k ON k.id=c.api_key_id AND k.tenant_id=c.tenant_id
            WHERE c.tenant_id=? AND c.status<>'deleted' ORDER BY c.id DESC",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
    }

    private function connection(int $id): array
    {
        $row=$this->query("SELECT * FROM tenant_integration_connections WHERE tenant_id=? AND id=? AND status<>'deleted'",[$this->tenant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Connection unavailable.');
        return $row;
    }

    private function key(int $id): array
    {
        $key=$this->query("SELECT * FROM api_keys WHERE tenant_id=? AND id=? AND revoked_at IS NULL AND expires_at>NOW()",[$this->tenant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$key)throw new DomainException('Select an active API key belonging to this company.');
        return $key;
    }

    public function catalogChange(string $product,bool $enabled): void
    {
        if(!isset(self::CATALOG[$product])||($enabled&&self::CATALOG[$product][2]==='future'))throw new DomainException('Product unavailable.');
        $this->query('INSERT INTO integration_catalog_availability(product_code,enabled,updated_by) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),updated_by=VALUES(updated_by)',[$product,(int)$enabled,$this->actor]);
    }

    private function requireAvailable(string $product): void
    {
        if(($this->availability()[$product]??1)!=1)throw new DomainException('Product disabled in the catalog.');
        if(!in_array($product,['external','izzy_enterprise'],true))throw new DomainException('Product unavailable.');
    }

    private function requireNativeInstallation(string $ref): array
    {
        $registry=NivoNativeRegistry::entries($this->env);
        $entry=$registry[$ref]??null;
        if(!is_array($entry)||($entry['managed']??false)===true||strtolower((string)($entry['product']??''))!=='izzy'
            ||!in_array($this->tenant,array_map('intval',(array)($entry['companies']??[])),true)
            ||!isset($entry['modules']['facturas'])){
            throw new DomainException('This company has no authorized IZZY installation with that identifier.');
        }
        $count=$this->query('SELECT COUNT(*) FROM webchat_installations i JOIN webchat_widgets w ON w.id=i.widget_id
            AND w.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.domain=? AND i.enabled=1 AND w.enabled=1 AND i.application_code=\'web\'',
            [$this->tenant,(string)($entry['domain']??'')])->fetchColumn();
        if((int)$count!==1)throw new DomainException('The native installation needs one authorized site.');
        $companies=array_keys(array_filter((array)$entry['companies'],fn($value)=>(int)$value===$this->tenant));
        if(count($companies)!==1)throw new DomainException('The native company mapping is ambiguous.');
        return $entry+['company_ref'=>(string)$companies[0]];
    }

    public function hasAuthorizedNativeInstallation(): bool
    {
        $registry=NivoNativeRegistry::entries($this->env);
        foreach(array_keys($registry) as $ref){
            try {
                $this->requireNativeInstallation((string)$ref);
                return true;
            } catch (DomainException) {}
        }
        return false;
    }

    public function nivoOperations(int $user): array
    {
        $member=$this->query("SELECT 1 FROM tenant_users m JOIN users u ON u.id=m.user_id AND u.status='active'
            WHERE m.tenant_id=? AND m.user_id=? AND m.role_code IN ('owner','admin')",[$this->tenant,$user])->fetchColumn();
        if(!$member||!zynkoPlanAllowsModule(zynkoPlanContext($this->db,$this->tenant,false),'chatbot'))return [];
        try {
            $rows=$this->query("SELECT id,label,installation_ref FROM tenant_integration_connections
               WHERE tenant_id=? AND product_code='izzy_enterprise' AND status='enabled' AND verified_at IS NOT NULL
               AND JSON_CONTAINS(operations_json,JSON_QUOTE('izzy:billing-help:read')) ORDER BY label",[$this->tenant])->fetchAll(PDO::FETCH_ASSOC);
            $this->requireAvailable('izzy_enterprise');
        } catch (DomainException|PDOException) {
            return [];
        }
        $result=[];
        foreach($rows as $row){
            try {
                $entry=$this->requireNativeInstallation($row['installation_ref']);
                if(!preg_match('/^[a-f0-9]{64}$/D',(string)($entry['secret']??'')))continue;
                $result[]=['id'=>(int)$row['id'],'name'=>$row['label'],'operations'=>['izzy:billing-help:read']];
            } catch (DomainException) {}
        }
        return $result;
    }

    public function change(string $op,array $input): array
    {
        $id=(int)($input['connection_id']??0);
        $row=$id?$this->connection($id):null;
        $product=$row['product_code']??(string)($input['product_code']??'external');
        if($row&&in_array(NivoNativeRegistry::POLICY,json_decode($row['operations_json'],true)?:[],true))
            throw new DomainException('Manage this installation under Private NIVO.');
        if($product==='external'&&in_array($op,['save','test','enable'],true)&&!$this->apiAllowed)
            throw new DomainException('This company does not have an API plan.');
        if($row&&$row['status']==='revoked'&&$op!=='delete')throw new DomainException('Connection revoked.');
        if($op==='save'){
            $product=(string)($input['product_code']??'external');
            $this->requireAvailable($product);
            if($row&&$row['product_code']!==$product)throw new DomainException('Create a separate connection for a different product.');
            $label=trim((string)($input['label']??''));
            $ref=trim((string)($input['installation_ref']??''));
            if($label===''||mb_strlen($label)>120||!preg_match('/^[a-z0-9][a-z0-9._-]{0,119}$/D',$ref))throw new DomainException('Enter a name and an installation identifier using lowercase letters, digits, dots, dashes or underscores.');
            $ops=array_values(array_unique(array_filter((array)($input['operations']??[]),'is_string')));
            $keyId=null;
            $cipher=null;
            if($product==='izzy_enterprise'){
                $this->requireNativeInstallation($ref);
                $ops=['izzy:billing-help:read'];
            }else{
                $key=$this->key((int)($input['api_key_id']??0));
                $keyId=(int)$key['id'];
                $scopes=json_decode($key['scopes_json'],true)?:[];
                if(array_diff($ops,array_keys(ZynkoAccessPolicy::scopeCatalog()))||array_diff($ops,$scopes))throw new DomainException('An operation exceeds the permissions of the selected key.');
                $token=trim((string)($input['credential']??''));
                $cipher=$row&&(int)$row['api_key_id']===$keyId?$row['credentials_ciphertext']:null;
                if($token!==''){
                    if(strlen($token)>100||!hash_equals($key['key_hash'],hash('sha256',$token)))throw new DomainException('The credential does not match the selected key.');
                    $cipher=ZynkoSecrets::seal($token,$this->env,'integration_connection');
                }
            }
            $args=[$ref,$label,$keyId,$cipher,json_encode($ops,JSON_THROW_ON_ERROR),$this->actor];
            if(!$row){
                $this->query("INSERT INTO tenant_integration_connections(tenant_id,product_code,installation_ref,label,api_key_id,credentials_ciphertext,operations_json,updated_by)
                    VALUES(?,?,?,?,?,?,?,?)",[$this->tenant,$product,...$args]);
                return ['id'=>(int)$this->db->lastInsertId()];
            }
            $this->update($row,"installation_ref=?,label=?,api_key_id=?,credentials_ciphertext=?,operations_json=?,updated_by=?,status='disabled',verified_at=NULL,test_result=NULL",$args);
            return ['id'=>$id];
        }
        if(!$row)throw new DomainException('Connection unavailable.');
        if($row['product_code']==='izzy_enterprise'&&in_array($op,['test','enable'],true)){
            $this->requireAvailable($row['product_code']);
            if($op==='enable'){
                $this->requireNativeInstallation($row['installation_ref']);
                if(empty($row['verified_at'])||strtotime($row['verified_at'])<time()-900)throw new DomainException('Run a successful native functional test before enabling.');
                $this->update($row,"status='enabled',updated_by=?",[$this->actor]);
                return ['id'=>$id];
            }
            try {
                $entry=$this->requireNativeInstallation($row['installation_ref']);
                $probe=(new ZynkoServiceMonitor($this->db,$this->root,$this->env,$this->tenant))
                    ->checkNativeHelp($row['installation_ref'],(string)($entry['secret']??''),$entry['company_ref']);
            } catch (DomainException $error) {
                $probe=['status'=>'degraded','stage'=>'permissions','detail'=>$error->getMessage()];
            }
            $pass=(int)($probe['status']==='up');
            $this->update($row,"test_result=?,verified_at=IF(?=1,NOW(),NULL),status=IF(?=1,status,'disabled'),updated_by=?",[$probe['status'],$pass,$pass,$this->actor]);
            return $probe;
        }
        if($op==='test'){
            $this->requireAvailable($row['product_code']);
            try {
                $key=$this->key((int)$row['api_key_id']);
                $token=ZynkoSecrets::open($row['credentials_ciphertext'],$this->env,'integration_connection');
                if($token===''||!hash_equals($key['key_hash'],hash('sha256',$token)))throw new DomainException('Missing or rotated credential.');
                $probe=in_array('health:read',json_decode($key['scopes_json'],true)?:[],true)
                    ?(new ZynkoServiceMonitor($this->db,$this->root,$this->env,$this->tenant))->checkIntegrationApi($token)
                    :['status'=>'degraded','stage'=>'permissions','detail'=>'The key needs the health:read scope.'];
            } catch (DomainException $e) {
                $probe=['status'=>'degraded','stage'=>'authentication','detail'=>$e->getMessage()];
            }
            $pass=$probe['status']==='up';
            $this->update($row,"test_result=?,verified_at=IF(?=1,NOW(),NULL),status=IF(?=1,status,'disabled'),updated_by=?",[$probe['status'],(int)$pass,(int)$pass,$this->actor]);
            return $probe;
        }
        if($op==='enable'){
            $this->requireAvailable($row['product_code']);
            $key=$this->key((int)$row['api_key_id']);
            $token=ZynkoSecrets::open($row['credentials_ciphertext'],$this->env,'integration_connection');
            if(!$row['verified_at']||strtotime($row['verified_at'])<time()-900||!hash_equals($key['key_hash'],hash('sha256',$token)))throw new DomainException('Run a successful functional test before enabling.');
            $this->update($row,"status='enabled',updated_by=?",[$this->actor]);
        }elseif($op==='disable'){
            $this->update($row,"status='disabled',updated_by=?",[$this->actor]);
        }elseif(in_array($op,['revoke','delete'],true)){
            $this->update($row,'status=?,credentials_ciphertext=NULL,verified_at=NULL,test_result=NULL,updated_by=?',[$op==='revoke'?'revoked':'deleted',$this->actor]);
        }else{
            throw new DomainException('Unknown operation.');
        }
        return ['id'=>$id];
    }

    private function update(array $row,string $fields,array $params): void
    {
        if($this->query("UPDATE tenant_integration_connections SET $fields,revision=revision+1 WHERE tenant_id=? AND id=? AND revision=?",
            [...$params,$this->tenant,$row['id'],$row['revision']])->rowCount()!==1)throw new DomainException('The connection changed. Reload and try again.');
    }
}
