<?php
$audit=$securityAudit($auditMode);
$filter=$audit['state'];
$target='?page=security&amp;security_panel='.$h($auditMode);
$link=static fn(int $page):string=>'?'.http_build_query(['page'=>'security','security_panel'=>$auditMode,'p'=>$page]+$filter);
$alertsOnly=$auditMode==='alertas';
$formId='security-audit-'.$auditMode;
$activeFilters=count(array_filter(array_intersect_key($filter,array_flip(['kind','outcome','from','until'])),static fn($value)=>$value!==''));
$advanced=$filter['advanced']==='1';
$filtered=$activeFilters>0||$filter['q']!=='';
$dateLabel=$english?'mm/dd/yyyy':'dd/mm/aaaa';
$dateDisplay=static function(string $date) use($english):string {
    $iso=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    return $iso&&$iso->format('Y-m-d')===$date?$iso->format($english?'m/d/Y':'d/m/Y'):$date;
};
?>
<form id="<?=$h($formId)?>" method="get" action="index.php" class="security-audit-form" data-security-audit="<?=$h($auditMode)?>">
    <input type="hidden" name="page" value="security">
    <input type="hidden" name="security_panel" value="<?=$h($auditMode)?>">
    <input type="hidden" name="advanced" value="<?=$advanced?'1':'0'?>">
    <div class="security-audit-toolbar">
        <label class="field"><span><?=$alertsOnly?$tr('Buscar alertas','Find alerts'):$tr('Buscar actividad','Find activity')?></span>
            <?php $inputGroup('fa-magnifying-glass','<input type="search" name="q" maxlength="100" value="'.$h($filter['q']).'" placeholder="'.$h($tr('Evento, dispositivo o IP…','Event, device or IP…')).'">');?>
        </label>
        <button class="security-action security-action-blue" type="button" data-security-filter-toggle aria-expanded="<?=$advanced?'true':'false'?>" aria-controls="<?=$formId?>-advanced">
            <i class="fa-solid fa-sliders" aria-hidden="true"></i><?=$tr('Filtros','Filters')?><?=$activeFilters?' ('.$activeFilters.')':''?> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
        </button>
        <?php $button($tr('Buscar','Search'),'fa-magnifying-glass','teal');?>
    </div>
    <div class="security-filters security-audit-advanced" id="<?=$formId?>-advanced" <?=$advanced?'':'hidden'?>>
    <label class="field <?=$alertsOnly?'security-alert-kind':''?>"><?=$alertsOnly?$tr('Tipo de alerta','Alert type'):$tr('Tipo de evento','Event type')?>
        <select name="kind"><option value=""><?=$alertsOnly?$tr('Todas las alertas','All alerts'):$tr('Todos los eventos','All events')?></option>
            <?php foreach($audit['groups'] as $key=>[$label]):?><option value="<?=$h($key)?>" <?=$filter['kind']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach?>
        </select>
    </label>
    <?php if(!$alertsOnly):?>
    <label class="field"><?=$tr('Resultado','Outcome')?>
        <select name="outcome">
            <?php foreach([''=>$tr('Todos los resultados','All outcomes'),'success'=>$tr('Exitosos','Successful'),'failed'=>$tr('Fallidos','Failed'),'cancelled'=>$tr('Cancelados','Cancelled')] as $key=>$label):?><option value="<?=$h($key)?>" <?=$filter['outcome']===$key?'selected':''?>><?=$h($label)?></option><?php endforeach?>
        </select>
    </label>
    <?php endif?>
    <?php foreach(['from'=>$tr('Desde','From'),'until'=>$tr('Hasta','To')] as $key=>$label):?>
    <label class="field"><?=$h($label)?>
        <?php $inputGroup('fa-calendar-days','<input type="text" maxlength="10" name="'.$key.'" placeholder="'.$dateLabel.'" value="'.$h($dateDisplay($filter[$key])).'" autocomplete="off">');?>
    </label>
    <?php endforeach?>
    <div class="security-actions full">
        <a class="security-action security-action-slate" href="<?=$target?>"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=$tr('Limpiar','Reset')?></a>
        <?php $button($tr('Aplicar filtros','Apply filters'),'fa-filter');?>
    </div>
    </div>
