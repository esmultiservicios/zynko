<?php
require_once dirname(__DIR__).'/Support/InboxFollowup.php';
$role=$_SESSION['user']['role']??'';
if(!in_array($role,ClientDirectory::ROLES,true)){http_response_code(403);exit('Acceso no autorizado.');}
$clientDb=appDb();
$clientTenant=(int)$_SESSION['user']['tenant_id'];
if(!zynkoPlanAllowsModule(zynkoPlanContext($clientDb,$clientTenant),'inbox')){http_response_code(403);exit('Acceso no autorizado.');}
$clientActor=(int)$_SESSION['user']['id'];
$clientWrite=!zynkoIsImpersonating();
$clientOwner=$clientWrite&&in_array($role,['owner','admin'],true);
$clientManageAll=in_array($role,['owner','admin','supervisor'],true);
$clientService=new ClientDirectory($clientDb,$clientTenant);
$ce=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$ct=static fn(string $es,string $en):string=>$ce(zynkoLanguage()==='en'?$en:$es);
$view=match($_GET['view']??''){ 'agenda'=>'agenda','catalog'=>'catalog',default=>'directory'};
$contactId=(int)($_GET['contact']??0);
$clientMissing=false;
if($view==='directory'&&$contactId){try{$clientService->contact($contactId);}catch(DomainException $error){http_response_code(404);$clientMissing=true;}}
$title='Clientes'; require __DIR__.'/partials/top.php';
$newForm=static function(string $action)use($ce):void{?>
 <input type="hidden" name="csrf" value="<?=$ce(authCsrfToken())?>"><input type="hidden" name="action" value="<?=$ce($action)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
<?php };
$pagination=static function(array $result,array $params)use($ce,$ct):void{
 if($result['pages']<=1)return; ?>
 <nav class="client-profile-actions" aria-label="<?=$ct('Paginación','Pagination')?>">
  <?php $current=$result['page'];$last=$result['pages'];
  $numbers=array_values(array_unique([1,max(1,$current-1),$current,min($last,$current+1),$last]));
  foreach($numbers as $number):?><a class="secondary-action" href="?<?=$ce(http_build_query($params+['p'=>$number]))?>" <?=$current===$number?'aria-current="page"':''?>><?=$number?></a><?php endforeach;?>
 </nav>
<?php };?>
<link rel="stylesheet" href="assets/css/client-directory.css?v=<?=filemtime(dirname(__DIR__,2).'/public/assets/css/client-directory.css')?>">
<main class="panel spaced client-workspace" id="client-workspace">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-address-book" aria-hidden="true"></i></span><div><b><?=$ct('Clientes','Clients')?></b><small><?=$ct('Directorio, oportunidades y agenda','Directory, opportunities and follow-ups')?></small></div></div>
 <nav class="client-profile-actions" aria-label="<?=$ct('Gestión comercial','Client management')?>">
  <a class="secondary-action" data-zynko-tone="primary" href="?page=clients" <?=$view==='directory'?'aria-current="page"':''?>><i class="fa-solid fa-address-book" aria-hidden="true"></i> <?=$ct('Directorio','Directory')?></a>
  <a class="secondary-action" data-zynko-tone="info" href="?page=clients&amp;view=agenda" <?=$view==='agenda'?'aria-current="page"':''?>><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> <?=$ct('Seguimientos','Follow-ups')?></a>
  <a class="secondary-action" data-zynko-tone="advanced" href="?page=clients&amp;view=catalog" <?=$view==='catalog'?'aria-current="page"':''?>><i class="fa-solid fa-tags" aria-hidden="true"></i> <?=$ct('Productos y servicios','Products and services')?></a>
  <a href="?page=documentation#clientes-comercial"><i class="fa-solid fa-circle-question" aria-hidden="true"></i> <?=$ct('Guía de Clientes','Clients guide')?></a>
 </nav>
 <?php if($view==='directory'&&$contactId):?>
    <?php if($clientMissing):?><p><?=$ct('Cliente no disponible.','Client unavailable.')?></p><?php else:$profileClientId=$contactId;require __DIR__.'/partials/client-commercial-profile.php';endif;?>
 <?php elseif($view==='directory'):
    $filter=($_GET['state']??'')==='archived'?'archived':'active';
    $search=is_string($_GET['q']??null)?trim($_GET['q']):'';
    $product=(int)($_GET['product']??0);
    $clientList=$clientService->page($search,$filter,$product,(int)($_GET['p']??1));?>
    <div class="premium-kpis client-kpi">
     <?php foreach([['address-book','Clientes','Clients',(int)$clientList['kpi']['total']],['circle-check','Activos','Active',(int)$clientList['kpi']['total']-(int)$clientList['kpi']['archived']],['box-archive','Archivados','Archived',(int)$clientList['kpi']['archived']]] as [$icon,$es,$en,$count]):?>
      <article class="panel spaced"><span class="kpi-icon"><i class="fa-solid fa-<?=$icon?>" aria-hidden="true"></i></span><div><b><?=$count?></b><small><?=$ct($es,$en)?></small></div></article>
     <?php endforeach;?>
    </div>
    <form class="client-directory-filters" method="get">
     <input type="hidden" name="page" value="clients">
     <label class="field"><span><?=$ct('Buscar cliente','Search for a client')?></span><span class="zynko-editor-input"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" name="q" value="<?=$ce($search)?>" maxlength="120"></span></label>
     <label class="field"><span><?=$ct('Estado','Status')?></span><select name="state" class="select2"><option value="active" <?=$filter==='active'?'selected':''?>><?=$ct('Activos','Active')?></option><option value="archived" <?=$filter==='archived'?'selected':''?>><?=$ct('Archivados','Archived')?></option></select></label>
     <label class="field"><span><?=$ct('Interés','Interest')?></span><select name="product" class="select2"><option value="0"><?=$ct('Todos','All')?></option><?php foreach($clientService->products() as $option):?><option value="<?=(int)$option['id']?>" <?=(int)$option['id']===$product?'selected':''?>><?=$ce($option['name'])?></option><?php endforeach;?></select></label>
     <button type="submit" data-zynko-tone="info"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=$ct('Filtrar','Filter')?></button>
     <?php if($clientWrite):?><button type="button" class="primary" data-open="clientNewModal" data-zynko-tone="primary"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> <?=$ct('Nuevo cliente','New client')?></button><?php endif;?>
    </form>
    <?php if(!$clientList['rows']):?><p><?=$ct('No se encontraron clientes.','No clients found.')?></p><?php endif;?>
    <?php foreach($clientList['rows'] as $row):$id=(int)$row['id'];?>
      <article class="client-list-row"><div><b><?=$ce($row['name']?:$ct('Cliente','Client'))?></b><small><?=$ce(implode(' · ',array_filter([$row['phone'],$row['email']])))?></small></div>
       <span class="ui-badge <?=$row['open_count']?'success':'muted'?>"><?=(int)$row['open_count']?> <?=$ct('abiertas','open')?></span>
       <div class="user-action-wrap"><button type="button" class="user-action-toggle" aria-haspopup="menu" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?=$ct('Acciones','Actions')?> <i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button><div class="user-action-menu" role="menu">
        <a role="menuitem" href="?page=clients&amp;contact=<?=$id?>"><i class="fa-solid fa-address-card" aria-hidden="true"></i><span><b>Cliente 360°</b><small><?=$ct('Abrir la ficha comercial','Open the commercial record')?></small></span></a>
        <a role="menuitem" href="?page=clients&amp;view=agenda&amp;contact=<?=$id?>"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span><b><?=$ct('Ver agenda','View agenda')?></b><small><?=$ct('Consultar las actividades del cliente','Review this client’s activities')?></small></span></a>
       </div></div>
      </article>
    <?php endforeach; $pagination($clientList,['page'=>'clients','q'=>$search,'state'=>$filter,'product'=>$product]);?>
 <?php elseif($view==='agenda'):
   $bucket=(string)($_GET['bucket']??'today');
   $buckets=['today'=>['Hoy','Today'],'next'=>['Próximos','Upcoming'],'late'=>['Vencidos','Overdue'],'done'=>['Completados','Completed'],'history'=>['Historial','History']];
   if(!isset($buckets[$bucket]))$bucket='today';
   $edit=null;
   if($clientWrite&&!empty($_GET['appointment'])){try{$edit=InboxFollowup::appointment($clientDb,$clientTenant,$clientActor,$clientManageAll,(int)$_GET['appointment']);}catch(DomainException $error){}}
   if($edit): $clientFollowup=$edit;$profileClientId=(int)$edit['client_id'];?>
      <section class="panel spaced"><h3><?=$ct('Reprogramar seguimiento','Reschedule follow-up')?> #<?=(int)$edit['id']?></h3><?php require __DIR__.'/partials/client-followup-fields.php';?></section>
   <?php elseif(!empty($_GET['appointment'])):?><p><?=$ct('Seguimiento no disponible.','Follow-up unavailable.')?></p><?php endif;?>
   <nav class="client-profile-actions" aria-label="<?=$ct('Vistas de agenda','Agenda views')?>"><?php foreach($buckets as $code=>$label):?><a class="secondary-action" data-zynko-tone="<?=$bucket===$code?'primary':'info'?>" href="?page=clients&amp;view=agenda&amp;bucket=<?=$code?>&amp;contact=<?=$contactId?>" <?=$bucket===$code?'aria-current="page"':''?>><?=$ct(...$label)?></a><?php endforeach;?></nav>
   <?php $clientAppointments=InboxFollowup::agenda($clientDb,$clientTenant,$clientActor,$clientManageAll,$bucket,(int)($_GET['p']??1),$contactId?:null);require __DIR__.'/partials/client-followup-list.php';
   $pagination($clientAppointments,['page'=>'clients','view'=>'agenda','bucket'=>$bucket,'contact'=>$contactId]);?>
 <?php else:?>
   <section class="panel spaced"><h3><i class="fa-solid fa-tags" aria-hidden="true"></i> <?=$ct('Productos y servicios de interés','Products and services of interest')?></h3>
   <?php if($clientOwner):?><form class="settings-grid" data-client-form><?php $newForm('client_product');?><label class="field"><span><?=$ct('Producto o servicio','Product or service')?> *</span><input name="name" required maxlength="120"></label><div class="full"><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$ct('Agregar al catálogo','Add to catalog')?></button></div></form><?php endif;?>
   <?php foreach($clientService->products() as $item):?><details class="client-opportunity"><summary><?=$ce($item['name'])?> <span class="ui-badge <?=$item['active']?'success':'muted'?>"><?=$item['active']?$ct('Activo','Active'):$ct('Inactivo','Inactive')?></span></summary>
    <?php if($clientOwner&&str_starts_with($item['code'],'crm-')):?><form class="settings-grid" data-client-form><?php $newForm('client_product');?><input type="hidden" name="solution_id" value="<?=(int)$item['id']?>"><label class="field"><span><?=$ct('Nombre','Name')?> *</span><input name="name" value="<?=$ce($item['name'])?>" maxlength="120" required></label><label class="switch-line"><input type="checkbox" name="active" value="1" <?=$item['active']?'checked':''?>><span class="switch-control"></span><span class="switch-label-text"><?=$ct('Activo','Active')?></span></label><div class="full"><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$ct('Guardar','Save')?></button></div></form>
    <?php else:?><p><?=$ct('Administrado en el catálogo de soluciones.','Managed in the solutions catalog.')?></p><?php endif;?>
   </details><?php endforeach;?></section>
 <?php endif;?>
