<?php
$flowText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
$_SESSION['auth_csrf']??=bin2hex(random_bytes(32));
$flowTabs=[
    'editor'=>['Editor','Editor','sitemap'],
    'settings'=>['Configuración y canales','Settings and channels','gear'],
    'history'=>['Versiones y actividad','Versions and activity','clock'],
];
require_once dirname(__DIR__,2).'/Services/NivoFlowCatalog.php';
require_once dirname(__DIR__,2).'/Services/NivoFlowPresets.php';
try {
    $flowBoot=(new NivoFlowCatalog(appDb(),(int)$_SESSION['user']['tenant_id'],(int)$_SESSION['user']['id']))->listing($zynkoPlanContext);
    $flowBoot['initial']=NivoFlowGraph::initial();
    $flowBoot['initial']['nodes']=array_values(array_filter($flowBoot['initial']['nodes'],static fn(array $node): bool=>$node['type']==='start'));
    $flowBoot['initial']['nodes'][0]['next']='';
    $flowBoot['presets']=NivoFlowPresets::all(zynkoLanguage(),strcasecmp(trim((string)($_SESSION['user']['company']??'')),'ES MULTISERVICIOS')===0);
} catch(Throwable $error) {
    error_log('ZYNKO flow catalog initialization failed: '.get_class($error));
    $flowBoot=['error'=>zynkoLanguage()==='en'?'The flow catalog could not be loaded. Reload the page to retry.':'No se pudo cargar el catálogo de flujos. Recarga la página para reintentar.'];
}
$flowRows=$flowBoot['flows']??[];
$flowPublished=array_fill_keys(array_filter(array_column($flowBoot['channels']??[],'flow_id')),true);
$flowRow=static function(array $row=[])use($flowText,$flowPublished):void {
    $hasFlow=isset($row['id']);
    $published=$hasFlow&&isset($flowPublished[$row['id']]);
    ?>
    <tr data-library-row="<?=$hasFlow?(int)$row['id']:''?>">
        <th scope="row"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i> <span><?=htmlspecialchars($row['name']??'',ENT_QUOTES,'UTF-8')?></span></th>
        <td><span class="nivo-flow-list-state" data-state="<?=$published?'published':'draft'?>"><i class="fa-solid fa-circle" aria-hidden="true"></i> <span><?=$published?$flowText('Publicado','Published'):$flowText('Borrador','Draft')?></span></span></td>
        <td><div class="user-action-wrap">
            <button type="button" class="secondary-action user-action-toggle" aria-expanded="false" aria-label="<?=$flowText('Acciones','Actions')?>"><i class="fa-solid fa-gear" aria-hidden="true"></i><span><?=$flowText('Acciones','Actions')?></span><i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
            <div class="user-action-menu nivo-flow-action-menu">
                <button type="button" data-library-action="editor"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i><span><b><?=$flowText('Abrir editor','Open editor')?></b><small><?=$flowText('Editar el borrador y sus conexiones.','Edit the draft and its connections.')?></small></span></button>
                <button type="button" data-library-action="history"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><b><?=$flowText('Versiones y actividad','Versions and activity')?></b><small><?=$flowText('Consultar publicaciones, turnos y consumo.','Review publications, turns and usage.')?></small></span></button>
            </div>
        </div></td>
    </tr>
<?php };
$flowAreaButton=static function(string $area,string $es,string $en)use($flowText):void { ?>
    <button type="button" class="secondary-action nivo-flow-area-toggle" data-tone="blue" data-zynko-window="size" data-flow-area-toggle="<?=$area?>"
        aria-controls="nivo-flow-side-<?=$area?>" aria-pressed="false"
        aria-label="<?=$flowText('Expandir '.$es,'Expand '.$en)?>" title="<?=$flowText('Expandir '.$es,'Expand '.$en)?>"
        data-expand-label="<?=$flowText('Expandir '.$es,'Expand '.$en)?>" data-restore-label="<?=$flowText('Restaurar '.$es,'Restore '.$en)?>">
        <i class="fa-solid fa-expand" aria-hidden="true"></i><span><?=$flowText('Expandir','Expand')?></span>
    </button>
<?php };
?>
<section class="panel nivo-section nivo-flow-builder" id="nivo-flow-builder" data-section-anchor="conversation-flows" data-csrf="<?=htmlspecialchars($_SESSION['auth_csrf'],ENT_QUOTES,'UTF-8')?>">
    <template id="nivo-flow-help"><?php require __DIR__.'/nivo-flow-help.php'; ?></template>
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></span>
        <div><h2><?=$flowText('Flujos de conversación','Conversation flows')?></h2>
        <small><?=$flowText('Diseña, prueba y publica flujos por canal.','Design, test and publish flows by channel.')?></small></div>
        <?php if(!empty($flowBoot['presets'])):?><button type="button" class="secondary-action nivo-flow-presets-trigger" data-flow-action="presets" data-tone="purple" <?=$flowRows?'':'hidden'?>><i class="fa-solid fa-layer-group" aria-hidden="true"></i> <?=$flowText('Plantillas','Templates')?></button><?php endif?>
    </div>
    <div class="nivo-flow-workspace">
        <p data-flow-status role="status"><?=htmlspecialchars($flowBoot['error']??'',ENT_QUOTES,'UTF-8')?></p>
        <div class="nivo-flow-empty" data-flow-empty <?=($flowRows||isset($flowBoot['error']))?'hidden':''?>>
            <span class="premium-card-head-icon"><i class="fa-solid fa-sitemap" aria-hidden="true"></i></span>
            <h3><?=$flowText('Aún no tienes flujos','You don’t have any flows yet')?></h3>
            <p><?=$flowText('Crea tu primer flujo y pruébalo antes de publicarlo.','Create your first flow and test it before publishing.')?></p>
            <div class="nivo-flow-actions">
                <button class="primary" type="button" data-flow-action="new"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$flowText('Nuevo flujo','New flow')?></button>
                <button class="secondary-action" type="button" data-tone="purple" data-flow-action="presets"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> <?=$flowText('Ver plantillas','View templates')?></button>
            </div>
        </div>
        <div class="nivo-flow-top" data-flow-editor hidden>
            <label class="field"><?=$flowText('Nombre del flujo','Flow name')?> <input data-flow-name class="no-select2" maxlength="120" required></label>
            <span class="status-badge" data-flow-state><i class="fa-solid fa-circle" aria-hidden="true"></i> <span></span></span>
            <div class="nivo-flow-actions">
                <button class="secondary-action" type="button" data-flow-action="save"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$flowText('Guardar borrador','Save draft')?></button>
                <button class="secondary-action" type="button" data-flow-action="simulate"><i class="fa-solid fa-play" aria-hidden="true"></i> <?=$flowText('Simular','Simulate')?></button>
                <button class="primary" type="button" data-flow-action="publish"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> <?=$flowText('Publicar','Publish')?></button>
            </div>
        </div>
        <div role="tablist" class="nivo-flow-tabs" aria-label="<?=$flowText('Secciones del flujo','Flow sections')?>" hidden>
            <?php foreach($flowTabs as $key=>[$es,$en,$icon]): ?>
            <button type="button" role="tab" id="nivo-flow-tab-<?=$key?>" aria-controls="nivo-flow-panel-<?=$key?>" data-flow-tab="<?=$key?>" aria-selected="<?=$key==='editor'?'true':'false'?>" tabindex="<?=$key==='editor'?'0':'-1'?>"><i class="fa-solid fa-<?=$icon?>" aria-hidden="true"></i> <?=$flowText($es,$en)?></button>
            <?php endforeach; ?>
        </div>
        <div class="nivo-flow-directory" data-flow-directory <?=$flowRows?'':'hidden'?>>
            <div class="nivo-flow-directory-head">
                <details class="nivo-flow-library" data-flow-library <?=$flowRows?'open':''?>>
                    <summary aria-controls="nivo-flow-directory-content"><span class="nivo-flow-symbol" data-tone="teal"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></span><strong><?=$flowText('Mis flujos','My flows')?></strong><span class="nivo-flow-count" data-flow-count><?=count($flowRows)?></span></summary>
                </details>
                <button class="primary" type="button" data-flow-action="new"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$flowText('Nuevo flujo','New flow')?></button>
            </div>
            <div class="nivo-flow-library-content" id="nivo-flow-directory-content" data-flow-library-content <?=$flowRows?'':'hidden'?>>
                <label class="field"><?=$flowText('Buscar flujo por nombre','Find a flow by name')?> <input type="search" data-flow-search></label>
                <table class="nivo-flow-table">
                    <thead><tr><th scope="col"><?=$flowText('Flujo','Flow')?></th><th scope="col"><?=$flowText('Estado','Status')?></th><th scope="col"><?=$flowText('Acciones','Actions')?></th></tr></thead>
                    <tbody data-flow-list><?php foreach(array_slice($flowRows,0,8) as $row)$flowRow($row); ?></tbody>
                </table>
                <p data-flow-list-empty hidden><?=$flowText('No se encontraron flujos.','No flows matched.')?></p>
                <div class="nivo-flow-pagination" data-flow-pagination <?=count($flowRows)>8?'':'hidden'?>>
                    <button class="secondary-action" type="button" data-flow-page="-1" disabled><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> <?=$flowText('Anterior','Previous')?></button>
                    <span data-flow-page-label aria-live="polite">1 / <?=max(1,(int)ceil(count($flowRows)/8))?></span>
                    <button class="secondary-action" type="button" data-flow-page="1"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i> <?=$flowText('Siguiente','Next')?></button>
                </div>
            </div>
        </div>
        <template data-flow-row-template><table><tbody><?php $flowRow(); ?></tbody></table></template>
        <div id="nivo-flow-panel-editor" role="tabpanel" aria-labelledby="nivo-flow-tab-editor" data-flow-panel="editor" hidden>
            <div class="nivo-flow-canvas-head">
                <div class="nivo-flow-editor-heading">
                    <h3><i class="fa-solid fa-diagram-project" aria-hidden="true"></i> <?=$flowText('Editor de flujos','Flow editor')?></h3>
                    <p data-flow-display-name hidden></p>
                </div>
                <div class="nivo-flow-canvas-head-actions">
                    <button type="button" class="secondary-action" data-flow-expanded-action data-flow-action="save" hidden><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?=$flowText('Guardar borrador','Save draft')?></button>
                    <button type="button" class="secondary-action" data-flow-expanded-action data-flow-action="simulate" hidden><i class="fa-solid fa-circle-play" aria-hidden="true"></i> <?=$flowText('Simular','Simulate')?></button>
                </div>
            </div>
            <div class="nivo-flow-tools" role="group" aria-label="<?=$flowText('Herramientas del lienzo','Canvas tools')?>">
                <button type="button" class="primary nivo-flow-tool-mode" data-flow-select-mode aria-pressed="true"><i class="fa-solid fa-arrow-pointer" aria-hidden="true"></i> <?=$flowText('Seleccionar y mover','Select and move')?></button>
                <div data-flow-tools></div>
            </div>
            <p data-flow-canvas-status role="status" hidden></p>
            <div class="nivo-flow-designer">
                <div class="nivo-flow-panel-edge" data-flow-panel-edge="library"></div>
                <aside class="nivo-flow-objects" id="nivo-flow-side-library">
                    <div class="nivo-flow-area-head">
                        <h3><i class="fa-solid fa-shapes" aria-hidden="true"></i> <?=$flowText('Biblioteca','Library')?></h3>
                    </div>
                    <label class="field"><input type="search" data-flow-palette aria-label="<?=$flowText('Buscar un bloque','Find a block')?>" placeholder="<?=$flowText('Buscar un bloque…','Find a block…')?>"></label>
                    <div data-flow-objects></div>
                </aside>
                <section class="nivo-flow-canvas-stage" id="nivo-flow-side-canvas">
                    <div class="nivo-flow-area-head">
                        <h3><i class="fa-solid fa-sitemap" aria-hidden="true"></i> <?=$flowText('Lienzo','Canvas')?></h3>
                        <?php $flowAreaButton('canvas','área de trabajo','workspace'); ?>
                    </div>
                    <div class="nivo-flow-board-wrap" tabindex="0" aria-label="<?=$flowText('Lienzo de bloques','Block canvas')?>">
                        <div class="nivo-flow-board"><canvas data-flow-links aria-hidden="true"></canvas><div data-flow-nodes></div></div>
                        <div data-flow-work-map hidden></div>
                    </div>
                    <button type="button" class="secondary-action nivo-flow-minimap" aria-label="<?=$flowText('Minimapa del flujo. Use las flechas para navegar.','Flow minimap. Use the arrow keys to navigate.')?>">
                        <canvas aria-hidden="true"></canvas>
                    </button>
                </section>
                <aside class="nivo-flow-properties" id="nivo-flow-side-properties" aria-labelledby="nivo-flow-properties-title">
                    <div class="nivo-flow-area-head">
                        <h3 id="nivo-flow-properties-title"><i class="fa-solid fa-sliders" aria-hidden="true"></i> <?=$flowText('Configuración del paso','Step settings')?></h3>
                    </div>
                    <div data-flow-properties></div>
                </aside>
                <div class="nivo-flow-panel-edge" data-flow-panel-edge="properties"></div>
            </div>
        </div>
        <div id="nivo-flow-panel-settings" role="tabpanel" aria-labelledby="nivo-flow-tab-settings" data-flow-panel="settings" hidden>
            <section class="nivo-flow-card">
                <h3><?=$flowText('Instrucciones de conocimiento','Knowledge instructions')?></h3>
                <label class="field"><?=$flowText('Instrucciones para buscar en el conocimiento aprobado','Instructions for searching approved knowledge')?>
                    <textarea maxlength="1500" data-flow-setting="instructions" rows="3"></textarea>
                </label>
            </section>
            <section class="nivo-flow-card">
                <label class="field"><strong><?=$flowText('Límite diario (UTC)','Daily limit (UTC)')?></strong>
                    <input type="number" min="1" max="100000" data-flow-setting="dailyLimit">
                </label>
            </section>
            <fieldset class="nivo-flow-card" data-flow-channels><legend><?=$flowText('Canales de publicación','Publishing channels')?></legend><div></div></fieldset>
        </div>
        <div id="nivo-flow-panel-history" role="tabpanel" aria-labelledby="nivo-flow-tab-history" data-flow-panel="history" hidden>
            <div data-flow-history></div>
            <button class="danger" type="button" data-flow-action="archive"><i class="fa-solid fa-box-archive" aria-hidden="true"></i> <?=$flowText('Archivar flujo','Archive flow')?></button>
        </div>
    </div>
</section>
<script type="application/json" id="nivo-flow-bootstrap"><?=json_encode($flowBoot,JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)?></script>
<script defer src="assets/js/nivo-flow-builder.js?v=<?=filemtime(dirname(__DIR__,3).'/public/assets/js/nivo-flow-builder.js')?>"></script>
