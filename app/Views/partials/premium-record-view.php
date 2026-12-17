<?php
$viewEscape=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$viewEnglish=zynkoLanguage()==='en';
$viewDefault=$recordViewDefault??'detail';
$recordViewMode=($uiPreferences['directory.'.$recordViewModule]??$viewDefault)==='mini'?'mini':'detail';
?>
<div class="directory-view-toggle" data-directory="<?=$viewEscape($recordViewModule)?>" data-default-view="<?=$viewEscape($viewDefault)?>" role="group"
     aria-label="<?=$viewEnglish?'List view':'Vista del listado'?>">
 <?php foreach(['detail'=>['fa-list','Detalle','Detail','Vista detalle','Detail view','teal'],'mini'=>['fa-grip','Miniaturas','Thumbnails','Vista miniaturas','Thumbnail view','blue']] as $mode=>[$icon,$es,$en,$tipEs,$tipEn,$tone]):
 $selectedView=$recordViewMode===$mode;?>
 <button class="directory-view-btn<?=$selectedView?' active':''?>" type="button" data-view="<?=$mode?>" data-tone="<?=$tone?>"
         aria-controls="<?=$viewEscape($recordViewTarget)?>" aria-pressed="<?=$selectedView?'true':'false'?>"
         aria-label="<?=$viewEnglish?$tipEn:$tipEs?>" data-zynko-tooltip="<?=$viewEnglish?$tipEn:$tipEs?>">
  <i class="fa-solid <?=$icon?>" aria-hidden="true"></i><span><?=$viewEnglish?$en:$es?></span>
 </button>
 <?php endforeach?>
</div>
<?php unset($recordViewDefault,$viewDefault,$viewEnglish,$viewEscape);?>
