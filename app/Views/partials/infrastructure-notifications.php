<?php
$mailStatuses=[
    'accepted'=>[$mt('Aceptado por el proveedor','Provider accepted'),'ok','fa-circle-check'],
    'failed'=>[$mt('Error de envío','Delivery error'),'error','fa-circle-xmark'],
    'queued'=>[$mt('En cola','Queued'),'warn','fa-clock'],
    'sending'=>[$mt('Enviando','Sending'),'warn','fa-paper-plane'],
    'uncertain'=>[$mt('Entrega sin confirmar','Unconfirmed delivery'),'warn','fa-circle-question'],
    'skipped'=>[$mt('Omitido','Skipped'),'','fa-ban'],
];
$mailKinds=[
    'test'=>$mt('Correo de prueba','Test email'),
    'reminder'=>$mt('Recordatorio','Reminder'),
    'escalation'=>$mt('Escalamiento','Escalation'),
    'transition'=>$mt('Cambio de estado','Status change'),
];
$mailStrings=[
    'title'=>$mt('Comprobación de correo','Email check'),
    'history'=>$mt('Detalle de notificación','Notification details'),
    'sent'=>$mt('El proveedor aceptó el correo de prueba.','The provider accepted the test email.'),
    'failed'=>$mt('No se pudo completar el envío.','The test email could not be sent.'),
    'sending'=>$mt('Enviando…','Sending…'),
];
$mailPageUrl=static fn(int $page):string=>$url('notifications',['mail_page'=>$page,'mail_search'=>$mailSearch,'mail_status'=>$mailStatus]);
?>
<section class="infra-notifications" id="monitorNotifications">
    <div class="infra-notification-heading">
        <span class="security-auth-icon security-tone-teal"><i class="fa-solid fa-envelope-circle-check" aria-hidden="true"></i></span>
        <div><h2><?=$mh($mailStrings['title'])?></h2><p><?=$mt('Verifica el funcionamiento de las notificaciones.','Verify that notifications are working.')?></p></div>
    </div>
    <form method="post" action="?page=incidents" class="infra-mail-form" data-monitor-mail-test>
        <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="action" value="monitor_email_test">
        <label for="monitorTestRecipient"><?=$mt('Destinatario de prueba','Test recipient')?> <span class="security-required" aria-hidden="true">*</span></label>
        <div class="security-input-group zynko-input-group-action">
            <span class="security-input-icon" aria-hidden="true"><i class="fa-solid fa-envelope"></i></span>
            <input id="monitorTestRecipient" name="recipient" type="email" maxlength="190" autocomplete="email" placeholder="<?=$mt('correo@empresa.com','email@company.com')?>" aria-describedby="monitorTestMailHint" required>
            <button class="primary" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span><?=$mt('Enviar correo de prueba','Send test email')?></span></button>
        </div>
        <small id="monitorTestMailHint"><?=$mt('El correo se enviará utilizando la configuración de correo existente.','The test uses your existing email configuration.')?></small>
    </form>
    <div class="infra-notification-heading">
        <span class="security-auth-icon security-tone-teal"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
        <div><h2><?=$mt('Historial de notificaciones','Notification history')?></h2><p><?=$mt('Consulta las alertas y sus resultados de entrega.','Review alerts and their delivery results.')?></p></div>
    </div>
    <form class="infra-monitor-filters" method="get" action="./#monitorNotifications">
        <input type="hidden" name="page" value="incidents"><input type="hidden" name="monitor_tab" value="notifications">
        <div class="zynko-section-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" name="mail_search" maxlength="100" value="<?=$mh($mailSearch)?>" aria-label="<?=$mt('Buscar notificación','Search notifications')?>" placeholder="<?=$mt('Buscar notificación…','Search notifications…')?>">
        </div>
        <select class="select2" name="mail_status" aria-label="<?=$mt('Estado de entrega','Delivery status')?>">
            <option value=""><?=$mt('Todos los estados','All statuses')?></option>
            <?php foreach($mailStatuses as $key=>[$label]):?><option value="<?=$key?>" <?=$mailStatus===$key?'selected':''?>><?=$mh($label)?></option><?php endforeach?>
        </select>
        <button class="primary" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=$mt('Aplicar filtros','Apply filters')?></button>
        <?php if($mailSearch!==''||$mailStatus!==''):?><a class="infra-monitor-tab" href="<?=$mh($url('notifications'))?>"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=$mt('Limpiar filtros','Clear filters')?></a><?php endif?>
    </form>
    <div data-monitor-mail-history aria-live="polite">
        <?php if(!$notifications['entries']):?>
            <div class="infra-catalog-empty infra-notification-empty">
                <span class="security-auth-icon security-tone-teal"><i class="fa-solid fa-envelope" aria-hidden="true"></i></span>
                <b><?=$mailSearch!==''||$mailStatus!==''?$mt('Sin coincidencias','No matching notifications'):$mt('Aún no hay notificaciones','No notifications yet')?></b>
                <p><?=$mailSearch!==''||$mailStatus!==''?$mt('Prueba otros filtros.','Try different filters.'):$mt('Las alertas y correos enviados aparecerán en este historial.','Alerts and test emails will appear in this history.')?></p>
            </div>
        <?php else:?>
        <ul class="system-log-list">
            <?php foreach($notifications['entries'] as $mail):
                $status=$mail['status']==='sent'?'accepted':$mail['status'];
                [$statusLabel,$tone,$icon]=$mailStatuses[$status]??$mailStatuses['skipped'];
                $kind=$mailKinds[$mail['kind']]??$mailKinds['transition'];
                if($mail['kind']==='transition'&&isset($monitorStatus[$mail['transition']]))$kind=$monitorStatus[$mail['transition']];
                $title=$mail['product']&&$mail['service']?$mail['product'].' · '.$mail['service']:$mail['subject'];
                $facts=[
                    $mt('Tipo','Type')=>$kind,$mt('Destinatario','Recipient')=>$mail['recipient'],
                    $mt('Fecha y hora','Date and time')=>$mail['created_at'],$mt('Estado de entrega','Delivery status')=>$statusLabel,
                    $mt('Proveedor','Provider')=>$mail['provider']==='—'?null:$mail['provider'],
                    $mt('Intentos','Attempts')=>$mail['attempts'],$mt('Motivo del error','Error reason')=>$mail['error_message'],
                ];
                $detail=implode("
",array_map(
                    static fn($label,$value)=>$label.' · '.$value,
                    array_keys(array_filter($facts,static fn($value)=>$value!==null&&$value!=='')),
                    array_filter($facts,static fn($value)=>$value!==null&&$value!=='')
                ));
                ?>
            <li class="record-detail-section infra-notification-row">
                <div>
                    <strong><?=$mh($title)?></strong>
                    <p><?=$mh($kind)?> · <?=$mh($mail['recipient'])?></p>
                    <small><?=$mh($mail['created_at'])?><?php if($mail['attempts']!==null):?> · <?=sprintf($mt('Intentos: %d','Attempts: %d'),$mail['attempts'])?><?php endif?></small>
                </div>
                <span class="security-result <?=$tone?'security-result-'.$tone:''?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i> <?=$mh($statusLabel)?></span>
                <div class="user-action-wrap">
                    <button class="soft user-action-toggle" type="button" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?=$mt('Acciones','Actions')?> <i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
                    <div class="user-action-menu">
                        <button type="button" data-mail-detail="<?=$mh($detail)?>"><i class="fa-solid fa-eye" aria-hidden="true"></i><span><b><?=$mt('Ver detalle','View details')?></b><small><?=$mt('Datos registrados del envío.','Recorded delivery information.')?></small></span></button>
                    </div>
                </div>
            </li>
            <?php endforeach?>
        </ul>
        <footer class="infra-monitor-list-foot">
            <small><?=sprintf($mt('%d notificaciones','%d notifications'),$notifications['total'])?></small>
            <?php if($notifications['pages']>1):?>
            <nav class="zynko-modal-pagination" aria-label="<?=$mt('Páginas de notificaciones','Notification pages')?>">
                <?php if($notifications['page']>1):?><a class="infra-monitor-tab" href="<?=$mh($mailPageUrl($notifications['page']-1))?>" aria-label="<?=$mt('Anterior','Previous')?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a><?php endif?>
                <span class="zynko-modal-current-page" aria-current="page"><?=$notifications['page']?></span>
                <?php if($notifications['page']<$notifications['pages']):?><a class="infra-monitor-tab" href="<?=$mh($mailPageUrl($notifications['page']+1))?>" aria-label="<?=$mt('Siguiente','Next')?>"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif?>
            </nav>
            <?php endif?>
        </footer>
        <?php endif?>
    </div>
    <script type="application/json" data-monitor-mail-config><?=json_encode(['text'=>$mailStrings,'errors'=>$errors],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?></script>
</section>
<script src="assets/js/monitor-notifications.js?v=<?=filemtime(__DIR__.'/../../../public/assets/js/monitor-notifications.js')?>" defer></script>
