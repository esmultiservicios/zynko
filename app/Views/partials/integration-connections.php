<?php
require_once $root.'/app/Services/IntegrationConnections.php';
$it=static fn(string $es,string $en): string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
$ih=static fn($v): string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$connectionPlan=zynkoPlanContext(appDb(),(int)$_SESSION['user']['tenant_id'],false);
$canManage=in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!zynkoIsImpersonating()
    &&zynkoPlanAllowsModule($connectionPlan,'integrations');
$canProvision=$canManage&&zynkoPlanAllowsModule($connectionPlan,'api');
$central=isMainOwnerOnly()&&!zynkoIsImpersonating();
$activity=($_GET['connection_activity']??'')==='1'&&$canManage;
$tab=!$activity&&($_GET['connections']??'')==='1';
try {
    $connectionsService=new IntegrationConnections(appDb(),(int)$_SESSION['user']['tenant_id'],(int)$_SESSION['user']['id'],$root,$env);
    $availability=$connectionsService->availability();
    $connections=$canManage?array_values(array_filter($connectionsService->connections(),static fn(array $row)=>
        !in_array(NivoNativeRegistry::POLICY,json_decode($row['operations_json'],true)?:[],true))):[];
    $history=$canManage&&!$tab?$connectionsService->activity():[];
    $canConfigure=[
        'izzy_enterprise'=>$canManage&&($availability['izzy_enterprise']??1)==1
            &&$connectionsService->hasAuthorizedNativeInstallation(),
        'external'=>$canProvision&&($availability['external']??1)==1,
    ];
}catch(PDOException $e){
    ?><p class="panel"><?=$it('Aplica la actualización SQL de Integraciones para habilitar el catálogo.','Apply the Integrations SQL upgrade to enable the catalog.')?></p><?php
    return;
}
$requestedProduct=$_GET['configure']??null;
$configure=$tab&&is_string($requestedProduct)&&!empty($canConfigure[$requestedProduct])?$requestedProduct:null;
$editableConnections=$configure===null?[]:array_values(array_filter($connections,
    static fn($row)=>$row['product_code']===$configure&&$row['status']!=='revoked'));
