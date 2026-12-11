<?php
require_once __DIR__.'/../../Support/RuntimeRequirements.php';
$rt=static fn(string $es,string $en):string=>zynkoLanguage()==='en'?$en:$es;
$rh=static fn($x):string=>htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');
$attempt=($_GET['requirements']??'')==='1';
$requirements=null;
if($attempt){
    try{
        $requirements=ZynkoRuntimeRequirements::inspect($root,$envAdmin,appDb());
        foreach($serverHealth['items']??[] as $check){
            if(!in_array($check['key'],['ws_internal','ws_pid','ws_public','ws_last_restart'],true))continue;
            $requirements['items'][$check['key']]=[
                'requirement'=>$check['label'],'detected'=>$check['value'],'action'=>$check['detail'],
                'type'=>$check['key']==='ws_public'?'external':'optional',
                'status'=>$check['status']==='warning'?'unverified':$check['status'],
            ];
        }
        $commands=[
            'env'=>['account','ls -l -- '.escapeshellarg(zynkoEnvFile($root))],
            'composer'=>['account','composer --version'],
            'composer_lock'=>['account','composer check-platform-reqs --no-dev'],
            'schema'=>['account','php bin/security-preflight.php'],
            'ntp'=>['root','timedatectl show -p NTPSynchronized --value'],
            'ws_pid'=>['account','bash bin/manage-websocket.sh status'],
            'ws_internal'=>['account','php bin/websocket-probe.php'],
            'ws_public'=>['root','apachectl -t -D DUMP_VHOSTS'],
            'cron'=>['account','crontab -l'],
        ];
        $external=[
            'api'=>[$rt('API de ZYNKO','ZYNKO API'),$rt('Prueba GET v1/health con una clave autorizada. Configura el destino si deseas validar el contrato con el Centro de monitoreo.','Test GET v1/health with an authorized key. Configure a target to check the endpoint contract in Monitoring Center.')],
            'nivo'=>['NIVO Web Chat',$rt('Envía un mensaje de prueba desde un sitio autorizado y confirma que aparece en la Bandeja.','Send a test message from an approved site and confirm it appears in Inbox.')],
            'meta'=>[$rt('Webhooks de Meta','Meta webhooks'),$rt('Desde una cuenta de prueba de Meta, comprueba la aceptación del evento firmado y su almacenamiento único.','Use a Meta test account to verify that a signed event is accepted and stored once.')],
        ];
        foreach($external as $key=>[$label,$action]){
            $requirements['items'][$key]=['requirement'=>$label,'detected'=>$rt('Prueba funcional externa pendiente','External functional check pending'),'action'=>$action,'type'=>'external','status'=>'unverified'];
        }
    }
    catch(Throwable $error){error_log('ZYNKO requirements: '.get_class($error));}
}
?>
<section class="panel spaced server-health-panel" id="runtime-requirements">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-solid fa-server" aria-hidden="true"></i></span>
        <div><b><?=$rt('Requisitos y dependencias','Requirements and dependencies')?></b>
            <small><?=$rt('Compatibilidad de instalación, migraciones y servicios.','Installation compatibility, migrations, and services.')?></small></div>
    </div>
    <div class="server-health-actions">
        <form method="post" action="?page=settings">
            <input type="hidden" name="action" value="runtime_requirements">
            <input type="hidden" name="csrf" value="<?=$rh(authCsrfToken())?>">
            <button class="primary"><i class="fa-solid fa-rotate" aria-hidden="true"></i> <?=$rt('Ejecutar diagnóstico','Run diagnostics')?></button>
        </form>
        <button class="soft" type="button" data-open="runtimeGuide"><i class="fa-solid fa-book" aria-hidden="true"></i> <?=$rt('Guía de instalación','Installation guide')?></button>
    </div>
    <?php if($requirements):?>
        <p class="field-help"><?=$rt('Comprobación UTC','Checked at (UTC)')?> · <time><?=$rh($requirements['checked_at'])?></time></p>
        <div class="server-health-grid">
            <?php foreach($requirements['items'] as $key=>$item):$tone=match($item['status']){'ok'=>'ok','error'=>'error',default=>'warning'};?>
                <article class="server-health-card is-<?=$tone?>">
                    <span class="server-health-state"><i class="fa-solid <?=$tone==='ok'?'fa-circle-check':($tone==='error'?'fa-circle-xmark':'fa-circle-question')?>" aria-hidden="true"></i></span>
                    <div><small><?=match($item['type']){'required'=>$rt('Obligatorio','Required'),'external'=>$rt('Externo','External'),default=>$rt('Opcional','Optional')}?></small>
                        <b><?=$rh($item['requirement'])?></b><code><?=$rh($item['detected'])?></code>
                        <small><?=match($item['status']){'ok'=>$rt('Verificado','Verified'),'error'=>$rt('Falló la comprobación','Check failed'),default=>$rt('Por verificar','Unverified')}?></small>
                        <?php if($tone!=='ok'):?><p><?=$rh($item['action'])?></p><?php endif?>
                        <?php if(isset($commands[$key])):[$operator,$command]=$commands[$key];$commandId='runtime-command-'.$key;?>
                            <small><?=$operator==='root'?$rt('Administrador del servidor (root)','Server administrator (root)'):$rt('Cuenta cPanel / aplicación','cPanel / application account')?></small>
                            <code id="<?=$rh($commandId)?>"><?=$rh($command)?></code>
                            <button type="button" class="soft" data-copy-target="<?=$rh($commandId)?>"><i class="fa-solid fa-copy" aria-hidden="true"></i> <?=$rt('Copiar comando','Copy command')?></button>
                        <?php endif?>
                    </div>
                </article>
            <?php endforeach?>
        </div>
    <?php elseif($attempt):?><p role="alert"><?=$rt('No se pudo completar el diagnóstico. Consulta el registro PHP.','Diagnostics could not finish. Check the PHP log.')?></p><?php endif?>
