<?php
$alertText=static fn($es,$en)=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<form id="browserAlertSettings" class="panel spaced" hidden>
  <div class="panel-head premium-card-head">
    <span class="premium-card-head-icon"><i class="fa-solid fa-bell"></i></span>
    <div><b><?=$alertText('Sonidos y notificaciones','Sounds and notifications')?></b>
    <small><?=$alertText('Preferencias personales · ZYNKO','Personal preferences · ZYNKO')?></small></div>
  </div>
  <?php foreach([
    ['desktop','bell','Notificaciones de escritorio','Desktop notifications','Mostrar avisos de nuevos mensajes.','Show new message alerts.'],
    ['incoming','volume-high','Sonido de mensajes recibidos','Incoming message sound','Reproducir sonido cuando un cliente escribe.','Play a sound when a customer writes.'],
    ['sent','paper-plane','Sonido de mensajes enviados','Outgoing message sound','Confirmación sonora al enviar desde Bandeja.','Play a confirmation when sending from Inbox.'],
    ['handoff','headset','Solicitudes de atención humana','Human assistance requests','Avisos prioritarios de transferencias.','Priority alerts for handoffs.'],
    ['active','comments','Conversación activa','Active conversation','Avisar incluso al leer el último mensaje.','Alert even when reading the latest message.'],
  ] as [$key,$icon,$es,$en,$description,$descriptionEn]):?>
    <label class="switch-line browser-alert-row">
      <input type="checkbox" name="<?=$key?>">
      <span class="switch-control" aria-hidden="true"></span>
      <span class="switch-label-text"><b><i class="fa-solid fa-<?=$icon?>"></i> <?=$alertText($es,$en)?></b><small><?=$alertText($description,$descriptionEn)?></small></span>
    </label>
  <?php endforeach?>
  <label class="field browser-alert-volume"><b><i class="fa-solid fa-volume-high"></i> <?=$alertText('Volumen','Volume')?> <output></output></b>
    <input type="range" name="volume" min="0" max="100" step="1">
  </label>
  <div class="security-note" role="status"><b><i class="fa-solid fa-desktop"></i> <?=$alertText('Permisos del navegador','Browser permissions')?></b><p data-alert-permission></p></div>
  <div class="actions-inline">
    <button type="button" class="soft" data-alert-test><i class="fa-solid fa-bell"></i> <?=$alertText('Probar aviso','Test alert')?></button>
    <button type="submit" class="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$alertText('Guardar','Save')?></button>
  </div>
</form>
