<?php
$pending=$_SESSION['zynko_pending_login'];
$enroll=$pending['kind']==='enroll';
$h=static fn(string $value)=>htmlspecialchars($value,ENT_QUOTES,'UTF-8');
?>
<h1><?=$at('Verificación en dos pasos','Two-step verification')?></h1>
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
<?php else:?>
<p><?=$at('Usa el código de tu autenticador o uno de tus códigos de recuperación.','Use your authenticator code or one of your recovery codes.')?></p>
<?php endif?>
<form method="post">
  <input type="hidden" name="csrf" value="<?=$h(authCsrfToken())?>">
  <input type="hidden" name="action" value="security_challenge">
  <div class="field"><label for="securityLoginCode"><?=$at('Código de seguridad','Security code')?></label><input id="securityLoginCode" name="verification_code" autocomplete="one-time-code" maxlength="<?=$enroll?6:35?>" <?=$enroll?'inputmode="numeric" pattern="[0-9]{6}"':''?> required autofocus></div>
  <button><?=$at('Verificar y continuar','Verify and continue')?></button>
</form>
<form method="post">
  <input type="hidden" name="csrf" value="<?=$h(authCsrfToken())?>">
  <button class="soft" name="action" value="security_cancel_challenge"><?=$at('Cancelar','Cancel')?></button>
</form>
