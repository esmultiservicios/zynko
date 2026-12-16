<?php
header('Cache-Control: no-store, private');
$title='Seguridad de la cuenta';
require __DIR__.'/partials/top.php';
$user=$_SESSION['user'];
$uid=(int)$user['id'];
$tid=(int)$user['tenant_id'];
$currentSession=(int)($_SESSION['zynko_session_row_id']??0);
$security=zynkoAccountSecurity();
$enabled=$security->hasAuthenticator($uid);
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$csrf=$h(authCsrfToken());
$db=appDb();
$q=$db->prepare('SELECT COUNT(*) FROM account_recovery_codes WHERE user_id=? AND consumed_at IS NULL');
$q->execute([$uid]);$remaining=(int)$q->fetchColumn();
$q=$db->prepare('SELECT required_roles FROM account_security_policies WHERE tenant_id=?');
$q->execute([$tid]);$required=json_decode((string)$q->fetchColumn(),true)?:[];
$notice=$_SESSION['zynko_security_notice']??'';
$codes=$_SESSION['zynko_new_recovery_codes']??[];
$wizardRecovery=$codes&&$notice==='Verificación en dos pasos activada.';
unset($_SESSION['zynko_security_notice'],$_SESSION['zynko_new_recovery_codes']);
$setup=$_SESSION['zynko_security_setup']??null;
if($setup && $setup['expires']<time()){unset($_SESSION['zynko_security_setup']);$setup=null;}
$canManage=!zynkoIsImpersonating();
$knownBrowser=$canManage&&zynkoRecognizedBrowser($db,$uid);
$english=zynkoLanguage()==='en';
$tr=static fn(string $es,string $en):string=>$english?$en:$es;
$sessionZone=zynkoSecurityTimezone($db,$tid);
require __DIR__.'/partials/security-audit-data.php';
$sessionData=zynkoSessionPage($db,$uid,$currentSession,$english,$_GET);
['active'=>$sessionCount,'others'=>$otherSessions]=$sessionData;
$wizardProgress=static function(string $active) use($h,$tr):void {
    $stages=['identity'=>$tr('Identidad','Identity'),'pair'=>$tr('Autenticador','Authenticator'),'verify'=>$tr('Verificación','Verification'),'recovery'=>$tr('Recuperación','Recovery')];
    echo '<ol class="security-progress" aria-label="'.$h($tr('Etapas de configuración','Setup steps')).'">';
    foreach($stages as $id=>$title){
        $reached=array_search($id,array_keys($stages),true)<array_search($active,array_keys($stages),true);
        echo '<li data-security-step-label="'.$h($id).'"'.($active===$id?' aria-current="step"':'').($reached?' class="security-step-done"':'').'><span>'.(array_search($id,array_keys($stages),true)+1).'</span>'.$h($title).'</li>';
    }
    echo '</ol>';
};
$sectionByAction=[
    'security_reauthenticate'=>'confirmar-identidad',
    'security_begin_setup'=>'autenticador','security_confirm_setup'=>'autenticador',
    'security_begin_replace'=>'autenticador','security_cancel_setup'=>'autenticador',
    'security_disable'=>'autenticador','security_regenerate'=>'recuperacion',
    'security_password'=>'contrasena','security_revoke_session'=>'sesiones',
    'security_revoke_others'=>'sesiones','security_policy'=>'politica',
    'security_recognize_device'=>'reconocidos','security_forget_devices'=>'reconocidos',
    'security_admin_recovery'=>'recuperacion-administrativa',
    'security_whatsapp_begin'=>'metodos','security_whatsapp_resend'=>'metodos','security_whatsapp_confirm'=>'metodos',
    'security_whatsapp_remove'=>'metodos','security_whatsapp_cancel'=>'metodos','security_factor_preferred'=>'metodos',
];
$requestedPanel=is_string($_GET['security_panel']??null)?$_GET['security_panel']:'';
$openSection=$codes?'recuperacion':($setup&&$requestedPanel===''?'autenticador':'');
$sessionErrorAction=!empty($securityError)&&in_array($action??'',['security_revoke_session','security_revoke_others'],true)?$action:'';
if(!empty($securityError)) $openSection=$sectionByAction[$action??'']??$openSection;
$dialogs=[];
$auditFooters=[];
$currentDialog=[];
$sectionStart=static function(string $id,string $icon,string $title,string $description,string $badge='',string $badgeClass='') use ($h,&$currentDialog):void {
    $tone=['recuperacion'=>'amber','contrasena'=>'blue','sesiones'=>'blue','actividad'=>'purple','alertas'=>'amber','confirmar-identidad'=>'amber'][$id]??'teal';
    if(!in_array($id,['confirmar-identidad','reconocidos'],true)){
        echo '<button type="button" class="security-center-row" data-security-open="'.$h($id).'" aria-haspopup="dialog">';
        echo '<span class="premium-card-head-icon security-tone-'.$tone.'"><i class="fa-solid '.$h($icon).'" aria-hidden="true"></i></span>';
        echo '<span class="security-center-label"><strong>'.$h($title).'</strong><small>'.$h($description).'</small></span>';
        if($badge!=='') echo '<span class="status-badge '.$h($badgeClass).'">'.$h($badge).'</span>';
        echo '<i class="fa-solid fa-chevron-right security-center-chevron" aria-hidden="true"></i></button>';
    }
    $currentDialog = [$id,$icon,$title,$description,$tone];
    ob_start();
};
$sectionEnd=static function() use (&$dialogs,&$currentDialog):void {
    $dialogs[]=[...$currentDialog,ob_get_clean()];
    $currentDialog=[];
};
$button=static function(string $title,string $icon,string $tone='teal',string $type='submit',string $attributes='') use ($h):void {
    echo '<button type="'.$h($type).'" class="security-action security-action-'.$h($tone).'" '.$attributes.'><i class="fa-solid '.$h($icon).'" aria-hidden="true"></i><span>'.$h($title).'</span></button>';
};
$inputGroup=static function(string $icon,string $input,string $end=''):void {
    echo '<span class="security-input-group"><span class="security-input-icon"><i class="fa-solid '.$icon.'" aria-hidden="true"></i></span>'.$input.$end.'</span>';
};
$passwordInput=static function(string $label,string $name,bool $new=false) use ($inputGroup,$h,$tr):void {
    echo '<label class="field"><span>'.$h($label).' <span class="security-required" aria-hidden="true">*</span></span>';
    $input='<input type="password" name="'.$h($name).'" placeholder="'.$h($name==='current_password'?$tr('Introduce tu contraseña actual','Enter your current password'):$tr('Introduce la contraseña','Enter the password')).'" autocomplete="'.($new?'new-password':'current-password').'" '.($new?'maxlength="200" ':'').'required>';
    $inputGroup('fa-lock',$input,'<button type="button" class="security-input-control" data-security-password aria-pressed="false" aria-label="'.$h($tr('Mostrar contraseña','Show password')).'" ><i class="fa-solid fa-eye" aria-hidden="true"></i></button>');
    echo '</label>';
};

