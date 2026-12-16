<?php
declare(strict_types=1);
require_once __DIR__ . '/Environment.php';

require_once __DIR__.'/../Services/AccountSecurity.php';
require_once __DIR__.'/../Services/AccountWhatsAppFactor.php';

function zynkoAccountWhatsApp(): AccountWhatsAppFactor
{
    static $factor;
    $root=$GLOBALS['root'];
    return $factor??=new AccountWhatsAppFactor(appDb(),zynkoAccountSecurity(),envConfig(zynkoEnvFile($root)),
        static function(array $channel,string $template,string $name,string $phone,#[\SensitiveParameter] string $code)use($root):void{
            require_once $root.'/app/Services/ChannelProviderGateway.php';
            (new ChannelProviderGateway(appDb(),$root))->sendAccountAuthentication($channel,$template,$name,$phone,$code);
        });
}

function zynkoHasRecoveryCodes(int $user): bool
{
    $query=appDb()->prepare('SELECT 1 FROM account_recovery_codes WHERE user_id=? AND consumed_at IS NULL LIMIT 1');
    $query->execute([$user]);
    return (bool)$query->fetchColumn();
}

function zynkoAccountSecurity(): AccountSecurity
{
    static $security;
    global $root;
    $env = envConfig(zynkoEnvFile($root));
    return $security ??= new AccountSecurity(appDb(), (string)($env['ZYNKO_TOTP_KEY'] ?? ''), (string)($env['ZYNKO_TOTP_PREVIOUS_KEY'] ?? ''));
}

function zynkoSecurityLibraries(): void
{
    $file = dirname(__DIR__, 2).'/vendor/autoload.php';
    if (!is_file($file)) throw new RuntimeException('La verificación en dos pasos no está disponible. Contacta al administrador.');
    require_once $file;
}

function zynkoSecurityEvent(?int $user, ?int $tenant, string $event, string $outcome): void
{
    try {
        appDb()->prepare('INSERT INTO account_security_events(user_id,tenant_id,event,outcome,ip_address,user_agent) VALUES(?,?,?,?,?,?)')
            ->execute([$user, $tenant, $event, $outcome, mb_substr((string)($_SERVER['REMOTE_ADDR']??''),0,45), mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]);
    } catch (Throwable $e) {
        error_log('ZYNKO: no se pudo registrar un evento de seguridad.');
    }
}

function zynkoLoginUser(string $email): array|false
{
    $query = appDb()->prepare("SELECT u.id,u.name,u.email,u.avatar_path,u.password_hash,u.locale,tu.tenant_id,tu.role_code,t.name company,t.status tenant_status FROM users u JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id WHERE u.email=? AND u.status='active' ORDER BY tu.is_owner DESC,tu.tenant_id LIMIT 1");
    $query->execute([$email]);
    return $query->fetch();
}

function zynkoUpdateLegacyPassword(array $user, ?string $newHash): void
{
    if ($newHash === null) return;
    $rehash=appDb()->prepare('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?');
    $rehash->execute([$newHash,$user['id'],$user['password_hash']]);
    if ($rehash->rowCount()!==1) throw new RuntimeException('Vuelve a ingresar tu contraseña.');
}

function zynkoSecurityPending(array $user, string $kind, bool $remember, string $redirect, int $sessionId = 0): void
{
    session_regenerate_id(true);
    unset($_SESSION['user'], $_SESSION['zynko_session_row_id'], $_SESSION['auth_csrf'], $_SESSION['zynko_factor_user'], $_SESSION['zynko_security_recent'], $_SESSION['zynko_platform_context']);
    $_SESSION['zynko_pending_login'] = [
        'user_id'=>(int)$user['id'], 'tenant_id'=>(int)$user['tenant_id'], 'email'=>$user['email'],
        'password_revision'=>isset($user['password_hash'])?hash('sha256',$user['password_hash']):null, 'kind'=>$kind, 'remember'=>$remember, 'redirect'=>$redirect, 'session_id'=>$sessionId,
        'expires'=>time()+300, 'attempts'=>0
    ];
    if ($kind === 'enroll') {
        zynkoSecurityLibraries();
        $_SESSION['zynko_pending_login']['envelope'] = zynkoAccountSecurity()->encrypt(AccountSecurity::authenticator()->getSecret(), (int)$user['id']);
    }else{
        $factor=zynkoAccountWhatsApp();
        $tenant=(int)$user['tenant_id'];$id=(int)$user['id'];
        $profile=$factor->profile($tenant,$id);
        $phone=$factor->phone($tenant,$id,$profile['phone_envelope']);
        $_SESSION['zynko_pending_login']['factor_binding']=bin2hex(random_bytes(32));
        $_SESSION['zynko_pending_login']['factor_mode']=$profile['preferred']==='whatsapp'&&$phone&&$factor->configuration($tenant,$user['role_code'])?'whatsapp':'totp';
    }
}

function zynkoRecognizedBrowser(PDO $db,int $userId,bool $touch=false):bool
{
    $value=(string)($_COOKIE['zynko_device']??'');
    if(!preg_match('/^[a-f0-9]{64}$/D',$value))return false;
    try{
        $hash=hash('sha256',$value);
        $query=$db->prepare('SELECT 1 FROM account_recognized_devices WHERE user_id=? AND token_hash=? AND expires_at>UTC_TIMESTAMP()');
        $query->execute([$userId,$hash]);
        if(!$query->fetchColumn())return false;
        if($touch)$db->prepare('UPDATE account_recognized_devices SET last_seen_at=UTC_TIMESTAMP() WHERE user_id=? AND token_hash=?')->execute([$userId,$hash]);
        return true;
    }catch(Throwable $error){
        error_log('ZYNKO recognized device: '.get_class($error));
        return false;
    }
}

