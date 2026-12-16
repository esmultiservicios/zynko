<?php
$nativeInstallations=(new NivoNativeRegistry(appDb(),$env))->installations((int)$_SESSION['user']['tenant_id']);
$nativeCanSave=$canProvision&&zynkoPlanAllowsModule($connectionPlan,'chatbot');
$nativeStates=[
    'unconfigured'=>['Sin configurar','Unconfigured'], 'legacy'=>['Vínculo anterior','Legacy connection'],
    'disabled'=>['Deshabilitada','Disabled'], 'enabled'=>['Autorizada','Authorized'],
    'catalog_disabled'=>['Catálogo deshabilitado','Catalog disabled'], 'revoked'=>['Revocada','Revoked'],
];
?>
<section id="nivo-private" data-native-policies aria-labelledby="nivo-private-title">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-robot" aria-hidden="true"></i></span><div>
    <b id="nivo-private-title"><?=$it('NIVO privado','Private NIVO')?></b>
    <small><?=$it('Aplicaciones, instalaciones y herramientas de lectura autorizadas.','Authorized applications, installations and read tools.')?></small>
  </div></div>
  <p><a href="?page=documentation#nivo-universal"><i class="fa-solid fa-circle-question" aria-hidden="true"></i> <?=$it('Guía de configuración y diagnóstico','Setup and diagnostics guide')?></a></p>
  <?php if(!$nativeInstallations):?><p><?=$it('Esta empresa todavía no tiene instalaciones privadas registradas.','This company has no registered private installations yet.')?></p><?php endif;?>
  <?php foreach($nativeInstallations as $ref=>$installation):
    $status=$installation['status']; $editable=!in_array($status,['legacy','revoked'],true); ?>
    <details class="panel spaced">
      <summary><i class="fa-solid fa-cube" aria-hidden="true"></i> <?=$ih($installation['product'])?> · <code><?=$ih($ref)?></code>
        <span class="ui-badge <?=$status==='enabled'?'success':'muted'?>"><?=$it(...$nativeStates[$status])?></span></summary>
      <p><code><?=$ih($installation['application'])?></code> · <?=$it('El adaptador verifica al usuario y ejecuta las lecturas.','The adapter verifies the user and performs reads.')?></p>
      <form method="post" action="?page=integrations&amp;connections=1#nivo-private" class="settings-grid">
        <input type="hidden" name="action" value="integration_connection_change">
        <input type="hidden" name="csrf" value="<?=$ih(authCsrfToken())?>">
        <input type="hidden" name="installation_ref" value="<?=$ih($ref)?>">
        <input type="hidden" name="revision" value="<?=$installation['revision']?>">
        <?php foreach($installation['modules'] as $module=>$info):
          $moduleGranted=in_array(NivoNativeRegistry::grant($module),$installation['grants'],true); ?>
        <fieldset class="full nivo-private-module"><legend><i class="fa-solid fa-layer-group" aria-hidden="true"></i> <?=$ih($info['name'])?> · <code><?=$ih($module)?></code></legend>
          <label class="switch-line"><input type="checkbox" name="nivo_grants[]" value="<?=$ih(NivoNativeRegistry::grant($module))?>" <?=$moduleGranted?'checked':''?> <?=(!$editable||!$nativeCanSave)?'disabled':''?>>
            <span class="switch-control" aria-hidden="true"></span><span class="switch-label-text"><?=$it('Habilitar módulo','Enable module')?> · <code><?=$ih($module)?>:read</code></span></label>
          <div class="api-scope-grid">
          <?php foreach($info['tools'] as $tool=>$permission):
            $grant=NivoNativeRegistry::grant($module,$tool); $selected=in_array($grant,$installation['grants'],true); ?>
            <label class="api-scope-card"><input type="checkbox" name="nivo_grants[]" value="<?=$ih($grant)?>" <?=$selected?'checked':''?> <?=(!$editable||!$nativeCanSave)?'disabled':''?>>
              <span class="api-scope-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span><span class="api-scope-text"><b><?=$ih($tool)?></b><small><code><?=$ih($permission)?></code></small></span></label>
          <?php endforeach;?>
          </div>
        </fieldset>
        <?php endforeach;?>
        <?php if($nativeCanSave&&$editable):?>
          <label class="full switch-line"><input type="checkbox" name="enabled" value="1" <?=$status==='enabled'?'checked':''?>>
            <span class="switch-control" aria-hidden="true"></span><span class="switch-label-text"><?=$it('Autorizar instalación','Authorize installation')?></span></label>
          <div class="full"><button type="submit" name="operation" value="nivo_policy" class="primary ic-action" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$it('Guardar capacidades','Save capabilities')?></button></div>
        <?php endif;?>
        <?php if($editable&&$installation['revision']>0):?>
          <div class="full"><button type="submit" name="operation" value="nivo_revoke" data-zynko-tone="danger"><i class="fa-solid fa-ban" aria-hidden="true"></i> <?=$it('Revocar instalación','Revoke installation')?></button></div>
        <?php endif;?>
      </form>
    </details>
  <?php endforeach;?>
</section>
<style>
#nivo-private .nivo-private-module{min-inline-size:0;padding:12px;border:1px solid var(--line);border-radius:12px;overflow-wrap:anywhere}
#nivo-private .nivo-private-module legend{padding-inline:5px}
#nivo-private .nivo-private-module legend i{color:var(--accent)}
#nivo-private .api-scope-grid:not(:empty){margin-block-start:12px}
#nivo-private .api-scope-grid .api-scope-card{min-height:0;align-items:center!important}
</style>
<script>
(()=>{
  const panel=document.querySelector('[data-native-policies]');
  panel.addEventListener('submit',async event=>{
    const button=event.submitter;
    if(!button)return;
    event.preventDefault();
    const form=event.target;
    if(form.dataset.saving==='1')return;
    const url=form.getAttribute('action');
    const body=new FormData(form);
    body.set('operation',button.value);
    form.dataset.saving='1';
    button.disabled=true;
    const english=document.documentElement.lang==='en';
    try{
      if(button.value==='nivo_revoke'){
        const accepted=await Swal.fire({title:english?'Revoke installation':'Revocar instalación',icon:'warning',confirmTone:'danger',
          text:english?'All sessions for this installation will lose access.':'Todas las sesiones de esta instalación perderán acceso.',
          showCancelButton:true,allowOutsideClick:false,confirmButtonText:english?'Revoke':'Revocar',
          cancelButtonText:english?'Cancel':'Cancelar',confirmButtonIcon:'fa-solid fa-ban'});
        if(!accepted.isConfirmed)return;
      }
      const response=await (window.zynkoAuthenticatedFetch||fetch)(url,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body});
      const result=await response.json();
      if(!result.ok){window.showNotify?.('error',english?'Private NIVO':'NIVO privado',result.message);return;}
      const refreshed=await fetch(url,{cache:'no-store'});
      const next=new DOMParser().parseFromString(await refreshed.text(),'text/html').querySelector('[data-native-policies]');
      if(!next)throw new Error();
      const ref=body.get('installation_ref');
      const input=[...next.querySelectorAll('[name=installation_ref]')].find(item=>item.value===ref);
      const details=input?.closest('details');
      panel.replaceChildren(...next.childNodes);
      if(details){details.open=true;details.querySelector('summary').focus({preventScroll:true});}
      window.showNotify?.('success',english?'Configuration saved':'Configuración guardada');
    }catch(error){window.showNotify?.('error',english?'Could not update the screen':'No se pudo actualizar la pantalla');}
    finally{delete form.dataset.saving;button.disabled=false;}
  });
})();
</script>