$formStart=static function(string $action,string $formId='') use ($csrf,$h):void {
    echo '<form method="post" action="?page=security" class="settings-grid"'.($formId!==''?' id="'.$h($formId).'"':'').'><input type="hidden" name="action" value="'.$h($action).'"><input type="hidden" name="csrf" value="'.$csrf.'">';
};
$passwordField=static fn()=>$passwordInput($tr('Contraseña actual','Current password'),'current_password');
$factorField=static function() use ($inputGroup,$tr):void {
    echo '<label class="field"><span>'.$tr('Código de verificación o recuperación','Verification or recovery code').' <span class="security-required" aria-hidden="true">*</span></span>';
    $inputGroup('fa-shield-halved','<input name="verification_code" autocomplete="one-time-code" maxlength="35" required>');
    echo '</label>';
};
?>
<section class="welcome"><div><h1><?=$tr('Centro de seguridad','Security center')?></h1><p><?=$tr('Protege tu cuenta y administra tus accesos.','Protect your account and manage access.')?></p></div></section>
<section id="account-profile" class="panel spaced" aria-label="<?=$tr('Perfil','Profile')?>">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
        <div><b><?=$h($_SESSION['user']['name']??'')?></b><small><?=$h($_SESSION['user']['email']??'')?></small></div>
    </div>
</section>
<?php if($notice!==''):?><div class="notice" role="status" data-security-notice hidden><?=$h(zynkoSecuritySettingsText($notice))?></div><?php endif?>

