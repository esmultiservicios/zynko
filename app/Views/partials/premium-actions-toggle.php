<?php
$actionsClass=htmlspecialchars($actionsToggleClass??'user-action-toggle',ENT_QUOTES,'UTF-8');
$actionsLabel=htmlspecialchars(zynkoUiText('Acciones'),ENT_QUOTES,'UTF-8');
?>
<button type="button" class="soft <?=$actionsClass?>" data-zynko-tone="primary" aria-label="<?=$actionsLabel?>" aria-haspopup="menu" aria-expanded="false"><i class="fa-solid fa-gear" aria-hidden="true"></i><span><?=$actionsLabel?></span><i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
<?php unset($actionsToggleClass,$actionsClass,$actionsLabel);?>
