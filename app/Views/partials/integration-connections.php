<?php
require_once $root.'/app/Services/IntegrationConnections.php';
$it=static fn(string $es,string $en): string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
$ih=static fn($v): string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$canManage=in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!zynkoIsImpersonating()
    &&zynkoPlanAllowsModule(zynkoPlanContext(appDb(),(int)$_SESSION['user']['tenant_id'],false),'integrations');
$canProvision=$canManage&&zynkoPlanAllowsModule(zynkoPlanContext(appDb(),(int)$_SESSION['user']['tenant_id'],false),'api');
$central=isMainOwnerOnly()&&!zynkoIsImpersonating();
try {
    $connectionsService=new IntegrationConnections(appDb(),(int)$_SESSION['user']['tenant_id'],(int)$_SESSION['user']['id'],$root,$env);
    $availability=$connectionsService->availability();
    $connections=$canManage?$connectionsService->connections():[];
}catch(PDOException $e){
    ?><p class="panel"><?=$it('Aplica la actualización SQL de Integraciones para habilitar el catálogo.','Apply the Integrations SQL upgrade to enable the catalog.')?></p><?php
    return;
}
$activity=($_GET['connection_activity']??'')==='1'&&$canManage;
$tab=!$activity&&($_GET['connections']??'')==='1';
?>
<section class="panel spaced ic-panel" id="integration-connections">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-plug"></i></span><div><b><?=$it('Administración de integraciones','Integration administration')?></b><small><?=$tab?$ih($_SESSION['user']['company']??''):$it('Catálogo de sistemas y productos','System and product catalog')?></small></div></div>
  <nav class="ic-tabs" aria-label="<?=$it('Secciones de integraciones','Integration sections')?>">
    <a class="<?=$tab||$activity?'':'active'?>" href="?page=integrations#integration-connections"><i class="fa-solid fa-layer-group"></i> <?=$it('Catálogo','Catalog')?></a>
    <a class="<?=$tab?'active':''?>" href="?page=integrations&amp;connections=1#integration-connections"><i class="fa-solid fa-link"></i> <?=$it('Conexiones','Connections')?></a>
    <?php if($canManage):?><a class="<?=$activity?'active':''?>" href="?page=integrations&amp;connection_activity=1#integration-connections"><i class="fa-solid fa-clock-rotate-left"></i> <?=$it('Actividad','Activity')?></a><?php endif;?>
  </nav>
  <?php if($activity):?>
    <h3><?=$it('Últimas 50 operaciones de esta empresa','Last 50 operations for this company')?></h3>
    <?php $labels=['catalog'=>['Disponibilidad del catálogo','Catalog availability'],'save'=>['Guardar conexión','Save connection'],'test'=>['Prueba funcional','Functional check'],'enable'=>['Habilitar','Enable'],'disable'=>['Deshabilitar','Disable'],'revoke'=>['Revocar','Revoke'],'delete'=>['Retirar','Remove']];
    $history=$connectionsService->activity();require __DIR__.'/integration-diagnostic-labels.php';
    foreach($history as $entry):$event=json_decode($entry['context_json']??'',true)?:[]; $verb=$labels[$event['operation']??'']??['Operación','Operation']; ?>
      <div class="ic-row"><span class="kpi-icon"><i class="fa-solid fa-clock-rotate-left"></i></span><div class="ic-item">
      <b><?=$it(...$verb)?><?=!empty($event['connection_id'])?' · #'.(int)$event['connection_id']:''?></b>
      <small><?=$ih($entry['created_at'])?> · <?=$ih($entry['actor']??'#'.(int)$entry['user_id'])?></small>
      <?php if(isset($integrationStages[$event['stage']??''])):?><small><?=$it(...$integrationStages[$event['stage']])?><?=!empty($event['http_status'])?' · HTTP '.(int)$event['http_status']:''?></small><?php endif;?>
      </div><span class="ui-badge <?=in_array($event['result']??'',['up','recorded'],true)?'success':'muted'?>"><?=$it(...($integrationResults[$event['result']??'']??['Sin resultado','No result']))?></span></div>
    <?php endforeach;if(!$history):?><p><?=$it('Aún no hay actividad de conexiones.','There is no connection activity yet.')?></p><?php endif;?>
  <?php elseif(!$tab):?>
    <?php foreach(IntegrationConnections::CATALOG as $product=>[$label,$icon,$state]): $enabled=($availability[$product]??1)==1; ?>
      <div class="ic-row"><span class="kpi-icon"><i class="fa-solid <?=$ih($icon)?>"></i></span><div class="ic-item"><b><?=$ih($label)?></b><small><?=$state==='future'?$it('Futura','Planned'):(!$enabled?$it('Deshabilitada','Disabled'):($state==='pilot'?$it('Piloto existente · configuración privada','Existing pilot · private configuration'):$it('Disponible · requiere plan API','Available · API plan required')))?></small></div>
      <?php if($central&&$state!=='future'):?><button class="soft ic-action" data-ic-command="catalog" data-product="<?=$ih($product)?>" data-enabled="<?=$enabled?'0':'1'?>"><i class="fa-solid <?=$enabled?'fa-ban':'fa-circle-check'?>"></i> <?=$enabled?$it('Deshabilitar en catálogo','Disable in catalog'):$it('Habilitar en catálogo','Enable in catalog')?></button><?php endif;?></div>
    <?php endforeach;?>
  <?php else:?>
    <div class="premium-kpis ic-kpis"><article><span class="kpi-icon"><i class="fa-solid fa-link"></i></span><div><b><?=count($connections)?></b><small><?=$it('Conexiones','Connections')?></small></div></article><article><span class="kpi-icon"><i class="fa-solid fa-toggle-on"></i></span><div><b><?=count(array_filter($connections,static fn($r)=>$r['status']==='enabled'&&!empty($r['key_valid'])&&($availability[$r['product_code']]??1)==1))?></b><small><?=$it('Habilitadas','Enabled')?></small></div></article></div>
    <?php if($canManage):?><button class="primary ic-action" data-open="integrationConnectionModal" data-ic-edit="{}"><i class="fa-solid fa-circle-plus"></i> <?=$it('Nueva conexión','New connection')?></button><?php endif;?>
    <?php foreach($connections as $r): ?>
      <div class="ic-row"><span class="kpi-icon"><i class="fa-solid fa-globe"></i></span><div class="ic-item"><b><?=$ih($r['label'])?></b><small><?=$ih($r['installation_ref'])?> · <?=$r['status']==='revoked'?$it('Revocada','Revoked'):(($r['product_code']==='external'&&!$r['key_valid'])?$it('Clave vencida o revocada','Expired or revoked key'):(($availability[$r['product_code']]??1)!=1?$it('Catálogo deshabilitado','Catalog disabled'):($r['status']==='enabled'?$it('Habilitada','Enabled'):$it('Deshabilitada','Disabled'))))?></small><small><?=$r['verified_at']?$it('Última lectura verificada','Last verified read').' '.$ih($r['verified_at']):$it('Sin lectura verificada','No verified read')?></small></div>
      <details><summary class="ic-action"><i class="fa-solid fa-ellipsis"></i> <?=$it('Acciones','Actions')?></summary><div class="ic-menu">
       <?php if($r['status']!=='revoked'):?>
        <?php if($canManage):?><button class="soft ic-action" data-open="integrationConnectionModal" data-ic-edit="<?=$ih(json_encode($r,JSON_THROW_ON_ERROR))?>"><i class="fa-solid fa-pen"></i> <?=$it('Editar','Edit')?></button><?php endif;?>
        <?php foreach(['test'=>['fa-flask','Probar conexión','Test connection'],'enable'=>['fa-toggle-on','Habilitar','Enable'],'disable'=>['fa-toggle-off','Deshabilitar','Disable'],'revoke'=>['fa-lock','Revocar vínculo','Revoke connection']] as $op=>[$ic,$es,$en]):if(!$canProvision&&$r['product_code']==='external'&&in_array($op,['test','enable'],true))continue;?>
          <button class="soft ic-action" data-ic-command="<?=$op?>" data-id="<?=(int)$r['id']?>"><i class="fa-solid <?=$ic?>"></i> <?=$it($es,$en)?></button>
        <?php endforeach;?>
       <?php endif;?>
       <button class="soft ic-action" data-ic-command="delete" data-id="<?=(int)$r['id']?>"><i class="fa-solid fa-trash"></i> <?=$it('Retirar conexión','Remove connection')?></button>
      </div></details></div>
    <?php endforeach;?>
    <?php if(!$connections):?><p><?=$it('Aún no hay conexiones administradas para esta empresa. Las claves y webhooks existentes siguen disponibles abajo.','This company has no managed connections yet. Existing keys and webhooks remain available below.')?></p><?php endif;?>
  <?php endif;?>