</form>
<div class="security-audit-results" tabindex="0" aria-label="<?=$tr('Resultados','Results')?>">
<?php if($audit['error']):?>
    <p class="notice" role="alert"><?=$h($audit['error'])?></p>
<?php elseif(!$audit['rows']):?>
    <div class="security-empty security-empty-card">
        <span class="premium-card-head-icon security-tone-<?=$alertsOnly?'amber':'purple'?>"><i class="fa-solid <?=$alertsOnly?'fa-bell':'fa-clock-rotate-left'?>" aria-hidden="true"></i></span>
        <strong><?=$alertsOnly?($filtered?$tr('No se encontraron alertas con estos filtros.','No alerts match these filters.'):$tr('No tienes alertas de seguridad.','You have no security alerts.')):$tr('No hay actividad que coincida.','No matching activity.')?></strong>
        <small><?=$filtered?$tr('Prueba con otra búsqueda o restablece los filtros.','Try a different search or reset your filters.'):$tr('Aquí aparecerán los eventos de seguridad de tu cuenta.','Security events for your account will appear here.')?></small>
    </div>
<?php else:?>
    <div class="security-records">
    <?php $previousDay='';foreach($audit['rows'] as $entry):
        [$eventTitle,$eventIcon,$eventTone]=$securityEvents[$entry['event']]??['Operación de seguridad','fa-shield-halved','purple'];
        $success=$entry['outcome']==='success';
        $cancelled=$success&&$entry['event']==='security_cancel_setup';
        if($cancelled)$eventTone='amber';
        $eventTime=(new DateTimeImmutable('@'.(int)$entry['event_epoch']))->setTimezone($sessionZone); $day=$eventTime->format('Y-m-d');
        $device=zynkoSecurityDevice((string)$entry['user_agent'],$english);
        if(!$success&&$entry['event']==='login'){ $eventTitle=$tr('Intento de inicio de sesión','Sign-in attempt');$eventIcon='fa-shield-halved';$eventTone='red'; }
    ?>
        <?php if($day!==$previousDay):$previousDay=$day;?><p class="security-date"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> <?=$h(strtok(zynkoSecurityLocalTime($eventTime->getTimestamp(),$sessionZone,$english),'·'))?></p><?php endif?>
        <article class="security-record security-record-head">
            <span class="premium-card-head-icon security-tone-<?=$h($eventTone)?>"><i class="fa-solid <?=$h($eventIcon)?>" aria-hidden="true"></i></span>
            <div><strong><?=$h($eventTitle)?></strong>
                <small><?=$h(implode(' · ',array_filter($device)))?></small>
                <?php if($entry['ip_address']):?><small><i class="fa-solid fa-globe" aria-hidden="true"></i> <?=$h($entry['ip_address'])?></small><?php endif?>
            </div>
            <div class="security-record-status"><span class="security-result <?=$cancelled?'security-result-cancelled':($success?'security-result-ok':'security-result-error')?>"><?=$cancelled?$tr('Cancelado','Cancelled'):($success?$tr('Exitoso','Successful'):$tr('Fallido','Failed'))?></span><time><?=$h($eventTime->format('H:i:s'))?></time></div>
        </article>
    <?php endforeach?>
    </div>
<?php endif?>
</div>
<?php
$modalPager=[
    'current'=>$audit['page'],'pages'=>$audit['pages'],'total'=>$audit['total'],
    'size'=>$audit['size'],'sizes'=>[10,20,50],'form'=>$formId,'link'=>$link,
    'labels'=>[
        'navigation'=>$tr('Paginación del historial','History pagination'),
        'count'=>$tr('Mostrando %d–%d de %d registros','Showing %d–%d of %d records'),
        'size'=>$tr('Registros por página','Records per page'),'perPage'=>$tr('por página','per page'),
        'previous'=>$tr('Anterior','Previous'),'next'=>$tr('Siguiente','Next'),
    ],
];
ob_start();
require __DIR__.'/modal-pagination.php';
$auditFooters[$auditMode]=ob_get_clean();
?>