function zynkoSetRecognizedBrowser(PDO $db,int $userId,bool $remember):void
{
    global $root;
    $https=!empty($GLOBALS['secureSessionTransport']);
    $local=(envConfig(zynkoEnvFile($root))['APP_ENV']??'')==='local'
        &&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
    if(!$https&&!$local)throw new RuntimeException('Usa HTTPS para administrar dispositivos reconocidos.');
    $token=(string)($_COOKIE['zynko_device']??'');
    $db->beginTransaction();
    try{
        $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$userId]);
        if($remember){
            $db->prepare('DELETE FROM account_recognized_devices WHERE user_id=? AND (expires_at<=UTC_TIMESTAMP() OR token_hash=?)')
                ->execute([$userId,hash('sha256',$token)]);
            $count=$db->prepare('SELECT COUNT(*) FROM account_recognized_devices WHERE user_id=?');
            $count->execute([$userId]);
            if((int)$count->fetchColumn()>=15)throw new RuntimeException('Olvida los dispositivos anteriores antes de reconocer otro.');
            $token=bin2hex(random_bytes(32));
            $db->prepare('INSERT INTO account_recognized_devices(user_id,token_hash,created_at,last_seen_at,expires_at) VALUES(?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),UTC_TIMESTAMP()+INTERVAL 30 DAY)')
                ->execute([$userId,hash('sha256',$token)]);
        }else{
            $db->prepare('DELETE FROM account_recognized_devices WHERE user_id=?')->execute([$userId]);
            $token='';
        }
        $db->commit();
    }catch(Throwable $error){$db->rollBack();throw $error;}
    setcookie('zynko_device',$token,['expires'=>$remember?time()+30*86400:time()-3600,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
}

function zynkoFinishAccountLogin(array $user, bool $remember, string $redirect, bool $verified, int $restoredId = 0, bool $navigate = true): void
{
    $db=appDb();
    $userId=(int)$user['id'];
    $tenantId=(int)$user['tenant_id'];
    $token=bin2hex(random_bytes(32));
    $hash=hash('sha256',$token);
    $cookie=['path'=>'/','secure'=>!empty($GLOBALS['secureSessionTransport']),'httponly'=>true,'samesite'=>'Lax'];
    if ($restoredId) {
        $raw=(string)($_COOKIE['zynko_remember']??'');
        [$id,$oldToken]=array_pad(explode('.',$raw,2),2,'');
        if ((string)$restoredId!==$id || $oldToken==='') throw new RuntimeException('La sesión recordada ya no está disponible.');
        $query=$db->prepare('UPDATE user_sessions SET token_hash=? WHERE id=? AND user_id=? AND token_hash=? AND revoked_at IS NULL AND expires_at>NOW() AND remember_me=1');
        $query->execute([$hash,$restoredId,$userId,hash('sha256',$oldToken)]);
        if ($query->rowCount()!==1) throw new RuntimeException('La sesión recordada ya no está disponible.');
        $query=$db->prepare('SELECT UNIX_TIMESTAMP(created_at) AS started,UNIX_TIMESTAMP(expires_at) AS expires FROM user_sessions WHERE id=? AND user_id=?');
        $query->execute([$restoredId,$userId]);
        $session=$query->fetch(PDO::FETCH_ASSOC);
        if (!$session) throw new RuntimeException('La sesión recordada ya no está disponible.');
        $sid=$restoredId;
        $started=(int)$session['started'];
        $expires=(int)$session['expires'];
    } else {
        $started=time();
        $expires=$started+43200;
        $query=$db->prepare('INSERT INTO user_sessions(user_id,token_hash,remember_me,ip_address,user_agent,expires_at) VALUES(?,?,?,?,?,FROM_UNIXTIME(?))');
        $query->execute([$userId,$hash,(int)$remember,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500),$expires]);
        $sid=(int)$db->lastInsertId();
        $db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$userId]);
    }
    session_regenerate_id(true);
    unset($_SESSION['auth_csrf'],$_SESSION['zynko_pending_login'],$_SESSION['zynko_platform_context'],$_SESSION['zynko_security_recent'],$_SESSION['install_owner_email'],$_SESSION['registration_login_email'],$_SESSION['zynko_factor_user']);
    $_SESSION['user']=['id'=>$userId,'name'=>$user['name'],'email'=>$user['email'],'avatar_path'=>$user['avatar_path']??null,'tenant_id'=>$tenantId,'company'=>$user['company'],'role'=>$user['role_code'],'locale'=>$user['locale']];
    $_SESSION['zynko_session_row_id']=$sid;
    $_SESSION['zynko_login_at']=$started;
    $_SESSION['zynko_last_activity']=time();
    zynkoRecordSessionActivity($db,$sid,$userId);
    if ($verified) $_SESSION['zynko_factor_user']=$userId;
    setcookie('zynko_remember',$remember?$sid.'.'.$token:'',$cookie+['expires'=>$remember?$expires:time()-3600]);
    setcookie('zynko_login_email',$remember?$user['email']:'',$cookie+['expires'=>$remember?time()+31536000:time()-3600]);
    zynkoSecurityEvent($userId,$tenantId,$restoredId?'remember_login':'login','success');
    if($verified&&zynkoRecognizedBrowser($db,$userId,true))zynkoSecurityEvent($userId,$tenantId,'login_recognized_device','success');
    if (!$restoredId) zynkoNotifyLogin($user,$sid);
    if (!$navigate) return;
    $allowed=['dashboard','inbox','channels','webchat','users','chatbot','integrations','billing','email','settings','security','incidents'];
    header('Location: ?page='.(in_array($redirect,$allowed,true)?$redirect:'dashboard'));
    exit;
}

