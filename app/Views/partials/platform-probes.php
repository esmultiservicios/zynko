<?php
require_once __DIR__.'/../../Support/MonitorProbeCredentials.php';
if(!isMainOwnerOnly()||zynkoIsImpersonating()||mainTenantId(false)<1)return;
require __DIR__.'/integration-diagnostic-labels.php';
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
<?php
$apiKey='';
$probeExpiry='';
$probeOrigin='';
try{
    $stored=(string)$probeStore->effective('api')['ZYNKO_MONITOR_API_KEY'];
    if(preg_match('/^(zk_[a-f0-9]{10})\./D',$stored,$parts)){
        $apiKey=$parts[1];
        $keyInfo=appDb()->prepare('SELECT expires_at FROM api_keys WHERE tenant_id=? AND key_hash=?');
        $keyInfo->execute([$probeScope,hash('sha256',$stored)]);
        $details=$keyInfo->fetch(PDO::FETCH_ASSOC)?:[];
        $probeExpiry=(string)($details['expires_at']??'');
    }
    $probeOrigin=(string)$probeStore->effective('webchat')['ZYNKO_MONITOR_WEBCHAT_ORIGIN'];
}catch(Throwable $e){}
$probeResults=[];
try{
    $audit=appDb()->prepare("SELECT action,created_at,details_json FROM platform_admin_audit
        WHERE tenant_id=? AND action IN ('monitor.probe.save','monitor.probe.revoke','monitor.probe.test')
        AND JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.probe'))=? ORDER BY id DESC LIMIT 1");
    foreach(['api','webchat'] as $kind){
        $audit->execute([$probeScope,$kind]);
        $event=$audit->fetch(PDO::FETCH_ASSOC);
        if($event&&$event['action']==='monitor.probe.test'){
            $probeResults[$kind]=['time'=>$event['created_at']]+(json_decode($event['details_json'],true)?:[]);
        }
    }
}catch(Throwable $e){}
unset($stored);
?>
<section class="panel spaced" id="functional-probes">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></span><div><b><?=$trProbe('Sondas funcionales','Functional probes')?></b><small><?=$trProbe('Confirma HTTPS, autorización y lectura sin generar conversaciones ni visitantes.','Check HTTPS, authorization and read access without creating conversations or visitors.')?></small></div></div>

 <?php foreach(['api'=>['API ZYNKO','API ZYNKO','Probar API','Test API'],'webchat'=>['NIVO Web Chat','NIVO Web Chat','Probar NIVO','Test NIVO']] as $probe=>[$nameEs,$nameEn,$es,$en]):
     $display=$probe==='api'?$apiKey:$probeOrigin;
     $probeConfigured=$display!=='';
     $lastProbe=$probeConfigured?($probeResults[$probe]??[]):[];
     $verified=($lastProbe['status']??'')==='up'||($lastProbe['stage']??'')==='latency';
     $stageLabel=$integrationStages[$lastProbe['stage']??'']??null;
 ?>
 <article class="infra-probe-card">
   <div class="infra-probe-heading"><h3><i class="fa-solid <?=$probe==='api'?'fa-cloud':'fa-comments'?>" aria-hidden="true"></i> <?=$trProbe($nameEs,$nameEn)?></h3>
     <span class="status-badge <?=($lastProbe['status']??'')==='up'?'connected':'warning'?>"><?=match(true){
      ($lastProbe['status']??'')==='up'=>$trProbe('Prueba operativa','Passed'),
      ($lastProbe['stage']??'')==='latency'=>$trProbe('Lectura con latencia alta','Read with high latency'),
      !$probeConfigured=>$trProbe('Pendiente de configurar','Configuration pending'),
      !empty($lastProbe)=>$trProbe('Prueba no superada','Test failed'),
      default=>$trProbe('Pendiente de probar','Test pending'),
     }?></span>
   </div>
   <dl class="infra-probe-meta">
     <div><dt><?=$trProbe('Configuración','Configuration')?></dt><dd><?=$probeConfigured?$trProbe('Configurada','Configured'):$trProbe('Pendiente','Pending')?></dd></div>
     <div><dt><?=$probe==='api'?$trProbe('Credencial','Credential'):$trProbe('Sitio autorizado','Authorized site')?></dt><dd><?=htmlspecialchars($display?:'—',ENT_QUOTES,'UTF-8')?></dd></div>
     <?php if($probe==='api'&&$probeExpiry!==''):?><div><dt><?=$trProbe('Vencimiento','Expiry')?></dt><dd><?=htmlspecialchars($probeExpiry,ENT_QUOTES,'UTF-8')?></dd></div><?php endif?>
     <div><dt><?=$trProbe('Última prueba','Last test')?></dt><dd><?=htmlspecialchars((string)($lastProbe['time']??'—'),ENT_QUOTES,'UTF-8')?></dd></div>
     <?php if($stageLabel):?><div><dt><?=$trProbe('Etapa','Stage')?></dt><dd><?=$trProbe(...$stageLabel)?></dd></div><?php endif?>
     <?php if(isset($lastProbe['elapsed_ms'])):?><div><dt><?=$trProbe('Duración','Duration')?></dt><dd><?=(int)$lastProbe['elapsed_ms']?> ms</dd></div><?php endif?>
     <?php if(!empty($lastProbe['curl_errno'])):?><div><dt>cURL</dt><dd><?=(int)$lastProbe['curl_errno']?></dd></div><?php endif?>
     <div><dt><?=$trProbe('Autenticación','Authentication')?></dt><dd><?=match(true){
      $verified=>$trProbe('Aceptada','Accepted'),
      ($lastProbe['stage']??'')==='authentication'=>$trProbe('Rechazada','Rejected'),
      default=>$trProbe('Sin confirmar','Unconfirmed'),
     }?></dd></div>
     <div><dt><?=$trProbe('Lectura funcional','Functional read')?></dt><dd><?=$verified?$trProbe('Comprobada','Verified'):$trProbe('Sin confirmar','Unconfirmed')?></dd></div>
   </dl>
   <div class="zynko-settings-save-actions">
     <button class="primary" type="button" data-open="probeSetup-<?=$probe?>"><i class="fa-solid fa-gear" aria-hidden="true"></i> <?=$trProbe('Configurar','Configure')?></button>
  <form id="testProbe-<?=$probe?>"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_test"><input type="hidden" name="probe" value="<?=$probe?>"><button type="submit" class="primary infra-probe-test" type="submit" <?=$probeConfigured?'':'disabled'?>><i class="fa-solid fa-stethoscope" aria-hidden="true"></i> <?=$trProbe($es,$en)?></button></form>
  <form id="revokeProbe-<?=$probe?>"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_revoke"><input type="hidden" name="probe" value="<?=$probe?>"><button type="submit" class="primary infra-probe-revoke" <?=$probeConfigured?'':'disabled'?>><i class="fa-solid fa-ban" aria-hidden="true"></i> <?=$probe==='api'?$trProbe('Revocar sonda API','Revoke API probe'):$trProbe('Revocar sonda NIVO','Revoke NIVO probe')?></button></form>

   </div>
   <?php if($probe==='api'):?><a class="primary infra-probe-test infra-probe-link" href="?page=integrations&amp;api_profile=health"><i class="fa-solid fa-key" aria-hidden="true"></i> <?=$trProbe('Administrar claves de salud','Manage health keys')?></a><?php endif?>
 </article>
 <div class="modal-shell" id="probeSetup-<?=$probe?>" aria-hidden="true">
   <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="probeTitle-<?=$probe?>">
     <div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-heart-pulse"></i></span><span class="modal-title-copy"><b id="probeTitle-<?=$probe?>"><?=$trProbe($nameEs,$nameEn)?></b><small><?=$trProbe('Credencial dedicada de monitoreo','Dedicated monitoring credential')?></small></span></div><button class="modal-close" type="button" aria-label="<?=$trProbe('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button></div>
     <div class="modal-body">
       <?php if($probe==='api'):?>
 <form class="settings-grid" id="apiProbeForm">
  <input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_save"><input type="hidden" name="probe" value="api">
  <div class="field"><label for="monitorApiKey"><?=$trProbe('Clave de salud API ZYNKO','ZYNKO API health key')?> <span class="required">*</span></label><input id="monitorApiKey" name="monitor_key" type="password" required maxlength="62" autocomplete="new-password"><small class="field-help"><?=$trProbe('En Integraciones, usa una clave de esta empresa, con vencimiento, canal conectado y solo health:read.','In Integrations, use a key from this company with an expiry date, a connected channel and only health:read.')?></small></div>
  <div class="field version-save-field"><button type="submit" class="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$trProbe('Guardar clave API','Save API key')?></button></div>
 </form>

       <?php else:?>
 <form class="settings-grid" id="webchatProbeForm">
  <input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="functional_probe_save"><input type="hidden" name="probe" value="webchat">
  <div class="field"><label for="monitorSite"><?=$trProbe('Sitio autorizado de NIVO','Authorized NIVO site')?> <span class="required">*</span></label><select id="monitorSite" name="installation_id" class="select2" required><option value=""><?=$trProbe('Selecciona un sitio','Select a site')?></option><?php foreach($probeSites as $site):?><option value="<?=(int)$site['id']?>" <?=hash_equals((string)$probeSiteKey,(string)$site['installation_key'])?'selected':''?>><?=htmlspecialchars((string)$site['domain'],ENT_QUOTES,'UTF-8')?></option><?php endforeach?></select></div>
  <div class="field version-save-field"><button type="submit" class="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$trProbe('Guardar sitio NIVO','Save NIVO site')?></button></div>
 </form>

       <?php endif?>
     </div>
   </div>
 </div>
 <?php endforeach?>
 <p class="field-help"><?=$trProbe('Credenciales cifradas. Los secretos nunca se muestran.','Credentials are encrypted. Secrets are never displayed.')?></p>
</section>
<?php if(($page??'')==='settings'):?>
<section class="panel spaced" id="domain-maintenance">
 <div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span><div><b><?=$trProbe('Mantenimiento del dominio','Domain maintenance')?></b><small><?=$trProbe('La página pública responderá 503 y también se cerrará el acceso al administrador. Retira el mantenimiento desde Terminal con bin/maintenance.php off.','The site will return 503, including the admin panel. End maintenance from Terminal with bin/maintenance.php off.')?></small></div></div>
 <form class="settings-grid" id="domainMaintenanceForm"><input type="hidden" name="csrf" value="<?=$probeCsrf?>"><input type="hidden" name="action" value="administrative_maintenance_enable"><label class="switch-line"><input type="checkbox" name="confirm_maintenance" value="1" required><span class="switch-control"></span><span class="switch-label-text"><?=$trProbe('Confirmo el mantenimiento de todo el dominio','Confirm maintenance for the entire domain')?></span></label><div class="field version-save-field"><button class="primary" type="submit"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i> <?=$trProbe('Activar mantenimiento','Enable maintenance')?></button></div></form>
</section>

<?php endif?>
