<?php
require_once __DIR__.'/../../Support/MonitorProbeCredentials.php';
if(!isMainOwnerOnly()||zynkoIsImpersonating()||mainTenantId(false)<1)return;
$trProbe=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
$probeCsrf=htmlspecialchars(authCsrfToken(),ENT_QUOTES,'UTF-8');
$probeSites=[];
$probeSiteKey='';
$probeScope=mainTenantId(false);
try{
    $probeEnv=envConfig(zynkoEnvFile(dirname(__DIR__,3)));
    $probeStore=new ZynkoMonitorProbeCredentials(appDb(),$probeEnv,$probeScope);
    $probeSiteKey=(string)$probeStore->effective('webchat')['ZYNKO_MONITOR_WEBCHAT_KEY'];
    $query=appDb()->prepare('SELECT i.id,i.domain,i.label,i.installation_key FROM webchat_installations i JOIN webchat_widgets w ON w.id=i.widget_id AND w.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.enabled=1 AND w.enabled=1 ORDER BY i.domain');
    $query->execute([mainTenantId(false)]);
    $probeSites=$query->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $e){error_log('ZYNKO: no se pudieron listar las instalaciones del sondeo.');}
?>
<section class="panel spaced" id="functional-probes">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></span><div><b><?=$trProbe('Sondas funcionales','Functional probes')?></b><small><?=$trProbe('Confirma HTTPS, autorización y lectura sin generar conversaciones ni visitantes.','Check HTTPS, authorization and read access without creating conversations or visitors.')?></small></div></div>
 <form class="settings-grid" id="apiProbeForm">
  <input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_save"><input type="hidden" name="probe" value="api">
  <div class="field"><label for="monitorApiKey"><?=$trProbe('Clave de salud API ZYNKO','ZYNKO API health key')?> <span class="required">*</span></label><input id="monitorApiKey" name="monitor_key" type="password" required maxlength="62" autocomplete="new-password"><small class="field-help"><?=$trProbe('En Integraciones, usa una clave de esta empresa, con vencimiento, canal conectado y solo health:read.','In Integrations, use a key from this company with an expiry date, a connected channel and only health:read.')?></small></div>
  <div class="field version-save-field"><button type="submit" class="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$trProbe('Guardar clave API','Save API key')?></button></div>
 </form>
 <form class="settings-grid" id="webchatProbeForm">
  <input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_save"><input type="hidden" name="probe" value="webchat">
  <div class="field"><label for="monitorSite"><?=$trProbe('Sitio autorizado de NIVO','Authorized NIVO site')?> <span class="required">*</span></label><select id="monitorSite" name="installation_id" class="select2" required><option value=""><?=$trProbe('Selecciona un sitio','Select a site')?></option><?php foreach($probeSites as $site):?><option value="<?=(int)$site['id']?>" <?=hash_equals((string)$probeSiteKey,(string)$site['installation_key'])?'selected':''?>><?=htmlspecialchars((string)$site['domain'],ENT_QUOTES,'UTF-8')?></option><?php endforeach?></select></div>
  <div class="field version-save-field"><button type="submit" class="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$trProbe('Guardar sitio NIVO','Save NIVO site')?></button></div>
 </form>
 <div class="zynko-settings-save-actions">
 <?php foreach(['api'=>['Probar API','Test API'],'webchat'=>['Probar NIVO','Test NIVO']] as $probe=>[$es,$en]):?>
  <form id="testProbe-<?=$probe?>"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_test"><input type="hidden" name="probe" value="<?=$probe?>"><button type="submit" class="secondary-action"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i> <?=$trProbe($es,$en)?></button></form>
  <form id="revokeProbe-<?=$probe?>"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_revoke"><input type="hidden" name="probe" value="<?=$probe?>"><button type="submit" class="secondary-action"><i class="fa-solid fa-ban" aria-hidden="true"></i> <?=$probe==='api'?$trProbe('Revocar sonda API','Revoke API probe'):$trProbe('Revocar sonda NIVO','Revoke NIVO probe')?></button></form>
 <?php endforeach?>
 </div>
 <p class="field-help"><?=$trProbe('Tras guardar o sustituir, prueba la sonda. Los estados del monitor se actualizan en la siguiente revisión programada.','After saving or replacing, test the probe. Monitor states update on the next scheduled check.')?></p>
</section>
<?php if(($page??'')==='settings'):?>
<section class="panel spaced" id="domain-maintenance">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span><div><b><?=$trProbe('Mantenimiento del dominio','Domain maintenance')?></b><small><?=$trProbe('La página pública responderá 503 y también se cerrará el acceso al administrador. Retira el mantenimiento desde Terminal con bin/maintenance.php off.','The site will return 503, including the admin panel. End maintenance from Terminal with bin/maintenance.php off.')?></small></div></div>
 <form class="settings-grid" id="domainMaintenanceForm"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="administrative_maintenance_enable"><label class="switch-line"><input type="checkbox" name="confirm_maintenance" value="1" required><span class="switch-control"></span><span class="switch-label-text"><?=$trProbe('Confirmo el mantenimiento de todo el dominio','Confirm maintenance for the entire domain')?></span></label><div class="field version-save-field"><button class="primary" type="submit"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i> <?=$trProbe('Activar mantenimiento','Enable maintenance')?></button></div></form>
</section>

<?php endif?>
