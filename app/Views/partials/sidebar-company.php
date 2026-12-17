<?php
$institutional=!empty($zynkoPlanContext['institutional']);
if($institutional)$sidebarSubscription=['status'=>'active','name'=>zynkoLanguage()==='en'?'Institutional access':'Acceso institucional'];
$subscriptionStatus = $sidebarSubscription['status'] ?? null;
[$statusLabel, $statusTone, $statusIcon] = match (true) {
    $sidebarSubscription === false => ['Sin plan', 'neutral', 'fa-circle-minus'],
    $subscriptionStatus === 'active' => ['Activo', 'active', 'fa-circle-check'],
    $subscriptionStatus === 'trial' => ['En prueba', 'active', 'fa-clock'],
    $subscriptionStatus === 'grace' => ['Período de gracia', 'warning', 'fa-clock'],
    $subscriptionStatus === 'suspended' => ['Suspendido', 'danger', 'fa-lock'],
    $subscriptionStatus === 'cancelled' => ['Cancelado', 'neutral', 'fa-ban'],
    default => ['Estado no disponible', 'neutral', 'fa-circle-info'],
};
$companyText = htmlspecialchars($company, ENT_QUOTES, 'UTF-8');
$planText = htmlspecialchars(
    $sidebarSubscription['name'] ?? zynkoUiText($sidebarSubscription === false ? 'Sin suscripción' : 'Suscripción no disponible'),
    ENT_QUOTES,
    'UTF-8'
);
$subscriptionText = htmlspecialchars(zynkoUiText($statusLabel), ENT_QUOTES, 'UTF-8');
?>
<div class="aside-company">
    <div class="aside-company-card">
        <div class="aside-company-heading" data-sidebar-tooltip title="<?=$companyText?>">
            <i class="aside-company-symbol fa-solid fa-building" aria-hidden="true"></i>
            <div class="aside-company-identity">
                <small><?=$institutional?(($lang??'es')==='en'?'Institutional company':'Empresa institucional'):zynkoUiText('Empresa actual')?></small>
                <b><?=$companyText?></b>
            </div>
        </div>
        <div class="aside-company-subscription" data-sidebar-tooltip title="<?=$planText?> · <?=$subscriptionText?>">
            <div class="aside-company-plan">
                <i class="fa-solid <?=$institutional?'fa-shield-halved':'fa-layer-group'?>" aria-hidden="true"></i>
                <b><?=$planText?></b>
            </div>
            <span class="aside-company-status is-<?=$statusTone?>">
                <i class="fa-solid <?=$statusIcon?>" aria-hidden="true"></i>
                <span><?=$subscriptionText?></span>
            </span>
        </div>
        <?php if($institutional):$allAccess=($lang??'es')==='en'?'All modules and channels':'Todos los módulos y canales';?><small class="aside-institutional-note" data-sidebar-tooltip title="<?=$allAccess?>"><i class="fa-solid fa-infinity" aria-hidden="true"></i> <span><?=$allAccess?></span></small><?php endif?>
    </div>
    <small class="app-version" data-sidebar-tooltip title="ZYNKO v<?=htmlspecialchars($appVersion,ENT_QUOTES)?>"><i class="fa-solid fa-code-branch" aria-hidden="true"></i> <span>ZYNKO v<?=htmlspecialchars($appVersion)?></span></small>
</div>
