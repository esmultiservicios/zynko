<?php
$catalogFilters=static function(string $omit='')use($catalogQueries,$mh):void{
    foreach($catalogQueries as $key=>$value){
        if($omit!==''&&in_array($key,['catalog_q_'.$omit,'catalog_p_'.$omit],true))continue;
        if($value===''||$value===1)continue;
        echo '<input type="hidden" name="'.$mh($key).'" value="'.$mh($value).'">';
    }
};
?>
<div class="infra-monitor-data infra-catalog-area" role="region" aria-label="<?=$mt('Catálogos de monitoreo','Monitoring catalogs')?>">
  <div class="infra-catalog-grid">
  <?php foreach($catalogInfo as $kind=>[$title,$description,$icon,$tone,$create,$edit,$detail,$emptyTitle,$emptyDescription]):
      ['total'=>$total,'filtered'=>$filtered,'page'=>$page,'pages'=>$pages,'limit'=>$size,'entries'=>$entries]=$catalogPages[$kind];
      $searchValue=$catalogQueries['catalog_q_'.$kind];
      $pageUrl=static fn(int $number):string=>$url('config',array_replace($catalogQueries,['catalog_p_'.$kind=>$number]));
      ?>
    <section class="infra-catalog-card" id="monitor-catalog-card-<?=$kind?>" aria-labelledby="monitor-catalog-title-<?=$kind?>">
      <div class="infra-catalog-header">
        <span class="security-auth-icon security-tone-<?=$tone?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i></span>
        <div><h2 id="monitor-catalog-title-<?=$kind?>"><?=$mh($title)?></h2><p><?=$mh($description)?></p></div>
        <span class="status-badge" aria-label="<?=$mh(sprintf($total===1?$mt('%d registro','%d entry'):$mt('%d registros','%d entries'),$total))?>"><?=$total?></span>
      </div>
      <?php if($total||$searchValue!==''):?>
        <div class="infra-catalog-tools">
          <form class="infra-catalog-search" method="get" action="./#monitor-catalog-card-<?=$kind?>">
            <input type="hidden" name="page" value="incidents"><input type="hidden" name="monitor_tab" value="config">
            <?php $catalogFilters($kind);?>
            <label class="zynko-section-search">
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
              <input type="search" name="catalog_q_<?=$kind?>" maxlength="80" aria-label="<?=$mt('Buscar','Search')?> <?=$mh($title)?>" placeholder="<?=$mt('Buscar…','Search…')?>" value="<?=$mh($searchValue)?>">
            </label>
            <button type="submit" class="soft" aria-label="<?=$mt('Buscar','Search')?>" title="<?=$mt('Buscar','Search')?>"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
          </form>
          <?php if($searchValue!==''):?>
            <a class="soft" href="<?=$mh($url('config',array_replace($catalogQueries,['catalog_q_'.$kind=>'','catalog_p_'.$kind=>1])))?>" aria-label="<?=$mt('Limpiar búsqueda','Clear search')?>" title="<?=$mt('Limpiar búsqueda','Clear search')?>"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></a>
          <?php endif?>
        </div>
      <?php endif?>
      <div class="infra-catalog-results" <?=$entries?'tabindex="0"':''?> role="region" aria-label="<?=$mh($title)?>">
        <?php if(!$entries):?>
          <div class="infra-catalog-empty">
            <span class="security-auth-icon security-tone-<?=$tone?>"><i class="fa-solid <?=$searchValue!==''?'fa-magnifying-glass':$icon?>" aria-hidden="true"></i></span>
            <b><?=$mh($searchValue!==''?$mt('Sin coincidencias','No matches'):$emptyTitle)?></b>
            <p><?=$mh($searchValue!==''?$mt('Prueba otro término.','Try a different search.'): $emptyDescription)?></p>
          </div>
        <?php else:?>
          <ul class="infra-catalog-entries">
          <?php foreach($entries as $entry):
              $id=(int)$entry['id'];
              $record=[
                  'id'=>$id,'name'=>$entry['name'],'description'=>$entry['description'],'recipients'=>$entry['recipients'],
                  'userIds'=>json_decode($entry['recipient_user_ids']??'[]',true)?:[],
                  'addresses'=>$entry['effective_recipients'],'enabled'=>(bool)$entry['enabled'],'monitors'=>(int)$entry['monitor_count'],
              ];
              $recordData=json_encode($record,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
              $link=$url('monitors',['monitor_catalog'=>$id]);
              ?>
            <li class="infra-catalog-entry">
              <div class="infra-catalog-entry-copy">
                <strong><?=$mh($entry['name'])?></strong>
                <?php if($entry['description']!==''):?><small><?=$mh($entry['description'])?></small><?php endif?>
                <div class="infra-catalog-badges">
                  <span class="status-badge <?=$entry['enabled']?'connected':''?>"><i class="fa-solid <?=$entry['enabled']?'fa-circle-check':'fa-power-off'?>" aria-hidden="true"></i> <?=$entry['enabled']?$mt('Activo','Active'):$mt('Inactivo','Inactive')?></span>
                  <a href="<?=$mh($link)?>" class="infra-catalog-count"><i class="fa-solid fa-server" aria-hidden="true"></i> <?=sprintf($record['monitors']===1?$mt('%d monitor','%d monitor'):$mt('%d monitores','%d monitors'),$record['monitors'])?></a>
                  <?php if($kind==='group'):?><span><i class="fa-solid fa-envelope" aria-hidden="true"></i> <?=sprintf(count($record['addresses'])===1?$mt('%d destinatario','%d recipient'):$mt('%d destinatarios','%d recipients'),count($record['addresses']))?></span><?php endif?>
                </div>
              </div>
              <div class="user-action-wrap">
                <button type="button" class="soft user-action-toggle" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?=$mt('Acciones','Actions')?> <i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
                <div class="user-action-menu">
                  <?php foreach([
                    ['detail','fa-eye',$mt('Ver detalle','View details'),$mt('Consultar los datos guardados.','View saved details.')],
                    ['edit','fa-pen',$mt('Editar','Edit'),$mt('Actualizar los datos del catálogo.','Update catalog information.')],
                    ['related','fa-server',$mt('Consultar monitores','View monitors'),$mt('Abrir los monitores asociados.','Open associated monitors.')],
                    ...($kind==='group'&&$record['enabled']&&$record['addresses']?[
                      ['test','fa-paper-plane',$mt('Enviar correo de prueba','Send test email'),$mt('Comprobar un destinatario guardado.','Check a saved recipient.')],
                    ]:[]),
                  ] as [$action,$actionIcon,$actionTitle,$actionHint]):?>
                    <button type="button" data-catalog-open="<?=$action?>" data-catalog-kind="<?=$kind?>" data-catalog-record="<?=$mh($recordData)?>" data-catalog-link="<?=$mh($link)?>"><i class="fa-solid <?=$actionIcon?>" aria-hidden="true"></i><span><b><?=$mh($actionTitle)?></b><small><?=$mh($actionHint)?></small></span></button>
                  <?php endforeach?>
                  <button type="submit" form="infraCatalogState<?=$id?>" name="action" value="monitor_catalog_toggle"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span><b><?=$record['enabled']?$mt('Desactivar','Disable'):$mt('Activar','Enable')?></b><small><?=$mt('Cambiar la disponibilidad del registro.','Change availability of this entry.')?></small></span></button>
                  <button type="submit" form="infraCatalogArchive<?=$id?>" name="action" value="monitor_catalog_retire"><i class="fa-solid fa-box-archive" aria-hidden="true"></i><span><b><?=$mt('Archivar','Archive')?></b><small><?=$mt('Retirar del catálogo si ya no se usa.','Remove from the catalog if unused.')?></small></span></button>
                  <button type="submit" form="infraCatalogDelete<?=$id?>" name="action" value="monitor_catalog_delete"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span><b><?=$mt('Eliminar','Delete')?></b><small><?=$mt('Disponible para registros sin vínculos ni historial.','Available for entries without associations or history.')?></small></span></button>
                </div>
              </div>
              <form hidden id="infraCatalogState<?=$id?>" data-catalog-update="monitor_catalog_toggle" method="post" action="?page=incidents">
                <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="catalog_id" value="<?=$id?>">
                <input type="hidden" name="enabled" value="<?=$record['enabled']?'0':'1'?>"><?php $catalogFilters();?>
              </form>
              <form hidden id="infraCatalogArchive<?=$id?>" data-catalog-update="monitor_catalog_retire" method="post" action="?page=incidents"
                    data-confirm="<?=$mt('El registro se archivará si ya no tiene monitores asociados.','The entry will be archived if it has no associated monitors.')?>"
                    data-confirm-title="<?=$mt('Archivar registro','Archive entry')?>" data-confirm-ok="<?=$mt('Archivar','Archive')?>" data-confirm-ok-icon="fa-solid fa-box-archive">
                <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="catalog_id" value="<?=$id?>">
                <input type="hidden" name="action" value="monitor_catalog_retire"><?php $catalogFilters();?>
              </form>
              <form hidden id="infraCatalogDelete<?=$id?>" data-catalog-update="monitor_catalog_delete" method="post" action="?page=incidents"
                    data-confirm="<?=$mt('Se eliminará el registro de forma permanente si no tiene dependencias.','The entry will be permanently deleted if it has no dependencies.')?>"
                    data-confirm-title="<?=$mt('Eliminar registro','Delete entry')?>" data-confirm-ok="<?=$mt('Eliminar','Delete')?>" data-confirm-ok-icon="fa-solid fa-trash-can">
                <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="catalog_id" value="<?=$id?>">
                <input type="hidden" name="action" value="monitor_catalog_delete"><?php $catalogFilters();?>
              </form>
            </li>
          <?php endforeach?>
          </ul>
        <?php endif?>
      </div>
      <footer class="infra-catalog-footer">
        <?php if($filtered):?>
          <small><?=sprintf($mt('%d–%d de %d','%d–%d of %d'),($page-1)*$size+1,min($page*$size,$filtered),$filtered)?></small>
        <?php endif?>
        <?php if($pages>1):?>
          <nav class="zynko-modal-pagination" aria-label="<?=$mh($title)?>">
            <?php if($page>1):?><a class="soft" href="<?=$mh($pageUrl($page-1))?>" aria-label="<?=$mt('Anterior','Previous')?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a><?php endif?>
            <span class="primary" aria-current="page"><?=$page?></span>
            <?php if($page<$pages):?><a class="soft" href="<?=$mh($pageUrl($page+1))?>" aria-label="<?=$mt('Siguiente','Next')?>"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif?>
          </nav>
        <?php endif?>
        <button class="primary" type="button" data-catalog-open="new" data-catalog-kind="<?=$kind?>"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$mh($create)?></button>
      </footer>
    </section>
  <?php endforeach?>
  </div>
</div>
