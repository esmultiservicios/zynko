<?php
/** A single native input supports autofill, paste, select and screen readers. */
$otpLabel=$otpTranslate('Código de seis dígitos','Six-digit code');
?>
<label class="security-otp-field">
    <span><?=htmlspecialchars($otpLabel,ENT_QUOTES,'UTF-8')?></span>
    <span class="security-otp-input">
        <input name="verification_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required <?=$otpAutofocus?'autofocus':''?>>
        <span class="security-otp-slots" aria-hidden="true"><?php for($digit=0;$digit<6;$digit++):?><span>–</span><?php endfor?></span>
    </span>
</label>