function zynkoHandleAccountLogin(): void
{
    global $root,$loginError;
    $action=$_POST['action']??'';
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && in_array($action,['login','security_challenge','security_cancel_challenge','security_factor_select','security_whatsapp_send'],true)) {
        try {
            assertAuthCsrf();
            $security=zynkoAccountSecurity();
            if ($action==='security_cancel_challenge') {
                $pending=$_SESSION['zynko_pending_login']??[];
                if(isset($pending['factor_binding']))zynkoAccountWhatsApp()->invalidate($pending['tenant_id'],$pending['user_id'],'login',$pending['factor_binding']);
                zynkoClearAuthentication(false);
                header('Location: ?page=login');
                exit;
            }
            if ($action==='login') {
                $email=mb_strtolower(trim((string)($_POST['email']??'')));
                $password=(string)($_POST['password']??'');
                $ip=(string)($_SERVER['REMOTE_ADDR']??'');
                if (!$security->allowAttempt('login-account',$email,12) || !$security->allowAttempt('login-ip',$ip,50)) throw new RuntimeException('Demasiados intentos. Inténtalo más tarde.');
                $user=zynkoLoginUser($email);
                // Perform password work even when no account matched. This checksum is a public timing placeholder.
                $dummyHash='$argon2id$v=19$m=65536,t=4,p=1$bzVML0VYSUF0WUozRkxHSg$F82nRivBHdGqoughN68ZqR6gBe+hE3fNkHyHkpXlmd0';
                $passwordAccepted=password_verify($password,$user['password_hash']??$dummyHash);
                if (!$user || !$passwordAccepted || in_array($user['tenant_status'],['suspended','closed'],true)) {
                    zynkoSecurityEvent(isset($user['id'])?(int)$user['id']:null,isset($user['tenant_id'])?(int)$user['tenant_id']:null,'login','failed');
                    throw new RuntimeException('Correo o contraseña incorrectos.');
                }
                $newHash=ZynkoPasswords::upgrade($password,$user['password_hash']);
                $remember=isset($_POST['remember']);
                $redirect=(string)($_POST['redirect']??$_GET['redirect']??'dashboard');
                $hasFactor=$security->hasAuthenticator((int)$user['id']);
                if ($hasFactor || $security->enrollmentPending((int)$user['id']) || $security->requiresEnrollment((int)$user['tenant_id'],$user['role_code'])) {
                    zynkoSecurityPending($user,$hasFactor?'verify':'enroll',$remember,$redirect);
                    $_SESSION['zynko_pending_login']['password_rehash']=$newHash;
                    header('Location: ?page=login');
                    exit;
                }
                zynkoUpdateLegacyPassword($user,$newHash);
                zynkoFinishAccountLogin($user,$remember,$redirect,false);
            }
            $pending=$_SESSION['zynko_pending_login']??null;
            if (!$pending || $pending['expires']<time() || $pending['attempts']>=5) {
                unset($_SESSION['zynko_pending_login']);
                throw new RuntimeException('Vuelve a ingresar tu correo y contraseña.');
            }
            $user=zynkoLoginUser($pending['email']);
            if (!$user || (int)$user['id']!==$pending['user_id'] || (int)$user['tenant_id']!==$pending['tenant_id'] || in_array($user['tenant_status'],['suspended','closed'],true) || ($pending['password_revision']!==null && !hash_equals($pending['password_revision'],hash('sha256',$user['password_hash'])))) {
                unset($_SESSION['zynko_pending_login']);
                throw new RuntimeException('No se puede completar el acceso.');
            }
            $ip=(string)($_SERVER['REMOTE_ADDR']??'');
            $mode=$pending['factor_mode']??'totp';
            $binding=$pending['factor_binding']??'';
            if($action==='security_factor_select'||$action==='security_whatsapp_send'){
                if($pending['kind']!=='verify'||$binding==='')throw new RuntimeException('Método no disponible.');
                $factor=zynkoAccountWhatsApp();
                if($action==='security_factor_select'){
                    $choice=(string)($_POST['factor_method']??'');
                    if(!in_array($choice,['totp','recovery','whatsapp'],true))throw new RuntimeException('Método no disponible.');
                    if($choice==='recovery'&&!zynkoHasRecoveryCodes($pending['user_id']))
                        throw new RuntimeException('Método no disponible.');
                    if($choice==='whatsapp'){
                        $profile=$factor->profile($pending['tenant_id'],$pending['user_id']);
                        if(!$factor->phone($pending['tenant_id'],$pending['user_id'],$profile['phone_envelope'])
                            ||!$factor->configuration($pending['tenant_id'],$user['role_code']))
                            throw new RuntimeException(AccountWhatsAppFactor::PROVIDER_UNAVAILABLE);
                    }
                    if($mode==='whatsapp'&&$choice!=='whatsapp'){
                        $factor->invalidate($pending['tenant_id'],$pending['user_id'],'login',$binding);
                        unset($_SESSION['zynko_pending_login']['whatsapp_mask']);
                    }
                    $_SESSION['zynko_pending_login']['factor_mode']=$choice;
                }else{
                    if($mode!=='whatsapp')throw new RuntimeException('Método no disponible.');
                    try{
                        $mask=$factor->issue($pending['tenant_id'],$pending['user_id'],$user['role_code'],'login',$binding,$ip);
                        $_SESSION['zynko_pending_login']['whatsapp_mask']=$mask;
                        zynkoSecurityEvent($pending['user_id'],$pending['tenant_id'],'whatsapp_otp_request','accepted');
                    }catch(Throwable $error){
                        if($error->getMessage()===AccountWhatsAppFactor::PROVIDER_UNAVAILABLE)
                            unset($_SESSION['zynko_pending_login']['whatsapp_mask']);
                        zynkoSecurityEvent($pending['user_id'],$pending['tenant_id'],'whatsapp_otp_request','failed');
                        throw $error;
                    }
                }
                header('Location: ?page=login');
                exit;
            }
            $_SESSION['zynko_pending_login']['attempts']++;
            if (!$security->allowAttempt('factor',(string)$pending['user_id'],8)||!$security->allowAttempt('factor-ip',$ip,50))
                throw new RuntimeException('Demasiados intentos. Inténtalo más tarde.');
            zynkoSecurityLibraries();
            $code=(string)($_POST['verification_code']??'');
            if ($pending['kind']==='enroll') {
                $secret=$security->decrypt($pending['envelope'],$pending['user_id']);
                $codes=$security->enroll($pending['user_id'],$secret,$code,time());
                $method=$codes!==null?'enrolled':null;
                if ($codes!==null) {
                    appDb()->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$pending['user_id']]);
                    $_SESSION['zynko_new_recovery_codes']=$codes;
                }
            } elseif($mode==='whatsapp'){
                $method=$binding!==''&&zynkoAccountWhatsApp()->consume($pending['tenant_id'],$pending['user_id'],$user['role_code'],'login',$binding,$ip,$code)?'whatsapp':null;
            } else {
                if($mode==='recovery'&&!preg_match('/^[a-f0-9]{32}$/iD',str_replace('-','',trim($code))))
                    throw new RuntimeException(AccountWhatsAppFactor::WRONG_CODE);
                $method=$security->verify($pending['user_id'],$code,time());
            }
            zynkoSecurityEvent($pending['user_id'],$pending['tenant_id'],$method==='recovery'?'recovery_used':($mode==='whatsapp'?'whatsapp_otp_verify':'second_factor'),$method===null?'failed':'success');
            if ($method===null) throw new RuntimeException('El código es incorrecto, venció o ya fue utilizado.');
            if($method==='enrolled'){
                zynkoSecurityEvent($pending['user_id'],$pending['tenant_id'],'security_confirm_setup','success');
                zynkoSecurityNotify($user,'Verificación en dos pasos activada','Se activó un autenticador para tu cuenta ZYNKO.');
            }
            if($method==='recovery')zynkoSecurityNotify($user,'Se utilizó un código de recuperación','Se utilizó un código de recuperación de tu cuenta ZYNKO.');
            zynkoUpdateLegacyPassword($user,$pending['password_rehash']??null);
            zynkoFinishAccountLogin($user,$pending['remember'],$method==='enrolled'?'security':$pending['redirect'],true,(int)$pending['session_id']);
        } catch (Throwable $error) {
            $loginError = $error instanceof RuntimeException && !$error instanceof PDOException ? $error->getMessage() : 'No fue posible iniciar sesión.';
            if ($error instanceof PDOException || $error instanceof Error) error_log('ZYNKO: error interno en autenticación.');
            header('Cache-Control: no-store, private');
            require $root.'/app/Views/login.php';
            exit;
        }
    }
    if (isset($_SESSION['zynko_pending_login']) && $_SESSION['zynko_pending_login']['expires']<time()) unset($_SESSION['zynko_pending_login']);
}

