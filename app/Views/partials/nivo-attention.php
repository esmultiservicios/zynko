<?php
if(!in_array($_SESSION['user']['role']??'',['admin','owner'],true)||zynkoIsImpersonating())return;
$ctx=zynkoPlanContext($db,$tid,false);
if(!zynkoPlanAllowsModule($ctx,'chatbot'))return;
$targets=[0=>$nivoPageText('Todos los canales autorizados','All authorized channels')];
$available=$db->prepare("SELECT id,name,type FROM channels WHERE tenant_id=? AND status='connected' ORDER BY name,id");
$available->execute([$tid]);
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
foreach($available as $target)if(zynkoPlanAllowsChannel($ctx,$target['type']))$targets[$target['id']]=$esc($target['name'].' · '.$target['type']);
$scope=(int)($_GET['policy_channel']??0);
if(!isset($targets[$scope]))$scope=0;
$policies=NivoAttention::policies($db,$tid);
$specific=$policies['channel_'.$scope]??null;
$p=$specific??$policies['channel_0']??NivoAttention::defaults();
$t=$nivoPageText;
$active=$p['enabled']&&$p['mode']!=='human'&&!empty($botcfg['enabled']);
$toggle=static function($key,$label)use(&$p){?>
<label class="switch-line"><input type="checkbox" name="<?=$key?>" <?=!empty($p[$key])?'checked':''?>><span class="switch-control" aria-hidden="true"></span><span class="switch-label-text"><?=$label?></span></label>
<?php };?>
<section id="attention-policy" class="panel spaced nivo-section">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-robot"></i></span><div><b><?=$t('Política de atención','Service policy')?> · NIVO IA</b><small><?=$specific?$t('Configuración propia','Custom settings'):($scope?$t('Hereda la política general','Inherits general policy'):$t('Configuración independiente por empresa','Company-specific configuration'))?></small></div>
<span class="pill <?=$active?'success':''?>"><?=$active?$t('Activa','Active'):$t('Inactiva','Inactive')?></span></div>
<form id="attentionForm">
<input type="hidden" name="csrf" value="<?=$esc(authCsrfToken())?>"><input type="hidden" name="action" value="attention_policy">
<?php $toggle('enabled',$t('Habilitar atención automática','Enable automatic service'));?>
<small><?=$t('Requiere el asistente activo y el canal habilitado en Comportamiento. Sin política propia se conserva la configuración anterior.','Requires an active assistant and a channel enabled in Behavior. Without a policy, previous settings remain in effect.')?></small>
<div class="field"><label for="attentionScope"><?=$t('Aplicar configuración a','Apply settings to')?></label><select class="select2" id="attentionScope" name="scope"><?php foreach($targets as $id=>$target):?><option value="<?=$id?>" <?=$id===$scope?'selected':''?>><?=$target?></option><?php endforeach?></select></div>
<fieldset><legend><?=$t('Modo de atención','Service mode')?></legend>
<?php foreach(['always'=>$t('NIVO automático 24/7','Automatic NIVO 24/7'),'hybrid'=>$t('NIVO + atención humana','NIVO + human service'),'outside'=>$t('NIVO únicamente fuera de horario','NIVO outside business hours only'),'human'=>$t('Atención exclusivamente humana','Human service only')] as $id=>$label):?>
<label><input type="radio" name="mode" value="<?=$id?>" <?=$p['mode']===$id?'checked':''?>> <?=$label?></label><?php endforeach?></fieldset>
<div class="settings-grid">
<?php foreach(['welcome'=>$t('Bienvenida inteligente','Smart welcome'),'outside'=>$t('Atención fuera de horario en modo mixto','After-hours service in mixed mode'),'pause'=>$t('Pausar ante intervención humana o eco externo','Pause on human intervention or external echo'),'context'=>$t('Conservar contexto','Retain context'),'transfer'=>$t('Transferir a atención humana','Human handoff'),'knowledge'=>$t('Usar conocimiento','Use knowledge'),'flows'=>$t('Usar flujos publicados','Use published flows'),'ai'=>$t('Permitir IA externa autorizada','Allow authorized external AI')] as $id=>$label)$toggle($id,$label);?>
</div>
<details><summary><i class="fa-regular fa-clock"></i> <?=$t('Horarios, excepciones y mensajes','Schedule, exceptions and messages')?></summary>
<div class="settings-grid">
<label class="field"><?=$t('Zona horaria','Time zone')?><select class="select2" name="zone"><?php foreach(DateTimeZone::listIdentifiers() as $zone):?><option <?=$zone===$p['zone']?'selected':''?>><?=$zone?></option><?php endforeach?></select></label>
<label class="field"><?=$t('Reactivar tras intervención (minutos, 0 = manual)','Resume after intervention (minutes, 0 = manual)')?><input type="number" name="resume" value="<?=$p['resume']?>" min="0" max="10080" required></label>
<?php foreach(['start'=>$t('Apertura','Opening'),'end'=>$t('Cierre','Closing')] as $id=>$label):?><label class="field"><?=$label?><input type="time" name="<?=$id?>" value="<?=$esc($p[$id])?>" required></label><?php endforeach?>
</div>
<fieldset><legend><?=$t('Días laborales','Working days')?></legend>
<?php foreach(explode(' ',$t('Lun Mar Mié Jue Vie Sáb Dom','Mon Tue Wed Thu Fri Sat Sun')) as $i=>$label):?><label><input type="checkbox" name="days[]" value="<?=$i+1?>" <?=in_array($i+1,$p['days'])?'checked':''?>> <?=$label?></label><?php endforeach?></fieldset>
<?php foreach(['exceptions'=>$t('Una fecha por línea · 2026-12-25 cerrado o 2026-12-24 08:00-12:00','One date per line · 2026-12-25 closed or 2026-12-24 08:00-12:00'),'welcome_text'=>$t('Bienvenida breve','Short welcome'),'away_text'=>$t('Mensaje de ausencia','Away message'),'welcome_en'=>'Welcome · EN','away_en'=>'Away message · EN'] as $id=>$label):?><label class="field"><?=$label?><textarea name="<?=$id?>" maxlength="<?=$id==='exceptions'?4000:600?>"><?=$esc($p[$id])?></textarea></label><?php endforeach?>
</details>
<label class="field"><?=$t('Simular horario local (opcional, sin envíos ni IA)','Simulate local schedule (optional, no messages or AI)')?><input type="datetime-local" name="when"></label>
<div class="form-actions">
<button type="reset" class="soft"><i class="fa-solid fa-xmark"></i> <?=$t('Cancelar','Cancel')?></button>
<?php if($specific):?><button type="submit" value="inherit" class="danger"><i class="fa-solid fa-rotate-left"></i> <?=$scope?$t('Heredar','Inherit'):$t('Retirar política','Remove policy')?></button><?php endif?>
<button type="submit" value="simulate" class="soft"><i class="fa-solid fa-play"></i> <?=$t('Simular','Simulate')?></button>
<button type="submit" value="save" class="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$t('Guardar','Save')?></button>
</div><output aria-live="polite"></output>
</form>
<?php $p=(new NivoMedia($db,dirname(__DIR__,3)))->policy($tid);?>
<form id="mediaPolicyForm" class="panel spaced">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-brain"></i></span><div><b><?=$t('Inteligencia multimedia','Media intelligence')?></b><small>NIVO IA · <?=$t('Configuración de empresa para canales autorizados','Company settings for authorized channels')?></small></div></div>
<input type="hidden" name="csrf" value="<?=$esc(authCsrfToken())?>"><input type="hidden" name="action" value="media_policy">
<?php foreach(['audio'=>$t('Transcripción de audios','Audio transcription'),'video'=>$t('Transcripción de videos','Video transcription'),'visual'=>$t('Análisis visual de videos','Visual video analysis'),'translation'=>$t('Traducción de transcripciones','Translate transcripts'),'summary'=>$t('Resumen inteligente','Smart summary'),'context'=>$t('Usar contenido en conversaciones','Use content in conversations')] as $key=>$label)$toggle($key,$label);?>
<label class="field"><?=$t('Idioma de resultados','Output language')?><select class="select2" name="locale"><option value="es">Español</option><option value="en" <?=($p['locale']??'')==='en'?'selected':''?>>English</option></select></label>
<fieldset><legend><?=$t('Modo de procesamiento','Processing mode')?></legend>
<?php foreach(['manual'=>$t('Manual, cuando el agente lo solicite','Manual, at the agent’s request'),'auto'=>$t('Automático al recibir contenido','Automatic on receipt'),'smart'=>$t('Inteligente, cuando NIVO necesite contexto','Smart, when NIVO needs context')] as $id=>$label):?>
<label><input type="radio" name="mode" value="<?=$id?>" <?=$p['mode']===$id?'checked':''?>> <?=$label?></label><?php endforeach?></fieldset>
<small><i class="fa-solid fa-wallet"></i> <?=$t('Los modos automático e inteligente autorizan enviar audio y fotogramas habilitados al proveedor externo sin confirmación individual. Se aplican límites y costos de IA.','Automatic and smart modes authorize sending enabled audio and frames to the external provider without individual confirmation. AI limits and charges apply.')?></small>
<div class="form-actions"><button type="submit" class="primary"><i class="fa-solid fa-floppy-disk"></i> <?=$t('Guardar multimedia','Save media settings')?></button></div>
</form>
</section>
