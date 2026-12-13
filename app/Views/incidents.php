<?php
if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&isset($_GET['monitor_export'])){
    zynkoInfrastructureExport(is_string($_GET['monitor_export'])?$_GET['monitor_export']:'');
}
$title='Centro de incidencias';
require __DIR__.'/partials/top.php';
$user=$_SESSION['user'];
$tid=(int)$user['tenant_id'];
$manager=in_array($user['role'],['owner','admin'],true)&&!zynkoIsImpersonating();
$zone=zynkoSecurityTimezone(appDb(),$tid);
$center=new IncidentCenter(appDb(),$tid,$zone);
$monitorAdmin=zynkoInfrastructureAllowed();
$incidentView=!$monitorAdmin||isset($_GET['new'])||isset($_GET['id'])||($_GET['monitor_tab']??'')==='incidents';
$h=static fn($text)=>htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8');
$csrf=$h(authCsrfToken());
$filtersData=array_intersect_key($_GET,array_flip(['state','severity','service_id','owner_id','since']));
$filtersData=array_filter($filtersData,'is_string');
$incidentUrl=static fn(array $extra=[]):string=>'?'.http_build_query($extra+['page'=>'incidents','monitor_tab'=>'incidents']);
$notice=$_SESSION['zynko_incident_notice']??'';
unset($_SESSION['zynko_incident_notice']);
$q=appDb()->prepare("SELECT u.id,u.name FROM tenant_users m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND u.status='active' ORDER BY u.name");
$q->execute([$tid]);$users=$q->fetchAll();
?>
<?php if(!$monitorAdmin):?><section class="welcome">
  <div><h1><?=zynkoUiText('Centro de incidencias')?></h1><p><?=zynkoUiText('Seguimiento operativo de los productos y servicios de tu empresa.')?></p></div>
  <?php if($manager):?><a class="primary" href="<?=$h($incidentUrl(['new'=>1]))?>"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=zynkoUiText('Nueva incidencia')?></a><?php endif?>