function zynkoHasRecentSecurityProof(): bool
{
    if(zynkoIsImpersonating())return false;
    $proof=$_SESSION['zynko_security_recent']??[];
    return !empty($proof['until'])&&$proof['until']>=time()
        &&$proof['user']===(int)($_SESSION['user']['id']??0)
        &&$proof['tenant']===(int)($_SESSION['user']['tenant_id']??0)
        &&$proof['session']===(int)($_SESSION['zynko_session_row_id']??0);
}

function zynkoSecurityQr(string $secret, string $email): string
{
    zynkoSecurityLibraries();
    $totp=AccountSecurity::authenticator($secret);
    $totp->setIssuer('ZYNKO');
    $totp->setLabel($email);
    $writer=new BaconQrCode\Writer(new BaconQrCode\Renderer\ImageRenderer(new BaconQrCode\Renderer\RendererStyle\RendererStyle(220),new BaconQrCode\Renderer\Image\SvgImageBackEnd()));
    return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($totp->getProvisioningUri()));
}

function zynkoEnforceAccountFactors(): void
{
    $user=$_SESSION['user']??null;
    if (!$user) return;
    $userId=(int)$user['id'];
    $tenantId=(int)$user['tenant_id'];
    $query=appDb()->prepare("SELECT tu.role_code FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id WHERE tu.user_id=? AND tu.tenant_id=? AND u.status='active' AND t.status NOT IN ('closed','suspended')");
    $query->execute([$userId,$tenantId]);
    $role=$query->fetchColumn();
    if ($role===false) zynkoExpireAdminSession();
    $delegation=$_SESSION['zynko_platform_context']??null;
    $sessionUser=$delegation?(int)$delegation['user']['id']:$userId;
    $sid=$delegation?(int)$delegation['session_row_id']:(int)($_SESSION['zynko_session_row_id']??0);
    if($sid>0){
        $query=appDb()->prepare('SELECT 1 FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>NOW()');
        $query->execute([$sid,$sessionUser]);
        if(!$query->fetchColumn())zynkoExpireAdminSession();
    }
    if(($user['role']??'')!==$role){
        session_regenerate_id(true);
        unset($_SESSION['zynko_security_recent']);
    }
    $_SESSION['user']['role']=$role;
    $security=zynkoAccountSecurity();
    $hasFactor=$security->hasAuthenticator($userId);
    if (($hasFactor && (int)($_SESSION['zynko_factor_user']??0)!==$userId) || (!$hasFactor && ($security->enrollmentPending($userId)||$security->requiresEnrollment($tenantId,$role)))) zynkoExpireAdminSession();
}

