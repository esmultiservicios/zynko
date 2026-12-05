<?php $wc=static fn($es,$en)=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8'); ?>
<div id="waWizard" hidden>
    <ol class="wa-wizard-progress" aria-label="<?=$wc('Progreso de vinculación','Linking progress')?>">
        <li><?=$wc('Requisitos','Requirements')?></li>
        <li><?=$wc('Modalidad','Connection type')?></li>
        <li><?=$wc('Vinculación','Linking')?></li>
        <li><?=$wc('Configuración','Settings')?></li>
        <li><?=$wc('Validación','Verification')?></li>
        <li><?=$wc('Resultado','Result')?></li>
    </ol>
    <div class="wa-wizard-step" data-wa-step="0">
        <h3><?=$wc('Prepara tu cuenta de WhatsApp','Prepare your WhatsApp account')?></h3>
        <p><?=$wc('Ten acceso a tu cuenta de empresa y al teléfono que vas a vincular. Para Cloud API, obtén los identificadores y el token en Meta Business Manager. Para QR, confirma que el servidor QR de ZYNKO esté habilitado.','Have access to your business account and the phone you will link. For Cloud API, obtain the identifiers and token in Meta Business Manager. For QR, confirm that the ZYNKO QR service is enabled.')?></p>
        <a href="#connection" class="secondary-action modal-close"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?=$wc('Ver requisitos y seguimiento en Canales','View requirements and tracking in Channels')?></a>
    </div>
    <div class="wa-wizard-step" data-wa-step="1" hidden>
        <label class="field" for="waWizardMode"><?=$wc('Tipo de conexión','Connection type')?></label>
        <select id="waWizardMode" class="select2">
            <option value="meta_cloud">WhatsApp Cloud API</option>
            <option value="meta_coexistence">WhatsApp Business Coexistence</option>
            <option value="qr_bridge"><?=$wc('WhatsApp por QR','WhatsApp via QR')?></option>
        </select>
    </div>
    <div class="wa-wizard-step" data-wa-step="2" hidden>
        <h3><?=$wc('Vincula tu cuenta con el proveedor','Link the account with the provider')?></h3>
        <p id="waWizardInstruction"></p>
        <button type="button" class="secondary-action" id="waWizardMeta" hidden><i class="fa-brands fa-meta" aria-hidden="true"></i> <?=$wc('Abrir autorización de Meta','Open Meta authorization')?></button>
    </div>
    <div class="wa-wizard-step" data-wa-step="4" hidden>
        <h3><?=$wc('Comprueba la conexión','Verify the connection')?></h3>
        <p id="waWizardValidation"></p>
        <img id="waWizardQr" alt="<?=$wc('Código QR de WhatsApp','WhatsApp QR code')?>" hidden>
    </div>
    <div class="wa-wizard-step" data-wa-step="5" hidden>
        <h3><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <?=$wc('Conexión verificada','Connection verified')?></h3>
    </div>
    <p id="waWizardFeedback" role="status"></p>
</div>
