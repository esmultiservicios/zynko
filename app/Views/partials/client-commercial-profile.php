<?php
require_once dirname(__DIR__,2).'/Support/InboxFollowup.php';
require_once dirname(__DIR__,2).'/Support/ChannelIcons.php';
$ce=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$ct=static fn(string $es,string $en):string=>$ce(zynkoLanguage()==='en'?$en:$es);
$clientService=new ClientDirectory($clientDb,$clientTenant);
try{
    $clientProfile=$clientService->profile($profileClientId,(int)($_GET['activity_page']??1));
}catch(DomainException $error){return;}
$clientRecord=$clientProfile['contact'];
$clientProducts=$clientService->products();
$clientAgents=$clientService->agents();
$clientManageAll=in_array($_SESSION['user']['role']??'',['owner','admin','supervisor'],true);
$clientOwner=in_array($_SESSION['user']['role']??'',['owner','admin'],true);
$clientWrite=in_array($_SESSION['user']['role']??'',ClientDirectory::ROLES,true)&&!zynkoIsImpersonating();
$archived=!empty($clientRecord['commercial_archived_at']);
$clientAppointments=InboxFollowup::agenda($clientDb,$clientTenant,$clientActor,$clientManageAll,'history',1,$profileClientId);
$visibleThreads=array_values(array_filter($clientProfile['threads'],static fn($thread)=>zynkoInboxConversation($clientDb,$clientTenant,(int)$thread['id'])));
$upcoming=InboxFollowup::agenda($clientDb,$clientTenant,$clientActor,$clientManageAll,'today',1,$profileClientId)['rows'][0]
    ??InboxFollowup::agenda($clientDb,$clientTenant,$clientActor,$clientManageAll,'next',1,$profileClientId)['rows'][0]??null;
$states=['open'=>['Abierta','Open'],'proposal'=>['Propuesta','Proposal'],'won'=>['Ganada','Won'],'lost'=>['Perdida','Lost'],'archived'=>['Archivada','Archived']];
$historyLabels=['contact_saved'=>['Cliente guardado','Client saved'],'contact_archived'=>['Cliente archivado','Client archived'],
 'contact_restored'=>['Cliente restaurado','Client restored'],'interests_updated'=>['Intereses actualizados','Interests updated'],
 'followup_scheduled'=>['Seguimiento programado','Follow-up scheduled'],'followup_rescheduled'=>['Seguimiento reprogramado','Follow-up rescheduled'],
 'followup_completed'=>['Seguimiento completado','Follow-up completed'],'followup_delivery'=>['Entrega del recordatorio','Reminder delivery'],
 'contact.saved'=>['Contacto guardado','Contact saved'],'contact.renamed'=>['Contacto renombrado','Contact renamed'],'contact.updated'=>['Contacto actualizado','Contact updated']];
