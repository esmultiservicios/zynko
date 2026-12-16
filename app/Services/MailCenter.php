<?php
declare(strict_types=1);

require_once __DIR__.'/../Support/ApiIntegration.php';
require_once __DIR__.'/../Support/ZynkoTransport.php';

final class MailCenter
{
    public const ENVIRONMENTS = ['production'=>'Producción','test'=>'Pruebas'];
    public const PURPOSES = ['notifications'=>'Notificaciones','billing'=>'Facturación','support'=>'Soporte','transactional'=>'Transaccional'];

    public function __construct(private PDO $db, private int $tenant) {}

    public function transports(): array
    {
        $q=$this->db->prepare('SELECT correo_id,nombre,metodo_envio,is_default,estado FROM correo WHERE tenant_id=? ORDER BY is_default DESC,nombre,correo_id');
        $q->execute([$this->tenant]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function managedIds(): array
    {
        $prefix='mail.transport.'.$this->tenant.'.';
        $q=$this->db->prepare('SELECT setting_key FROM system_settings WHERE setting_key LIKE ?');
        $q->execute([$prefix.'%']);
        return array_map(static fn($key)=>(int)substr($key,strlen($prefix)),$q->fetchAll(PDO::FETCH_COLUMN));
    }

    public function applications(): array
    {
        $q=$this->db->prepare('SELECT COALESCE(integration_id,id) AS id, MIN(name) AS name FROM api_keys
            WHERE tenant_id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW())
            GROUP BY COALESCE(integration_id,id) ORDER BY name,id');
        $q->execute([$this->tenant]);
        return array_column($q->fetchAll(PDO::FETCH_ASSOC),'name','id');
    }

    public function records(): array
    {
        $q=$this->db->prepare('SELECT setting_value FROM system_settings WHERE setting_key=?');
        $q->execute(['mail.center.'.$this->tenant]);
        $saved=$q->fetchColumn();
        return $saved===false?[]:json_decode($saved,true,512,JSON_THROW_ON_ERROR);
    }

    private function transport(int $id): array
    {
        $q=$this->db->prepare('SELECT * FROM correo WHERE tenant_id=? AND correo_id=? AND estado=1');
        $q->execute([$this->tenant,$id]);
        return $q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Transporte de correo no disponible.');
    }

    private function update(callable $change): void
    {
        $this->db->beginTransaction();
        try {
            ApiIntegration::lockTenant($this->db,$this->tenant);
            $rows=$this->records();
            $change($rows);
            $payload=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->db->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?)
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['mail.center.'.$this->tenant,$payload]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function saveTransport(array $input, callable $encrypt): void
    {
        $id=(int)($input['transport_id']??0);
        $kind=(string)($input['method']??'');
        $name=trim((string)($input['name']??''));
        $secret=(string)($input['secret']??'');
        if ($name===''||mb_strlen($name)>120||$secret===''||strlen($secret)>4096) throw new DomainException('Complete el nombre y la credencial del transporte.');
        $cipher=$encrypt($secret);
        if (!$cipher) throw new DomainException('No se pudo proteger la credencial.');
        if ($kind==='SMTP') {
            $host=trim((string)($input['host']??''));
            $port=(int)($input['port']??0);
            $user=trim((string)($input['username']??''));
            if (!ZynkoTransport::mailHost($host)||!in_array($port,[465,587],true)||!filter_var($user,FILTER_VALIDATE_EMAIL))
                throw new DomainException('Complete un host SMTP válido, puerto 465 o 587 y el correo de autenticación.');
            $fields=['server'=>$host,'port'=>$port,'correo'=>$user,'smtp_secure'=>$port===465?'ssl':'tls','password'=>$cipher];
        } elseif ($kind==='GRAPH') {
            $directory=trim((string)($input['directory']??''));
            $client=trim((string)($input['client']??''));
            foreach ([$directory,$client] as $uuid) if (!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD',$uuid))
                throw new DomainException('Complete Tenant ID y Client ID válidos.');
            $fields=['tenant_graph_id'=>$directory,'client_id'=>$client,'client_secret'=>$cipher];
        } else {
            throw new DomainException('Transporte no admitido.');
        }
        $type=$this->db->query("SELECT correo_tipo_id FROM correo_tipo WHERE codigo='email_tests'")->fetchColumn();
        if (!$type) throw new DomainException('Falta el tipo oficial de correo de prueba.');
        $fields+=['tenant_id'=>$this->tenant,'correo_tipo_id'=>$type,'nombre'=>$name,'metodo_envio'=>$kind,'is_default'=>0];
        $cols=array_keys($fields);
        $this->db->beginTransaction();
        try {
            ApiIntegration::lockTenant($this->db,$this->tenant);
            if ($id>0) {
                if (!in_array($id,$this->managedIds(),true)) throw new DomainException('Transporte administrado no disponible.');
                $previous=$this->transport($id);
                if ($previous['metodo_envio']!==$kind) throw new DomainException('El método de un transporte existente se conserva.');
                $set=implode(',',array_map(static fn(string $col)=>$col.'=?',$cols));
                $this->db->prepare('UPDATE correo SET '.$set.' WHERE tenant_id=? AND correo_id=?')
                    ->execute([...array_values($fields),$this->tenant,$id]);
            } else {
                $this->db->prepare('INSERT INTO correo('.implode(',',$cols).') VALUES('.implode(',',array_fill(0,count($cols),'?')).')')
                    ->execute(array_values($fields));
                $id=$this->db->lastInsertId();
                $this->db->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?)')
                    ->execute(['mail.transport.'.$this->tenant.'.'.$id,'1']);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function saveIdentity(array $input): void
    {
        $transport=(int)($input['transport']??0);
        $mailbox=strtolower(trim((string)($input['mailbox']??'')));
        $this->transport($transport);
        if (!filter_var($mailbox,FILTER_VALIDATE_EMAIL)||strlen($mailbox)>190) throw new DomainException('Ingrese un remitente válido.');
        $id=$transport.'|'.$mailbox;
        $this->update(static function(array &$rows) use($id,$transport,$mailbox){
            $rows[$id]??=['transport'=>$transport,'mailbox'=>$mailbox,'verification'=>null,'grants'=>[]];
        });
    }

    private function fingerprint(array $transport): string
    {
        $fields=['metodo_envio','server','port','correo','smtp_secure','password','tenant_graph_id','client_id','client_secret'];
        return hash('sha256',json_encode(array_intersect_key($transport,array_flip($fields)),JSON_THROW_ON_ERROR));
    }

    public function verified(array $identity): bool
    {
        try {
            return !empty($identity['verification']) && hash_equals($identity['verification'],$this->fingerprint($this->transport($identity['transport'])));
        } catch (DomainException) {
            return false;
        }
    }

    public function emailIdentities(int $app,string $environment,string $purpose): array
    {
        $scope=$app.'|'.$environment.'|'.$purpose;
        $eligible=[];
        foreach($this->records() as $key=>$identity){
            if(!isset($identity['grants'][$scope])||!$this->verified($identity))continue;
            $eligible[hash('sha256',$key)]=['mailbox'=>$identity['mailbox'],'default'=>$identity['grants'][$scope],
                'transport_id'=>$identity['transport']];
        }
        return $eligible;
    }

    public function emailTransport(int $app,string $environment,string $purpose,string $identity): array
    {
        $row=$this->emailIdentities($app,$environment,$purpose)[$identity]??throw new DomainException('Identidad ya no autorizada.');
        return [$this->transport($row['transport_id']),$row['mailbox']];
    }

    public function verify(string $id, callable $probe): bool
    {
        $row=$this->records()[$id]??throw new DomainException('Remitente no disponible.');
        $transport=$this->transport($row['transport']);
        $fingerprint=$this->fingerprint($transport);
        $accepted=$probe($transport,$row['mailbox']);
        $this->update(function(array &$rows) use($id,$accepted,$fingerprint){
            if (!isset($rows[$id])||$this->fingerprint($this->transport($rows[$id]['transport']))!==$fingerprint)
                throw new DomainException('El transporte cambió durante la prueba.');
            $rows[$id]['verification']=$accepted?$fingerprint:null;
        });
        return $accepted;
    }

    public function grant(array $input): void
    {
        $id=(string)($input['identity']??'');
        $app=(int)($input['application']??0);
        $environment=(string)($input['environment']??'');
        $purpose=(string)($input['purpose']??'');
        if (!isset(self::ENVIRONMENTS[$environment],self::PURPOSES[$purpose]))
            throw new DomainException('Seleccione un ambiente y propósito válidos.');
        $scope=$app.'|'.$environment.'|'.$purpose;
        $this->update(function(array &$rows) use($id,$app,$scope,$input){
            if (!isset($rows[$id])) throw new DomainException('Remitente no disponible.');
            if (isset($input['remove'])) {
                unset($rows[$id]['grants'][$scope]);
                return;
            }
            if (!isset($this->applications()[$app])||!$this->verified($rows[$id]))
                throw new DomainException('Se requiere una aplicación vigente y un remitente verificado.');
            $default=isset($input['default']);
            if ($default) foreach ($rows as &$row) if (isset($row['grants'][$scope])) $row['grants'][$scope]=false;
            $rows[$id]['grants'][$scope]=$default;
        });
    }
}