</section>
<div class="modal-shell" id="runtimeGuide" aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="runtimeGuideTitle">
        <div class="modal-head">
            <div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-book"></i></span>
                <span class="modal-title-copy"><b id="runtimeGuideTitle"><?=$rt('Instalación y recuperación','Installation and recovery')?></b>
                    <small><?=$rt('Procedimiento local, cPanel y EasyApache 4.','Local, cPanel, and EasyApache 4 procedure.')?></small></span></div>
            <button type="button" class="modal-close" aria-label="<?=$rt('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="zynko-modal-scroll-body">
            <?php require __DIR__.'/runtime-help.php'; ?>
            <ol>
                <li><?=$rt('Respalda la base de datos y los archivos. Conserva las claves y el .env externo.','Back up the database and files. Preserve the existing keys and external .env.')?></li>
                <li><?=$rt('Selecciona PHP CLI y verifica el instalador oficial de Composer. Si allow_url_fopen está desactivado, habilítalo solo para ese proceso CLI.','Select PHP CLI and verify the official Composer installer. If allow_url_fopen is off, enable it only for that CLI process.')?>
                    <pre><code id="guideComposer">php -d allow_url_fopen=1 composer-setup.php</code></pre>
                    <button type="button" class="soft" data-copy-target="guideComposer"><i class="fa-solid fa-copy"></i> <?=$rt('Copiar','Copy')?></button></li>
                <li><?=$rt('Instala dependencias y ejecuta el preflight en un directorio separado antes de activar el código.','Install dependencies and run preflight in a separate directory before activating code.')?>
                    <pre><code id="guidePreflight">composer install --no-dev --prefer-dist --no-interaction
composer check-platform-reqs --no-dev
php bin/security-preflight.php --runtime-only</code></pre>
                    <button type="button" class="soft" data-copy-target="guidePreflight"><i class="fa-solid fa-copy"></i> <?=$rt('Copiar','Copy')?></button></li>
                <li><?=$rt('Aplica el SQL consolidado después del respaldo y repite el preflight completo. Preserva el manejador PHP de cPanel y revisa .htaccess por separado.','Apply the consolidated SQL after backing up and repeat the full preflight. Preserve the cPanel PHP handler and review .htaccess separately.')?></li>
                <li><?=$rt('Comprueba /ws en el VirtualHost SSL. Ante EA4-418 usa el include userdata persistente de cPanel administrado por root. Conserva el puerto interno en loopback.','Check /ws in the SSL virtual host. For EA4-418 use the persistent cPanel userdata include managed by root. Keep the internal port on loopback.')?></li>
                <li><?=$rt('Comprueba Cron, API, NIVO Web Chat y el handshake WebSocket. Ante un fallo, restaura los archivos previos y aplica el respaldo de datos solo si hace falta.','Check cron, API, NIVO Web Chat, and the WebSocket handshake. If validation fails, restore the previous files and restore data only if necessary.')?></li>
            </ol>
        </div>
        <div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=$rt('Cerrar','Close')?></button></div>
    </div>
</div>