$hidden=static function(string $operation,bool $revision=false)use($ce,$profileClientId,$clientRecord):void{?>
 <input type="hidden" name="action" value="<?=$ce($operation)?>"><input type="hidden" name="csrf" value="<?=$ce(authCsrfToken())?>">
 <input type="hidden" name="contact_id" value="<?=$profileClientId?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
 <?php if($revision):?><input type="hidden" name="revision" value="<?=(int)$clientRecord['commercial_revision']?>"><?php endif;
};
$opportunityForm=static function(array $item)use($ct,$ce,$hidden,$states,$clientProducts,$clientAgents,$clientActor):void{?>
 <form class="settings-grid" data-client-form>
   <?php $hidden('client_opportunity');?><input type="hidden" name="opportunity_id" value="<?=(int)($item['id']??0)?>"><input type="hidden" name="revision" value="<?=(int)($item['revision']??0)?>">
   <label class="field full"><span><?=$ct('Oportunidad','Opportunity')?> <span class="required-mark" aria-hidden="true">*</span></span><input name="title" required maxlength="160" value="<?=$ce($item['title']??'')?>"></label>
   <label class="field"><span><?=$ct('Producto o servicio','Product or service')?> <span class="required-mark" aria-hidden="true">*</span></span><select class="select2" name="solution_id" required><option value=""><?=$ct('Seleccione','Select')?></option>
    <?php foreach($clientProducts as $product):$chosen=(int)$product['id']===(int)($item['solution_id']??0);if(!$product['active']&&!$chosen)continue;?><option value="<?=(int)$product['id']?>" <?=$chosen?'selected':''?>><?=$ce($product['name'])?></option><?php endforeach;?></select></label>
   <label class="field"><span><?=$ct('Responsable','Owner')?> <span class="required-mark" aria-hidden="true">*</span></span><select class="select2" name="responsible" required>
    <?php foreach($clientAgents as $agent):?><option value="<?=(int)$agent['id']?>" <?=(int)$agent['id']===(int)($item['responsible_id']??$clientActor)?'selected':''?>><?=$ce($agent['name'])?></option><?php endforeach;?></select></label>
   <label class="field"><span><?=$ct('Estado','Status')?></span><select name="state" class="select2"><?php foreach($states as $code=>$label):?><option value="<?=$code?>" <?=$code===($item['state']??'open')?'selected':''?>><?=$ct(...$label)?></option><?php endforeach;?></select></label>
   <label class="field"><span><?=$ct('Fecha tentativa','Tentative date')?></span><input type="date" name="tentative_date" value="<?=$ce($item['tentative_date']??'')?>"></label>
   <label class="field full"><span><?=$ct('Observaciones','Notes')?></span><textarea name="note" maxlength="500" rows="2"><?=$ce($item['note']??'')?></textarea></label>
   <div class="full"><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$ct('Guardar oportunidad','Save opportunity')?></button></div>
 </form>
<?php }; ?>
<?php $profileSectionClass=empty($profileConversationId)?'panel spaced':'client-profile-section';?>
<section class="client-profile" aria-labelledby="commercial-client-title">
 <?php if(!empty($profileConversationId)):?>
 <div class="client-profile-identity"><b id="commercial-client-title"><?=$ce($clientRecord['name']?:$ct('Cliente','Client'))?></b><small><?=$ce(implode(' · ',array_filter([$clientRecord['phone'],$clientRecord['email']])))?></small></div>
 <?php else:?>
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-address-card" aria-hidden="true"></i></span><div><b id="commercial-client-title">Cliente 360° · <?=$ce($clientRecord['name']?:$ct('Cliente','Client'))?></b><small><?=$ce(implode(' · ',array_filter([$clientRecord['phone'],$clientRecord['email']])))?></small></div></div>
 <?php endif?>
 <?php if($archived):?><p class="ui-badge muted"><?=$ct('Archivado','Archived')?></p><?php endif;?>
 <?php $premiumKpis=[['bullseye','Oportunidades','Opportunities',count($clientProfile['opportunities']),'purple'],['calendar-days','Seguimientos','Follow-ups',$clientAppointments['total'],'blue'],['comments','Conversaciones','Conversations',count($visibleThreads),'green']];require __DIR__.'/premium-kpis.php';?>
 <div class="client-profile-actions">
  <?php foreach($visibleThreads as $thread):[$threadIcon]=channelMeta($thread['channel_type']);?><a class="secondary-action" data-zynko-tone="info" href="?page=inbox&amp;conversation=<?=(int)$thread['id']?>"><i class="<?=$ce($threadIcon)?>" aria-hidden="true"></i> <?=$ce($thread['name'])?> #<?=(int)$thread['id']?></a><?php endforeach;?>
 </div>
 <?php if($clientWrite&&empty($profileConversationId)):?>
 <details class="panel spaced"><summary><i class="fa-solid fa-pen" aria-hidden="true"></i> <?=$ct('Editar perfil','Edit profile')?></summary>
  <form data-client-form class="settings-grid"><?php $hidden('client_save',true);?>
   <label class="field"><span><?=$ct('Nombre','Name')?> *</span><input name="name" required maxlength="160" value="<?=$ce($clientRecord['name'])?>"></label>
   <label class="field"><span><?=$ct('Teléfono internacional','International phone')?></span><input name="phone" type="tel" maxlength="40" <?=$clientProfile['threads']?'readonly':''?> value="<?=$ce($clientRecord['phone'])?>"></label>
   <label class="field"><span><?=$ct('Correo','Email')?></span><input name="email" type="email" maxlength="190" value="<?=$ce($clientRecord['email'])?>"></label>
   <div class="full"><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$ct('Guardar perfil','Save profile')?></button></div>
  </form>
  <?php if($clientOwner):?><form data-client-form data-confirm-archive="<?=$archived?'0':'1'?>"><?php $hidden($archived?'client_restore':'client_archive',true);?><button type="submit" data-zynko-tone="<?=$archived?'primary':'danger'?>"><i class="fa-solid <?=$archived?'fa-rotate-left':'fa-box-archive'?>" aria-hidden="true"></i> <?=$archived?$ct('Restaurar cliente','Restore client'):$ct('Archivar cliente','Archive client')?></button></form><?php endif;?>
 </details>
 <?php endif;?>
 <section class="<?=$profileSectionClass?>"><h3><i class="fa-solid fa-tags" aria-hidden="true"></i> <?=$ct('Productos y servicios de interés','Products and services of interest')?></h3>
  <?php if($clientWrite&&!$archived):?>
  <form data-client-form class="settings-grid"><?php $hidden('client_interests',true);?>
   <div class="field full"><label for="clientInterests"><?=$ct('Intereses','Interests')?></label><select id="clientInterests" class="select2" name="products[]" data-placeholder="<?=$ct('Buscar en el catálogo','Search catalog')?>" multiple>
     <?php foreach($clientProducts as $product):$chosen=in_array((int)$product['id'],array_map('intval',$clientProfile['interests']),true);if(!$product['active']&&!$chosen)continue;?><option value="<?=(int)$product['id']?>" <?=$chosen?'selected':''?> <?=$product['active']?'':'disabled'?>><?=$ce($product['name'])?></option><?php endforeach;?>
   </select></div><div class="full"><button type="submit" class="primary" data-zynko-tone="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$ct('Guardar intereses','Save interests')?></button></div>
  </form>
  <?php else:foreach($clientProducts as $product):if(!in_array((int)$product['id'],array_map('intval',$clientProfile['interests']),true))continue;?><span class="ui-badge muted"><?=$ce($product['name'])?></span><?php endforeach;endif;?>
 </section>
 <section class="<?=$profileSectionClass?>" id="client-opportunities">
  <h3><i class="fa-solid fa-briefcase" aria-hidden="true"></i> <?=$ct('Oportunidades comerciales','Sales opportunities')?></h3>
  <p class="muted"><?=$ct('Consulta el producto, el responsable y el estado de cada oportunidad.','Review the product, owner and status of each opportunity.')?></p>
  <?php if($clientWrite&&!$archived):?><details class="client-opportunity premium-disclosure"><summary data-tone="teal"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$ct('Nueva oportunidad','New opportunity')?></summary><?php $opportunityForm([]);?></details><?php endif;?>
  <?php if(!$clientProfile['opportunities']):
    $emptyTitle=zynkoLanguage()==='en'?'No opportunities yet':'Sin oportunidades registradas';
    $emptyDescription='';$emptyIcon='fa-briefcase';unset($emptyAction);
    require __DIR__.'/premium-empty.php';
  endif;?>
  <?php foreach($clientProfile['opportunities'] as $item):?>
  <details class="client-opportunity"><summary><b><?=$ce($item['title'])?></b> <span class="ui-badge <?=$item['state']==='won'?'success':($item['state']==='lost'?'danger':'muted')?>"><?=$ct(...$states[$item['state']])?></span><small><?=$ce(implode(' · ',array_filter([$item['product_name'],$item['agent_name'],$item['tentative_date']])))?></small></summary>
  <?php if($clientWrite&&!$archived):$opportunityForm($item);elseif($item['note']):?><p><?=$ce($item['note'])?></p><?php endif;?></details>
  <?php endforeach;?>
 </section>
 <section class="<?=$profileSectionClass?>"><h3><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> <?=$ct('Próxima actividad','Next activity')?></h3>
  <?php if($upcoming):?><p><b><?=$ce(substr($upcoming['display_at'],0,16))?></b> · <?=$ce($upcoming['zone'])?> · <?=$ce($upcoming['responsible_name']??'')?></p><?php endif;?>
  <?php if($clientWrite&&!$archived&&empty($profileConversationId)):?><details><summary><?=$ct('Programar seguimiento','Schedule follow-up')?></summary><?php require __DIR__.'/client-followup-fields.php';?></details><?php endif;?>
  <?php require __DIR__.'/client-followup-list.php';?>
  <?php if($clientAppointments['pages']>1):?><a href="?page=clients&amp;view=agenda&amp;contact=<?=$profileClientId?>&amp;bucket=history" class="secondary-action" data-zynko-tone="advanced"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <?=$ct('Ver todos los seguimientos','View all follow-ups')?></a><?php endif;?>
 </section>
 <section class="<?=$profileSectionClass?>" id="client-activities"><h3><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <?=$ct('Historial de actividades','Activity history')?></h3>
  <?php foreach($clientProfile['history'] as $entry):$label=$historyLabels[$entry['action']]??(str_starts_with($entry['action'],'opportunity_')?($states[substr($entry['action'],12)]??['Oportunidad','Opportunity']):[$entry['action'],$entry['action']]);?>
   <article class="client-list-row"><div><b><?=$ct(...$label)?></b><small><?=$ce($entry['created_at'])?> · <?=$ce($entry['actor_name']??'')?></small><p><?=$ce($entry['detail'])?></p></div></article>
  <?php endforeach;?>
  <?php if($clientProfile['historyPages']>1):?><nav aria-label="<?=$ct('Páginas de actividad','Activity pages')?>" class="client-profile-actions">
   <?php for($p=max(1,$clientProfile['historyPage']-1);$p<=min($clientProfile['historyPages'],$clientProfile['historyPage']+1);$p++):?><a href="?page=clients&amp;contact=<?=$profileClientId?>&amp;activity_page=<?=$p?>#client-activities" <?=$p===$clientProfile['historyPage']?'aria-current="page"':''?>><?=$p?></a><?php endfor;?>
  </nav><?php endif;?>
 </section>
</section>