<section class="security-summary" aria-label="<?=$tr('Resumen de seguridad','Security summary')?>">
    <div><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span><?=$tr('Verificación en dos pasos','Two-step verification')?></span><strong><?=$enabled?$tr('Activada','Enabled'):$tr('Desactivada','Disabled')?></strong></div>
    <div><i class="fa-solid fa-laptop" aria-hidden="true"></i><span><?=$tr('Sesiones activas','Active sessions')?></span><strong data-security-summary-sessions><?=$sessionCount?></strong></div>
    <div><i class="fa-solid fa-key" aria-hidden="true"></i><span><?=$tr('Códigos disponibles','Available codes')?></span><strong><?=$remaining?></strong></div>
</section>
<link rel="stylesheet" href="assets/css/security-otp.css?v=<?=filemtime(__DIR__.'/../../public/assets/css/security-otp.css')?>">
<script defer src="assets/js/security-otp.js?v=<?=filemtime(__DIR__.'/../../public/assets/js/security-otp.js')?>"></script>
<?php if(!$enabled&&$canManage):?><p class="notice"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?=$tr('Activa la verificación en dos pasos para proteger tu cuenta con un autenticador.','Turn on two-step verification to protect your account with an authenticator.')?></p><?php endif?>
<section class="panel spaced security-center-sections" aria-label="<?=$tr('Opciones del Centro de seguridad','Security center options')?>">
<?php $sectionStart('autenticador','fa-shield-halved',$tr('Verificación en dos pasos','Two-step verification'),$tr('Google Authenticator, Microsoft Authenticator u otro autenticador compatible.','Google Authenticator, Microsoft Authenticator or another compatible app.'),$enabled?$tr('Activada','Enabled'):$tr('Desactivada','Disabled'),$enabled?'connected':'warning');?>
    <?php if(!$canManage):?><p><?=$tr('Abre tu propia sesión para gestionar la seguridad de la cuenta.','Sign in to your own account to manage its security.')?></p>
    <?php elseif($setup):?>
        <?php try{$secret=$security->decrypt($setup['envelope'],$uid);$qr=zynkoSecurityQr($secret,$user['email']);}catch(Throwable $error){error_log('ZYNKO: no se pudo preparar el autenticador ('.get_class($error).').');$secret='';} ?>
        <?php if($secret!==''):?>
            <?php $wizardProgress('pair');?>
            <div class="security-setup-step" data-security-step="pair">
                <div><strong><?=$tr('Utiliza tu aplicación preferida','Use your preferred app')?></strong>
                    <p><?=$tr('Escanea el mismo QR con cualquiera de estas aplicaciones o con otro autenticador TOTP.','Scan the same QR code with any of these apps or with another TOTP authenticator.')?></p>
                </div>
                <div class="security-auth-apps">
                    <?php foreach([
                        ['Google Authenticator','fa-brands fa-google','blue','https://support.google.com/accounts/answer/1066447'],
                        ['Microsoft Authenticator','fa-brands fa-microsoft','blue','https://support.microsoft.com/en-us/authenticator/how-to-add-your-accounts-to-microsoft-authenticator'],
                        ['Duo Mobile','fa-solid fa-shield-halved','teal','https://guide.duo.com/third-party-accounts'],
                        ['Okta Verify','fa-solid fa-circle-check','purple','https://help.okta.com/eu/en-us/content/topics/end-user/ov-mng-account-ios.htm'],
                    ] as [$name,$icon,$tone,$url]):?>
                        <a href="<?=$h($url)?>" target="_blank" rel="noopener noreferrer"><span class="security-auth-icon security-tone-<?=$h($tone)?>"><i class="<?=$h($icon)?>" aria-hidden="true"></i></span><?=$h($name)?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                    <?php endforeach?>
                </div>
                <div class="security-qr">
                    <img width="154" height="154" src="<?=$h($qr)?>" alt="<?=$h($tr('Código QR del autenticador','Authenticator QR code'))?>">
                    <div><strong><?=$tr('Cómo configurarlo','How to set it up')?></strong>
                        <ol><li><?=$tr('Abre tu aplicación y agrega una cuenta.','Open your app and add an account.')?></li>
                            <li><?=$tr('Si la aplicación lo solicita, elige una cuenta externa o compatible con TOTP.','If prompted, choose an external or TOTP-compatible account.')?></li>
                            <li><?=$tr('Escanea el QR y continúa con la verificación.','Scan the QR code and continue to verification.')?></li></ol>
                    </div>
                </div>
            <label class="field"><?=$tr('Clave de configuración manual','Manual setup key')?>
            <?php $inputGroup('fa-key','<input id="securityManualKey" value="'.$h($secret).'" readonly>','<button class="security-input-control security-input-copy" type="button" data-copy-text="'.$h($secret).'" aria-label="' . $h($tr('Copiar clave','Copy key')) . '" title="' . $h($tr('Copiar clave','Copy key')) . '"><i class="fa-solid fa-copy" aria-hidden="true"></i></button>');?>
            </label>
            
            </div>
            <div class="security-setup-step" data-security-step="verify" hidden>
            <p><?=$tr('Introduce el código de seis dígitos de tu aplicación autenticadora.','Enter the six-digit code from your authenticator app.')?></p>
            <?php $formStart('security_confirm_setup','securityVerifyForm');?>
            <label class="field"><span><?=$tr('Código de seis dígitos','Six-digit code')?> <span class="security-required" aria-hidden="true">*</span></span>
            <?php $inputGroup('fa-shield-halved','<input class="security-totp" name="verification_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>');?>
            </label>
            </form>
            </div>
        <?php else:?><p role="alert"><?=$tr('El autenticador no está disponible. Contacta al administrador.','The authenticator is unavailable. Contact your administrator.')?></p><?php endif?>
        <?php $formStart('security_cancel_setup','securityCancelForm');?></form>
    <?php elseif(!$enabled):?>
        <?php $wizardProgress('identity');?>
        <div class="security-identity-intro">
            <span class="security-identity-illustration" aria-hidden="true"><i class="fa-solid fa-shield"></i><i class="fa-solid fa-lock"></i></span>
            <h3><?=$tr('Protege tu cuenta de ZYNKO','Protect your ZYNKO account')?></h3>
            <p><?=$tr('Tu cuenta pedirá un código adicional al iniciar sesión, aunque alguien conozca tu contraseña.','Signing in will require an extra code even if someone knows your password.')?></p>
        </div>
        <div class="security-benefits">
            <?php foreach([
                ['fa-shield-halved',$tr('Mayor protección','Extra protection')],
                ['fa-mobile-screen',$tr('Código temporal','Temporary code')],
                ['fa-key',$tr('Acceso de emergencia','Emergency access')],
            ] as [$icon,$label]):?><span><i class="fa-solid <?=$h($icon)?>" aria-hidden="true"></i><?=$h($label)?></span><?php endforeach?>
        </div>
        <?php $formStart('security_begin_setup','securityBeginForm');$passwordField();?><small><?=$tr('Confirma tu identidad para continuar.','Confirm your identity to continue.')?></small></form>
    <?php else:?>
        <p><?=$tr('Tu cuenta tiene un autenticador activo.','Your account has an active authenticator.')?></p>
        <details><summary><?=$tr('Cambiar autenticador','Change authenticator')?></summary>
            <?php $formStart('security_begin_replace');$passwordField();$factorField();?>
            <div class="full"><?php $button($tr('Configurar reemplazo','Set up replacement'),'fa-arrow-right','teal');?></div></form>
        </details>
        <?php if(!$security->requiresAnyEnrollment($uid)):?>
        <details><summary><?=$tr('Desactivar verificación en dos pasos','Disable two-step verification')?></summary>
            <?php $formStart('security_disable');$passwordField();$factorField();?>
            <label class="field full"><span><input type="checkbox" name="confirm_disable" value="1" required> <?=$tr('Confirmo que quiero desactivar el autenticador.','I confirm that I want to disable the authenticator.')?></span></label>
            <div class="full"><?php $button($tr('Desactivar 2FA','Disable 2FA'),'fa-shield-halved','red');?></div></form>
        </details>
        <?php endif?>
    <?php endif?>