</section>
<?php if($tab&&$canManage):?>
<div class="modal-shell" id="integrationConnectionModal" aria-hidden="true"><div class="modal-card api-integration-modal" role="dialog" aria-modal="true" aria-labelledby="ic-title">
<div class="modal-head"><div><b id="ic-title"><?=$it('Configurar conexión','Configure connection')?></b><small><?=$ih($_SESSION['user']['company']??'')?></small></div><button type="button" class="modal-close ic-action" aria-label="<?=$it('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button></div>
<form id="ic-form"><input type="hidden" name="connection_id"><div class="zynko-modal-scroll-body"><div class="settings-grid">
<label class="field"><span><?=$it('Nombre de conexión','Connection name')?> *</span><input name="label" maxlength="120" required></label>
<label class="field"><span><?=$it('Producto','Product')?></span><select name="product_code" class="select2"><option value="izzy_enterprise">IZZY Empresarial</option><?php if($canProvision):?><option value="external"><?=$it('API externa','External API')?></option><?php endif;?></select></label>
<label class="field"><span><?=$it('Identificador de instalación','Installation identifier')?> *</span><input name="installation_ref" maxlength="120" pattern="[a-z0-9][a-z0-9._-]{0,119}" required></label>
<label class="field"><span><?=$it('Clave API de esta empresa','API key for this company')?> *</span><select name="api_key_id" class="select2"><option value="">—</option><?php foreach($keys as $k):if(empty($k['revoked_at'])&&!empty($k['expires_at'])&&strtotime($k['expires_at'])>time()):?><option value="<?=(int)$k['id']?>" data-scopes="<?=$ih($k['scopes_json'])?>"><?=$ih($k['name'])?></option><?php endif;endforeach;?></select></label>
<label class="field"><span><?=$it('Credencial para la prueba','Probe credential')?></span><input type="password" name="credential" maxlength="100" autocomplete="new-password" placeholder="<?=$it('Vacío conserva la credencial guardada','Leave blank to retain the stored credential')?>"></label>
<label class="field full"><span><?=$it('Operaciones autorizadas','Authorized operations')?></span><select name="operations[]" class="select2" multiple></select></label>
<div class="field full" id="ic-native-help" hidden>
  <b><?=$it('Operación autorizada','Authorized operation')?></b>
  <span><i class="fa-solid fa-book-open" style="color:var(--brand,#08786f)" aria-hidden="true"></i> <?=$it('Consultar guías aprobadas de Facturación','Read approved Billing guides')?></span>
  <small><?=$it('El sondeo firmado comprueba la instalación autorizada y una fuente aprobada de Facturación. Guarda y luego usa Acciones → Probar conexión.','The signed check verifies the authorized installation and an approved Billing source. Save, then select Actions → Test connection.')?></small>
