<?php
$pending=$_SESSION['zynko_pending_login'];
$enroll=$pending['kind']==='enroll';
$h=static fn(string $value)=>htmlspecialchars($value,ENT_QUOTES,'UTF-8');
$mode=$pending['factor_mode']??'totp';
$waAvailable=false;
$recoveryAvailable=false;
if(!$enroll&&!empty($pending['factor_binding'])){
    $factor=zynkoAccountWhatsApp();
    $user=zynkoLoginUser($pending['email']);
    if($user&&(int)$user['id']===$pending['user_id']&&(int)$user['tenant_id']===$pending['tenant_id']){
        $recoveryAvailable=zynkoHasRecoveryCodes($pending['user_id']);
        $profile=$factor->profile($pending['tenant_id'],$pending['user_id']);
        $waAvailable=$factor->phone($pending['tenant_id'],$pending['user_id'],$profile['phone_envelope'])
            &&$factor->configuration($pending['tenant_id'],$user['role_code']);
    }
}
$mode=$mode==='whatsapp'&&!$waAvailable?'unavailable':$mode;
$otpTranslate=$at;$otpAutofocus=true;
$csrf=$h(authCsrfToken());
if(in_array($mode,['whatsapp','unavailable'],true)):
    $mask=$mode==='whatsapp'?($pending['whatsapp_mask']??''):'';
    $remain=$factor->waitSeconds($pending['tenant_id'],$pending['user_id'],'login');
?>
<section class="security-otp-check">
    <div class="security-otp-heading">
        <span class="security-otp-icon"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></span>
        <h1><?=$at('Verificación de seguridad','Security verification')?></h1>
        <p><?=$mode==='unavailable'?$at('WhatsApp no está disponible. Elige un método autorizado.','WhatsApp is unavailable. Choose an authorized method.'):($mask?$at('Ingresa el código enviado a tu WhatsApp.','Enter the code sent to your WhatsApp.'): $at('Solicita un código para tu número verificado.','Request a code for your verified number.'))?></p>
        <?php if($mask):?><strong><?=$h($mask)?></strong><?php endif?>
    </div>
    <?php if($mask):?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="security_challenge">
        <?php require __DIR__.'/security-otp-field.php';?>
        <button class="primary"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <?=$at('Verificar código','Verify code')?></button>
    </form>
    <?php endif?>
    <?php if($mode==='whatsapp'):?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=$csrf?>">
        <button class="security-action security-action-navy" name="action" value="security_whatsapp_send" data-otp-wait="<?=$remain?>" <?=$remain?'disabled':''?>>
            <i class="fa-solid fa-<?=$mask?'rotate-right':'paper-plane'?>" aria-hidden="true"></i>
            <?=$mask?$at('Reenviar código','Resend code'):$at('Enviar código','Send code')?> <span data-otp-counter></span>
        </button>
    </form>
    <?php endif?>
<?php else:?>
<section class="security-otp-check">
<?php if(!$enroll&&$mode==='recovery'):?>
<h1><?=$at('Código de recuperación','Recovery code')?></h1>
<p><?=$at('Ingresa uno de tus códigos de recuperación sin usar.','Enter one of your unused recovery codes.')?></p>
<?php else:?>
<h1><?=$at('Verificación en dos pasos','Two-step verification')?></h1>
<?php endif?>
<?php if($enroll):?>
<p><?=$at('Tu empresa requiere un autenticador. Escanea el código o copia la clave en tu aplicación.','Your company requires an authenticator. Scan the code or copy the key into your app.')?></p>
<?php
try{
    $secret=zynkoAccountSecurity()->decrypt($pending['envelope']??'',(int)$pending['user_id']);
    $qr=zynkoSecurityQr($secret,$pending['email']);
}catch(Throwable $error){$secret='';}
?>
<?php if($secret!==''):?>
<img width="180" height="180" src="<?=$h($qr)?>" alt="<?=$at('Código QR del autenticador','Authenticator QR code')?>">
<p><code><?=$h($secret)?></code></p>
<?php else:?><p role="alert"><?=$at('Autenticador no disponible. Contacta al administrador.','Authenticator unavailable. Contact your administrator.')?></p><?php endif?>
<?php elseif($mode!=='recovery'):?>
<p><?=$at('Usa el código de tu autenticador o uno de tus códigos de recuperación.','Use your authenticator code or one of your recovery codes.')?></p>
<?php endif?>
<form method="post">
  <input type="hidden" name="csrf" value="<?=$h(authCsrfToken())?>">
  <input type="hidden" name="action" value="security_challenge">
  <div class="field"><label for="securityLoginCode"><?=$at('Código de seguridad','Security code')?></label><input id="securityLoginCode" name="verification_code" autocomplete="one-time-code" maxlength="<?=$enroll?6:35?>" <?=$enroll?'inputmode="numeric" pattern="[0-9]{6}"':''?> required autofocus></div>
  <button class="primary"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <?=$at('Verificar y continuar','Verify and continue')?></button>
</form>
<?php endif?>
<?php if(!$enroll&&!empty($pending['factor_binding'])&&($mode!=='totp'||$waAvailable||$recoveryAvailable)):?>
<details class="security-otp-alternatives">
    <summary><?=$at('Utilizar otro método de verificación','Use another verification method')?></summary>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="security_factor_select">
        <?php if($mode!=='totp'):?><button class="security-action security-action-navy" type="submit" name="factor_method" value="totp"><i class="fa-solid fa-mobile-screen" aria-hidden="true"></i> <?=$at('Aplicación autenticadora','Authenticator app')?></button><?php endif?>
        <?php if($mode!=='whatsapp'&&$waAvailable):?><button class="security-action security-action-teal" type="submit" name="factor_method" value="whatsapp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp</button><?php endif?>
        <?php if($mode!=='recovery'&&$recoveryAvailable):?><button class="security-action security-action-amber" type="submit" name="factor_method" value="recovery"><i class="fa-solid fa-key" aria-hidden="true"></i> <?=$at('Código de recuperación','Recovery code')?></button><?php endif?>
    </form>
</details>
<?php endif?>
<form method="post">
  <input type="hidden" name="csrf" value="<?=$h(authCsrfToken())?>">
  <button class="security-action security-action-navy security-otp-cancel" name="action" value="security_cancel_challenge"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=$at('Cancelar','Cancel')?></button>
</form>
</section>
