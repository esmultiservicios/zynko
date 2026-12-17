<?php $emptyEscape=static fn(string $text):string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); ?>
<div class="premium-empty" role="status">
 <i class="fa-solid <?=$emptyEscape($emptyIcon??'fa-folder-open')?>" aria-hidden="true"></i>
 <b><?=$emptyEscape($emptyTitle)?></b>
 <?php if(!empty($emptyDescription)):?><small><?=$emptyEscape($emptyDescription)?></small><?php endif?>
 <?php if(isset($emptyAction)&&is_callable($emptyAction))$emptyAction();?>
</div>
