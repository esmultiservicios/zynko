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
    <?php foreach(['smb_app_state_sync'=>$linkText('Contactos','Contacts'),'history'=>$linkText('Historial','History')] as $topic=>$caption):
        $job=$rowSettings['coexistence_sync'][$topic]??null;if(!$job)continue;?>
        <small><?=htmlspecialchars($caption)?> · <?=match($job['state']??''){
            'accepted'=>$linkText('Solicitud aceptada','Request accepted'),
            'requested'=>$linkText('En espera de confirmación','Awaiting confirmation'),
            default=>$linkText('Sin confirmar. No repetir.','Unconfirmed. Do not retry.')
        }?></small>
    <?php endforeach?>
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
    <?php if(!empty($lifecycle['event'])):?>
        <small><?=$linkText('Último cambio comunicado por Meta','Latest account change reported by Meta')?> ·
            <?=htmlspecialchars((string)$lifecycle['event'])?>
            <?php if(!empty($lifecycle['time'])):?> · <?=gmdate('Y-m-d H:i:s',(int)$lifecycle['time'])?> UTC<?php endif?>
            <?php if(!empty($lifecycle['reason'])):?> · <?=htmlspecialchars((string)$lifecycle['reason'])?><?php endif?></small>
    <?php endif;?>
</div>

<?php if(empty($zynkoPlanContext['institutional'])&&$row['status']==='connected'&&ChannelIdentity::phone((string)$row['display_address'])!==MetaCoexistence::PHONE&&($rowSettings['import_until']??0)>time()&&empty($rowSettings['import_choice'])):?>
<form method="post" action="?action=initial_import" class="info-form">
<input type="hidden" name="csrf" value="<?=authCsrfToken()?>"><input type="hidden" name="channel" value="<?=(int)$row['id']?>">
<b><?=$linkText('Sincronización inicial opcional','Optional initial sync')?></b>
<small><?=$linkText('Seleccione solo lo que autoriza. La decisión es única. Mantenga WhatsApp abierto.','Select only what you authorize. One decision only. Keep WhatsApp open.')?></small>
<label><input type="checkbox" name="imports[]" value="smb_app_state_sync"> <?=$linkText('Importar contactos existentes','Import existing contacts')?></label>
<?php if(!$historyDeclined):?><label><input type="checkbox" name="imports[]" value="history"> <?=$linkText('Importar conversaciones anteriores','Import past conversations')?></label><?php endif?>
<button class="primary" name="choice" value="continue"><i class="fa-solid fa-arrow-right"></i> <?=$linkText('Continuar','Continue')?></button>
<button class="soft" name="choice" value="start_empty"><i class="fa-solid fa-comment"></i> <?=$linkText('Comenzar desde cero','Start fresh')?></button>
<button class="soft" name="choice" value="skip"><i class="fa-solid fa-forward"></i> <?=$linkText('Omitir importación','Skip import')?></button>
</form>
<?php elseif(isset($rowSettings['import_choice'])):?><small><?=$linkText('Decisión registrada','Choice saved')?> · <?=match($rowSettings['import_choice']){
    'start_empty'=>$linkText('Comenzar desde cero','Start fresh'),
    'skip'=>$linkText('Importación omitida','Skipped import'),
    'history'=>$linkText('Historial','History'),
    'smb_app_state_sync'=>$linkText('Contactos','Contacts'),
    default=>$linkText('Contactos e historial','Contacts and history')
}?></small>
<?php elseif(isset($rowSettings['import_until'])):?><small><?=$linkText('Importación no disponible','Import unavailable')?></small><?php endif?>