function zynkoHandleSecuritySettings(): void
{
    global $root,$page,$releaseVersion;
    $user=$_SESSION['user'];
    $id=(int)$user['id'];
    $tenant=(int)$user['tenant_id'];
    $sid=(int)($_SESSION['zynko_session_row_id']??0);
    $action=(string)($_POST['action']??'');
    $security=zynkoAccountSecurity();
    $db=appDb();
    $notice='';
    $securityError='';
    $returnPanel=match($action){
        'security_revoke_session','security_revoke_others'=>'sesiones',
        'security_recognize_device','security_forget_devices'=>'reconocidos',
        'security_whatsapp_begin','security_whatsapp_resend','security_whatsapp_confirm','security_whatsapp_remove','security_whatsapp_cancel','security_factor_preferred'=>'metodos',
        default=>'',
    };
    $json=($_SERVER['HTTP_ACCEPT']??'')==='application/json';
    try {
        assertAuthCsrf();
        if (zynkoIsImpersonating()) throw new RuntimeException('La seguridad de la cuenta se administra en la sesión personal.');
        if (!$security->allowAttempt('settings',(string)$id,10)) throw new RuntimeException('Demasiados intentos. Inténtalo más tarde.');
        if(in_array($action,['security_whatsapp_resend','security_whatsapp_confirm','security_whatsapp_cancel'],true)){
            $factor=zynkoAccountWhatsApp();
            $setup=$_SESSION['zynko_whatsapp_setup']??[];
            $query=$db->prepare('SELECT password_hash FROM users WHERE id=?');
            $query->execute([$id]);
            if(($setup['tenant']??null)!==$tenant||($setup['user']??null)!==$id
                ||($setup['session']??null)!==$sid||($setup['until']??0)<time()
                ||!hash_equals($setup['password_revision'],hash('sha256',(string)$query->fetchColumn()))){
                unset($_SESSION['zynko_whatsapp_setup']);
                throw new RuntimeException('La configuración venció. Iníciala nuevamente.');
            }
            $ip=(string)($_SERVER['REMOTE_ADDR']??'');
            if($action==='security_whatsapp_cancel'){
                $factor->invalidate($tenant,$id,'setup',$setup['binding']);
                unset($_SESSION['zynko_whatsapp_setup']);
                $notice='Configuración cancelada.';
            }elseif($action==='security_whatsapp_resend'){
                $phone=$factor->phone($tenant,$id,$setup['phone_envelope']);
                if(!$phone)throw new RuntimeException(AccountWhatsAppFactor::PROVIDER_UNAVAILABLE);
                $factor->issue($tenant,$id,$user['role'],'setup',$setup['binding'],$ip,$phone);
                $notice='Solicitud de código aceptada por WhatsApp.';
            }else{
                if(!$factor->consume($tenant,$id,$user['role'],'setup',$setup['binding'],$ip,(string)($_POST['verification_code']??'')))
                    throw new RuntimeException(AccountWhatsAppFactor::WRONG_CODE);
                unset($_SESSION['zynko_whatsapp_setup'],$_SESSION['zynko_security_recent']);
                zynkoRevokeOtherAccountSessions($db,$id,$sid);
                session_regenerate_id(true);
                $notice='Número de WhatsApp verificado.';
            }
        }elseif ($action==='security_cancel_setup') {
            unset($_SESSION['zynko_security_setup']);
            $notice='Configuración cancelada.';
        } elseif ($action==='security_confirm_setup') {
            $setup=$_SESSION['zynko_security_setup']??null;
            if (!$setup || $setup['expires']<time() || !$security->allowAttempt('factor',(string)$id,8)) {
                unset($_SESSION['zynko_security_setup']);
                throw new RuntimeException('La configuración venció. Iníciala nuevamente.');
            }
            zynkoSecurityLibraries();
            $newSecret=$security->decrypt($setup['envelope'],$id);
            $verification=(string)($_POST['verification_code']??'');
            $codes=isset($setup['prior_enrollment'])
                ? $security->replaceAuthenticator($id,$newSecret,$verification,time(),$setup['prior_enrollment'])
                : $security->enroll($id,$newSecret,$verification,time());
            if ($codes===null) throw new RuntimeException('El código es incorrecto o la configuración ya se completó.');
            unset($_SESSION['zynko_security_setup']);
            $_SESSION['zynko_new_recovery_codes']=$codes;
            $_SESSION['zynko_factor_user']=$id;
            zynkoRevokeOtherAccountSessions($db,$id,$sid);
            session_regenerate_id(true);
            unset($_SESSION['zynko_security_recent']);
            $notice='Verificación en dos pasos activada.';
        } else {
            $query=$db->prepare('SELECT password_hash FROM users WHERE id=?');
            $query->execute([$id]);
            $hash=(string)$query->fetchColumn();
            if (!password_verify((string)($_POST['current_password']??''),$hash)) throw new RuntimeException('La contraseña actual es incorrecta.');
            $code=(string)($_POST['verification_code']??'');
            switch ($action) {
                case 'security_whatsapp_begin':
                case 'security_whatsapp_remove':
                case 'security_factor_preferred':
                    zynkoSecurityLibraries();
                    if(!$sid||!$security->hasAuthenticator($id)||!preg_match('/^[0-9]{6}$/D',$code)
                        ||!$security->allowAttempt('factor',(string)$id,8)||$security->verify($id,$code,time())!=='totp')
                        throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    $factor=zynkoAccountWhatsApp();
                    if($action==='security_whatsapp_begin'){
                        $phone=trim((string)($_POST['whatsapp_phone']??''));
                        if(($_POST['whatsapp_consent']??'')!=='1')throw new RuntimeException('Autoriza el envío de códigos a tu número de WhatsApp.');
                        $binding=bin2hex(random_bytes(32));
                        $factor->issue($tenant,$id,$user['role'],'setup',$binding,(string)($_SERVER['REMOTE_ADDR']??''),$phone);
                        $phone=ltrim($phone,'+');
                        $_SESSION['zynko_whatsapp_setup']=['binding'=>$binding,'tenant'=>$tenant,'user'=>$id,'session'=>$sid,
                            'password_revision'=>hash('sha256',$hash),'until'=>time()+600,'mask'=>AccountWhatsAppFactor::mask($phone),
                            'phone_envelope'=>$security->encrypt("whatsapp-2fa:$tenant:$phone",$id)];
                        $notice='Solicitud de código aceptada por WhatsApp.';
                    }elseif($action==='security_whatsapp_remove'){
                        $factor->manage($tenant,$id,'totp',true);
                        if(isset($_SESSION['zynko_whatsapp_setup']['binding']))
                            $factor->invalidate($tenant,$id,'setup',$_SESSION['zynko_whatsapp_setup']['binding']);
                        unset($_SESSION['zynko_whatsapp_setup'],$_SESSION['zynko_security_recent']);
                        zynkoRevokeOtherAccountSessions($db,$id,$sid);
                        session_regenerate_id(true);
                        $notice='Número de WhatsApp retirado.';
                    }else{
                        $preferred=(string)($_POST['factor_method']??'');
                        if($preferred==='whatsapp'&&(!$factor->configuration($tenant,$user['role'])
                            ||!$factor->phone($tenant,$id,$factor->profile($tenant,$id)['phone_envelope'])))
                            throw new RuntimeException('Método no disponible.');
                        $factor->manage($tenant,$id,$preferred);
                        $notice='Método preferido guardado.';
                    }
                    break;
                case 'security_recognize_device':
                case 'security_forget_devices':
                    if($action==='security_recognize_device'&&!$security->hasAuthenticator($id)){
                        throw new RuntimeException('Activa la verificación en dos pasos antes de reconocer este dispositivo.');
                    }
                    if($security->hasAuthenticator($id)){
                        zynkoSecurityLibraries();
                        if($security->verify($id,$code,time())!=='totp')throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    }
                    $rememberDevice=$action==='security_recognize_device';
                    zynkoSetRecognizedBrowser($db,$id,$rememberDevice);
                    $notice=$rememberDevice?'Dispositivo reconocido durante 30 días.':'Dispositivos reconocidos eliminados.';
                    break;
                case 'security_reauthenticate':
                    if($security->hasAuthenticator($id)){
                        zynkoSecurityLibraries();
                        if($security->verify($id,$code,time())===null)throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    }
                    $previousContext=zynkoSessionContext();
                    session_regenerate_id(true);
                    $_SESSION['zynko_security_recent']=['user'=>$id,'tenant'=>$tenant,'session'=>$sid,'until'=>time()+300];
                    $notice='Identidad confirmada. Puedes completar la operación sensible durante los próximos cinco minutos.';
                    break;
                case 'security_begin_setup':
                    if ($security->hasAuthenticator($id)) throw new RuntimeException('La verificación en dos pasos ya está activa.');
                    zynkoSecurityLibraries();
                    $secret=AccountSecurity::authenticator()->getSecret();
                    $_SESSION['zynko_security_setup']=['envelope'=>$security->encrypt($secret,$id),'expires'=>time()+300];
                    break;
                case 'security_regenerate':
                    zynkoSecurityLibraries();
                    $codes=$security->regenerate($id,$code,time());
                    if ($codes===null) throw new RuntimeException('El código es incorrecto, venció o ya fue utilizado.');
                    $_SESSION['zynko_new_recovery_codes']=$codes;
                    $notice='Códigos de recuperación regenerados.';
                    break;
                case 'security_begin_replace':
                    zynkoSecurityLibraries();
                    if($security->verify($id,$code,time())===null)throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    $query=$db->prepare('SELECT enrolled_at FROM account_authenticators WHERE user_id=?');
                    $query->execute([$id]);
                    $prior=$query->fetchColumn();
                    if($prior===false)throw new RuntimeException('El autenticador anterior ya no está activo.');
                    $_SESSION['zynko_security_setup']=['envelope'=>$security->encrypt(AccountSecurity::authenticator()->getSecret(),$id),'expires'=>time()+300,'prior_enrollment'=>$prior];
                    break;
                case 'security_disable':
                    if (($_POST['confirm_disable']??'')!=='1') throw new RuntimeException('Confirma la desactivación del autenticador.');
                    if ($security->requiresAnyEnrollment($id)) throw new RuntimeException('La política de seguridad exige la verificación en dos pasos.');
                    zynkoSecurityLibraries();
                    if (!$security->disable($id,$code,time())) throw new RuntimeException('El código es incorrecto, venció o ya fue utilizado.');
                    unset($_SESSION['zynko_factor_user'],$_SESSION['zynko_new_recovery_codes']);
                    zynkoRevokeOtherAccountSessions($db,$id,$sid);
                    session_regenerate_id(true);
                    unset($_SESSION['zynko_security_recent']);
                    $notice='Verificación en dos pasos desactivada.';
                    break;
                case 'security_password':
                    $new=(string)($_POST['new_password']??'');
                    ZynkoPasswords::validate($new);
                    if ($new!==($_POST['confirm_password']??'')) throw new RuntimeException('Las contraseñas no coinciden.');
                    if (password_verify($new,$hash)) throw new RuntimeException('La contraseña nueva debe ser diferente.');
                    if ($security->hasAuthenticator($id)) {
                        zynkoSecurityLibraries();
                        if ($security->verify($id,$code,time())===null) throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    }
                    $newHash=ZynkoPasswords::hash($new);
                    $db->beginTransaction();
                    try{
                        $query=$db->prepare('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?');
                        $query->execute([$newHash,$id,$hash]);
                        if($query->rowCount()!==1)throw new RuntimeException('La contraseña cambió. Inténtalo nuevamente.');
                        zynkoRevokeOtherAccountSessions($db,$id,$sid);
                        $db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$id]);
                        $security->forgetRecognizedDevices($id);
                        $db->commit();
                    }catch(Throwable $error){$db->rollBack();throw $error;}
                    session_regenerate_id(true);
                    unset($_SESSION['zynko_security_recent']);
                    $notice='Contraseña actualizada.';
                    break;
                case 'security_revoke_session':
                case 'security_revoke_others':
                    if ($sid<=0) throw new RuntimeException('La sesión actual no está disponible.');
                    if ($action==='security_revoke_others') zynkoRevokeOtherAccountSessions($db,$id,$sid);
                    else {
                        $query=$db->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND id=? AND id<>? AND revoked_at IS NULL AND expires_at>NOW()');
                        $query->execute([$id,(int)($_POST['session_id']??0),$sid]);
                        if ($query->rowCount()!==1) throw new RuntimeException('La sesión ya no está disponible.');
                    }
                    $notice='Se revocaron las sesiones seleccionadas.';
                    break;
                case 'security_admin_recovery':
                    if(!isMainOwnerOnly())throw new RuntimeException('No tienes permiso para recuperar esta cuenta.');
                    $target=(int)($_POST['security_user_id']??0);
                    $reference=trim((string)($_POST['case_reference']??''));
                    if($target<1||$target===$id||!preg_match('/^[a-zA-Z0-9._-]{4,64}$/D',$reference)||($_POST['identity_verified']??'')!=='1')throw new RuntimeException('Indica una cuenta válida y la referencia del caso de identidad verificado.');
                    $query=$db->prepare("SELECT u.email,u.name,tu.tenant_id FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE u.id=? AND u.status='active' ORDER BY tu.is_owner DESC,tu.tenant_id LIMIT 1");
                    $query->execute([$target]);
                    $recipient=$query->fetch(PDO::FETCH_ASSOC);
                    if(!$recipient)throw new RuntimeException('La cuenta no está disponible.');
                    zynkoSecurityLibraries();
                    if($security->verify($id,$code,time())===null)throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    $security->resetForEnrollment($target,(int)$recipient['tenant_id'],$id,$reference);
                    zynkoSecurityEvent($target,(int)$recipient['tenant_id'],'recovery_required','success');
                    zynkoSecurityNotify($recipient,'Restablecimiento administrativo de autenticador','Las sesiones se cerraron. Configura un nuevo autenticador en el próximo inicio de sesión.');
                    $notice='Recuperación registrada. El usuario deberá configurar un nuevo autenticador.';
                    break;
                case 'security_policy':
                    if (!in_array($user['role'],['owner','admin'],true)) throw new RuntimeException('No tienes permiso para cambiar la política.');
                    if (!$security->hasAuthenticator($id)) throw new RuntimeException('Activa la verificación en dos pasos antes de cambiar la política.');
                    zynkoSecurityLibraries();
                    if ($security->verify($id,$code,time())===null) throw new RuntimeException('El segundo factor es incorrecto o venció.');
                    $allowed=['owner','admin','supervisor','agent','*'];
                    $roles=array_values(array_intersect($allowed,(array)($_POST['roles']??[])));
                    if (in_array('*',$roles,true)) $roles=['*'];
                    $db->prepare('INSERT INTO account_security_policies(tenant_id,required_roles) VALUES(?,?) ON DUPLICATE KEY UPDATE required_roles=VALUES(required_roles)')->execute([$tenant,json_encode($roles,JSON_THROW_ON_ERROR)]);
                    $notice='Política de seguridad guardada.';
                    break;
                default:
                    throw new RuntimeException('Operación de seguridad inválida.');
            }
        }
        zynkoSecurityEvent($id,$tenant,$action,'success');
        if(in_array($action,['security_confirm_setup','security_disable','security_regenerate','security_password','security_recognize_device','security_forget_devices'],true)){
            zynkoSecurityNotify($user,'Actividad de seguridad en ZYNKO',$notice);
        }
        $location='?page=security'.($returnPanel!==''?'&security_panel='.$returnPanel:'');
        if($json&&$action==='security_reauthenticate'){
            zynkoSecuritySettingsResponse(200,['ok'=>true,'location'=>$location,
                'session_rotation'=>['previous'=>$previousContext,'context'=>zynkoSessionContext()]]);
        }
        if($json&&($returnPanel==='sesiones'||$action==='security_cancel_setup')){
            zynkoSecuritySettingsResponse(200,['ok'=>true,'message'=>zynkoSecuritySettingsText($notice),'location'=>$location]);
        }
        $_SESSION['zynko_security_notice']=$notice;
        if($json)zynkoSecuritySettingsResponse(200,['ok'=>true,'location'=>$location]);
        header('Location: '.$location);
        exit;
    } catch (Throwable $e) {
        zynkoSecurityEvent($id,$tenant,in_array($action,['security_reauthenticate','security_cancel_setup','security_confirm_setup','security_begin_setup','security_begin_replace','security_admin_recovery','security_regenerate','security_disable','security_password','security_revoke_session','security_revoke_others','security_policy','security_recognize_device','security_forget_devices','security_whatsapp_begin','security_whatsapp_resend','security_whatsapp_confirm','security_whatsapp_remove','security_whatsapp_cancel','security_factor_preferred'],true)?$action:'security_invalid','failed');
        $expected=$e instanceof RuntimeException && !$e instanceof PDOException;
        $message=$expected?$e->getMessage():'No se pudo completar la operación.';
        $badPassword=$message==='La contraseña actual es incorrecta.';
        $badFactor=in_array($message,[
            'El código es incorrecto o la configuración ya se completó.',
            'El código es incorrecto, venció o ya fue utilizado.',
            'El segundo factor es incorrecto o venció.'
        ],true);
        $securityField=match($message){
            'Las contraseñas no coinciden.'=>'confirm_password',
            'La contraseña nueva debe tener entre 12 y 200 bytes en UTF-8.',
            'La contraseña nueva debe ser diferente.'=>'new_password',
            default=>$badPassword?'current_password':($badFactor?'verification_code':''),
        };
        $securityTitle=$badPassword?(zynkoLanguage()==='en'?'Incorrect password':'Contraseña incorrecta'):(zynkoLanguage()==='en'?'Security center':'Centro de seguridad');
        $securityError=zynkoSecuritySettingsText($message);
        if(!$expected)error_log('ZYNKO: error interno en seguridad de cuenta ('.get_class($e).').');
        if($json)zynkoSecuritySettingsResponse($expected?422:500,[
            'ok'=>false,'message'=>$securityError,'title'=>$securityTitle,'field'=>$securityField,
        ]);
        http_response_code($expected?422:500);
        header('Cache-Control: no-store, private');
        require $root.'/app/Views/security.php';
        exit;
    }
}