<?php $sectionEnd();?>
<?php if($canManage):?>
<?php $sectionStart('metodos','fa-mobile-screen-button',$tr('Administrar métodos','Manage methods'),$tr('Autenticador, WhatsApp y método preferido.','Authenticator, WhatsApp and preferred method.'));?>
<?php require __DIR__.'/partials/security-whatsapp-methods.php';?>
<?php $sectionEnd();?>
<?php endif?>
<?php if($canManage):?>
<?php $sectionStart('recuperacion','fa-key',$tr('Códigos de recuperación','Recovery codes'),$tr('Administra tus códigos de acceso de emergencia.','Manage your emergency access codes.'));?>
    <div class="security-recovery-status">
        <div><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span><?=$tr('Verificación en dos pasos','Two-step verification')?><strong><?=$enabled?$tr('Activada','Enabled'):$tr('Desactivada','Disabled')?></strong></span></div>
        <div><i class="fa-solid fa-key" aria-hidden="true"></i><span><?=$tr('Códigos disponibles','Available codes')?><strong><?=$remaining?></strong></span></div>
    </div>
    <?php if($codes):?>
        <?php if($wizardRecovery)$wizardProgress('recovery');?>
        <div class="security-callout security-tone-amber"><i class="fa-solid fa-lock" aria-hidden="true"></i><div><strong><?=$tr('Guárdalos antes de cerrar','Save your codes before closing')?></strong><p><?=$tr('Cada código funciona una sola vez. Esta es la única pantalla donde se muestran completos.','Each code works only once. This is the only screen that displays all the codes in full.')?></p></div></div>
        <label class="field"><?=$tr('Códigos de recuperación','Recovery codes')?><textarea class="security-code-list" id="generatedRecoveryCodes" readonly rows="5" data-no-rte="1"><?=$h(implode("\n",$codes))?></textarea></label>
        <div class="security-actions"><?php $button($tr('Copiar códigos','Copy codes'),'fa-copy','teal','button','data-copy-target="generatedRecoveryCodes"');?>
        <a class="security-action security-action-navy" download="ZYNKO-codigos-recuperacion.txt" href="data:text/plain;charset=utf-8,<?=rawurlencode(implode("\n",$codes))?>"><i class="fa-solid fa-download" aria-hidden="true"></i> <?=$tr('Descargar códigos','Download codes')?></a></div>
    <?php elseif($enabled):?>
        <div class="security-callout security-tone-amber"><i class="fa-solid fa-key" aria-hidden="true"></i><div><strong><?=$tr('Accede si pierdes tu autenticador','Sign in if you lose access to your authenticator')?></strong><p><?=$tr('Usa uno de tus códigos durante el inicio de sesión. Si los regeneras, todos los anteriores quedan invalidados.','Use one of your codes at sign-in. Generating new codes invalidates all previous codes.')?></p></div></div>
        <details class="security-contained-details" <?=$openSection==='recuperacion'&&!empty($securityError)?'open':''?>>
            <summary class="security-action security-action-amber"><i class="fa-solid fa-rotate" aria-hidden="true"></i> <?=$tr('Regenerar códigos','Regenerate codes')?></summary>
            <?php $formStart('security_regenerate');$passwordField();$factorField();?>
            <div class="full"><?php $button($tr('Confirmar regeneración','Confirm regeneration'),'fa-key','amber');?></div></form>
        </details>
    <?php else:?>
        <div class="security-callout security-tone-amber"><i class="fa-solid fa-key" aria-hidden="true"></i><div><strong><?=$tr('Prepara un acceso de respaldo','Set up backup access')?></strong><p><?=$tr('Al activar la verificación en dos pasos recibirás códigos de un solo uso. Guárdalos en un lugar seguro para poder iniciar sesión si pierdes acceso a tu autenticador.','Two-step verification gives you single-use backup codes. Store them in a safe place so you can sign in if you lose access to your authenticator.')?></p></div></div>
        <div class="security-actions"><?php $button($tr('Configurar verificación en dos pasos','Set up two-step verification'),'fa-shield-halved','teal','button','data-security-open="autenticador"');?></div>
    <?php endif?>
