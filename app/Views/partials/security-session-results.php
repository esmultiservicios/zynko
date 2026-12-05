<?php
$search=$sessionData['search'];
$size=$sessionData['size'];
$total=$sessionData['total'];
$pageLink=static fn(int $page):string=>'?'.http_build_query([
    'page'=>'security','security_panel'=>'sesiones','device_q'=>$search,'device_size'=>$size,'device_page'=>$page,
]);
?>
<div class="security-session-results security-records" data-security-session-results tabindex="0" role="region" aria-label="<?=$tr('Listado de sesiones','Session list')?>">
    <?php foreach($sessionData['rows'] as $session):?>
        <?php $device=$session['device'];$isCurrent=(int)$session['id']===$currentSession;$lastActive=$session['last_active_epoch'];
        $started=(int)$session['started_epoch'];
        [$startDate,$startClock]=explode(' · ',zynkoSecurityLocalTime($started,$sessionZone,$english),2);
        $deviceIcon=match($device['type']){
            'Teléfono','Phone'=>'fa-mobile-screen',
            'iPad','Tablet'=>'fa-tablet-screen-button',
            default=>'fa-laptop',
        };?>
        <article data-security-session-id="<?=(int)$session['id']?>" data-security-session-label="<?=$h($device['os'].' · '.($device['browser']?:$tr('Navegador sin identificar','Unknown browser')))?>" data-security-session-ip="<?=$h($session['ip_address']?:'—')?>" data-security-session-date="<?=$h(zynkoSecurityLocalTime((int)$session['started_epoch'],$sessionZone,$english))?>" class="security-record security-session-card <?=$isCurrent?'security-record-current':''?>" >
            <div class="security-record-head"><span class="premium-card-head-icon security-tone-blue"><i class="fa-solid <?=$deviceIcon?>" aria-hidden="true"></i></span>
                <div><strong><?=$h($device['os'])?></strong><small><?=$h(trim($device['browser'].' · '.$device['type'],' ·'))?></small></div>
                <?php if(!$isCurrent&&$canManage):?>
                <div class="user-action-wrap">
                    <button type="button" class="soft user-action-toggle" aria-expanded="false" aria-controls="security-menu-<?=(int)$session['id']?>">
                        <i class="fa-solid fa-list-check" aria-hidden="true"></i> <span><?=$tr('Acciones','Actions')?></span>
                        <i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="user-action-menu" id="security-menu-<?=(int)$session['id']?>">
                        <button type="button" data-security-session-mode="details"><i class="fa-solid fa-eye" aria-hidden="true"></i>
                            <span><b><?=$tr('Ver detalles','View details')?></b><small><?=$tr('Información de la sesión','Session information')?></small></span>
                        </button>
                        <button type="button" data-security-session-mode="revoke"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                            <span><b><?=$tr('Revocar sesión','Revoke session')?></b><small><?=$tr('Cerrar acceso del dispositivo','Sign out this device')?></small></span>
                        </button>
                    </div>
                </div>
                <?php else:?><span class="status-badge connected"><?=$isCurrent?$tr('Sesión actual','Current session'):$tr('Activa','Active')?></span><?php endif?>
            </div>
            <dl class="security-device-facts">
                <div><dt><i class="fa-solid fa-globe security-session-ip" aria-hidden="true"></i> <?=$tr('Dirección IP','IP address')?></dt><dd><?=$h($session['ip_address']?:'—')?></dd></div>
                <div class="security-session-started"><dt><i class="fa-solid fa-calendar-days security-session-clock" aria-hidden="true"></i> <?=$tr('Inicio de sesión','Signed in')?></dt><dd><time datetime="<?=gmdate('c',$started)?>"><span><?=$h($startDate)?></span><small><?=$h($startClock)?></small></time></dd></div>
                <div><dt><i class="fa-solid fa-clock security-session-active" aria-hidden="true"></i> <?=$tr('Última actividad','Last active')?></dt><dd><?=$h(zynkoSessionLastActive($lastActive,$sessionZone,$english))?></dd></div>
            </dl>
        </article>
    <?php endforeach?>
<?php if($total===0||($search===''&&$sessionData['others']===0)):?>
    <div class="empty-compact security-session-empty">
        <i class="fa-solid fa-laptop" aria-hidden="true"></i>
        <?php if($search!==''):?>
            <b><?=$tr('No se encontraron sesiones','No sessions found')?></b>
            <p><?=$tr('Prueba con otro dispositivo, navegador o dirección IP.','Try another device, browser, or IP address.')?></p>
            <a class="security-action security-action-slate" href="?page=security&amp;security_panel=sesiones&amp;device_size=<?=$size?>" data-security-device-clear><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=$tr('Limpiar búsqueda','Clear search')?></a>
        <?php elseif($sessionData['active']===1):?>
            <b><?=$tr('No tienes otras sesiones activas','You have no other active sessions')?></b>
            <p><?=$tr('Solo tienes acceso desde este dispositivo.','You are signed in on this device only.')?></p>
        <?php else:?>
            <b><?=$tr('No hay sesiones activas','There are no active sessions')?></b>
        <?php endif?>
    </div>
<?php endif?>
</div>
<?php if(!empty($captureSessionPager))ob_start();?>
<div data-security-session-pager data-active="<?=$sessionData['active']?>" data-others="<?=$sessionData['others']?>" data-page="<?=$sessionData['page']?>" data-size="<?=$size?>" data-search="<?=$h($search)?>">
<?php
$modalPager=[
    'current'=>$sessionData['page'],'pages'=>$sessionData['pages'],'total'=>$total,'size'=>$size,
    'sizes'=>[5,10,20,50],'form'=>'securityDeviceFilters','sizeName'=>'device_size','compactArrows'=>true,'link'=>$pageLink,
    'labels'=>[
        'count'=>$total===1?$tr('Mostrando %d–%d de %d sesión','Showing %d–%d of %d session'):$tr('Mostrando %d–%d de %d sesiones','Showing %d–%d of %d sessions'),
        'navigation'=>$tr('Paginación de sesiones','Session pagination'),'size'=>$tr('Sesiones por página','Sessions per page'),
        'perPage'=>$tr('por página','per page'),'previous'=>$tr('Anterior','Previous'),'next'=>$tr('Siguiente','Next'),
    ],
];
require __DIR__.'/modal-pagination.php';
?>
</div>

<?php if(!empty($captureSessionPager))$auditFooters['sesiones']=ob_get_clean();?>
