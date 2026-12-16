<?php
$followForm=$clientFollowup??[];
$clientAgents=$clientAgents??$clientService->agents();
$available=InboxFollowup::availability($clientDb,dirname(__DIR__,3),$clientTenant,$clientAgents);
$previousMedia=$followForm['delivery']??[];
$scheduled=isset($followForm['display_at'])?(string)$followForm['display_at']:'';
?>
<form data-client-form <?=$followForm?'data-return-url="?page=clients&amp;view=agenda&amp;bucket=next"':''?> data-client-followup data-reminder-options="<?=$ce(json_encode($available,JSON_THROW_ON_ERROR))?>" class="settings-grid">
  <input type="hidden" name="action" value="client_followup_save"><input type="hidden" name="csrf" value="<?=$ce(authCsrfToken())?>">
  <input type="hidden" name="contact_id" value="<?=$profileClientId?>"><input type="hidden" name="conversation_id" value="<?=(int)($followForm['conversation_id']??$profileConversationId??0)?>">
  <input type="hidden" name="followup_id" value="<?=(int)($followForm['id']??0)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>">
  <label class="field"><span><?=$ct('Responsable','Owner')?> *</span><select name="responsible" class="select2" required>
    <?php foreach($clientAgents as $agent):?><option value="<?=(int)$agent['id']?>" <?=(int)$agent['id']===(int)($followForm['user_id']??$clientActor)?'selected':''?>><?=$ce($agent['name'])?></option><?php endforeach;?>
  </select></label>
  <label class="field"><span><?=$ct('Fecha','Date')?> *</span><input type="date" name="follow_up_date" required value="<?=$ce(substr($scheduled,0,10))?>"></label>
  <label class="field"><span><?=$ct('Hora de la empresa','Company time')?> *</span><input type="time" name="follow_up_time" required value="<?=$ce(substr($scheduled,11,5))?>"><small><?=$ce(InboxMessageTrace::zone($clientDb,$clientTenant)->getName())?></small></label>
  <label class="field full"><span><?=$ct('Motivo','Reason')?></span><textarea name="follow_up_note" maxlength="500" rows="2"><?=$ce($followForm['note']??'')?></textarea></label>
  <div class="full client-reminder-controls">
    <span><i class="fa-solid fa-bell" aria-hidden="true"></i> <?=$ct('Aviso interno','In-app reminder')?></span>
    <label class="switch-line"><input type="checkbox" name="notify_email" value="1" <?=isset($previousMedia['email'])?'checked':''?>><span class="switch-control"></span><span class="switch-label-text"><?=$ct('Correo','Email')?></span></label>
    <label class="switch-line"><input type="checkbox" name="notify_whatsapp" value="1" <?=isset($previousMedia['whatsapp'])?'checked':''?>><span class="switch-control"></span><span class="switch-label-text">WhatsApp</span></label>
    <small data-reminder-status aria-live="polite"></small>
  </div>
  <p class="field-help full"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?=$ct('Recordatorio privado para el responsable autorizado.','Private reminder for the authorized owner.')?></p>
  <div class="full"><button class="primary" type="submit" data-zynko-tone="primary"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> <?=$followForm?$ct('Reprogramar','Reschedule'):$ct('Programar seguimiento','Schedule follow-up')?></button></div>
</form>