<?php $sectionEnd();?>
<?php endif?>
<?php if($canManage):?>
<?php $sectionStart('contrasena','fa-lock',$tr('Modificar contraseña','Change password'),$tr('Actualiza las credenciales de tu cuenta.','Update your account credentials.'));?>
    <div class="security-callout security-tone-blue"><i class="fa-solid fa-lock" aria-hidden="true"></i><div><strong><?=$tr('Mantén tu cuenta protegida','Keep your account protected')?></strong><p><?=$tr('Al guardar, ZYNKO cerrará las demás sesiones de tu cuenta.','When you save, ZYNKO will sign out all your other sessions.')?></p></div></div>
    <?php $formStart('security_password','securityPasswordForm');$passwordField();if($enabled)$factorField();?>
    <?php $passwordInput($tr('Contraseña nueva','New password'),'new_password',true);$passwordInput($tr('Confirmar contraseña','Confirm password'),'confirm_password',true);?>
        <div class="security-password-rules full">
            <strong><?=$tr('Requisitos de contraseña','Password requirements')?></strong>
            <ul aria-live="polite">
                <li data-security-rule="length"><i class="fa-solid fa-circle" aria-hidden="true"></i><?=$tr('Usa al menos 12 caracteres y hasta 1024 bytes en UTF-8.','Use at least 12 characters and up to 1024 UTF-8 bytes.')?></li>
                <li data-security-rule="match"><i class="fa-solid fa-circle" aria-hidden="true"></i><?=$tr('La contraseña nueva y su confirmación deben coincidir.','The new password and confirmation must match.')?></li>
                <li data-security-rule="different"><i class="fa-solid fa-circle" aria-hidden="true"></i><?=$tr('Elige una contraseña distinta de la actual.','Choose a password different from your current one.')?></li>
                <li><i class="fa-solid fa-circle-info" aria-hidden="true"></i><?=$tr('Recomendación: evita contraseñas comunes o reutilizadas.','Recommendation: avoid common or reused passwords.')?></li>
            </ul>
        </div>
    </form>
