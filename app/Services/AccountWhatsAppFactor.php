<?php
declare(strict_types=1);

require_once __DIR__.'/AccountSecurity.php';
require_once __DIR__.'/../Support/Plan.php';
require_once __DIR__.'/../Support/ChannelSecurity.php';

final class AccountWhatsAppFactor
{
    public const TTL = 300;
    public const COOLDOWN = 60;
    public const PROVIDER_UNAVAILABLE = 'WhatsApp no está disponible. Usa un método autorizado.';
    public const WRONG_CODE = 'El código es incorrecto, venció o ya fue utilizado.';

    public function __construct(
        private PDO $db, private AccountSecurity $security, private array $env,
        private Closure $dispatch
    ) {}

    public function configuration(int $tenant, string $role): ?array
    {
        $grant=json_decode((string)($this->env['ZYNKO_WHATSAPP_2FA_'.$tenant]??''),true);
        if(!is_array($grant)||!is_array($grant['roles']??null)||!in_array($role,$grant['roles'],true)
            ||!preg_match('/^[a-f0-9]{64}$/iD',(string)($this->env['ZYNKO_TOTP_KEY']??''))
            ||!preg_match('/^[0-9]{1,30}$/D',(string)($grant['template']??''))
            ||!preg_match('/^[a-z0-9_]{1,128}$/D',(string)($grant['name']??''))
            ||!zynkoPlanAllowsChannel(zynkoPlanContext($this->db,$tenant),'whatsapp'))return null;
        $query=$this->db->prepare("SELECT ch.* FROM channels ch JOIN tenants t ON t.id=ch.tenant_id
            WHERE t.id=? AND t.uuid=? AND t.status IN ('active','trial') AND ch.id=? AND ch.type='whatsapp'
            AND ch.status='connected' AND ch.token_ciphertext<>'' AND (ch.token_expires_at IS NULL OR ch.token_expires_at>UTC_TIMESTAMP())");
        $query->execute([$tenant,(string)($grant['company']??''),(int)($grant['channel']??0)]);
        $channel=$query->fetch(PDO::FETCH_ASSOC);
        if(!$channel||ChannelSecurity::mode($channel)!=='meta_cloud'||!preg_match('/^[0-9]{5,30}$/D',ChannelSecurity::asset($channel)))return null;
        try {
            if(ChannelSecurity::secret($channel['token_ciphertext'],$this->env)==='')return null;
        }catch(Throwable){return null;}
        return ['channel'=>$channel,'template'=>(string)$grant['template'],'name'=>$grant['name']];
    }

    private function membership(int $tenant,int $user,string $role): bool
    {
        $query=$this->db->prepare("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id AND u.status='active'
            WHERE tu.tenant_id=? AND tu.user_id=? AND tu.role_code=?");
        $query->execute([$tenant,$user,$role]);
        return (bool)$query->fetchColumn();
    }

    public function profile(int $tenant,int $user): array
    {
        $query=$this->db->prepare('SELECT preferred,phone_envelope FROM account_whatsapp_methods WHERE tenant_id=? AND user_id=?');
        $query->execute([$tenant,$user]);
        return $query->fetch(PDO::FETCH_ASSOC)?:['preferred'=>'totp','phone_envelope'=>null];
    }

    public function phone(int $tenant,int $user,?string $envelope): ?string
    {
        if(!$envelope)return null;
        try{$plain=$this->security->decrypt($envelope,$user);}catch(Throwable){return null;}
        $prefix="whatsapp-2fa:$tenant:";
        return str_starts_with($plain,$prefix)?substr($plain,strlen($prefix)):null;
    }

    public static function mask(?string $phone): string
    {
        return $phone?'•••• '.substr($phone,-4):'';
    }

    public function manage(int $tenant,int $user,string $preferred,bool $remove=false): void
    {
        if(!in_array($preferred,['totp','google','microsoft','whatsapp'],true))
            throw new RuntimeException('Método no disponible.');
        if($remove){
            $query=$this->db->prepare("UPDATE account_whatsapp_methods SET phone_envelope=NULL,preferred=IF(preferred='whatsapp','totp',preferred) WHERE tenant_id=? AND user_id=?");
            $query->execute([$tenant,$user]);
            return;
        }
        if($preferred==='whatsapp'){
            $query=$this->db->prepare("UPDATE account_whatsapp_methods SET preferred='whatsapp' WHERE tenant_id=? AND user_id=? AND phone_envelope IS NOT NULL");
            $query->execute([$tenant,$user]);
        }else{
            $query=$this->db->prepare('INSERT INTO account_whatsapp_methods(tenant_id,user_id,preferred) VALUES(?,?,?) ON DUPLICATE KEY UPDATE preferred=VALUES(preferred)');
            $query->execute([$tenant,$user,$preferred]);
        }
    }

    public function issue(int $tenant,int $user,string $role,string $purpose,string $binding,string $ip,?string $requested=null,?int $now=null): string
    {
        $now??=time();
        $ready=$this->configuration($tenant,$role);
        if(!$ready||!$this->security->hasAuthenticator($user)||!$this->membership($tenant,$user,$role))
            throw new RuntimeException(self::PROVIDER_UNAVAILABLE);
        if(!in_array($purpose,['setup','login'],true))throw new InvalidArgumentException('Invalid OTP purpose.');
        $phone=trim($requested??'');
        if($purpose==='setup'&&!preg_match('/^\+?[1-9][0-9]{6,14}$/D',$phone))
            throw new RuntimeException('Introduce un número internacional válido.');
        $phone=ltrim($phone,'+');
        if(!$this->security->allowAttempt('wa-otp-issue-account',(string)$user,5,$now)
            ||!$this->security->allowAttempt('wa-otp-issue-ip',$ip,30,$now)
            ||!$this->security->allowAttempt('wa-otp-issue-session',$binding,5,$now))
            throw new RuntimeException('Demasiados intentos. Inténtalo más tarde.');
        $bindingHash=hash('sha256',$binding);
        $sessionKey=[$tenant,$user,$purpose];
        $this->db->beginTransaction();
        try {
            $query=$this->db->prepare('INSERT INTO account_whatsapp_challenges(tenant_id,user_id,purpose) VALUES(?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)');
            $query->execute($sessionKey);
            $row=$this->lock($sessionKey);
            if((int)$row['resend_after']>$now)throw new RuntimeException('Espera 60 segundos entre solicitudes.');
            $envelope=$purpose==='setup'
                ?$this->security->encrypt("whatsapp-2fa:$tenant:$phone",$user)
                :$this->profile($tenant,$user)['phone_envelope'];
            $phone=$this->phone($tenant,$user,$envelope);
            if(!$phone)throw new RuntimeException(self::PROVIDER_UNAVAILABLE);
            $nonce=bin2hex(random_bytes(16));
            do{
                $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
                $repeated=$row['digest']!==null&&hash_equals($row['digest'],
                    $this->digest($sessionKey,$row['binding_hash'],$row['nonce'],$code));
            }while($repeated);
            $expiry=$now+self::TTL;
            $query=$this->db->prepare("UPDATE account_whatsapp_challenges SET binding_hash=?,nonce=?,digest=?,target_envelope=?,
                expires_at=?,resend_after=?,attempts=0,state='sending' WHERE tenant_id=? AND user_id=? AND purpose=?");
            $query->execute([$bindingHash,$nonce,$this->digest($sessionKey,$bindingHash,$nonce,$code),$envelope,$expiry,$now+self::COOLDOWN,...$sessionKey]);
            $this->db->commit();
        }catch(Throwable $error){$this->db->rollBack();throw $error;}
        try {
            ($this->dispatch)($ready['channel'],$ready['template'],$ready['name'],$phone,$code);
            $query=$this->db->prepare("UPDATE account_whatsapp_challenges SET state='accepted' WHERE tenant_id=? AND user_id=? AND purpose=? AND nonce=? AND state='sending'");
            $query->execute([...$sessionKey,$nonce]);
            if($query->rowCount()!==1)throw new RuntimeException(self::PROVIDER_UNAVAILABLE);
        }catch(Throwable){
            $query=$this->db->prepare("UPDATE account_whatsapp_challenges SET state='failed',digest=NULL,target_envelope=NULL WHERE tenant_id=? AND user_id=? AND purpose=? AND nonce=?");
            $query->execute([...$sessionKey,$nonce]);
            throw new RuntimeException(self::PROVIDER_UNAVAILABLE);
        }
        return self::mask($phone);
    }

    public function consume(int $tenant,int $user,string $role,string $purpose,string $binding,string $ip,#[\SensitiveParameter] string $code,?int $now=null): bool
    {
        $now??=time();
        if(!$this->configuration($tenant,$role)||!$this->security->hasAuthenticator($user)||!$this->membership($tenant,$user,$role)
            ||!$this->security->allowAttempt('wa-otp-verify-account',(string)$user,8,$now)
            ||!$this->security->allowAttempt('wa-otp-verify-ip',$ip,40,$now)
            ||!$this->security->allowAttempt('wa-otp-verify-session',$binding,5,$now))return false;
        $key=[$tenant,$user,$purpose];
        $bindingHash=hash('sha256',$binding);
        $this->db->beginTransaction();
        try {
            $row=$this->lock($key);
            if(!$row||$row['state']!=='accepted'||(int)$row['expires_at']<=$now
                ||!hash_equals($row['binding_hash'],$bindingHash)||(int)$row['attempts']>=5){$this->db->commit();return false;}
            $profile=$this->db->prepare('SELECT phone_envelope FROM account_whatsapp_methods WHERE tenant_id=? AND user_id=? FOR UPDATE');
            $profile->execute([$tenant,$user]);
            $registered=$profile->fetchColumn();
            $valid=preg_match('/^[0-9]{6}$/D',$code)
                &&hash_equals($row['digest'],$this->digest($key,$bindingHash,$row['nonce'],$code))
                &&($purpose==='setup'||$registered===$row['target_envelope']);
            $query=$this->db->prepare('UPDATE account_whatsapp_challenges SET attempts=attempts+1 WHERE tenant_id=? AND user_id=? AND purpose=?');
            $query->execute($key);
            if($valid||((int)$row['attempts']+1)>=5){
                $query=$this->db->prepare("UPDATE account_whatsapp_challenges SET state=?,digest=NULL,target_envelope=NULL WHERE tenant_id=? AND user_id=? AND purpose=?");
                $query->execute([$valid?'used':'failed',...$key]);
            }
            if($valid&&$purpose==='setup'){
                $query=$this->db->prepare("INSERT INTO account_whatsapp_methods(tenant_id,user_id,phone_envelope) VALUES(?,?,?) ON DUPLICATE KEY UPDATE phone_envelope=VALUES(phone_envelope)");
                $query->execute([$tenant,$user,$row['target_envelope']]);
            }
            $this->db->commit();
            return (bool)$valid;
        }catch(Throwable $error){$this->db->rollBack();throw $error;}
    }

    public function invalidate(int $tenant,int $user,string $purpose,string $binding): void
    {
        $query=$this->db->prepare("UPDATE account_whatsapp_challenges SET state='failed',digest=NULL,target_envelope=NULL
            WHERE tenant_id=? AND user_id=? AND purpose=? AND binding_hash=? AND state IN ('sending','accepted')");
        $query->execute([$tenant,$user,$purpose,hash('sha256',$binding)]);
    }

    public function waitSeconds(int $tenant,int $user,string $purpose): int
    {
        $query=$this->db->prepare('SELECT resend_after FROM account_whatsapp_challenges WHERE tenant_id=? AND user_id=? AND purpose=?');
        $query->execute([$tenant,$user,$purpose]);
        return max(0,(int)$query->fetchColumn()-time());
    }

    private function lock(array $key): array|false
    {
        $query=$this->db->prepare('SELECT * FROM account_whatsapp_challenges WHERE tenant_id=? AND user_id=? AND purpose=? FOR UPDATE');
        $query->execute($key);
        return $query->fetch(PDO::FETCH_ASSOC);
    }

    private function digest(array $key,string $binding,string $nonce,#[\SensitiveParameter] string $code): string
    {
        $macKey=hash_hkdf('sha256',hex2bin($this->env['ZYNKO_TOTP_KEY']),32,'zynko:whatsapp:otp:v1');
        return hash_hmac('sha256',implode(':',[...$key,$binding,$nonce,$code]),$macKey,true);
    }

    public static function clean(PDO $db,?int $now=null): void
    {
        $now??=time();
        foreach([
            ['DELETE FROM account_whatsapp_challenges WHERE expires_at<=? AND resend_after<=? ORDER BY expires_at LIMIT 500',[$now,$now]],
            ['DELETE FROM account_auth_attempts WHERE window_number<? ORDER BY window_number LIMIT 500',[intdiv($now-86400,300)]],
        ] as [$sql,$args])$db->prepare($sql)->execute($args);
    }
}
