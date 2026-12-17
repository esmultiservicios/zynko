<div class="premium-kpis client-kpi">
 <?php foreach($premiumKpis as [$icon,$es,$en,$count,$tone]):?>
 <article class="panel"><span class="kpi-icon" data-tone="<?=$ce($tone)?>"><i class="fa-solid fa-<?=$ce($icon)?>" aria-hidden="true"></i></span><div><b><?=(int)$count?></b><small><?=$ct($es,$en)?></small></div></article>
 <?php endforeach;?>
</div>