</section><?php endif?>
<?php if($notice!==''):?><div class="notice" role="status"><?=$h(zynkoUiText($notice))?></div><?php endif?>
<?php if($monitorAdmin)require __DIR__.'/partials/infrastructure-monitors.php';?>
<?php
if(!$incidentView){require __DIR__.'/partials/bottom.php';return;}
$services=$center->services();
$serviceSize=8;
$servicePages=max(1,(int)ceil(count($services)/$serviceSize));
$servicePage=max(1,min($servicePages,(int)($_GET['service_page']??1)));
$servicePageRows=array_slice($services,($servicePage-1)*$serviceSize,$serviceSize);
$size=10;
$total=array_sum($center->counts($filtersData));
$pages=max(1,(int)ceil($total/$size));
$page=max(1,min($pages,(int)($_GET['incident_page']??1)));
$list=$center->list($filtersData,$size,($page-1)*$size);
$selection=max(0,(int)($_GET['id']??0));
$incident=$selection?$center->find($selection):null;
$impacts=$incident?$center->impacts($selection):[];
$history=$incident?$center->history($selection):[];
$linked=$incident?$center->linkedConversations($selection):[];
$counts=$center->counts(array_diff_key($filtersData,['state'=>true]));
$active=array_sum(array_intersect_key($counts,array_flip(IncidentCenter::ACTIVE_STATES)));
$date=$incident?(new DateTimeImmutable($incident['started_at'],new DateTimeZone('UTC')))->setTimezone($zone):new DateTimeImmutable('now',$zone);
$renderPages=static function(int $current,int $last,string $key)use($filtersData,$incidentUrl,$h):void{
    if($last<=1)return;
    $link=static fn(int $page):string=>$incidentUrl([$key=>$page]+$filtersData).($key==='service_page'?'#incidentServices':'#incidentListing');
    ?>
    <nav class="zynko-modal-pagination" aria-label="<?=zynkoUiText('Paginación')?>">
      <?php if($current>1):?><a class="infra-monitor-tab" href="<?=$h($link($current-1))?>" aria-label="<?=zynkoUiText('Anterior')?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a><?php endif?>
      <span class="zynko-modal-current-page" aria-current="page"><?=$current?> / <?=$last?></span>
      <?php if($current<$last):?><a class="infra-monitor-tab" href="<?=$h($link($current+1))?>" aria-label="<?=zynkoUiText('Siguiente')?>"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif?>
    </nav>
    <?php
};
?>
<section class="panel spaced incident-filter-panel">
  <form method="get" class="incident-center-filters">
    <input type="hidden" name="page" value="incidents"><input type="hidden" name="monitor_tab" value="incidents">
    <label class="field"><?=zynkoUiText('Estado')?><select name="state"><option value=""><?=zynkoUiText('Todos')?></option><option value="active" <?=($_GET['state']??'')==='active'?'selected':''?>><?=zynkoLanguage()==='en'?'Active incidents':'Incidencias activas'?></option><option value="finished" <?=($_GET['state']??'')==='finished'?'selected':''?>><?=zynkoUiText('Resueltas o cerradas')?></option><?php foreach(IncidentCenter::STATES as $code=>$label):?><option value="<?=$h($code)?>" <?=($_GET['state']??'')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Severidad')?><select name="severity"><option value=""><?=zynkoUiText('Todas')?></option><?php foreach(IncidentCenter::SEVERITIES as $code=>$label):?><option value="<?=$h($code)?>" <?=($_GET['severity']??'')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Producto y servicio')?><select name="service_id"><option value=""><?=zynkoUiText('Todos')?></option><?php foreach($services as $service):?><option value="<?=(int)$service['id']?>" <?=(int)($_GET['service_id']??0)===(int)$service['id']?'selected':''?>><?=$h($service['product'].' · '.$service['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Responsable')?><select name="owner_id"><option value=""><?=zynkoUiText('Todos')?></option><?php foreach($users as $owner):?><option value="<?=(int)$owner['id']?>" <?=(int)($_GET['owner_id']??0)===(int)$owner['id']?'selected':''?>><?=$h($owner['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Desde')?><input type="date" name="since" value="<?=$h($_GET['since']??'')?>"></label>
    <div class="incident-inline-actions incident-filter-actions"><button class="primary" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=zynkoUiText('Aplicar filtros')?></button> <a class="soft" href="?page=incidents&amp;monitor_tab=incidents"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=zynkoUiText('Limpiar filtros')?></a></div>
  </form>
</section>
<div class="infra-kpi-layout incident-kpi-layout">
  <section class="infra-monitor-kpis" aria-label="<?=zynkoUiText('Indicadores de incidencias')?>">
    <?php foreach([
      ['Activas','active',$active,'red','fa-circle-exclamation'],
      ['En investigación','investigating',$counts['investigating']??0,'amber','fa-magnifying-glass'],
      ['En recuperación','recovering',$counts['recovering']??0,'blue','fa-arrows-rotate'],
      ['Resueltas o cerradas','finished',($counts['resolved']??0)+($counts['closed']??0),'teal','fa-circle-check'],
    ] as [$name,$state,$n,$tone,$icon]):?>
      <a class="infra-kpi-<?=$tone?>" href="<?=$h($incidentUrl(['state'=>$state]+$filtersData))?>#incidentListing">
        <span class="infra-kpi-icon"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i></span>
        <b><?=$n?></b><strong><?=$h(zynkoUiText($name))?></strong>
      </a>
    <?php endforeach?>
  </section>
</div>
<?php if($incident):?>
<section class="panel spaced">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Seguimiento')?> · <?=$h($incident['title'])?></b><small><?=zynkoUiText('Historial y vínculos auditados.')?></small></div></div>
 <?php if($manager):?><form method="post" action="?page=incidents" class="settings-grid"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_link"><input type="hidden" name="incident_id" value="<?=$selection?>"><label class="field"><?=zynkoUiText('ID de conversación')?><input name="conversation_id" type="number" min="1" required></label><div class="incident-inline-actions"><button class="soft" type="submit"><i class="fa-solid fa-link" aria-hidden="true"></i> <?=zynkoUiText('Vincular conversación')?></button></div></form><?php endif?>
 <?php if($manager):?><div class="incident-inline-actions">
    <a class="soft" href="<?=$h($incidentUrl(['id'=>$selection,'edit'=>1]))?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> <?=zynkoUiText('Editar incidencia')?></a>
 </div><?php endif?>
 <h3><?=zynkoUiText('Conversaciones vinculadas')?></h3>
 <?php if(!$linked):?><p><?=zynkoUiText('Aún no hay conversaciones vinculadas.')?></p><?php endif?>
 <div class="record-detail-grid">
 <?php foreach($linked as $conversation):?>
  <article class="record-detail-section">
    <h3><?=$h($conversation['contact_name']?:zynkoUiText('Contacto').' #'.$conversation['id'])?></h3>
    <p><?=$h($conversation['channel_name']??zynkoUiText('Canal'))?> · <?=$h(zynkoUiText(['open'=>'Abierta','pending'=>'Pendiente','closed'=>'Cerrada','resolved'=>'Resuelta'][$conversation['status']]??'Estado no disponible'))?></p>
    <p><?=zynkoUiText('Vinculada')?> <?=$h($conversation['created_at'])?> · <?=zynkoUiText('Última interacción')?> <?=$h($conversation['last_message_at']??zynkoUiText('sin registro'))?></p>
    <small><?=$h($conversation['agent_name']??zynkoUiText('Sin asignar'))?></small>
    <div><a class="soft" href="?page=inbox&amp;conversation=<?=(int)$conversation['id']?>"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> <?=zynkoUiText('Abrir conversación')?></a></div>
  </article>
 <?php endforeach?>
 </div>
 <h3><?=zynkoUiText('Historial')?></h3>
 <?php if(!$history):?><p><?=zynkoUiText('Aún no hay movimientos registrados.')?></p><?php endif?>
 <?php foreach($history as $event):?><div class="nivo-list-row"><b><?=$h(zynkoUiText(['created'=>'Creación','updated'=>'Actualización','monitor_recovered'=>'Recuperación automática','conversation_linked'=>'Conversación vinculada'][$event['event']]??$event['event']))?></b><span><?=$h($event['name']??'NIVO')?></span><small><?=$h($event['created_at'])?></small></div><?php endforeach?>
</section>
<?php endif?>
<section class="panel spaced" id="incidentListing">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Incidencias registradas')?></b><small><?=$total?> <?=zynkoUiText('resultado(s)')?></small></div></div>
  <?php if(!$list):?><div class="empty-compact"><b><?=zynkoUiText('No hay incidencias para estos filtros.')?></b></div><?php endif?>
  <div class="incident-list">
  <?php foreach($list as $row):
      $rowUrl=$incidentUrl(['id'=>(int)$row['id']]+$filtersData);
      $state=$row['state'];$severity=$row['severity'];
      ?>
    <article class="record-detail-section incident-entry">
      <div><h3><?=$h($row['title'])?></h3>
        <?php if($row['description']!==''):?><p><?=$h(mb_strimwidth((string)$row['description'],0,220,'…'))?></p><?php endif?>
        <div class="infra-catalog-badges">
          <span class="status-badge <?=in_array($state,['resolved','closed'],true)?'connected':'warning'?>"><?=$h(zynkoUiText(IncidentCenter::STATES[$state]))?></span>
          <span class="ui-badge"><?=$h(zynkoUiText(IncidentCenter::SEVERITIES[$severity]))?></span>
        </div>
        <small><?=$h($row['owner_name'])?> · <?=(int)$row['conversations']?> <?=zynkoUiText('conversaciones')?> · <?=(int)$row['affected_contacts']?> <?=zynkoUiText('clientes')?></small>
      </div>
      <div class="user-action-wrap">
        <button type="button" class="soft user-action-toggle" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?=zynkoUiText('Acciones')?> <i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
        <div class="user-action-menu">
          <button type="button" data-incident-navigation="<?=$h($rowUrl)?>"><i class="fa-solid fa-eye" aria-hidden="true"></i><span><b><?=zynkoUiText('Ver seguimiento')?></b><small><?=zynkoUiText('Historial y vínculos auditados.')?></small></span></button>
          <?php if($manager):?><button type="button" data-incident-navigation="<?=$h($rowUrl.'&edit=1')?>"><i class="fa-solid fa-pen" aria-hidden="true"></i><span><b><?=zynkoUiText('Editar incidencia')?></b><small><?=zynkoUiText('Actualizar datos o cambiar el estado.')?></small></span></button><?php endif?>
        </div>
      </div>
    </article>
  <?php endforeach?>
  </div>
  <?php $renderPages($page,$pages,'incident_page');?>
</section>
<section class="panel spaced" id="incidentServices">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Estado de servicios')?></b><small><?=zynkoUiText('Último estado confirmado y efectos de incidencias activas.')?></small></div>
  <?php if($manager):?><div class="incident-inline-actions"><button class="primary" type="button" data-open="incidentServiceEditor" data-incident-service="new"><i class="fa-solid fa-server" aria-hidden="true"></i> <?=zynkoUiText('Registrar servicio o confirmar estado')?></button></div><?php endif?>
  </div>
  <?php if(!$services):?><p><?=zynkoUiText('Aún no hay servicios registrados.')?></p><?php endif?>
  <div class="record-detail-grid">
    <?php foreach($servicePageRows as $service):$displayState=$service['active_impact']??$service['confirmed_state'];?>
      <article class="record-detail-section">
        <h3><?=$h($service['product'].' · '.$service['name'])?></h3>
        <span class="status-badge <?=$displayState==='operational'?'connected':'warning'?>"><?=$h(zynkoUiText(IncidentCenter::SERVICE_STATES[$displayState]))?></span>
        <?php if($manager):?><div class="incident-inline-actions">
          <button class="soft" type="button" data-open="incidentServiceEditor" data-incident-service="existing"
            data-product="<?=$h($service['product'])?>" data-service="<?=$h($service['name'])?>" data-confirmed-state="<?=$h($service['confirmed_state'])?>">
            <i class="fa-solid fa-pen" aria-hidden="true"></i> <?=zynkoUiText('Confirmar estado')?>
          </button>
        </div><?php endif?>
      </article>
    <?php endforeach?>
  </div>
  <?php $renderPages($servicePage,$servicePages,'service_page');?>
</section>
<?php if($manager):?>
<div class="modal-shell" id="incidentServiceEditor" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="incidentServiceTitle">
    <div class="modal-head">
      <div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span>
      <span class="modal-title-copy"><b id="incidentServiceTitle"><?=zynkoUiText('Registrar servicio o confirmar estado')?></b><small><?=zynkoUiText('Último estado confirmado y efectos de incidencias activas.')?></small></span></div>
      <button type="button" class="modal-close" aria-label="<?=zynkoUiText('Cerrar')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="zynko-modal-scroll-body">
  <form method="post" class="settings-grid" id="incidentServiceForm" action="?page=incidents">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_service_save">
    <label class="field"><span><?=zynkoUiText('Producto')?> <span class="security-required" aria-hidden="true">*</span></span><input name="product" maxlength="100" required></label><label class="field"><span><?=zynkoUiText('Servicio')?> <span class="security-required" aria-hidden="true">*</span></span><input name="name" maxlength="100" required></label>
    <label class="field"><?=zynkoUiText('Estado confirmado')?><select name="confirmed_state"><?php foreach(IncidentCenter::SERVICE_STATES as $code=>$label):?><option value="<?=$h($code)?>"><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
  </form>
    </div>
    <div class="modal-actions"><button class="soft modal-close" type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=zynkoUiText('Cancelar')?></button>
      <button class="primary" type="submit" form="incidentServiceForm"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=zynkoUiText('Guardar servicio')?></button></div>
  </div>
</div>
<?php if($incident||isset($_GET['new'])):?>
<div class="modal-shell" id="incidentEditor" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="incidentEditorTitle">
    <div class="modal-head">
      <div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></span>
      <span class="modal-title-copy"><b id="incidentEditorTitle"><?=$incident?zynkoUiText('Editar incidencia').' #'.$selection:zynkoUiText('Nueva incidencia')?></b><small><?=zynkoUiText('Solo el mensaje para clientes se usa como respuesta autorizada.')?></small></span></div>
      <button type="button" class="modal-close" aria-label="<?=zynkoUiText('Cerrar')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="zynko-modal-scroll-body">
  <form method="post" action="?page=incidents" class="settings-grid" id="incidentEditorForm">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_save"><input type="hidden" name="incident_id" value="<?=$incident?$selection:0?>">
    <label class="field full"><span><?=zynkoUiText('Título')?> <span class="security-required" aria-hidden="true">*</span></span><input name="title" maxlength="160" value="<?=$h($incident['title']??'')?>" required></label>
    <label class="field"><?=zynkoUiText('Estado')?><select name="state"><?php foreach(IncidentCenter::STATES as $code=>$label):?><option value="<?=$h($code)?>" <?=($incident['state']??'draft')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Severidad')?><select name="severity"><?php foreach(IncidentCenter::SEVERITIES as $code=>$label):?><option value="<?=$h($code)?>" <?=($incident['severity']??'medium')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Responsable')?><select name="owner_id"><?php foreach($users as $owner):?><option value="<?=(int)$owner['id']?>" <?=(int)($incident['owner_id']??$user['id'])===(int)$owner['id']?'selected':''?>><?=$h($owner['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=$h(zynkoLanguage()==='en'?'Start time':'Fecha y hora de inicio')?> · <?=$h($zone->getName())?> <span class="security-required" aria-hidden="true">*</span><input type="datetime-local" name="started_at" value="<?=$h($date->format('Y-m-d\TH:i'))?>" required></label>
    <?php foreach(['description'=>'Descripción','cause'=>'Causa','diagnosis'=>'Diagnóstico interno','evidence'=>'Evidencias y observaciones','customer_message'=>'Mensaje autorizado para clientes','resolution_message'=>'Mensaje de restablecimiento'] as $field=>$label):?>
        <label class="field"><?=$h(zynkoUiText($label))?><textarea name="<?=$h($field)?>" data-no-rte="1" maxlength="6000"><?=$h($incident[$field]??'')?></textarea></label>
    <?php endforeach?>
    <?php foreach($services as $service):$id=(int)$service['id'];?>
        <label class="field"><?=$h($service['product'].' · '.$service['name'])?><select name="impacts[<?=$id?>]"><option value=""><?=zynkoUiText('Sin relación')?></option><?php foreach(IncidentCenter::SERVICE_STATES as $effect=>$label):if($effect==='unknown')continue;?><option value="<?=$h($effect)?>" <?=($impacts[$id]??'')===$effect?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <?php endforeach?>
  </form>
    </div>
    <div class="modal-actions"><button class="soft modal-close" type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=zynkoUiText('Cancelar')?></button>
      <button class="primary" type="submit" form="incidentEditorForm"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=zynkoUiText('Guardar incidencia')?></button></div>
  </div>
</div>
<?php endif?>
<?php endif?>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    document.addEventListener('click',event=>{
        const action=event.target.closest('[data-incident-navigation]');
        if(action)location.assign(action.dataset.incidentNavigation);
        const service=event.target.closest('[data-incident-service]');
        if(service){
            const form=document.getElementById('incidentServiceForm');
            form.elements.product.value=service.dataset.product??'';
            form.elements.name.value=service.dataset.service??'';
            const status=form.elements.confirmed_state;
            status.selectedIndex=0;
            if(service.dataset.confirmedState)status.value=service.dataset.confirmedState;
            window.jQuery?.(status).trigger('change.select2');
        }
    });
    <?php if($manager&&((isset($_GET['new'])&&!$incident)||($incident&&isset($_GET['edit'])))):?>
    window.ZynkoModal?.open('#incidentEditor');
    <?php elseif($manager&&isset($_GET['service_edit'])):?>
    window.ZynkoModal?.open('#incidentServiceEditor');
    <?php endif?>
});
</script>
<script>
(() => {
  const panels=[...document.querySelectorAll('#infrastructure-monitors,#incidentListing')];
  const panel=panels.at(-1);
  if(!panel)return;
  const footer=document.querySelector('footer:not(.infra-monitor-list-foot)');
  function fit(){
    const top=panel.getBoundingClientRect().top+window.scrollY;
    const available=window.innerHeight-top-(footer?.offsetHeight||0)-16;
    panel.style.setProperty('--zynko-monitor-height',Math.max(0,Math.floor(available))+'px');
  }
  window.addEventListener('resize',fit,{passive:true});
  window.addEventListener('load',fit,{once:true});
  fit();
})();
</script>

<?php require __DIR__.'/partials/bottom.php';?>
