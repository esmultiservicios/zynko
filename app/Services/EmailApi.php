<?php
declare(strict_types=1);

require_once __DIR__.'/MailCenter.php';
require_once __DIR__.'/NotificationService.php';

final class EmailApi
{
    public function __construct(private PDO $db,private array $env,private int $tenant,private int $integration,private string $environment) {}

    public function identities(string $purpose): array
    {
        if(!isset(MailCenter::PURPOSES[$purpose]))throw new InvalidArgumentException('Propósito inválido.');
        $result=[];
        foreach((new MailCenter($this->db,$this->tenant))->emailIdentities($this->integration,$this->environment,$purpose) as $id=>$row){
            $result[]=['identity_id'=>$id,'mailbox'=>$row['mailbox'],'default'=>$row['default']];
        }
        return $result;
    }

    public function receipt(string $key): string
    {
        if($key===''||strlen($key)>190)throw new InvalidArgumentException('Idempotency-Key obligatorio, máximo 190 caracteres.');
        return hash('sha256',json_encode([$this->tenant,$this->integration,$this->environment,$key],JSON_THROW_ON_ERROR));
    }

    public function status(string $id): ?array
    {
        $q=$this->db->prepare('SELECT request_id,identity_id,purpose,state,attempts,created_at,updated_at
            FROM email_api_requests WHERE tenant_id=? AND integration_id=? AND environment=? AND request_id=?');
        $q->execute([$this->tenant,$this->integration,$this->environment,$id]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public function history(int $before): array
    {
        $q=$this->db->prepare('SELECT id AS cursor, request_id,identity_id,purpose,state,attempts,created_at,updated_at
            FROM email_api_requests WHERE tenant_id=? AND integration_id=? AND environment=? AND id<? ORDER BY id DESC LIMIT 50');
        $q->execute([$this->tenant,$this->integration,$this->environment,$before]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function variables(string $subject,string $content): array
    {
        preg_match_all('/{{([A-Za-z][A-Za-z0-9_]{0,39})}}/',$subject."\n".$content,$matches);
        $remainder=preg_replace('/{{[A-Za-z][A-Za-z0-9_]{0,39}}}/','',$subject.$content);
        if(str_contains($remainder,'{{')||str_contains($remainder,'}}'))throw new InvalidArgumentException('Variable inválida.');
        return array_values(array_unique($matches[1]));
    }

    private static function format(array $message): array
    {
        $subject=$message['subject']??null;
        $content=$message['content']??null;
        $format=$message['format']??null;
        if(!is_string($subject)||trim($subject)===''||mb_strlen($subject)>200||preg_match('/[\x00-\x1f\x7f]/',$subject)
           ||!is_string($content)||trim($content)===''||strlen($content)>160000||!in_array($format,['html','text'],true))
            throw new InvalidArgumentException('Asunto, contenido o formato inválidos.');
        return compact('subject','content','format');
    }

    public function templates(): array
    {
        $q=$this->db->prepare('SELECT template_key,version,subject,content,format FROM email_api_templates
            WHERE tenant_id=? AND integration_id=? AND environment=? ORDER BY template_key,version DESC LIMIT 100');
        $q->execute([$this->tenant,$this->integration,$this->environment]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveTemplate(array $input,array $credential): array
    {
        $slug=$input['template_key']??null;
        if(!is_string($slug)||!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$slug))throw new InvalidArgumentException('Identificador de plantilla inválido.');
        $message=self::format($input);
        $variables=self::variables($message['subject'],$message['content']);
        $keys=[$this->tenant,$this->integration,$this->environment,$slug];
        $this->db->beginTransaction();
        try {
            if(!ApiIntegration::lockActiveCredential($this->db,$this->tenant,$credential))throw new DomainException('Credencial ya no autorizada.');
            $q=$this->db->prepare('SELECT COALESCE(MAX(version),0) FROM email_api_templates WHERE tenant_id=? AND integration_id=? AND environment=? AND template_key=?');
            $q->execute($keys);
            $version=(int)$q->fetchColumn();
            if(!isset($input['previous_version'])||$input['previous_version']!==$version)throw new LogicException('La plantilla cambió. Consulte la última versión.');
            $q=$this->db->prepare('INSERT INTO email_api_templates(tenant_id,integration_id,environment,template_key,version,subject,content,format)
                VALUES(?,?,?,?,?,?,?,?)');
            $q->execute([...$keys,++$version,...array_values($message)]);
            $this->db->commit();
            return ['template_key'=>$slug,'version'=>$version,'variables'=>$variables];
        } catch(Throwable $error){$this->db->rollBack();throw $error;}
    }

    private function message(array $input): array
    {
        if(!isset($input['template_key']))return self::format($input);
        if(!is_string($input['template_key'])||!is_int($input['template_version']??null))throw new InvalidArgumentException('Indique la versión de plantilla.');
        $q=$this->db->prepare('SELECT subject,content,format FROM email_api_templates WHERE tenant_id=? AND integration_id=? AND environment=? AND template_key=? AND version=?');
        $q->execute([$this->tenant,$this->integration,$this->environment,$input['template_key'],$input['template_version']]);
        $row=$q->fetch(PDO::FETCH_ASSOC)?:throw new InvalidArgumentException('Plantilla no disponible.');
        $variables=$input['variables']??[];
        $expected=self::variables($row['subject'],$row['content']);
        if(!is_array($variables)||count($variables)!==count($expected)||array_diff($expected,array_keys($variables)))
            throw new InvalidArgumentException('Las variables no corresponden a la plantilla.');
        foreach($variables as $value)if(!is_string($value)||strlen($value)>4000)throw new InvalidArgumentException('Valor de variable inválido.');
        foreach(['subject','content'] as $field){
            $html=$field==='content'&&$row['format']==='html';
            $row[$field]=preg_replace_callback('/{{([A-Za-z][A-Za-z0-9_]{0,39})}}/',static fn($match)=>$html
                ?htmlspecialchars($variables[$match[1]],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):$variables[$match[1]],$row[$field]);
        }
        return self::format($row);
    }

    private static function recipients(array $input): array
    {
        $list=[];
        foreach(['to','cc','bcc'] as $kind){
            $items=$input[$kind]??[];
            if(!is_array($items)||!array_is_list($items)||count($items)>25)throw new InvalidArgumentException('Lista de destinatarios inválida.');
            foreach($items as $mailbox)if(!is_string($mailbox)||!filter_var($mailbox,FILTER_VALIDATE_EMAIL))
                throw new InvalidArgumentException('Dirección de destinatario inválida.');
            $list[$kind]=array_values(array_unique($items));
        }
        if(!$list['to']||count(array_merge(...array_values($list)))>25)throw new InvalidArgumentException('Indique de 1 a 25 destinatarios.');
        return $list;
    }

    private static function attachments(array $input): array
    {
        $files=$input['attachments']??[];
        if(!is_array($files)||!array_is_list($files)||count($files)>5)throw new InvalidArgumentException('Adjuntos inválidos.');
        $total=0;
        $list=[];
        $types=['pdf'=>'application/pdf','png'=>'image/png','jpg'=>'image/jpeg','txt'=>'text/plain'];
        foreach($files as $file){
            $name=$file['name']??null;
            $base64=$file['content_base64']??null;
            if(!is_string($name)||!preg_match('/^[A-Za-z0-9 _-]{1,96}[.](pdf|png|jpg|txt)$/D',$name,$ext)||!is_string($base64))
                throw new InvalidArgumentException('Nombre o formato de adjunto inválido.');
            $bytes=base64_decode($base64,true);
            $mime=$types[$ext[1]];
            if(!$bytes||($total+=strlen($bytes))>1500000||(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$mime)
                throw new InvalidArgumentException('Tipo real o tamaño de adjunto inválido (máximo 1.5 MB en total).');
            $list[]=['name'=>$name,'mime'=>$mime,'base64'=>base64_encode($bytes)];
        }
        return $list;
    }

    public function enqueue(array $input,string $key,array $credential): array
    {
        $id=$this->receipt($key);
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));
        $this->db->beginTransaction();
        try {
            if(!ApiIntegration::lockActiveCredential($this->db,$this->tenant,$credential))throw new DomainException('Credencial ya no autorizada.');
            if($previous=$this->status($id)){
                $q=$this->db->prepare('SELECT request_hash FROM email_api_requests WHERE tenant_id=? AND integration_id=? AND environment=? AND request_id=?');
                $q->execute([$this->tenant,$this->integration,$this->environment,$id]);
                if(!hash_equals($q->fetchColumn(),$hash))throw new LogicException('La clave de idempotencia ya representa otro contenido.');
                $this->db->commit();
                return $previous;
            }
            $purpose=is_string($input['purpose']??null)?$input['purpose']:'';
            $identities=array_column($this->identities($purpose),null,'identity_id');
            $identity=$input['identity_id']??null;
            if($identity===null)foreach($identities as $candidate)if($candidate['default']){$identity=$candidate['identity_id'];break;}
            if(!is_string($identity)||!isset($identities[$identity])||isset($input['from']))throw new DomainException('Remitente no autorizado.');
            $reply=$input['reply_to']??null;
            if($reply!==null&&(!is_string($reply)||!in_array($reply,array_column($identities,'mailbox'),true)))
                throw new DomainException('Reply-To no autorizado.');
            $q=$this->db->prepare('SELECT COUNT(*) FROM email_api_requests WHERE tenant_id=? AND integration_id=? AND environment=?
                AND created_at>=UTC_DATE()');
            $q->execute([$this->tenant,$this->integration,$this->environment]);
            if((int)$q->fetchColumn()>=500)throw new OverflowException('Cuota diaria de correo alcanzada.');
            $payload=$this->message($input)+self::recipients($input)+['attachments'=>self::attachments($input),'reply_to'=>$reply];
            $sealed=ZynkoSecrets::seal(json_encode($payload,JSON_THROW_ON_ERROR),$this->env,'mail');
            $q=$this->db->prepare('INSERT INTO email_api_requests(tenant_id,integration_id,environment,request_id,request_hash,identity_id,purpose,
                payload,available_at,expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()+INTERVAL 24 HOUR,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
            $q->execute([$this->tenant,$this->integration,$this->environment,$id,$hash,$identity,$purpose,$sealed]);
            self::observe($this->db,(int)$this->db->lastInsertId());
            $this->db->commit();
            return $this->status($id);
        } catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    private static function observe(PDO $db,int $id,?string $evidence=null): void
    {
        $db->prepare('INSERT INTO email_api_events(request_row_id,state,occurred_at,evidence_ciphertext)
            SELECT id,state,UTC_TIMESTAMP(6),? FROM email_api_requests WHERE id=?')->execute([$evidence,$id]);
    }

    public function reconcile(string $id,array $input,array $credential): ?array
    {
        $decision=$input['decision']??'';
        $evidence=$input['evidence']??null;
        if(!in_array($decision,['accepted','retry'],true)||!is_string($evidence)||strlen(trim($evidence))<8||strlen($evidence)>500)
            throw new InvalidArgumentException('Se requiere decisión y referencia de la evidencia del proveedor.');
        $this->db->beginTransaction();
        try {
            if(!ApiIntegration::lockActiveCredential($this->db,$this->tenant,$credential))throw new DomainException('Credencial ya no autorizada.');
            $q=$this->db->prepare("SELECT id FROM email_api_requests WHERE tenant_id=? AND integration_id=? AND environment=? AND request_id=? FOR UPDATE");
            $q->execute([$this->tenant,$this->integration,$this->environment,$id]);
            $row=(int)$q->fetchColumn();
            $q=$this->db->prepare("UPDATE email_api_requests SET state=?,available_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP()
                WHERE id=? AND state='uncertain' AND (?='accepted' OR (payload IS NOT NULL AND expires_at>UTC_TIMESTAMP() AND attempts<3))");
            $q->execute([$decision==='accepted'?'accepted':'queued',$row,$decision]);
            if(!$q->rowCount())throw new LogicException('La solicitud ya fue conciliada o no puede reenviarse.');
            self::observe($this->db,$row,ZynkoSecrets::seal($evidence,$this->env,'mail'));
            $this->db->commit();
            return $this->status($id);
        }catch(Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }

    public static function work(PDO $db,array $env,callable $send): void
    {
        if(!(int)$db->query("SELECT GET_LOCK(CONCAT('zynko.email.',SHA1(DATABASE())),0)")->fetchColumn())return;
        try {
            $db->beginTransaction();
            foreach(['sending'=>'uncertain','queued'=>'expired'] as $from=>$to){
                $filter=$from==='queued'?' AND expires_at<=UTC_TIMESTAMP()':'';
                $stale=$db->prepare('SELECT id FROM email_api_requests WHERE state=?'.$filter.' FOR UPDATE');
                $stale->execute([$from]);
                $update=$db->prepare('UPDATE email_api_requests SET state=?,updated_at=UTC_TIMESTAMP() WHERE id=?');
                foreach($stale->fetchAll(PDO::FETCH_COLUMN) as $id){
                    $update->execute([$to,$id]);
                    self::observe($db,(int)$id);
                }
            }
            $db->commit();
            $db->exec("UPDATE email_api_requests SET payload=NULL WHERE payload IS NOT NULL AND (expires_at<=UTC_TIMESTAMP() OR state IN ('accepted','failed'))");
            $due=$db->query("SELECT * FROM email_api_requests WHERE state='queued' AND available_at<=UTC_TIMESTAMP() AND expires_at>UTC_TIMESTAMP() ORDER BY id LIMIT 5");
            foreach($due->fetchAll(PDO::FETCH_ASSOC) as $row){
                $claim=$db->prepare("UPDATE email_api_requests SET state='sending',attempts=attempts+1,updated_at=UTC_TIMESTAMP() WHERE id=? AND state='queued'");
                $claim->execute([$row['id']]);
                if(!$claim->rowCount())continue;
                $state='failed';
                try {
                    $tenant=(int)$row['tenant_id'];$integration=(int)$row['integration_id'];
                    $keys=$db->prepare("SELECT k.scopes_json FROM api_keys k JOIN api_client_policies p ON p.api_key_id=k.id AND p.tenant_id=k.tenant_id
                        JOIN tenants t ON t.id=k.tenant_id WHERE k.tenant_id=? AND COALESCE(k.integration_id,k.id)=?
                        AND k.channel_id IS NULL AND k.revoked_at IS NULL AND (k.expires_at IS NULL OR k.expires_at>NOW())
                        AND p.active=1 AND t.status NOT IN ('suspended','closed')");
                    $keys->execute([$tenant,$integration]);
                    $permitted=false;
                    foreach($keys->fetchAll(PDO::FETCH_COLUMN) as $scopes){
                        $scopes=json_decode($scopes,true,512,JSON_THROW_ON_ERROR);
                        if(in_array('email:send',$scopes,true)&&in_array('email:'.$row['environment'],$scopes,true))$permitted=true;
                    }
                    $plan=zynkoPlanContext($db,$tenant,false);
                    if(!$permitted||!zynkoPlanAllowsModule($plan,'email')||!zynkoPlanAllowsModule($plan,'api'))throw new DomainException();
                    $center=new MailCenter($db,$tenant);
                    [$transport,$from]=$center->emailTransport($integration,$row['environment'],$row['purpose'],$row['identity_id']);
                    $payload=json_decode(ZynkoSecrets::open($row['payload'],$env,'mail'),true,512,JSON_THROW_ON_ERROR);
                    if($payload['reply_to']!==null&&!in_array($payload['reply_to'],array_column($center->emailIdentities($integration,$row['environment'],$row['purpose']),'mailbox'),true))
                        throw new DomainException();
                    $payload['request_id']=$row['request_id'];
                    $state='uncertain';
                    $result=$send($tenant,$transport,$from,$payload);
                    if(in_array($result,['accepted','failed','uncertain'],true))$state=$result;
                    if($result==='retry')$state=(int)$row['attempts']<2?'queued':'failed';
                }catch(Throwable $error){
                    error_log('ZYNKO Email API worker: '.get_class($error));
                }
                $db->beginTransaction();
                $finish=$db->prepare("UPDATE email_api_requests SET state=?,available_at=UTC_TIMESTAMP()+INTERVAL 5 MINUTE,
                    updated_at=UTC_TIMESTAMP(),payload=IF(? IN ('accepted','failed'),NULL,payload) WHERE id=? AND state='sending'");
                $finish->execute([$state,$state,$row['id']]);
                if($finish->rowCount())self::observe($db,(int)$row['id']);
                $db->commit();
            }
        }finally{if($db->inTransaction())$db->rollBack();$db->query("SELECT RELEASE_LOCK(CONCAT('zynko.email.',SHA1(DATABASE())))");}
    }
}
