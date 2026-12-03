<?php
// The caller owns the query and supplies the real result counts and page URLs.
['current'=>$currentPage,'pages'=>$pageCount,'total'=>$totalRows,'size'=>$rowsPerPage,
 'sizes'=>$sizeOptions,'form'=>$paginationForm,'link'=>$pageUrl,'labels'=>$pagerText]=$modalPager;
$pagerEscape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$firstRow=$totalRows>0?(($currentPage-1)*$rowsPerPage)+1:0;
$lastRow=min($currentPage*$rowsPerPage,$totalRows);
?>
<nav class="zynko-modal-pagination" aria-label="<?=$pagerEscape($pagerText['navigation'])?>">
    <span><?=$pagerEscape(sprintf($pagerText['count'],$firstRow,$lastRow,$totalRows))?></span>
    <div class="zynko-modal-pagination-actions">
        <label class="zynko-modal-page-size"><span class="sr-only"><?=$pagerEscape($pagerText['size'])?></span>
            <select data-zynko-modal-page-size form="<?=$pagerEscape($paginationForm)?>" name="<?=$pagerEscape($modalPager['sizeName']??'size')?>" aria-label="<?=$pagerEscape($pagerText['size'])?>">
                <?php foreach($sizeOptions as $option):?>
                    <option value="<?=(int)$option?>" <?=$rowsPerPage===$option?'selected':''?>><?=(int)$option?> <?=$pagerEscape($pagerText['perPage'])?></option>
                <?php endforeach?>
            </select>
        </label>
        <?php foreach(['previous'=>-1,'next'=>1] as $direction=>$offset):
            $destination=$currentPage+$offset;
            $icon=$offset<0?'fa-chevron-left':'fa-chevron-right';
            $label=$pagerEscape($pagerText[$direction]);
            $compact=!empty($modalPager['compactArrows']);
            $class=$compact?' security-session-page-arrow':'';
            $attributes=$compact?' aria-label="'.$label.'" title="'.$label.'"':'';
            $visibleLabel=$compact?'':' '.$label;
            if($offset>0):?><span class="zynko-modal-current-page" aria-current="page"><?=(int)$currentPage?></span><?php endif;
            if($destination>=1&&$destination<=$pageCount):?>
                <a class="soft zynko-modal-page-link<?=$class?>"<?=$attributes?> href="<?=$pagerEscape($pageUrl($destination))?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i><?=$visibleLabel?></a>
            <?php else:?>
                <button type="button" class="soft zynko-modal-page-link<?=$class?>"<?=$attributes?> disabled><i class="fa-solid <?=$icon?>" aria-hidden="true"></i><?=$visibleLabel?></button>
            <?php endif?>
        <?php endforeach?>
    </div>
</nav>
