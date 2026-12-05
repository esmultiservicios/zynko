<?php
$catalogLabels=[];
foreach($catalogInfo as $kind=>[$title,$description,$icon,$tone,$create,$edit,$detail]){
    $catalogLabels[$kind]=compact('title','description','icon','tone','create','edit','detail');
}
$catalogStrings=[
    'mail'=>$mt('Enviar correo de prueba','Send test email'),
    'saved'=>$mt('Registro guardado.','Entry saved.'),
    'sent'=>$mt('El proveedor aceptó el correo de prueba.','The provider accepted the test email.'),
    'failed'=>$mt('No se pudo completar la operación.','The action could not be completed.'),
    'monitoring'=>$mt('Centro de monitoreo','Monitoring center'),
    'active'=>$mt('Activo','Active'),'inactive'=>$mt('Inactivo','Inactive'),
    'saving'=>$mt('Guardando…','Saving…'),'sending'=>$mt('Enviando…','Sending…'),
];
?>
<div class="modal-shell" id="monitorCatalogEditor" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="monitorCatalogTitle" aria-describedby="monitorCatalogSubtitle">
    <div class="modal-head">
      <div class="modal-title-with-icon">
        <span class="modal-title-icon" data-catalog-icon><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
        <span class="modal-title-copy"><b id="monitorCatalogTitle"></b><small id="monitorCatalogSubtitle"></small></span>
      </div>
      <button class="modal-close" type="button" aria-label="<?=$mt('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="zynko-modal-scroll-body">
      <p class="notice danger" role="alert" data-catalog-error hidden></p>
      <form id="infraCatalogForm" class="settings-grid" method="post" action="?page=incidents">
        <input type="hidden" name="csrf" value="<?=$csrf?>">
        <input type="hidden" name="catalog_id" value="">
        <input type="hidden" name="kind" value="">
        <?php if(isset($catalogFilters))$catalogFilters();?>
        <label class="field full"><span><?=$mt('Nombre','Name')?> <span class="security-required" aria-hidden="true">*</span></span>
          <input name="name" maxlength="100" required></label>
        <label class="field full"><?=$mt('Descripción','Description')?><textarea name="description" maxlength="500" rows="3" data-no-rte="1"></textarea></label>
        <div class="field full" data-catalog-group hidden>
          <label for="monitor-group-users"><?=$mt('Usuarios de esta empresa','Company users')?></label>
          <select id="monitor-group-users" name="recipient_user_ids[]" class="select2" multiple data-placeholder="<?=$mt('Seleccionar usuarios','Select users')?>">
            <?php foreach($catalogPeople as $person):if(!filter_var($person['email'],FILTER_VALIDATE_EMAIL))continue;?>
              <option value="<?=(int)$person['id']?>"><?=$mh($person['name'].' · '.$person['email'])?></option>
            <?php endforeach?>
          </select>
        </div>
        <label class="field full" data-catalog-group hidden><?=$mt('Correos externos separados por comas','Comma-separated external email addresses')?>
          <input name="recipients" maxlength="600" autocomplete="off" aria-describedby="catalogRecipientHelp">
          <small id="catalogRecipientHelp"><?=$mt('Puedes combinar hasta cinco destinatarios distintos entre usuarios y correos externos.','You can combine up to five distinct company users and external addresses.')?></small>
        </label>
      </form>
      <form id="infraCatalogTestForm" method="post" action="?page=incidents" hidden>
        <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="catalog_id" value="">
        <label class="field" for="monitor-group-recipient"><?=$mt('Destinatario de prueba','Test recipient')?> <span class="security-required" aria-hidden="true">*</span></label>
        <select id="monitor-group-recipient" class="select2" name="recipient" required></select>
      </form>
      <dl class="infra-catalog-detail" data-catalog-detail hidden>
        <dt><?=$mt('Nombre','Name')?></dt><dd data-detail-name></dd>
        <dt><?=$mt('Descripción','Description')?></dt><dd data-detail-description></dd>
        <dt><?=$mt('Estado','Status')?></dt><dd data-detail-status></dd>
        <dt><?=$mt('Monitores asociados','Associated monitors')?></dt><dd data-detail-monitors></dd>
        <dt data-detail-group><?=$mt('Destinatarios','Recipients')?></dt><dd data-detail-group data-detail-recipients></dd>
      </dl>
    </div>
    <div class="modal-actions">
      <button type="button" class="soft modal-close" data-catalog-dismiss><i class="fa-solid fa-xmark" aria-hidden="true"></i>
        <span data-detail-close hidden><?=$mt('Cerrar','Close')?></span><span data-editor-cancel><?=$mt('Cancelar','Cancel')?></span></button>
      <button class="primary" type="submit" form="infraCatalogForm" data-catalog-submit><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$mt('Guardar','Save')?></button>
      <button class="primary" type="submit" form="infraCatalogTestForm" data-catalog-send hidden><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?=$mt('Enviar prueba','Send test')?></button>
    </div>
  </div>
  <script type="application/json" data-catalog-config><?=json_encode(['labels'=>$catalogLabels,'text'=>$catalogStrings,'errors'=>$errors],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?></script>
</div>