</main>
<?php if($view==='directory'&&!$contactId&&$clientWrite):?>
<div class="modal-shell" id="clientNewModal" data-zynko-viewport aria-hidden="true"><div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="client-new-title">
 <div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span><div class="modal-title-copy"><b id="client-new-title"><?=$ct('Nuevo cliente','New client')?></b><small><?=$ct('Crear su ficha comercial','Create a commercial record')?></small></div></div><button type="button" class="modal-close" aria-label="<?=$ct('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
 <form class="zynko-modal-form" data-client-form><?php $newForm('client_save');?><div class="zynko-modal-scroll-body"><div class="settings-grid">
  <label class="field full"><span><?=$ct('Nombre','Name')?> <span class="security-required" aria-hidden="true">*</span></span><input name="name" required maxlength="160"></label>
  <label class="field"><span><?=$ct('Teléfono internacional','International phone')?></span><input name="phone" type="tel" maxlength="40"></label>
  <label class="field"><span><?=$ct('Correo','Email')?></span><input name="email" type="email" maxlength="190"></label>
 </div></div><div class="modal-actions"><button type="button" class="modal-close" data-zynko-tone="secondary"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=$ct('Cancelar','Cancel')?></button><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$ct('Guardar cliente','Save client')?></button></div></form>
</div></div>
<?php endif;?>
<script defer src="assets/js/client-directory.js?v=<?=filemtime(dirname(__DIR__,2).'/public/assets/js/client-directory.js')?>"></script>
<?php require __DIR__.'/partials/bottom.php';?>
