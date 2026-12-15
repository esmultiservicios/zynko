<?php
$alertText=static fn($es,$en)=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<form id="browserAlertSettings" class="panel spaced browser-alert-card" hidden>
  <div class="browser-alert-columns">
  <section class="panel browser-alert-column">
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
      <span class="switch-label-text">
        <span class="browser-alert-glyph" data-alert-tone="<?=$key?>" aria-hidden="true"><i class="fa-solid fa-<?=$icon?>"></i></span>
        <span class="browser-alert-copy"><b><?=$alertText($es,$en)?></b><small><?=$alertText($description,$descriptionEn)?></small></span>
      </span>
    </label>
  <?php endforeach?>
  <div class="browser-alert-permissions" role="status" aria-live="polite">
    <span class="browser-alert-glyph" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
    <div class="browser-alert-copy"><b><?=$alertText('Permisos del navegador','Browser permissions')?></b>
      <span class="browser-alert-permission-status" data-alert-state></span><small data-alert-permission></small>
    </div>
  </div>
  </section>
  <section class="panel browser-alert-column browser-sound-settings" aria-labelledby="browserSoundTitle">
    <div class="panel-head premium-card-head">
      <span class="premium-card-head-icon"><i class="fa-solid fa-music"></i></span>
      <div><b id="browserSoundTitle"><?=$alertText('Personalización de sonidos','Sound customization')?></b>
      <small><?=$alertText('Seleccione un sonido por tipo de aviso.','Choose a sound for each alert type.')?></small></div>
    </div>
    <?php foreach([
      ['incoming','comment','Mensajes recibidos','Incoming messages','Cuando un cliente escribe.','When a customer writes.'],
      ['sent','paper-plane','Mensajes enviados','Sent messages','Confirmación sonora de envío.','Sound confirmation of sending.'],
      ['handoff','headset','Atención humana prioritaria','Priority human assistance','Cuando una conversación requiere un agente.','When a conversation needs an agent.']
    ] as [$key,$icon,$es,$en,$desc,$descEn]):?>
    <div class="browser-sound-row">
      <div class="browser-sound-head"><i class="fa-solid fa-<?=$icon?> browser-alert-glyph" data-alert-tone="<?=$key?>" aria-hidden="true"></i>
        <div class="browser-alert-copy"><label for="browserSound-<?=$key?>"><b><?=$alertText($es,$en)?></b></label><small><?=$alertText($desc,$descEn)?></small></div>
      </div>
      <div class="browser-sound-controls">
        <select class="select2" id="browserSound-<?=$key?>" name="sound_<?=$key?>">
          <?php foreach([['Clásico ZYNKO','ZYNKO Classic'],['Mensaje corto','Short Message'],['Alerta prioritaria','Priority Alert'],['Campana suave','Soft Chime'],['Eco breve','Short Echo'],['Pulso claro','Clear Pulse']] as $id=>[$name,$nameEn]):?>
            <option value="<?=$id?>"><?=$alertText($name,$nameEn)?></option>
          <?php endforeach?>
        </select>
        <button type="button" class="primary browser-sound-play" data-sound-preview="<?=$key?>" aria-label="<?=$alertText('Escuchar','Preview')?> · <?=$alertText($es,$en)?>" title="<?=$alertText('Escuchar sonido','Preview sound')?>"><i class="fa-solid fa-play" aria-hidden="true"></i></button>
      </div>
    </div>
    <?php endforeach?>
  <section class="browser-alert-volume">
    <div class="browser-alert-volume-head">
      <span class="browser-alert-glyph" aria-hidden="true"><i class="fa-solid fa-volume-low"></i></span>
      <div class="browser-alert-copy"><label for="browserAlertVolume"><b><?=$alertText('Volumen de notificaciones','Notification volume')?></b></label>
        <small><?=$alertText('Ajuste la intensidad de los avisos sonoros.','Adjust the volume of alert sounds.')?></small>
      </div>
      <output for="browserAlertVolume"></output>
    </div>
    <div class="browser-alert-slider">
      <i class="fa-solid fa-volume-xmark" aria-hidden="true"></i>
      <input type="range" name="volume" id="browserAlertVolume" min="0" max="100" step="1">
      <i class="fa-solid fa-volume-high" aria-hidden="true"></i>
    </div>
  </section>
  </section>
  </div>
  <div class="panel actions-inline">
    <button type="button" class="soft" data-alert-test><i class="fa-solid fa-bell"></i> <?=$alertText('Probar aviso','Test alert')?></button>
    <button type="button" class="soft" data-sound-restore><i class="fa-solid fa-rotate-left"></i> <?=$alertText('Restaurar sonidos','Restore sounds')?></button>
    <button type="submit" class="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$alertText('Guardar preferencias','Save preferences')?></button>
  </div>
</form>