<?php $sectionEnd();?>
<?php endif?>
<?php $sectionStart('sesiones','fa-laptop',$tr('Dispositivos y sesiones','Devices and sessions'),$tr('Consulta y administra tus sesiones activas.','View and manage your active sessions.'));?>
    <div class="security-session-list" data-security-session-list>
        <div class="security-session-summary">
            <span><strong data-security-active-count><?=$sessionCount?></strong> <?=$tr('sesiones activas','active sessions')?></span>
            <span><strong data-security-other-count><?=$otherSessions?></strong> <?=$tr('otras sesiones','other sessions')?></span>
        </div>
        <form id="securityDeviceFilters" method="get" action="./" class="security-audit-toolbar security-session-toolbar">
            <input type="hidden" name="page" value="security">
            <input type="hidden" name="security_panel" value="sesiones">
            <label class="field"><?=$tr('Buscar dispositivo','Find a device')?>
                <?php $inputGroup('fa-magnifying-glass','<input type="search" name="device_q" data-security-device-search maxlength="150" value="'.$h($sessionData['search']).'" placeholder="'.$h($tr('Buscar dispositivo, navegador o IP…','Search devices, browsers, or IP addresses…')).'">');?>
            </label>
            <?php if($canManage):?>
                <span data-security-bulk <?=$otherSessions===0?'hidden':''?>><?php $button($tr('Cerrar las demás sesiones','Sign out other sessions'),'fa-right-from-bracket','red','button','data-security-session-mode="all"');?></span>
            <?php endif?>
        </form>
        <p class="notice" role="status" data-security-session-list-error hidden></p>
        <?php $captureSessionPager=true;require __DIR__.'/partials/security-session-results.php';?>
    </div>
<?php $sectionEnd();?>
<?php if($canManage&&($enabled||$knownBrowser)):?>
<?php $sectionStart('reconocidos','fa-shield-halved',$tr('Dispositivos reconocidos','Recognized devices'),$tr('Administra el reconocimiento del navegador.','Manage browser recognition.'));?>
    <div class="security-callout security-tone-blue">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <div>
            <strong><?=$knownBrowser?$tr('Este navegador está reconocido','This browser is recognized'):$tr('Reconocer este navegador','Recognize this browser')?></strong>
            <p><?=$tr('El reconocimiento dura 30 días. El inicio de sesión sigue requiriendo la verificación configurada.','Recognition lasts for 30 days. Sign-in still requires the configured verification.')?></p>
        </div>
    </div>
    <?php $formStart($knownBrowser?'security_forget_devices':'security_recognize_device','securityRecognizedForm');$passwordField();if($enabled)$factorField();?>
    </form>
<?php $sectionEnd();?>
<?php endif?>
<?php $sectionStart('actividad','fa-clock-rotate-left',$tr('Actividad de seguridad','Security activity'),$tr('Consulta tus últimos accesos y cambios de seguridad.','Review your recent sign-ins and security changes.'));?>
    <?php $auditMode='actividad';require __DIR__.'/partials/security-audit-list.php';?>
<?php $sectionEnd();?>
<?php $sectionStart('alertas','fa-bell',$tr('Alertas de seguridad','Security alerts'),$tr('Revisa cambios importantes en tu cuenta.','Review important changes to your account.'));?>
    <?php $auditMode='alertas';require __DIR__.'/partials/security-audit-list.php';?>