function zynkoSecuritySettingsResponse(int $status,array $body): never
{
    http_response_code($status);
    header('Cache-Control: no-store, private');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function zynkoSecuritySettingsText(string $message): string
{
    if($message==='')return '';
    $english=zynkoLanguage()==='en';
    if($message==='La contraseña actual es incorrecta.'){
        return $english?'Check your current password and try again.':'Verifica tu contraseña actual e inténtalo nuevamente.';
    }
    if(!$english)return $message;
    return [
        'La sesión del formulario venció. Actualiza la página e inténtalo nuevamente.'=>'This form has expired. Reload the page and try again.',
        'La seguridad de la cuenta se administra en la sesión personal.'=>'Manage security from your own session.',
        'Demasiados intentos. Inténtalo más tarde.'=>'Too many attempts. Try again later.',
        'La configuración venció. Iníciala nuevamente.'=>'Setup has expired. Start again.',
        'El código es incorrecto o la configuración ya se completó.'=>'The code is incorrect or setup is already complete.',
        'El código es incorrecto, venció o ya fue utilizado.'=>'The code is incorrect, expired, or already used.',
        'El segundo factor es incorrecto o venció.'=>'The second factor is incorrect or expired.',
        'Método no disponible.'=>'Method unavailable.',
        AccountWhatsAppFactor::PROVIDER_UNAVAILABLE=>'WhatsApp is unavailable. Use an authorized method.',
        'Espera 60 segundos entre solicitudes.'=>'Wait 60 seconds between requests.',
        'Introduce un número internacional válido.'=>'Enter a valid international number.',
        'Autoriza el envío de códigos a tu número de WhatsApp.'=>'Authorize delivery of codes to your WhatsApp number.',
        'Solicitud de código aceptada por WhatsApp.'=>'WhatsApp accepted the code request.',
        'Número de WhatsApp verificado.'=>'WhatsApp number verified.',
        'Número de WhatsApp retirado.'=>'WhatsApp number removed.',
        'Método preferido guardado.'=>'Preferred method saved.',
        'La verificación en dos pasos ya está activa.'=>'Two-step verification is already enabled.',
        'Configuración cancelada.'=>'Setup canceled.',
        'Verificación en dos pasos activada.'=>'Two-step verification enabled.',
        'Verificación en dos pasos desactivada.'=>'Two-step verification disabled.',
        'Códigos de recuperación regenerados.'=>'Recovery codes regenerated.',
        'Contraseña actualizada.'=>'Password updated.',
        'Activa la verificación en dos pasos antes de reconocer este dispositivo.'=>'Enable two-factor authentication before recognizing this browser.',
        'Usa HTTPS para administrar dispositivos reconocidos.'=>'Use HTTPS to manage recognized devices.',
        'Olvida los dispositivos anteriores antes de reconocer otro.'=>'Forget previous devices before recognizing another browser.',
        'Dispositivo reconocido durante 30 días.'=>'Browser recognized for 30 days.',
        'Dispositivos reconocidos eliminados.'=>'Recognized devices removed.',
        'Se revocaron las sesiones seleccionadas.'=>'The selected sessions were revoked.',
        'La sesión actual no está disponible.'=>'Your current session is unavailable.',
        'La sesión ya no está disponible.'=>'This session is no longer available.',
        'La contraseña nueva debe ser diferente.'=>'Choose a password different from your current password.',
        'Las contraseñas no coinciden.'=>'Passwords do not match.',
        'La contraseña nueva debe tener entre 12 y 200 bytes en UTF-8.'=>'The new password must contain 12 to 200 UTF-8 bytes.',
        'La contraseña cambió. Inténtalo nuevamente.'=>'The password has changed. Try again.',
        'El autenticador anterior ya no está activo.'=>'The previous authenticator is no longer active.',
        'Confirma la desactivación del autenticador.'=>'Confirm that you want to disable the authenticator.',
        'La política de seguridad exige la verificación en dos pasos.'=>'Your security policy requires two-step verification.',
        'No tienes permiso para recuperar esta cuenta.'=>'You do not have permission to recover this account.',
        'Indica una cuenta válida y la referencia del caso de identidad verificado.'=>'Enter a valid account and the verified identity case reference.',
        'La cuenta no está disponible.'=>'This account is unavailable.',
        'No tienes permiso para cambiar la política.'=>'You do not have permission to change the policy.',
        'Activa la verificación en dos pasos antes de cambiar la política.'=>'Enable two-step verification before changing the policy.',
        'Operación de seguridad inválida.'=>'Invalid security operation.',
        'Recuperación registrada. El usuario deberá configurar un nuevo autenticador.'=>'Recovery recorded. The user must set up a new authenticator.',
        'Política de seguridad guardada.'=>'Security policy saved.',
        'Identidad confirmada. Puedes completar la operación sensible durante los próximos cinco minutos.'=>'Identity confirmed. You can complete the sensitive action for five minutes.',
    ][$message]??'The operation could not be completed.';
}

function zynkoRevokeOtherAccountSessions(PDO $db, int $userId, int $keep): void
{
    $db->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND id<>? AND revoked_at IS NULL')->execute([$userId,$keep]);
}

function zynkoSecurityNotify(array $user, string $title, string $message): void
{
    global $root;
    try {
        require_once $root.'/app/Services/NotificationService.php';
        (new NotificationService(appDb(),$root))->send((int)$user['tenant_id'],'login',(string)$user['email'],$title,$message);
    } catch (Throwable $error) {
        error_log('ZYNKO: no se pudo enviar un aviso de seguridad.');
    }
}
