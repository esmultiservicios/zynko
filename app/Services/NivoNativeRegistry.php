<?php
declare(strict_types=1);

require_once __DIR__.'/NivoNativeContinuity.php';

/** The private deployment registry supplies principals and ceilings. The tenant grants a subset. */
final class NivoNativeRegistry
{
    public const POLICY='nivo:private';
    public const CODE='/^[a-z][a-z0-9_.-]{0,31}$/D';
    public const PERMISSION='/^[a-z][a-z0-9_.:-]{0,63}:read$/D';

    public function __construct(private PDO $db,private array $env) {}

    public static function entries(array $env): array
    {
        $entries=json_decode((string)($env['ZYNKO_NATIVE_HELP_INSTALLATIONS']??''),true);
        return is_array($entries)?$entries:[];
    }

    public function definition(string $ref): ?array
    {
        $entry=self::entries($this->env)[$ref]??null;
        if(!is_array($entry)||($entry['managed']??false)!==true||($entry['continuity']??false)!==true
            ||!preg_match('/^[a-z0-9][a-z0-9._-]{0,119}$/D',$ref)
            ||!is_string($entry['application']??null)||!preg_match(self::CODE,$entry['application'])||$entry['application']==='external'
            ||!is_string($entry['product']??null)||trim($entry['product'])===''||mb_strlen($entry['product'])>120
            ||!is_string($entry['secret']??null)||!preg_match('/^[a-f0-9]{64}$/D',$entry['secret'])
            ||!is_string($entry['ip']??null)||!filter_var($entry['ip'],FILTER_VALIDATE_IP))return null;
        $modules=[];
        foreach((array)($entry['modules']??[]) as $code=>$label){
            if(!is_string($code)||!preg_match(self::CODE,$code)||!is_string($label)||trim($label)===''||mb_strlen($label)>120)continue;
            $tools=[];
            foreach((array)($entry['tools'][$code]??[]) as $tool=>$permission){
                if(is_string($tool)&&preg_match(NivoNativeContinuity::TOOLS_PATTERN,$tool)
                    &&is_string($permission)&&preg_match(self::PERMISSION,$permission))$tools[$tool]=$permission;
            }
            $modules[$code]=['name'=>$label,'tools'=>$tools];
        }
        return $modules?['application'=>$entry['application'],'product'=>$entry['product'],'modules'=>$modules]:null;
    }

    public static function grant(string $module,?string $tool=null): string
    {
        return 'nivo:'.$module.($tool===null?'':':'.$tool);
    }

    private function row(int $tenant,string $ref,string $application): ?array
    {
        $q=$this->db->prepare('SELECT c.id,c.operations_json,c.status,c.revision,COALESCE(a.enabled,1) AS catalog_enabled
            FROM tenant_integration_connections c LEFT JOIN integration_catalog_availability a ON a.product_code=c.product_code
            WHERE c.tenant_id=? AND c.product_code=? AND c.installation_ref=?');
        $q->execute([$tenant,$application,$ref]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    private function grants(?array $row): array
    {
        $grants=json_decode($row['operations_json']??'[]',true);
        return is_array($grants)?$grants:[];
    }

    public function installations(int $tenant): array
    {
        $result=[];
        foreach(self::entries($this->env) as $ref=>$entry){
            if(!is_string($ref)||!is_array($entry)||!in_array($tenant,array_map('intval',(array)($entry['companies']??[])),true))continue;
            $config=$this->definition($ref);
            if(!$config)continue;
            $row=$this->row($tenant,$ref,$config['application']);
            $grants=$this->grants($row);
            $status=match(true){
                $row===null=>'unconfigured',
                !in_array(self::POLICY,$grants,true)=>'legacy',
                in_array($row['status'],['revoked','deleted'],true)=>'revoked',
                (int)$row['catalog_enabled']!==1=>'catalog_disabled',
                default=>$row['status'],
            };
            $result[$ref]=$config+['grants'=>$grants,'status'=>$status,'revision'=>(int)($row['revision']??0)];
        }
        return $result;
    }

    public function change(int $tenant,int $actor,string $ref,string $operation,int $revision,array $requested,bool $enabled): int
    {
        $config=$this->installations($tenant)[$ref]??null;
        if(!$config||in_array($config['status'],['legacy','revoked'],true))throw new DomainException('La instalación privada no está disponible.');
        if($revision!==$config['revision'])throw new DomainException('La configuración cambió. Recargue antes de guardar.');
        if($enabled&&$config['status']==='catalog_disabled')throw new DomainException('La aplicación está deshabilitada en el catálogo.');
        if($operation==='nivo_revoke')$requested=[];
        $allowed=[];
        foreach($config['modules'] as $module=>$info){
            $allowed[]=self::grant($module);
            foreach($info['tools'] as $tool=>$permission){
                $key=self::grant($module,$tool);
                $allowed[]=$key;
                if(in_array($key,$requested,true)&&!in_array(self::grant($module),$requested,true))
                    throw new DomainException('Habilite el módulo de cada herramienta seleccionada.');
            }
        }
        if(array_diff($requested,$allowed)!==[])throw new DomainException('La capacidad no pertenece a esta instalación.');
        $row=$this->row($tenant,$ref,$config['application']);
        if($operation==='nivo_revoke'&&!$row)throw new DomainException('La instalación todavía no tiene una política.');
        if($enabled&&!array_intersect($requested,array_map(self::grant(...),array_keys($config['modules']))))
            throw new DomainException('Seleccione al menos un módulo.');
        $status=$operation==='nivo_revoke'?'revoked':($enabled?'enabled':'disabled');
        $grants=json_encode([self::POLICY,...array_values(array_unique($requested))],JSON_THROW_ON_ERROR);
        if(!$row){
            $q=$this->db->prepare('INSERT INTO tenant_integration_connections(tenant_id,product_code,installation_ref,label,operations_json,status,updated_by) VALUES(?,?,?,?,?,?,?)');
            $q->execute([$tenant,$config['application'],$ref,$config['product'],$grants,$status,$actor]);
            return (int)$this->db->lastInsertId();
        }
        $q=$this->db->prepare('UPDATE tenant_integration_connections SET operations_json=?,status=?,updated_by=?,revision=revision+1 WHERE id=? AND tenant_id=? AND revision=?');
        $q->execute([$grants,$status,$actor,$row['id'],$tenant,$revision]);
        if($q->rowCount()!==1)throw new DomainException('La configuración cambió. Recargue antes de guardar.');
        return (int)$row['id'];
    }

    public function authorize(int $tenant,string $ref,array $config,string $module,array $permissions): array
    {
        $row=$this->row($tenant,$ref,$config['application']);
        $grants=$this->grants($row);
        if(!$row||$row['status']!=='enabled'||(int)$row['catalog_enabled']!==1||!in_array(self::POLICY,$grants,true)
            ||!isset($config['modules'][$module])||!in_array(self::grant($module),$grants,true))
            throw new DomainException('Instalación o módulo privado sin autorización.');
        $tools=[];
        foreach($config['modules'][$module]['tools'] as $tool=>$permission){
            if(in_array($permission,$permissions,true)&&in_array(self::grant($module,$tool),$grants,true))$tools[]=$tool;
        }
        sort($tools);
        return ['id'=>(int)$row['id'],'revision'=>(int)$row['revision'],'tools'=>$tools];
    }
}