<?php $sectionEnd();?>
<?php if($canManage):?>
<?php $sectionStart('confirmar-identidad','fa-user-shield',$tr('Confirmar identidad','Confirm identity'),$tr('Autoriza cambios sensibles durante cinco minutos.','Authorize sensitive changes for five minutes.'));?>
    <?php if(zynkoHasRecentSecurityProof()):?><div class="notice" role="status"><?=$tr('Confirmación vigente.','Identity confirmation is active.')?></div><?php endif?>
    <p class="notice"><?=$tr('Por seguridad, confirma tu identidad antes de realizar una operación sensible.','For your security, confirm your identity before making a sensitive change.')?></p>
        <?php $formStart('security_reauthenticate');$passwordField();if($enabled)$factorField();?>
        <div class="full"><?php $button($tr('Confirmar identidad','Confirm identity'),'fa-shield-halved','teal');?></div></form>
<?php $sectionEnd();?>
<?php endif?>
<?php if($enabled&&$canManage&&in_array($user['role'],['owner','admin'],true)):?>
<?php $sectionStart('politica','fa-user-shield',$tr('Política de seguridad','Security policy'),$tr('Define quién debe configurar un autenticador en esta empresa.','Choose who needs to set up an authenticator for this company.'));?>
    <?php $formStart('security_policy');?>
    <fieldset class="field full"><legend><?=$tr('Exigir verificación en dos pasos','Require two-step verification')?></legend>
    <?php foreach(['*'=>$tr('Toda la empresa','Entire company'),'owner'=>$tr('Propietarios','Owners'),'admin'=>$tr('Administradores','Administrators'),'supervisor'=>$tr('Supervisores','Supervisors'),'agent'=>$tr('Agentes','Agents')] as $role=>$label):?>
        <label><input type="checkbox" name="roles[]" value="<?=$h($role)?>" <?=in_array($role,$required,true)?'checked':''?>> <?=$h($label)?></label>
    <?php endforeach?>
    </fieldset>
    <?php $passwordField();$factorField();?><div class="full"><?php $button($tr('Guardar política','Save policy'),'fa-floppy-disk','teal');?></div></form>
<?php $sectionEnd();?>
<?php endif?>
<?php if($enabled&&$canManage&&isMainOwnerOnly()):?>
<?php $sectionStart('recuperacion-administrativa','fa-user-shield',$tr('Recuperación administrativa','Administrative recovery'),$tr('Gestiona casos de soporte con identidad verificada.','Manage support cases with verified identity.'));?>
    <details><summary><?=$tr('Registrar recuperación de cuenta','Record account recovery')?></summary>
        <?php $formStart('security_admin_recovery');$passwordField();$factorField();?>
        <label class="field"><?=$tr('ID de la cuenta','Account ID')?><input type="number" min="1" name="security_user_id" required></label>
        <label class="field"><?=$tr('Referencia del caso','Case reference')?><input name="case_reference" maxlength="64" required></label>
        <label class="field full"><span><input name="identity_verified" value="1" type="checkbox" required> <?=$tr('Confirmo la verificación de identidad y la revocación de las sesiones de esta cuenta.','I confirm identity verification and the revocation of all sessions for this account.')?></span></label>
        <div class="full"><?php $button($tr('Registrar recuperación','Record recovery'),'fa-user-shield','red');?></div></form>
    </details>