</div>
<p class="field full" id="ic-api-help"><?=$it('Guarda y luego usa Acciones → Probar conexión. La prueba requiere health:read, un canal activo y vencimiento. Revocar el vínculo conserva la clave original.','Save, then choose Actions → Test connection. The probe requires health:read, an active channel and expiration. Revoking the link preserves the original key.')?></p>
</div></div><div class="modal-actions"><button type="button" class="modal-close soft ic-action"><i class="fa-solid fa-xmark"></i> <?=$it('Cancelar','Cancel')?></button><button type="submit" class="primary ic-action"><i class="fa-solid fa-floppy-disk"></i> <?=$it('Guardar configuración','Save configuration')?></button></div></form></div></div>
<?php endif;?>
<style>
.ic-panel>.panel-head{display:flex;align-items:center;justify-content:flex-start;gap:12px}.ic-panel>.panel-head .premium-card-head-icon{color:#08786f;background:#e3f4ef;border-radius:9px;width:40px;height:40px;display:grid;place-items:center}.ic-panel .ic-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.ic-panel .ic-kpis article{display:flex;align-items:center;gap:8px;padding:10px;border:1px solid #dce6ed;border-radius:10px;min-height:65px}.ic-panel .ic-kpis .kpi-icon{flex:0 0 32px;width:32px;height:32px}.ic-panel [hidden],#ic-form [hidden]{display:none!important}.ic-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.ic-tabs a,.ic-action,.ic-row summary{background:#102a3b!important;color:#fff!important;border-radius:8px;padding:8px 12px}.ic-tabs a:first-child,.ic-action.primary{background:#08786f!important}.ic-tabs a:nth-child(2){background:#225b86!important}.ic-tabs a:nth-child(3){background:#594186!important}.ic-tabs a.active{box-shadow:inset 0 -3px #82d9d2}.ic-tabs a:focus-visible{outline:2px solid #43b8d0;outline-offset:2px}.ic-tabs a:hover,.ic-action:hover,.ic-row summary:hover{filter:brightness(.88)}.ic-tabs i,.ic-action i,.ic-row summary i{color:#92dafa!important}.ic-panel{padding:16px}.ic-row{display:flex;gap:12px;align-items:center;border-top:1px solid var(--border,#dce6ed);padding:12px 0}.ic-item{flex:1;min-width:0;overflow-wrap:anywhere}.ic-item small{display:block}.ic-menu{display:flex;flex-direction:column;gap:8px;margin-top:8px}.ic-kpis{margin:12px 0}.ic-row details summary{cursor:pointer;list-style:none}@media(max-width:600px){.ic-row{flex-wrap:wrap}.ic-row .ic-item{flex:1 1 calc(100% - 60px)}}
</style>
<script>
(()=>{
const csrf=<?=json_encode(authCsrfToken(),JSON_HEX_TAG)?>;
const panel=document.getElementById('integration-connections'),form=document.getElementById('ic-form');
const labels=<?=json_encode(array_map(static fn($m)=>$m[0],$permissionCatalog),JSON_HEX_TAG|JSON_HEX_AMP)?>;
async function send(data,button){
  data.set('action','integration_connection_change');data.set('csrf',csrf);button.disabled=true;
  try{
    const r=await (window.zynkoAuthenticatedFetch||fetch)('?page=integrations',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:data});
    const j=await r.json();
    if(!j.ok||data.get('operation')==='test'){await Swal.fire({title:'ZYNKO',text:j.message,icon:j.ok&&j.data.status==='up'?'success':'warning'});if(!j.ok)return;}
    location.reload();
  }catch(e){await Swal.fire({title:'ZYNKO',text:<?=json_encode(zynkoLanguage()==='en'?'The request failed.':'No se pudo completar la solicitud.')?>,icon:'error'});}
  finally{button.disabled=false;}
}
function operations(selected=[]){
  const native=form.elements.product_code.value==='izzy_enterprise';
  document.getElementById('ic-native-help').hidden=!native;
  document.getElementById('ic-api-help').hidden=native;
  for(const field of ['api_key_id','credential','operations[]'])form.elements[field].closest('label').hidden=native;
  form.elements.api_key_id.required=!native;
  const key=form.elements.api_key_id.selectedOptions[0];
  const scopes=JSON.parse(key?.dataset.scopes||'[]');
  const select=form.elements['operations[]'];select.replaceChildren();
  scopes.filter(s=>Object.hasOwn(labels,s)).forEach(s=>select.add(new Option(labels[s],s,false,selected.includes(s))));
  window.jQuery?.(select).trigger('change.select2');
}
if(form){
  window.jQuery?.(form.elements.api_key_id).on('change',()=>operations());window.jQuery?.(form.elements.product_code).on('change',()=>operations());
  panel.querySelectorAll('[data-ic-edit]').forEach(btn=>btn.addEventListener('click',()=>{
    form.reset();const row=JSON.parse(btn.dataset.icEdit);
    for(const name of ['connection_id','label','installation_ref','api_key_id'])form.elements[name].value=row[name==='connection_id'?'id':name]??'';
    window.jQuery?.(form.elements.api_key_id).trigger('change.select2');
    form.elements.product_code.value=row.product_code||'izzy_enterprise';window.jQuery?.(form.elements.product_code).trigger('change.select2');operations(JSON.parse(row.operations_json||'[]'));
  }));
  form.addEventListener('submit',e=>{e.preventDefault();const data=new FormData(form);data.set('operation','save');send(data,e.submitter);});
}
panel.querySelectorAll('[data-ic-command]').forEach(btn=>btn.onclick=async()=>{
  const op=btn.dataset.icCommand;
  if(['delete','revoke','catalog'].includes(op)){
    const answer=await Swal.fire({title:<?=json_encode(zynkoLanguage()==='en'?'Confirm change':'Confirmar cambio')?>,icon:'warning',showCancelButton:true});
    if(!answer.isConfirmed)return;
  }
  const data=new FormData();data.set('operation',op);data.set('connection_id',btn.dataset.id||'');
  data.set('product_code',btn.dataset.product||'');data.set('enabled',btn.dataset.enabled||'');send(data,btn);
});
})();
</script>
