<?php
$factor=zynkoAccountWhatsApp();
$methods=$factor->profile($tid,$uid);
$verified=$factor->phone($tid,$uid,$methods['phone_envelope']);
$available=$enabled&&$factor->configuration($tid,$user['role']);
$waSetup=$_SESSION['zynko_whatsapp_setup']??[];
$setupVisible=$available&&($waSetup['tenant']??null)===$tid&&($waSetup['user']??null)===$uid
    &&($waSetup['session']??null)===$currentSession&&($waSetup['until']??0)>=time();
$remainingWait=$setupVisible?$factor->waitSeconds($tid,$uid,'setup'):0;
$totpProof=static function()use($tr,$inputGroup):void{?>
    <label class="field"><span><?=$tr('Código de tu aplicación autenticadora','Code from your authenticator app')?> <span class="security-required" aria-hidden="true">*</span></span>
        <?php $inputGroup('fa-shield-halved','<input name="verification_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>');?>
    </label>
<?php };
$status=$available?($verified?$tr('Número verificado','Verified number'):$tr('Verificación requerida','Verification required'))
    :$tr('Requiere autorización de la empresa','Requires company authorization');
?>
<section aria-label="<?=$tr('Seguridad de mi cuenta','My account security')?>">
    <div class="security-method-list">
        <?php foreach([
            ['Google Authenticator','fa-brands fa-google','blue','google'],
            ['Microsoft Authenticator','fa-brands fa-microsoft','blue','microsoft'],
            ['WhatsApp','fa-brands fa-whatsapp','teal','whatsapp'],
        ] as [$label,$icon,$tone,$key]):$whatsapp=$key==='whatsapp';?>
        <div class="security-center-row">
            <span class="premium-card-head-icon security-tone-<?=$tone?>"><i class="<?=$icon?>" aria-hidden="true"></i></span>
            <span class="security-center-label"><strong><?=$label?></strong>
                <small><?=$whatsapp?$tr('Recibir código de seguridad','Receive a security code'):$tr('Aplicación autenticadora','Authenticator app')?></small>
                <?php if($whatsapp&&$verified):?><small><?=$h(AccountWhatsAppFactor::mask($verified))?></small><?php endif?>
            </span>
            <span class="status-badge <?=$whatsapp&&(!$verified||!$available)?'warning':'connected'?>">
                <?=$whatsapp?$status:($enabled?$tr('Compatible','Compatible'):$tr('Disponible','Available'))?>
            </span>
        </div>
        <?php endforeach?>
    </div>
    <?php if(!$enabled):?>
        <?php $button($tr('Configurar autenticador','Set up authenticator'),'fa-shield-halved','teal','button','data-security-open="autenticador"');?>
    <?php else:?>
        <div class="security-method-actions">
        <?php if($setupVisible):?>
            <section class="security-otp-check">
                <div class="security-otp-heading"><span class="security-otp-icon"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></span>
                    <strong><?=$tr('Verificar número','Verify number')?></strong><span><?=$h($waSetup['mask'])?></span></div>
                <?php $formStart('security_whatsapp_confirm');$otpTranslate=$tr;$otpAutofocus=false;require __DIR__.'/security-otp-field.php';?>
                <div class="full"><?php $button($tr('Verificar código','Verify code'),'fa-shield-halved');?></div></form>
                <?php $formStart('security_whatsapp_resend');?>
                <div class="full"><button class="security-action security-action-navy" type="submit" data-otp-wait="<?=$remainingWait?>" <?=$remainingWait?'disabled':''?>>
                    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> <?=$tr('Reenviar código','Resend code')?> <span data-otp-counter></span>
                </button></div></form>
                <?php $formStart('security_whatsapp_cancel');?><div class="full"><?php $button($tr('Cancelar verificación','Cancel verification'),'fa-xmark','navy');?></div></form>
            </section>
        <?php elseif($available):?>
            <details class="security-contained-details" <?=($action??'')==='security_whatsapp_begin'?'open':''?>>
                <summary><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> <?=$verified?$tr('Cambiar número','Change number'):$tr('Configurar WhatsApp','Set up WhatsApp')?></summary>
                <?php $formStart('security_whatsapp_begin');$passwordField();$totpProof();?>
                <label class="field full"><span><?=$tr('Número internacional de WhatsApp','International WhatsApp number')?> <span class="security-required" aria-hidden="true">*</span></span>
                    <?php $inputGroup('fa-phone','<input type="tel" name="whatsapp_phone" maxlength="16" autocomplete="tel" required>');?></label>
                <label class="switch-line full"><input type="checkbox" name="whatsapp_consent" value="1" required><span class="switch-control" aria-hidden="true"></span><?=$tr('Autorizo el envío de códigos a este número.','I authorize delivery of codes to this number.')?></label>
                <div class="full"><?php $button($tr('Enviar código','Send code'),'fa-paper-plane');?></div></form>
            </details>
        <?php endif?>
        <details class="security-contained-details" <?=($action??'')==='security_factor_preferred'?'open':''?>>
            <summary><i class="fa-solid fa-star" aria-hidden="true"></i> <?=$tr('Método preferido','Preferred method')?></summary>
            <?php $formStart('security_factor_preferred');$passwordField();$totpProof();?>
            <label class="field full"><span><?=$tr('Método preferido','Preferred method')?></span><select class="select2" name="factor_method">
                <?php foreach(['totp'=>$tr('Aplicación autenticadora','Authenticator app'),'google'=>'Google Authenticator','microsoft'=>'Microsoft Authenticator','whatsapp'=>'WhatsApp'] as $key=>$label):
                    if($key==='whatsapp'&&(!$verified||!$available))continue;?>
                    <option value="<?=$key?>" <?=$key===$methods['preferred']?'selected':''?>><?=$h($label)?></option>
                <?php endforeach?>
            </select></label>
            <div class="full"><?php $button($tr('Guardar preferencia','Save preference'),'fa-floppy-disk');?></div></form>
        </details>
        <?php if($verified):?>
            <details class="security-contained-details" <?=($action??'')==='security_whatsapp_remove'?'open':''?>>
                <summary><i class="fa-solid fa-link-slash" aria-hidden="true"></i> <?=$tr('Retirar número','Remove number')?></summary>
                <?php $formStart('security_whatsapp_remove');$passwordField();$totpProof();?>
                <div class="full"><?php $button($tr('Retirar número','Remove number'),'fa-trash','red');?></div></form>
            </details>
        <?php endif?>
        <div class="security-actions">
            <?php $button($tr('Códigos de recuperación','Recovery codes'),'fa-key','navy','button','data-security-open="recuperacion"');?>
            <a href="?page=documentation#seguridad-2fa"><?=$tr('Guía de verificación','Verification guide')?></a>
        </div>
        </div>
    <?php endif?>
</section>
