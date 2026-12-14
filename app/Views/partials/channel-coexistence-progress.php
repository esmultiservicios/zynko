<?php
$syncJobs = [];
try {
    $progressQuery = appDb()->prepare("SELECT state,COUNT(*) AS batches FROM meta_coexistence_inbox
        WHERE tenant_id=? AND channel_id=? AND topic IN ('history','smb_app_state_sync')
        GROUP BY state");
    $progressQuery->execute([$_SESSION['user']['tenant_id'],$row['id']]);
    $syncJobs = $progressQuery->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException) {
    // This view can be read during an additive database upgrade.
}
$historyProgress = filter_var($rowSettings['coexistence_history_progress'] ?? null,FILTER_VALIDATE_INT,
    ['options'=>['min_range'=>0,'max_range'=>100]]);
$historyDeclined = ($rowSettings['coexistence_history_sharing'] ?? '') === 'declined';
$lifecycle = $rowSettings['coexistence_lifecycle'] ?? [];
?>
<div class="channel-tile-copy">
    <?php if($historyDeclined):?>
        <small><?=zynkoUiText('El negocio no compartió el historial.')?></small>
    <?php elseif($historyProgress!==false):?>
        <small><?=zynkoUiText('Progreso de historial informado por Meta')?> · <?=$historyProgress?>%</small>
        <?php if($historyProgress<100):?>
        <button class="secondary-action" type="button" data-coexistence-progress="<?=$historyProgress?>">
            <i class="fa-solid fa-chart-simple" aria-hidden="true"></i>
            <?=zynkoLanguage()==='en'?'Show progress notification':'Ver aviso de progreso'?>
        </button>
        <?php endif;?>
    <?php endif;?>
    <?php if(!empty($syncJobs['queued'])||!empty($syncJobs['blocked'])):?>
        <small><?=zynkoUiText('Lotes por procesar')?> · <?=(int)($syncJobs['queued']??0)?>
            · <?=zynkoUiText('Lotes con incidencias')?> · <?=(int)($syncJobs['blocked']??0)?></small>
    <?php endif;?>
    <?php if(in_array($status,['warning','disconnected'],true)&&!empty($lifecycle['event'])):?>
        <small><?=zynkoUiText('Revisa WhatsApp Business y valida la autorización del canal existente.')?></small>
    <?php endif;?>
</div>
