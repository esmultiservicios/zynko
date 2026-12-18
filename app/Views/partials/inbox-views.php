<?php
$escapeView=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$viewText=static fn($es,$en)=>$escapeView($tr($es,$en));
?>
<div class="modal-shell" id="inboxViewsModal" data-zynko-viewport aria-hidden="true" data-pref="<?=$tid?>-<?=$uid?>">
 <section class="modal-card inbox-views-card" role="dialog" aria-modal="true" aria-labelledby="inboxViewsTitle">
  <header class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-filter"></i></span>
   <div><strong id="inboxViewsTitle"><?=$viewText('Clasificaciones de Bandeja','Inbox classifications')?></strong>
   <small><?=$viewText('Elige una clasificación o guarda una combinación de filtros.','Choose a classification or save a combination of filters.')?></small></div></div>
   <button type="button" class="modal-close" aria-label="<?=$viewText('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button>
  </header>
  <div class="zynko-modal-scroll-body inbox-views-scroll">
   <div data-inbox-view-groups aria-live="polite"></div>
   <?php if(!zynkoIsImpersonating()):?>
   <form id="inboxViewEditor" data-inbox-view-form hidden>
    <input type="hidden" name="view_id">
    <h3 data-inbox-view-editor-title><?=$viewText('Nueva bandeja personalizada','New custom view')?></h3>
    <div class="inbox-view-fields">
     <label class="field inbox-view-full"><span><?=$viewText('Nombre de la bandeja','View name')?> <span class="required-mark">*</span></span><input name="name" maxlength="80" required></label>
     <label class="field inbox-view-full"><span><?=$viewText('Cuentas de canales','Channel accounts')?></span><select name="accounts[]" multiple class="select2" data-placeholder="<?=$viewText('Todas las cuentas','All accounts')?>">
      <?php foreach($channels as $channel):?><option value="<?=$channel['id']?>"><?=$escapeView(channelMeta($channel['type'])[1].' · '.$channel['name'])?></option><?php endforeach?>
     </select></label>
     <label class="field"><span><?=$viewText('Equipo','Team')?></span><select name="team" class="select2"><option value="0"><?=$viewText('Todos','All')?></option><?php foreach($zynkoDepartments as $team):?><option value="<?=$team['id']?>"><?=$escapeView($team['name'])?></option><?php endforeach?></select></label>
     <label class="field"><span><?=$viewText('Responsable','Assignee')?></span><select name="agent" class="select2"><option value="0"><?=$viewText('Todos','All')?></option><?php foreach($agents as $agent):?><option value="<?=$agent['id']?>"><?=$escapeView($agent['name'])?></option><?php endforeach?></select></label>
     <label class="field"><span><?=$viewText('Asignación','Assignment')?></span><select name="assignment" class="select2"><option value="all"><?=$viewText('Todas','All')?></option><option value="mine"><?=$viewText('Mis conversaciones','My conversations')?></option><option value="unassigned"><?=$viewText('Sin asignar','Unassigned')?></option></select></label>
     <label class="field"><span><?=$viewText('Etapa comercial','Commercial stage')?></span><select name="stage" class="select2"><option value="0"><?=$viewText('Todas','All')?></option><?php foreach($categories as $category):?><?php if($category['inbox_stage']):?><option data-stage-option value="<?=$category['id']?>"><?=$escapeView($category['name'])?></option><?php endif?><?php endforeach?></select></label>
     <?php
     $choices=[
        'opportunity'=>[['Oportunidad','Opportunity'],[''=>['Todas','All'],'open'=>['Abierta','Open'],'proposal'=>['Propuesta','Proposal'],'won'=>['Ganada','Won'],'lost'=>['Perdida','Lost']]],
        'follow'=>[['Seguimiento','Follow-up'],[''=>['Todos','All'],'today'=>['Hoy','Today'],'overdue'=>['Vencidos','Overdue'],'upcoming'=>['Próximos','Upcoming']]],
        'priority'=>[['Prioridad','Priority'],['all'=>['Todas','All'],'urgent'=>['Urgente','Urgent'],'high'=>['Alta','High'],'normal'=>['Normal','Normal'],'low'=>['Baja','Low']]],
        'state'=>[['Estado','State'],['active'=>['Activas','Active'],'resolved'=>['Resueltas','Resolved'],'archived'=>['Archivadas','Archived']]],
        'attention'=>[['Atención','Attention'],['all'=>['Todas','All'],'unanswered'=>['Sin responder','Unanswered'],'unread'=>['Sin leer','Unread'],'followup'=>['Con seguimiento','With follow-up'],'waiting'=>['Esperando +15 min','Waiting +15 min']]],
     ];
     foreach($choices as $key=>[$heading,$options]):?>
      <label class="field"><span><?=$viewText(...$heading)?></span><select name="<?=$key?>" class="select2"><?php foreach($options as $value=>$label):?><option value="<?=$value?>"><?=$viewText(...$label)?></option><?php endforeach?></select></label>
     <?php endforeach?>
     <label class="field"><span><?=$viewText('Categoría','Category')?></span><select name="category" class="select2"><option value="0"><?=$viewText('Todas','All')?></option><?php foreach($categories as $category):?><option value="<?=$category['id']?>"><?=$escapeView($category['name'])?></option><?php endforeach?></select></label>
     <fieldset class="field inbox-view-full"><legend><?=$viewText('Visibilidad','Visibility')?></legend>
      <label><input type="radio" name="visibility" value="personal" checked> <?=$viewText('Solo para mí','Only me')?></label>
      <?php if($viewStore?->team):?><label><input type="radio" name="visibility" value="team"> <?=$viewText('Mi equipo','My team')?></label><?php endif?>
      <?php if($viewStore?->admin):?><label><input type="radio" name="visibility" value="company"> <?=$viewText('Empresa','Company')?></label><?php endif?>
     </fieldset>
    </div>
   </form>
   <?php if($viewStore?->admin):?>
   <form id="inboxStageEditor" data-inbox-stage-form hidden>
    <h3><?=$viewText('Configurar etapas comerciales','Configure commercial stages')?></h3>
    <p><?=$viewText('Selecciona las categorías existentes que aparecerán como etapas.','Choose the existing categories to display as stages.')?></p>
    <?php foreach($categories as $category):?><label class="inbox-stage-checkbox"><input type="checkbox" name="stage_ids[]" value="<?=$category['id']?>" <?=$category['inbox_stage']?'checked':''?>> <?=$escapeView($category['name'])?></label><?php endforeach?>
   </form>
   <?php endif?>
   <?php endif?>
  </div>
  <footer class="modal-actions" data-inbox-view-footer>
   <button type="button" class="soft modal-close" data-zynko-tone="secondary"><i class="fa-solid fa-xmark"></i> <?=$viewText('Cerrar','Close')?></button>
   <?php if(!zynkoIsImpersonating()):?>
   <?php if($viewStore?->admin):?><button type="button" class="soft" data-zynko-tone="info" data-inbox-stage-edit><i class="fa-solid fa-gear"></i> <?=$viewText('Configurar etapas','Configure stages')?></button><?php endif?>
   <button type="button" class="primary" data-zynko-tone="primary" data-inbox-view-new><i class="fa-solid fa-plus"></i> <?=$viewText('Nueva bandeja','New view')?></button>
   <?php endif?>
  </footer>
  <?php if(!zynkoIsImpersonating()):?>
  <footer class="modal-actions" data-inbox-editor-footer hidden>
   <button type="button" class="soft" data-inbox-view-back><i class="fa-solid fa-arrow-left"></i> <?=$viewText('Volver','Back')?></button>
   <button type="submit" form="inboxViewEditor" class="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$viewText('Guardar bandeja','Save view')?></button>
   <?php if($viewStore?->admin):?><button type="submit" form="inboxStageEditor" class="primary" hidden><i class="fa-solid fa-floppy-disk"></i> <?=$viewText('Guardar etapas','Save stages')?></button><?php endif?>
  </footer>
  <?php endif?>
 </section>
</div>
