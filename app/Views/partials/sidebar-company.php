<?php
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
        <div class="aside-company-heading" title="<?=$companyText?>">
            <i class="aside-company-symbol fa-solid fa-building" aria-hidden="true"></i>
            <div class="aside-company-identity">
                <small><?=zynkoUiText('Empresa actual')?></small>
                <b><?=$companyText?></b>
            </div>
        </div>
        <div class="aside-company-subscription" title="<?=$planText?> · <?=$subscriptionText?>">
            <div class="aside-company-plan">
                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                <b><?=$planText?></b>
            </div>
            <span class="aside-company-status is-<?=$statusTone?>">
                <i class="fa-solid <?=$statusIcon?>" aria-hidden="true"></i>
                <span><?=$subscriptionText?></span>
            </span>
        </div>
    </div>
    <small class="app-version"><i class="fa-solid fa-code-branch" aria-hidden="true"></i> ZYNKO v<?=htmlspecialchars($appVersion)?></small>
</div>
