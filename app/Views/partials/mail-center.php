<?php
require_once __DIR__.'/../../Services/MailCenter.php';
$mailCenter=new MailCenter(appDb(),(int)$_SESSION['user']['tenant_id']);
$mailTransports=array_column($mailCenter->transports(),null,'correo_id');
$mailApps=$mailCenter->applications();
$managedMailIds=$mailCenter->managedIds();
$profiles=array_values(array_filter($profiles,static fn($profile)=>!in_array((int)$profile['correo_id'],$managedMailIds,true)));
$mailIdentities=$mailCenter->records();
$mh=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$mt=static fn($value)=>htmlspecialchars(zynkoUiText($value),ENT_QUOTES,'UTF-8');
$mailSections=[
 'mail-overview'=>['chart-line','Resumen'],'mail-transports'=>['server','Transportes'],
 'mail-identities'=>['address-card','Identidades de remitentes'],'mail-applications'=>['plug','Aplicaciones autorizadas'],
 'mail-templates'=>['file-lines','Plantillas'],'mail-history'=>['clock-rotate-left','Historial'],
 'mail-diagnostics'=>['stethoscope','Diagnóstico']
];
$beginMailForm=static function(string $action) use($mh):void {
    echo '<form class="mail-center-form"><input type="hidden" name="action" value="'.$mh($action).'"><input type="hidden" name="csrf" value="'.$mh(authCsrfToken()).'">';
};
?>
<nav class="ic-tabs mail-center-nav" aria-label="<?=$mt('Correo electrónico')?>">
<?php foreach($mailSections as $target=>[$icon,$label]):?>
<a href="#<?=$target?>"><i class="fa-solid fa-<?=$icon?>" aria-hidden="true"></i> <?=$mt($label)?></a>
<?php endforeach?>
</nav>
<p><a href="?page=documentation#correo-electronico"><i class="fa-solid fa-book"></i> <?=$mt('Documentación')?></a></p>
<section class="premium-kpis" id="mail-overview">
<?php foreach([['server',count($mailTransports),'Transportes'],['address-card',count($mailIdentities),'Identidades de remitentes'],['plug',count($mailApps),'Aplicaciones con credencial vigente']] as [$icon,$count,$label]):?>
<article><span class="kpi-icon"><i class="fa-solid fa-<?=$icon?>"></i></span><div><b><?=$count?></b><small><?=$mt($label)?></small></div></article>
<?php endforeach?>
</section>
<section class="panel spaced" id="mail-transports">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-server"></i></span><div><b><?=$mt('Transportes SMTP y Microsoft Graph')?></b><small><?=$mt('El proveedor principal conserva la recepción y las notificaciones existentes.')?></small></div>
<button class="primary" type="button" data-open="mailTransportModal"><i class="fa-solid fa-plus"></i> <?=$mt('Configurar transporte')?></button></div>
<ul><?php foreach($mailTransports as $transport):?><li><?=$mh($transport['nombre'])?> · <?=$mh($transport['metodo_envio'])?><?php if($transport['is_default']):?> · <?=$mt('Principal')?><?php endif?></li><?php endforeach?></ul>
<a href="#mailProviderForm"><i class="fa-solid fa-sliders"></i> <?=$mt('Configurar proveedor principal')?></a>
</section>
<section class="panel spaced" id="mail-identities">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-address-card"></i></span><div><b><?=$mt('Identidades de remitentes')?></b><small><?=$mt('Pruebe cada remitente antes de autorizarlo a una aplicación.')?></small></div>
<button type="button" class="primary" data-open="mailIdentityModal"><i class="fa-solid fa-plus"></i> <?=$mt('Nuevo remitente')?></button></div>
<?php foreach($mailIdentities as $key=>$identity):?>
<article class="ic-row"><div class="ic-item"><b><?=$mh($identity['mailbox'])?></b><small><?=$mh($mailTransports[$identity['transport']]['nombre']??zynkoUiText('Transporte no disponible.'))?> · <?=$mailCenter->verified($identity)?$mt('Verificado'):$mt('Requiere verificación')?></small></div>
<?php $beginMailForm('mail_center_verify');?><input type="hidden" name="identity" value="<?=$mh($key)?>"><button class="secondary-action" type="submit"><i class="fa-solid fa-flask"></i> <?=$mt('Enviar prueba a mi correo')?></button></form></article>
<?php endforeach?>
</section>
<section class="panel spaced" id="mail-applications">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-plug"></i></span><div><b><?=$mt('Aplicaciones autorizadas')?></b><small><?=$mt('Los permisos se asignan por aplicación, ambiente y propósito.')?></small></div>
<button type="button" class="primary" data-open="mailGrantModal"><i class="fa-solid fa-plus"></i> <?=$mt('Autorizar remitente')?></button></div>
<?php foreach($mailIdentities as $key=>$identity): foreach($identity['grants'] as $scope=>$default): [$appId,$environment,$purpose]=explode('|',$scope,3);?>
<article class="ic-row"><div class="ic-item"><b><?=$mh($mailApps[$appId]??'#'.$appId)?> · <?=$mh($identity['mailbox'])?></b><small><?=$mt(MailCenter::ENVIRONMENTS[$environment])?> · <?=$mt(MailCenter::PURPOSES[$purpose])?> · <?=$default?$mt('Predeterminado'):$mt('Alternativo')?><?php if(!isset($mailApps[$appId])||!$mailCenter->verified($identity)):?> · <?=$mt('Requiere atención')?><?php endif?></small></div>
<?php $beginMailForm('mail_center_grant');?><input type="hidden" name="remove" value="1"><input type="hidden" name="identity" value="<?=$mh($key)?>"><input type="hidden" name="application" value="<?=$mh($appId)?>"><input type="hidden" name="environment" value="<?=$mh($environment)?>"><input type="hidden" name="purpose" value="<?=$mh($purpose)?>"><button type="submit" class="secondary-action"><i class="fa-solid fa-ban"></i> <?=$mt('Retirar autorización')?></button></form></article>
<?php endforeach; endforeach?>
</section>
<section class="panel spaced" id="mail-templates">
<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-file-lines"></i></span><div><b><?=$mt('Plantillas')?></b><small><?=$mt('Plantillas del sistema administradas por ZYNKO.')?></small></div></div>
<ul><?php foreach(appDb()->query('SELECT nombre FROM correo_tipo WHERE activo=1 ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN) as $template):?><li><?=$mh($template)?></li><?php endforeach?></ul>
</section>
<section class="panel spaced" id="mail-api-history"><div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-clock-rotate-left"></i></span><div><b>ZYNKO Email API</b><small><?=$mt('Últimas solicitudes de esta empresa')?></small></div></div>
<?php
if((int)appDb()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='email_api_requests'")->fetchColumn()){
    $emailRequests=appDb()->prepare('SELECT request_id,environment,state,created_at FROM email_api_requests WHERE tenant_id=? ORDER BY id DESC LIMIT 25');
    $emailRequests->execute([(int)$_SESSION['user']['tenant_id']]);
    foreach($emailRequests->fetchAll(PDO::FETCH_ASSOC) as $request):?>
    <article class="ic-row"><div class="ic-item"><b><?=$mh($request['environment'].' · '.$request['state'])?></b><small><?=$mh($request['created_at'].' UTC · '.$request['request_id'])?></small></div></article>
    <?php endforeach;
}else{?><p><?=$mt('Aplique el delta oficial para activar Email API.')?></p><?php }?>
</section>
<?php
$mailDialogs=[
 'mailTransportModal'=>['Configurar transporte','mail_center_transport','server'],
 'mailIdentityModal'=>['Nuevo remitente','mail_center_identity','address-card'],
 'mailGrantModal'=>['Autorizar remitente','mail_center_grant','plug'],
];
foreach($mailDialogs as $modal=>[$label,$action,$icon]):?>
<div class="modal-shell" id="<?=$modal?>" aria-hidden="true"><div class="modal-card"><div class="modal-head"><div><b><i class="fa-solid fa-<?=$icon?>"></i> <?=$mt($label)?></b><small><?=$mt('Correo electrónico')?></small></div><button type="button" class="modal-close" aria-label="<?=$mt('Cerrar')?>"><i class="fa-solid fa-xmark"></i></button></div>
<?php $beginMailForm($action);?>
<div class="settings-grid channel-premium-form">
<?php if($modal==='mailTransportModal'):?>
<label class="field"><span><?=$mt('Transporte')?> *</span><select name="transport_id" class="select2"><option value="0"><?=$mt('Nuevo transporte')?></option><?php foreach($managedMailIds as $id):if(!isset($mailTransports[$id]))continue;?><option value="<?=$id?>"><?=$mh($mailTransports[$id]['nombre'].' · '.$mailTransports[$id]['metodo_envio'])?></option><?php endforeach?></select></label>
<label class="field"><span><?=$mt('Nombre')?> *</span><input name="name" required maxlength="120"></label>
<label class="field"><span><?=$mt('Método')?> *</span><select name="method" class="select2"><option>SMTP</option><option>GRAPH</option></select></label>
<label class="field" data-mail-method="SMTP"><span>Host SMTP *</span><input name="host" required></label>
<label class="field" data-mail-method="SMTP"><span><?=$mt('Puerto')?> *</span><select name="port" class="select2"><option>587</option><option>465</option></select></label>
<label class="field" data-mail-method="SMTP"><span><?=$mt('Correo de autenticación')?> *</span><input type="email" name="username" required></label>
<label class="field" data-mail-method="GRAPH" hidden><span>Tenant ID *</span><input name="directory" required disabled></label>
<label class="field" data-mail-method="GRAPH" hidden><span>Client ID *</span><input name="client" required disabled></label>
<label class="field"><span><?=$mt('Credencial')?> *</span><input name="secret" type="password" autocomplete="new-password" required></label>
<?php elseif($modal==='mailIdentityModal'):?>
<label class="field"><span><?=$mt('Transporte')?> *</span><select class="select2" name="transport" required><option value=""></option><?php foreach($mailTransports as $id=>$transport):if(!$transport['estado'])continue;?><option value="<?=$id?>"><?=$mh($transport['nombre'].' · '.$transport['metodo_envio'])?></option><?php endforeach?></select></label>
<label class="field"><span><?=$mt('Correo del remitente')?> *</span><input type="email" name="mailbox" required maxlength="190"></label>
<?php else: ?>
<label class="field"><span><?=$mt('Aplicación')?> *</span><select class="select2" name="application" required><option value=""></option><?php foreach($mailApps as $id=>$name):?><option value="<?=$id?>"><?=$mh($name)?></option><?php endforeach?></select></label>
<label class="field"><span><?=$mt('Remitente')?> *</span><select class="select2" name="identity" required><option value=""></option><?php foreach($mailIdentities as $id=>$identity):if(!$mailCenter->verified($identity))continue;?><option value="<?=$mh($id)?>"><?=$mh($identity['mailbox'])?></option><?php endforeach?></select></label>
<label class="field"><span><?=$mt('Ambiente')?> *</span><select class="select2" name="environment"><?php foreach(MailCenter::ENVIRONMENTS as $id=>$name):?><option value="<?=$id?>"><?=$mt($name)?></option><?php endforeach?></select></label>
<label class="field"><span><?=$mt('Propósito')?> *</span><select class="select2" name="purpose"><?php foreach(MailCenter::PURPOSES as $id=>$name):?><option value="<?=$id?>"><?=$mt($name)?></option><?php endforeach?></select></label>
<label class="switch-line"><input type="checkbox" name="default"><span></span> <?=$mt('Usar como predeterminado para este propósito')?></label>
<?php endif?>
</div><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=$mt('Cancelar')?></button><button class="primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> <?=$mt('Guardar')?></button></div></form></div></div>
<?php endforeach?>