$configureId=count($editableConnections)===1?(int)$editableConnections[0]['id']:0;
if(count($editableConnections)>1)$configure=null;
?>
<section class="panel spaced ic-panel" id="integration-connections">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-plug" aria-hidden="true"></i></span><div><b><?=$it('Administración de integraciones','Integration administration')?></b><small><?=$tab?$ih($_SESSION['user']['company']??''):$it('Conecta y administra tus sistemas empresariales.','Connect and manage your business systems.')?></small></div></div>
  <nav class="ic-tabs" aria-label="<?=$it('Secciones de integraciones','Integration sections')?>">
    <a data-zynko-tone="primary" class="<?=$tab||$activity?'':'active'?>" href="?page=integrations#integration-connections"><i class="fa-solid fa-layer-group"></i> <?=$it('Catálogo','Catalog')?></a>
    <a data-zynko-tone="info" class="<?=$tab?'active':''?>" href="?page=integrations&amp;connections=1#integration-connections"><i class="fa-solid fa-link"></i> <?=$it('Conexiones','Connections')?></a>
    <?php if($canManage):?><a data-zynko-tone="primary" href="?page=integrations&amp;connections=1#nivo-private"><i class="fa-solid fa-robot" aria-hidden="true"></i> <?=$it('NIVO privado','Private NIVO')?></a><?php endif;?>
    <?php if($canManage):?><a data-zynko-tone="advanced" class="<?=$activity?'active':''?>" href="?page=integrations&amp;connection_activity=1#integration-connections"><i class="fa-solid fa-clock-rotate-left"></i> <?=$it('Actividad','Activity')?></a><?php endif;?>
  </nav>
  <?php if($activity):?>
    <h3><?=$it('Últimas 50 operaciones de esta empresa','Last 50 operations for this company')?></h3>
    <?php $labels=['catalog'=>['Disponibilidad del catálogo','Catalog availability'],'save'=>['Guardar conexión','Save connection'],'test'=>['Prueba funcional','Functional check'],'enable'=>['Habilitar','Enable'],'disable'=>['Deshabilitar','Disable'],'revoke'=>['Revocar','Revoke'],'delete'=>['Retirar','Remove'],
        'nivo_policy'=>['Guardar capacidades de NIVO privado','Save private NIVO capabilities'],'nivo_revoke'=>['Revocar NIVO privado','Revoke private NIVO']];
    require __DIR__.'/integration-diagnostic-labels.php';
    foreach($history as $entry):$event=json_decode($entry['context_json']??'',true)?:[]; $verb=$labels[$event['operation']??'']??['Operación','Operation']; ?>
      <div class="ic-row"><span class="kpi-icon"><i class="fa-solid fa-clock-rotate-left"></i></span><div class="ic-item">
      <b><?=$it(...$verb)?><?=!empty($event['connection_id'])?' · #'.(int)$event['connection_id']:''?></b>
      <small><?=$ih($entry['created_at'])?> · <?=$ih($entry['actor']??'#'.(int)$entry['user_id'])?></small>
      <?php if(isset($integrationStages[$event['stage']??''])):?><small><?=$it(...$integrationStages[$event['stage']])?><?=!empty($event['http_status'])?' · HTTP '.(int)$event['http_status']:''?></small><?php endif;?>
      </div><span class="ui-badge <?=in_array($event['result']??'',['up','recorded'],true)?'success':'muted'?>"><?=$it(...($integrationResults[$event['result']??'']??['Sin resultado','No result']))?></span></div>
    <?php endforeach;if(!$history):?><p><?=$it('Aún no hay actividad de conexiones.','There is no connection activity yet.')?></p><?php endif;?>
  <?php elseif(!$tab):?>
    <?php require __DIR__.'/integration-catalog.php';?>
  <?php else:?>
    <?php if($canManage)require __DIR__.'/nivo-private-integrations.php';?>
    <div data-ic-connection-results>
    <div class="premium-kpis ic-kpis"><article><span class="kpi-icon"><i class="fa-solid fa-link"></i></span><div><b><?=count($connections)?></b><small><?=$it('Conexiones','Connections')?></small></div></article><article><span class="kpi-icon"><i class="fa-solid fa-toggle-on"></i></span><div><b><?=count(array_filter($connections,static fn($r)=>$r['status']==='enabled'&&!empty($r['key_valid'])&&($availability[$r['product_code']]??1)==1))?></b><small><?=$it('Habilitadas','Enabled')?></small></div></article></div>
    <?php if($canManage):?><button class="primary ic-action" data-ic-edit="{}"><i class="fa-solid fa-circle-plus"></i> <?=$it('Nueva conexión','New connection')?></button><?php endif;?>
    <?php foreach($connections as $r): ?>
      <div class="ic-row" id="ic-connection-<?=(int)$r['id']?>"><span class="kpi-icon"><i class="fa-solid fa-globe"></i></span><div class="ic-item"><b><?=$ih($r['label'])?></b><small><?=$ih($r['installation_ref'])?> · <?=$r['status']==='revoked'?$it('Revocada','Revoked'):(($r['product_code']==='external'&&!$r['key_valid'])?$it('Clave vencida o revocada','Expired or revoked key'):(($availability[$r['product_code']]??1)!=1?$it('Catálogo deshabilitado','Catalog disabled'):($r['status']==='enabled'?$it('Habilitada','Enabled'):$it('Deshabilitada','Disabled'))))?></small><small><?=$r['verified_at']?$it('Última lectura verificada','Last verified read').' '.$ih($r['verified_at']):$it('Sin lectura verificada','No verified read')?></small></div>
      <div class="user-action-wrap">
      <button class="user-action-toggle" type="button" aria-haspopup="menu" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span><?=$it('Acciones','Actions')?></span><i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
      <div class="user-action-menu" role="menu">
       <?php if($r['status']!=='revoked'):?>
        <?php if($canManage):?><button type="button" role="menuitem" data-ic-edit="<?=$ih(json_encode($r,JSON_THROW_ON_ERROR))?>"><i class="fa-solid fa-pen" aria-hidden="true"></i><span><b><?=$it('Editar','Edit')?></b><small><?=$it('Abre la configuración guardada.','Open the saved settings.')?></small></span></button><?php endif;?>
        <?php foreach([
            'test'=>['fa-flask',['Probar conexión','Test connection'],['Comprueba el acceso y la lectura funcional.','Check access and functional read.']],
            'enable'=>['fa-toggle-on',['Habilitar','Enable'],['Activa el vínculo si ya verificaste la lectura.','Enable the connection after verifying the read.']],
            'disable'=>['fa-toggle-off',['Deshabilitar','Disable'],['Suspende el vínculo y conserva la configuración.','Pause the connection and retain its settings.']],
            'revoke'=>['fa-right-from-bracket',['Revocar vínculo','Revoke connection'],['Retira el acceso de esta conexión.','Remove access for this connection.']],
        ] as $op=>[$ic,$title,$subtitle]):if(!$canProvision&&$r['product_code']==='external'&&in_array($op,['test','enable'],true))continue;?>
          <button type="button" role="menuitem" data-ic-command="<?=$op?>" data-id="<?=(int)$r['id']?>"><i class="fa-solid <?=$ic?>" aria-hidden="true"></i><span><b><?=$it(...$title)?></b><small><?=$it(...$subtitle)?></small></span></button>
        <?php endforeach;?>
       <?php endif;?>
       <button type="button" role="menuitem" data-ic-command="delete" data-id="<?=(int)$r['id']?>"><i class="fa-solid fa-trash" aria-hidden="true"></i><span><b><?=$it('Retirar conexión','Remove connection')?></b><small><?=$it('Quita el vínculo del listado.','Remove this connection from the list.')?></small></span></button>
      </div></div></div>
    <?php endforeach;?>
    <?php if(!$connections):?><p><?=$it('Aún no hay conexiones administradas para esta empresa. Las claves y webhooks existentes siguen disponibles abajo.','This company has no managed connections yet. Existing keys and webhooks remain available below.')?></p><?php endif;?>
    </div>
  <?php endif;?>
  <?php if($canManage):?>
  <script type="application/json" data-ic-records><?=json_encode([
      'products'=>array_keys(array_filter($canConfigure)),
      'connections'=>array_values(array_map(static fn($row)=>array_intersect_key($row,array_flip([
          'id','label','product_code','installation_ref','api_key_id','operations_json',
      ])),array_filter($connections,static fn($row)=>$row['status']!=='revoked'))),
  ],JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
  <?php endif;?>
</section>
<?php if($canManage):?>
<div class="modal-shell" id="integrationConnectionModal" data-zynko-viewport aria-hidden="true"><div class="modal-card api-integration-modal zynko-premium-editor" role="dialog" aria-modal="true" aria-labelledby="ic-title">
<div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-link" aria-hidden="true"></i></span><span class="modal-title-copy"><b id="ic-title"><?=$it('Configurar conexión','Configure connection')?></b><small><?=$ih($_SESSION['user']['company']??'')?></small></span></div><button type="button" class="modal-close ic-action" aria-label="<?=$it('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button></div>
<form id="ic-form" class="zynko-modal-form" data-configure="<?=$ih($configure??'')?>" data-configure-id="<?=$configureId?>"><input type="hidden" name="connection_id"><div class="zynko-modal-scroll-body"><div class="settings-grid">
<section class="ic-connection-choices full" hidden aria-labelledby="ic-choice-title">
    <h3 id="ic-choice-title"><?=$it('Selecciona una conexión','Choose a connection')?></h3>
    <div data-ic-choices></div>
    <button type="button" data-ic-new-choice data-zynko-tone="primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$it('Nueva conexión','New connection')?></button>
</section>
<div class="zynko-editor-section full" data-zynko-tone="primary"><i class="fa-solid fa-link" aria-hidden="true"></i><h3><?=$it('Información de la conexión','Connection information')?></h3></div>
<label class="field"><span><?=$it('Nombre de conexión','Connection name')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-signature" aria-hidden="true"></i><input name="label" maxlength="120" required></span></label>
<label class="field" for="ic-product"><span><?=$it('Producto','Product')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-cube" aria-hidden="true"></i><select id="ic-product" name="product_code" class="select2" required><option value="izzy_enterprise">IZZY Empresarial</option><?php if($canProvision):?><option value="external"><?=$it('API externa','External API')?></option><?php endif;?></select></span></label>
<label class="field full"><span><?=$it('Identificador de instalación','Installation identifier')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-fingerprint" aria-hidden="true"></i><input name="installation_ref" maxlength="120" pattern="[a-z0-9](?:[a-z0-9._]|-){0,119}" required></span></label>
<label class="field" for="ic-api-key"><span><?=$it('Clave API de esta empresa','API key for this company')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-key" aria-hidden="true"></i><select id="ic-api-key" name="api_key_id" class="select2"><option value="">—</option><?php foreach($keys as $k):if(empty($k['revoked_at'])&&!empty($k['expires_at'])&&strtotime($k['expires_at'])>time()):?><option value="<?=(int)$k['id']?>" data-scopes="<?=$ih($k['scopes_json'])?>"><?=$ih($k['name'])?></option><?php endif;endforeach;?></select></span></label>
<label class="field"><span><?=$it('Credencial para la prueba','Probe credential')?></span><span class="zynko-editor-input"><i class="fa-solid fa-lock" aria-hidden="true"></i><input type="password" name="credential" maxlength="100" autocomplete="new-password" placeholder="<?=$it('Vacío conserva la credencial guardada','Leave blank to retain the stored credential')?>"></span></label>
<div class="zynko-editor-section full" data-zynko-tone="info"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><h3><?=$it('Operación autorizada','Authorized operation')?></h3></div>
<label class="field full"><span><?=$it('Operaciones autorizadas','Authorized operations')?></span><select name="operations[]" class="select2" multiple></select></label>
<div class="field full" id="ic-native-help" hidden>
  <span><i class="fa-solid fa-book-open" style="color:var(--brand,#08786f)" aria-hidden="true"></i> <?=$it('Consultar guías aprobadas de Facturación','Read approved Billing guides')?></span>
</div>
<div class="zynko-editor-section full" data-zynko-tone="warning"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i><h3><?=$it('Validación de la conexión','Connection validation')?></h3></div>
<p class="field full" id="ic-native-validation" hidden><?=$it('El sondeo firmado comprueba la instalación autorizada y una fuente aprobada de Facturación. Guarda y luego usa Acciones → Probar conexión.','The signed check verifies the authorized installation and an approved Billing source. Save, then select Actions → Test connection.')?></p>
<p class="field full" id="ic-api-help"><?=$it('Guarda y luego usa Acciones → Probar conexión. La prueba requiere health:read, un canal activo y vencimiento. Revocar el vínculo conserva la clave original.','Save, then choose Actions → Test connection. The probe requires health:read, an active channel and expiration. Revoking the link preserves the original key.')?></p>
</div></div><div class="modal-actions"><button type="button" class="modal-close soft ic-action" data-zynko-tone="secondary"><i class="fa-solid fa-xmark"></i> <?=$it('Cancelar','Cancel')?></button><button type="submit" class="primary ic-action" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$it('Guardar configuración','Save configuration')?></button></div></form></div></div>
<?php endif;?>
<style>
.ic-panel>.panel-head{display:flex;align-items:center;justify-content:flex-start;gap:12px}.ic-panel>.panel-head .premium-card-head-icon{color:#08786f;background:#e3f4ef;border-radius:9px;width:40px;height:40px;display:grid;place-items:center}.ic-panel .ic-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.ic-panel .ic-kpis article{display:flex;align-items:center;gap:8px;padding:10px;border:1px solid #dce6ed;border-radius:10px;min-height:65px}.ic-panel .ic-kpis .kpi-icon{flex:0 0 32px;width:32px;height:32px}.ic-panel [hidden],#ic-form [hidden]{display:none!important}.ic-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.ic-tabs a,.ic-action,.ic-row summary{background:#102a3b!important;color:#fff!important;border-radius:8px;padding:8px 12px}.ic-tabs a:first-child,.ic-action.primary{background:#08786f!important}.ic-tabs a:nth-child(2){background:#225b86!important}.ic-tabs a:nth-child(3){background:#594186!important}.ic-tabs a:hover,.ic-action:hover,.ic-row summary:hover{filter:brightness(.88)}.ic-tabs i,.ic-action i,.ic-row summary i{color:#92dafa!important}.ic-panel{padding:16px}.ic-row{display:flex;gap:12px;align-items:center;border-top:1px solid var(--border,#dce6ed);padding:12px 0}.ic-item{flex:1;min-width:0;overflow-wrap:anywhere}.ic-item small{display:block}.ic-menu{display:flex;flex-direction:column;gap:8px;margin-top:8px}.ic-kpis{margin:12px 0}.ic-row details summary{cursor:pointer;list-style:none}@media(max-width:600px){.ic-row{flex-wrap:wrap}.ic-row .ic-item{flex:1 1 calc(100% - 60px)}}
</style>
<script>
(()=>{
const csrf=<?=json_encode(authCsrfToken(),JSON_HEX_TAG)?>;
const panel=document.getElementById('integration-connections'),form=document.getElementById('ic-form');
const labels=<?=json_encode(array_map(static fn($m)=>$m[0],$permissionCatalog),JSON_HEX_TAG|JSON_HEX_AMP)?>;
const tr=(es,en)=>document.documentElement.lang==='en'?en:es;
let formSession=0;
async function refreshConnections(){
  const response=await fetch(location.href,{cache:'no-store'});
  if(!response.ok)throw new Error();
  const fresh=new DOMParser().parseFromString(await response.text(),'text/html').getElementById(panel.id);
  if(!fresh?.querySelector('[data-ic-records]'))throw new Error();
  const focused=document.activeElement;
  const activeRow=focused?.closest('[id^="ic-connection-"]');
  const replace=selector=>{
    const current=panel.querySelector(selector),next=fresh.querySelector(selector);
    if(current&&next)current.replaceWith(next);
  };
  replace('[data-ic-records]');
  replace('[data-ic-connection-results]');
  for(const card of panel.querySelectorAll('[data-ic-card]')){
    const next=fresh.querySelector('[data-ic-card="'+CSS.escape(card.dataset.icCard)+'"] .ic-catalog-card-head .ui-badge');
    if(next)card.querySelector('.ic-catalog-card-head .ui-badge').replaceWith(next);
  }
  for(const template of panel.querySelectorAll('template[data-ic-product]')){
    replace('template[data-ic-product="'+CSS.escape(template.dataset.icProduct)+'"]');
  }
  if(activeRow&&!focused.isConnected){
    document.getElementById(activeRow.id)?.querySelector('.user-action-toggle')?.focus({preventScroll:true});
  }else if(focused?.matches('[data-ic-edit]')&&!focused.isConnected){
    panel.querySelector('[data-ic-edit]')?.focus({preventScroll:true});
  }
  panel.dispatchEvent(new Event('zynko:connectionsaved'));
}
async function send(data,button){
  const submittedSession=formSession;
  data.set('action','integration_connection_change');data.set('csrf',csrf);button.disabled=true;
  try{
    const r=await (window.zynkoAuthenticatedFetch||fetch)('?page=integrations',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:data});
    const j=await r.json();
    if(!j.ok||data.get('operation')==='test'){
      let message=j.message;
      if(j.ok){
        try{await refreshConnections();}
        catch{message=(message||'')+' '+tr('No se pudieron actualizar los datos de la pantalla.','The on-screen data could not be refreshed.');}
      }
      window.showNotify?.(!j.ok?'error':(j.data?.status==='up'?'success':'warning'),tr('Prueba de conexión','Connection test'),message);
      return;
    }
    if(data.get('operation')==='save'){
      if(submittedSession===formSession)window.ZynkoModal.close('#integrationConnectionModal');
      try{
        await refreshConnections();
        window.showNotify?.('success',tr('Configuración guardada','Configuration saved'));
      }catch{
        window.showNotify?.('warning',tr('La configuración se guardó. No se pudieron actualizar los datos de la pantalla.','The configuration was saved. The on-screen data could not be refreshed.'));
      }
      return;
    }
    location.reload();
  }catch(e){window.showNotify?.('error',tr('No se pudo completar la solicitud.','The request failed.'));}
  finally{button.disabled=false;}
}
function operations(selected=[]){
  const native=form.elements.product_code.value==='izzy_enterprise';
  document.getElementById('ic-native-help').hidden=!native;
  document.getElementById('ic-native-validation').hidden=!native;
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
  const shell=form.closest('.modal-shell');
  const choices=form.querySelector('.ic-connection-choices');
  const grid=choices.parentElement;
  const submit=form.querySelector('button[type="submit"]');
  const loadConnection=row=>{
    formSession++;
    choices.hidden=true;
    grid.removeAttribute('data-ic-picking');
    submit.hidden=false;
    form.reset();
    for(const name of ['connection_id','label','installation_ref','api_key_id'])form.elements[name].value=row[name==='connection_id'?'id':name]??'';
    window.jQuery?.(form.elements.api_key_id).trigger('change.select2');
    form.elements.product_code.value=row.product_code||'izzy_enterprise';
    window.jQuery?.(form.elements.product_code).trigger('change.select2');
    operations(JSON.parse(row.operations_json||'[]'));
  };
  window.jQuery?.(form.elements.api_key_id).on('change',()=>operations());window.jQuery?.(form.elements.product_code).on('change',()=>operations());
  document.addEventListener('click',event=>{
    const edit=event.target.closest('[data-ic-edit]');
    const configure=event.target.closest('[data-ic-configure]');
    if(edit){
      loadConnection(JSON.parse(edit.dataset.icEdit));
      window.ZynkoModal.open(shell,edit);
    }else if(configure){
      const product=configure.dataset.icConfigure;
      const {products,connections}=JSON.parse(panel.querySelector('[data-ic-records]').textContent);
      if(!products.includes(product))return;
      const matches=connections.filter(row=>row.product_code===product);
      const draft={product_code:product};
      loadConnection(matches.length===1?matches[0]:draft);
      if(matches.length>1){
        const choose=row=>{
          loadConnection(row);
          window.ZynkoModal.focus(shell);
        };
        choices.querySelector('[data-ic-choices]').replaceChildren(...matches.map(row=>{
          const button=document.createElement('button');
          button.type='button';
          button.dataset.zynkoTone='info';
          button.textContent=row.label+' · '+row.installation_ref;
          button.onclick=()=>choose(row);
          return button;
        }));
        choices.querySelector('[data-ic-new-choice]').onclick=()=>choose(draft);
        grid.setAttribute('data-ic-picking','');
        choices.hidden=false;
        submit.hidden=true;
      }
      window.ZynkoModal.open(shell,configure);
      if(matches.length>1)requestAnimationFrame(()=>choices.querySelector('button').focus({preventScroll:true}));
    }
  });
  if(form.dataset.configure)document.addEventListener('DOMContentLoaded',()=>{
    const edit=panel.querySelector('#ic-connection-'+form.dataset.configureId+' [data-ic-edit]');
    loadConnection(edit?JSON.parse(edit.dataset.icEdit):{product_code:form.dataset.configure});
    window.ZynkoModal.open('#integrationConnectionModal');
    const url=new URL(location.href);
    url.searchParams.delete('configure');history.replaceState(history.state,'',url);
  },{once:true});
  form.addEventListener('submit',e=>{e.preventDefault();if(submit.hidden||submit.disabled)return;const data=new FormData(form);data.set('operation','save');send(data,e.submitter||submit);});
}
panel.querySelectorAll('[data-ic-command]').forEach(btn=>btn.onclick=async()=>{
  const op=btn.dataset.icCommand;
  if(['delete','revoke','catalog'].includes(op)){
    window.ZynkoActionMenu?.close(panel,true);
    const answer=await Swal.fire({title:btn.querySelector('b')?.textContent||btn.textContent.trim(),icon:'warning',showCancelButton:true,
      confirmTone:op!=='catalog'||btn.dataset.enabled==='0'?'danger':'primary'});
    if(!answer.isConfirmed)return;
  }
  const data=new FormData();data.set('operation',op);data.set('connection_id',btn.dataset.id||'');
  data.set('product_code',btn.dataset.product||'');data.set('enabled',btn.dataset.enabled||'');send(data,btn);
});
})();
</script>