<?php $sectionEnd();?>
<?php endif?>
</section>
<?php foreach($dialogs as [$id,$icon,$dialogTitle,$description,$tone,$body]):?>
<div class="modal-shell security-modal <?=$id==='recuperacion'&&$wizardRecovery?'security-wizard-recovery':''?>" id="<?=$h($id)?>" aria-hidden="true">
    <div class="modal-card security-modal-card" role="dialog" aria-modal="true" aria-labelledby="title-<?=$h($id)?>">
        <div class="modal-head">
            <div class="modal-title-with-icon">
                <span class="modal-title-icon security-tone-<?=$h($tone)?>"><i class="fa-solid <?=$h($icon)?>" aria-hidden="true"></i></span>
                <span class="modal-title-copy"><b id="title-<?=$h($id)?>"><?=$h($dialogTitle)?></b><small><?=$h($description)?></small></span>
            </div>
            <button class="modal-close security-action security-action-slate" type="button" title="<?=$tr('Cerrar','Close')?>" aria-label="<?=$tr('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="zynko-modal-scroll-body security-modal-body">
            <?php if(!empty($securityError)&&$openSection===$id):?>
                <template data-security-form-feedback data-title="<?=$h($securityTitle)?>" data-field="<?=$h($securityField)?>"><?=$h($securityError)?></template>
            <?php endif?>
            <?=$body?>
        </div>
        <div class="modal-actions">
            <?php if($id==='autenticador'&&$setup):?>
                <?php $button($tr('Cancelar configuración','Cancel setup'),'fa-xmark','slate','submit','form="securityCancelForm"');?>
                <?php if(!empty($secret)):?>
                    <?php $button($tr('Continuar','Continue'),'fa-arrow-right','teal','button','data-security-step-to="verify" data-security-step-action="pair"');?>
                    <?php $button($tr('Volver','Back'),'fa-arrow-left','navy','button','data-security-step-to="pair" data-security-step-action="verify" hidden');?>
                    <?php $button($tr('Verificar código','Verify code'),'fa-shield-halved','teal','submit','form="securityVerifyForm" data-security-step-action="verify" hidden');?>
                <?php endif?>
            <?php else:?>
                <?php $button(($id==='contrasena'||($id==='autenticador'&&!$enabled))?$tr('Cancelar','Cancel'):$tr('Cerrar','Close'),'fa-xmark','slate','button','data-security-close');?>
                <?php if($id==='autenticador'&&$canManage&&($enabled||$knownBrowser)):?>
                    <?php $button($tr('Dispositivos reconocidos','Recognized devices'),'fa-shield-halved','navy','button','data-security-open="reconocidos" aria-haspopup="dialog"');?>
                <?php endif?>
                <?php if($id==='reconocidos'):?>
                    <?php $button($tr('Volver','Back'),'fa-arrow-left','navy','button','data-security-open="autenticador"');?>
                    <?php $button($knownBrowser?$tr('Olvidar dispositivos reconocidos','Forget recognized devices'):$tr('Reconocer este navegador','Recognize this browser'),$knownBrowser?'fa-rotate-left':'fa-shield-halved','teal','submit','form="securityRecognizedForm"');?>
                <?php endif?>
                <?=$auditFooters[$id]??''?>
                <?php if($id==='contrasena')$button($tr('Guardar contraseña','Save password'),'fa-floppy-disk','teal','submit','form="securityPasswordForm"');?>
                <?php if($id==='autenticador'&&!$enabled&&$canManage)$button($tr('Continuar','Continue'),'fa-arrow-right','teal','submit','form="securityBeginForm"');?>
            <?php endif?>
        </div>
    </div>
</div>
<?php endforeach?>
<?php if($canManage):?>
<div class="modal-shell security-modal security-secondary" id="securitySessionDialog" aria-hidden="true">
    <div class="modal-card security-modal-card" role="dialog" aria-modal="true" aria-labelledby="securitySessionTitle">
        <div class="modal-head"><div class="modal-title-with-icon">
            <span class="modal-title-icon security-tone-red"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></span>
            <span class="modal-title-copy"><b id="securitySessionTitle" tabindex="-1"></b><small><?=$tr('Acceso a la cuenta de ZYNKO','Access to your ZYNKO account')?></small></span>
        </div><button type="button" class="security-action security-action-slate" data-security-close aria-label="<?=$tr('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
        <div class="zynko-modal-scroll-body security-modal-body">
            <div class="security-callout security-tone-blue" data-security-target-info><i class="fa-solid fa-laptop" aria-hidden="true"></i><div>
                <strong data-security-session-target></strong><p data-security-session-meta></p></div></div>
            <div class="security-callout security-tone-red" data-security-target-warning><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><div><p></p></div></div>
            <?php $formStart('security_revoke_session','securitySessionForm');$passwordField();?>
                <input type="hidden" name="session_id" value="">
            </form>
        </div>
        <div class="modal-actions">
            <?php $button($tr('Cancelar','Cancel'),'fa-xmark','slate','button','data-security-close');?>
            <?php $button($tr('Revocar sesión','Revoke session'),'fa-right-from-bracket','red','submit','form="securitySessionForm" data-security-session-submit');?>
        </div>
    </div>
</div>
<?php endif?>
<script defer src="assets/js/security-center.js?v=<?=filemtime(__DIR__.'/../../public/assets/js/security-center.js')?>" data-security-setup-step="<?=($action??'')==='security_confirm_setup'&&!empty($securityError)?'verify':'pair'?>" data-security-lang="<?=$english?'en':'es'?>" data-security-session-retry="<?=$h($sessionErrorAction==='security_revoke_others'?'all':($sessionErrorAction!==''?(string)(int)($_POST['session_id']??0):''))?>" data-security-default="<?=$h($openSection?:(is_string($_GET['security_panel']??null)?$_GET['security_panel']:''))?>"></script>
<?php require __DIR__.'/partials/bottom.php';?>
