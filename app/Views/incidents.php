<?php
$title='Centro de incidencias';
require __DIR__.'/partials/top.php';
$user=$_SESSION['user'];
$tid=(int)$user['tenant_id'];
$manager=in_array($user['role'],['owner','admin'],true)&&!zynkoIsImpersonating();
$zone=zynkoSecurityTimezone(appDb(),$tid);
$center=new IncidentCenter(appDb(),$tid,$zone);
$services=$center->services();
$list=$center->list($_GET);
$selection=(int)($_GET['id']??0);
$incident=null;
if($selection){
    foreach($center->list([]) as $candidate){if((int)$candidate['id']===$selection){$incident=$candidate;break;}}
}
$impacts=$incident?$center->impacts($selection):[];
$history=$incident?$center->history($selection):[];
$linked=$incident?$center->linkedConversations($selection):[];
$q=appDb()->prepare("SELECT u.id,u.name FROM tenant_users m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND u.status='active' ORDER BY u.name");
$q->execute([$tid]);$users=$q->fetchAll();
$h=static fn($text)=>htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8');
$csrf=$h(authCsrfToken());
$counts=array_count_values(array_column($list,'state'));
$active=0;
foreach(['investigating','confirmed','fixing','recovering','monitoring'] as $state)$active+=$counts[$state]??0;
$date=$incident?(new DateTimeImmutable($incident['started_at'],new DateTimeZone('UTC')))->setTimezone($zone):new DateTimeImmutable('now',$zone);
$notice=$_SESSION['zynko_incident_notice']??'';unset($_SESSION['zynko_incident_notice']);
?>
<section class="welcome"><div><h1><?=zynkoUiText('Centro de incidencias')?></h1><p><?=zynkoUiText('Seguimiento operativo de los productos y servicios de tu empresa.')?></p></div><?php if($manager):?><a class="primary" href="?page=incidents&amp;new=1"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=zynkoUiText('Nueva incidencia')?> </a><?php endif?></section>
<?php if($notice!==''):?><div class="notice" role="status"><?=$h(zynkoUiText($notice))?></div><?php endif?>
<section class="panel spaced">
  <form method="get" class="settings-grid">
    <input type="hidden" name="page" value="incidents">
    <label class="field"><?=zynkoUiText('Estado')?><select name="state"><option value=""><?=zynkoUiText('Todos')?></option><?php foreach(IncidentCenter::STATES as $code=>$label):?><option value="<?=$h($code)?>" <?=($_GET['state']??'')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Severidad')?><select name="severity"><option value=""><?=zynkoUiText('Todas')?></option><?php foreach(IncidentCenter::SEVERITIES as $code=>$label):?><option value="<?=$h($code)?>" <?=($_GET['severity']??'')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Producto y servicio')?><select name="service_id"><option value=""><?=zynkoUiText('Todos')?></option><?php foreach($services as $service):?><option value="<?=(int)$service['id']?>" <?=(int)($_GET['service_id']??0)===(int)$service['id']?'selected':''?>><?=$h($service['product'].' · '.$service['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Responsable')?><select name="owner_id"><option value=""><?=zynkoUiText('Todos')?></option><?php foreach($users as $owner):?><option value="<?=(int)$owner['id']?>" <?=(int)($_GET['owner_id']??0)===(int)$owner['id']?'selected':''?>><?=$h($owner['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Desde')?><input type="date" name="since" value="<?=$h($_GET['since']??'')?>"></label>
    <div class="full"><button class="primary" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=zynkoUiText('Aplicar filtros')?></button> <a class="soft" href="?page=incidents"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=zynkoUiText('Limpiar filtros')?></a></div>
  </form>
</section>
<section class="company-kpis" aria-label="<?=zynkoUiText('Indicadores de incidencias')?>">
  <?php foreach(['Activas'=>$active,'En investigación'=>$counts['investigating']??0,'En recuperación'=>$counts['recovering']??0,'Resueltas o cerradas'=>($counts['resolved']??0)+($counts['closed']??0)] as $label=>$count):?>
  <article><span><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></span><div><b><?=$count?></b><small><?=$h(zynkoUiText($label))?></small></div></article>
  <?php endforeach?>
</section>
<section class="panel spaced">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Estado de servicios')?></b><small><?=zynkoUiText('Último estado confirmado y efectos de incidencias activas.')?></small></div></div>
  <?php if(!$services):?><p><?=zynkoUiText('Aún no hay servicios registrados.')?></p><?php endif?>
  <div class="record-detail-grid"><?php foreach($services as $service):?><article class="record-detail-section"><h3><?=$h($service['product'].' · '.$service['name'])?></h3><span class="status-badge <?=($service['active_impact']??$service['confirmed_state'])==='operational'?'connected':'warning'?>"><?=$h(zynkoUiText(IncidentCenter::SERVICE_STATES[$service['active_impact']??$service['confirmed_state']]))?></span></article><?php endforeach?></div>
  <?php if($manager):?><details><summary><?=zynkoUiText('Registrar servicio o confirmar estado')?></summary>
  <form method="post" class="settings-grid" action="?page=incidents">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_service_save">
    <label class="field"><?=zynkoUiText('Producto')?><input name="product" maxlength="100" required></label><label class="field"><?=zynkoUiText('Servicio')?><input name="name" maxlength="100" required></label>
    <label class="field"><?=zynkoUiText('Estado confirmado')?><select name="confirmed_state"><?php foreach(IncidentCenter::SERVICE_STATES as $code=>$label):?><option value="<?=$h($code)?>"><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <div class="full"><button class="primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=zynkoUiText('Guardar servicio')?></button></div>
  </form></details><?php endif?>
</section>
<?php if($manager&&($incident||isset($_GET['new']))):?>
<section class="panel spaced">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></span><div><b><?=$incident?zynkoUiText('Editar incidencia').' #'.$selection:zynkoUiText('Nueva incidencia')?></b><small><?=zynkoUiText('Solo el mensaje para clientes se usa como respuesta autorizada.')?></small></div></div>
  <form method="post" action="?page=incidents" class="settings-grid">
    <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_save"><input type="hidden" name="incident_id" value="<?=$incident?$selection:0?>">
    <label class="field full"><?=zynkoUiText('Título')?><input name="title" maxlength="160" value="<?=$h($incident['title']??'')?>" required></label>
    <label class="field"><?=zynkoUiText('Estado')?><select name="state"><?php foreach(IncidentCenter::STATES as $code=>$label):?><option value="<?=$h($code)?>" <?=($incident['state']??'draft')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Severidad')?><select name="severity"><?php foreach(IncidentCenter::SEVERITIES as $code=>$label):?><option value="<?=$h($code)?>" <?=($incident['severity']??'medium')===$code?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <label class="field"><?=zynkoUiText('Responsable')?><select name="owner_id"><?php foreach($users as $owner):?><option value="<?=(int)$owner['id']?>" <?=(int)($incident['owner_id']??$user['id'])===(int)$owner['id']?'selected':''?>><?=$h($owner['name'])?></option><?php endforeach?></select></label>
    <label class="field"><?=$h(zynkoLanguage()==='en'?'Start time':'Fecha y hora de inicio')?> · <?=$h($zone->getName())?><input type="datetime-local" name="started_at" value="<?=$h($date->format('Y-m-d\TH:i'))?>" required></label>
    <?php foreach(['description'=>'Descripción','cause'=>'Causa','diagnosis'=>'Diagnóstico interno','evidence'=>'Evidencias y observaciones','customer_message'=>'Mensaje autorizado para clientes','resolution_message'=>'Mensaje de restablecimiento'] as $field=>$label):?>
        <label class="field"><?=$h(zynkoUiText($label))?><textarea name="<?=$h($field)?>" data-no-rte="1" maxlength="6000"><?=$h($incident[$field]??'')?></textarea></label>
    <?php endforeach?>
    <?php foreach($services as $service):$id=(int)$service['id'];?>
        <label class="field"><?=$h($service['product'].' · '.$service['name'])?><select name="impacts[<?=$id?>]"><option value=""><?=zynkoUiText('Sin relación')?></option><?php foreach(IncidentCenter::SERVICE_STATES as $effect=>$label):if($effect==='unknown')continue;?><option value="<?=$h($effect)?>" <?=($impacts[$id]??'')===$effect?'selected':''?>><?=$h(zynkoUiText($label))?></option><?php endforeach?></select></label>
    <?php endforeach?>
    <div class="full"><button class="primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=zynkoUiText('Guardar incidencia')?></button></div>
  </form>
</section>
<?php endif?>
<?php if($incident):?>
<section class="panel spaced">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Seguimiento')?> · <?=$h($incident['title'])?></b><small><?=zynkoUiText('Historial y vínculos auditados.')?></small></div></div>
 <?php if($manager):?><form method="post" action="?page=incidents" class="settings-grid"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="incident_link"><input type="hidden" name="incident_id" value="<?=$selection?>"><label class="field"><?=zynkoUiText('ID de conversación')?><input name="conversation_id" type="number" min="1" required></label><div class="full"><button class="soft" type="submit"><i class="fa-solid fa-link" aria-hidden="true"></i> <?=zynkoUiText('Vincular conversación')?></button></div></form><?php endif?>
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
 <?php foreach($history as $event):?><div class="nivo-list-row"><b><?=$h($event['event'])?></b><span><?=$h($event['name']??'NIVO')?></span><small><?=$h($event['created_at'])?></small></div><?php endforeach?>
</section>
<?php endif?>
<section class="panel spaced">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span><div><b><?=zynkoUiText('Incidencias registradas')?></b><small><?=count($list)?> <?=zynkoUiText('resultado(s)')?> </small></div></div>
  <?php if(!$list):?><div class="empty-compact"><b><?=zynkoUiText('No hay incidencias para estos filtros.')?></b></div><?php endif?>
  <?php foreach($list as $row):?>
    <article class="record-detail-section spaced"><h3><?=$h($row['title'])?></h3><p><?=$h($row['description'])?></p>
      <span class="status-badge <?=in_array($row['state'],['resolved','closed'],true)?'connected':'warning'?>"><?=$h(zynkoUiText(IncidentCenter::STATES[$row['state']]))?></span>
      <span class="ui-badge"><?=$h(zynkoUiText(IncidentCenter::SEVERITIES[$row['severity']]))?></span>
      <p><?=$h($row['owner_name'])?> · <?=(int)$row['conversations']?> conversaciones · <?=(int)$row['affected_contacts']?> <?=zynkoUiText('clientes')?> </p>
      <a class="soft" href="?page=incidents&amp;id=<?=(int)$row['id']?>"><i class="fa-solid fa-eye" aria-hidden="true"></i> <?=zynkoUiText('Ver seguimiento')?></a>
    </article>
  <?php endforeach?>
</section>
<?php require __DIR__.'/partials/bottom.php';?>
