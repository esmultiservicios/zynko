<?php
$docText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
$docEscape=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES,'UTF-8');
$docInstitutional=!$docPublic&&isMainOwnerOnly()&&!zynkoIsImpersonating();
$docTopics=require __DIR__.'/documentation-topics.php';
$docReleaseSource=$root.'/docs/CHANGELOG.json';
$docReleases=is_readable($docReleaseSource)?(json_decode((string)@file_get_contents($docReleaseSource),true)?:[]):[];
$docVersion=$docEscape((string)($docReleases[0]['version']??$releaseVersion??''));
$docProducts=[
    'izzy_enterprise'=>['IZZY Empresarial','IZZY Empresarial','Piloto. Usa una instalación autorizada y una guía aprobada de Facturación para la prueba nativa.','Pilot. Use an authorized installation and an approved Billing guide for the native check.'],
    'izzy_pos'=>['IZZY POS','IZZY POS','Planificada. Todavía no admite una conexión.','Planned. Connections are not available yet.'],
    'cami'=>['CAMI Clínico','CAMI Clinical','Planificada. Todavía no admite una conexión.','Planned. Connections are not available yet.'],
    'cami_lab'=>['CAMI Laboratorio','CAMI Laboratory','Planificada. Todavía no admite una conexión.','Planned. Connections are not available yet.'],
    'external'=>['API externa','External API','Disponible según el plan. Usa una clave vigente de tu empresa con health:read y un canal habilitado para el sondeo.','Available by plan. Use a valid company key with health:read and an enabled channel for the check.'],
];
$docFaq=[
    ['¿Qué significa HTTP 401?','What does HTTP 401 mean?','El servicio rechazó la autenticación. Comprueba que la credencial siga vigente y pertenezca a la empresa correcta.','The service rejected authentication. Check that the credential is valid and belongs to the correct company.'],
    ['¿Por qué recibo HTTP 403?','Why am I receiving HTTP 403?','Comprueba el permiso solicitado, el canal y la instalación autorizada.','Check the requested scope, channel and authorized installation.'],
    ['¿Cómo compruebo mi conexión?','How do I check my connection?','Abre APIs e Integraciones → Aplicaciones y conexiones y elige Acciones → Probar conexión.','Open APIs and Integrations → Applications and connections and select Actions → Test connection.'],
];
?>
<link rel="stylesheet" href="assets/css/documentation-center.css?v=<?=filemtime($root.'/public/assets/css/documentation-center.css')?>">
<section class="doc-center" data-doc-center aria-labelledby="doc-center-title">
    <header class="doc-heading">
        <span class="doc-heading-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>
        <div><div class="doc-title" id="doc-center-title" role="heading" aria-level="<?=$docPublic?2:1?>"><?=$docText('Centro de documentación','Documentation center')?></div><p><?=$docText('Aprende, configura e integra ZYNKO y NIVO.','Learn, configure and integrate ZYNKO and NIVO.')?></p></div>
        <span class="doc-version">v<?=$docVersion?></span>
    </header>
    <div data-doc-enhancement hidden>
        <label class="doc-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" data-doc-search aria-label="<?=$docText('Buscar documentación','Search documentation')?>" placeholder="<?=$docText('Buscar guías, funcionalidades o endpoints…','Search guides, features or endpoints…')?>">
        </label>
        <p data-doc-no-results role="status" hidden><?=$docText('No encontramos coincidencias.','No matches found.')?></p>
        <ul data-doc-results class="doc-results" hidden></ul>
    </div>
    <nav class="doc-categories" aria-label="<?=$docText('Categorías destacadas','Featured categories')?>">
    <?php foreach(['primeros-pasos','guia-integraciones','canales-whatsapp','nivo-ia','monitoreo','api-rest'] as $id):[$icon,$es,$en]=$docTopics[$id];?>
        <a href="#<?=$id?>" data-doc-link><i class="fa-solid fa-<?=$icon?>" aria-hidden="true"></i><?=$docText($es,$en)?></a>
    <?php endforeach;?>
    </nav>
    <div class="doc-layout">
        <nav class="doc-index" aria-label="<?=$docText('Contenido','Contents')?>">
            <b><?=$docText('Contenido','Contents')?></b>
            <?php foreach($docTopics as $id=>[$icon,$es,$en]):?>
            <a href="#<?=$id?>" data-doc-link><i class="fa-solid fa-<?=$icon?>" aria-hidden="true"></i><span><?=$docText($es,$en)?></span></a>
            <?php endforeach;?>
            <?php if(!$docPublic):?><a href="?page=home#documentacion"><i class="fa-solid fa-globe" aria-hidden="true"></i><span><?=$docText('Documentación pública','Public documentation')?></span></a><?php endif;?>
        </nav>
        <div class="doc-articles">
        <?php $docIds=array_keys($docTopics); foreach($docTopics as $id=>$topic):
            [$icon,$es,$en,$summaryEs,$summaryEn,$module]=$topic;
            $next=$docIds[array_search($id,$docIds,true)+1]??null;
        ?>
            <article class="doc-article" id="<?=$id?>" data-doc-article>
                <h2 tabindex="-1"><?=$docText($es,$en)?></h2>
                <p class="doc-summary"><?=$docText($summaryEs,$summaryEn)?></p>
                <?php if($module!==null):?><a class="doc-action" href="?page=<?=$docEscape($module)?>"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> <?=$docText('Abrir módulo','Open module')?></a><?php endif;?>
                <?php if(isset($topic[6])):?>
                <h3><?=$docText('Paso a paso','Step by step')?></h3>
                <ol class="doc-steps"><?php foreach($topic[6] as $step):?><li><?=$docText(...$step)?></li><?php endforeach;?></ol>
                <?php endif;?>
                <?php if($id==='guia-integraciones'):?>
                    <aside class="doc-note"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><div><b><?=$docText('Seguridad de la integración','Integration security')?></b><p><?=$docText('Usa HTTPS, credenciales dedicadas y solamente los permisos necesarios.','Use HTTPS, dedicated credentials and only the required scopes.')?></p></div></aside>
                    <details class="doc-faq"><summary><?=$docText('Guía completa de catálogo, conexiones y actividad','Full guide to catalog, connections and activity')?></summary><?php require __DIR__.'/integration-help.php'; ?></details>
                    <nav class="doc-related" aria-label="<?=$docText('Productos','Products')?>"><?php foreach($docProducts as $key=>[$nameEs,$nameEn]):?>
                        <a href="#guia-integracion-<?=$key?>" data-doc-link><?=$docText($nameEs,$nameEn)?></a>
                    <?php endforeach;?><a href="#solucion-problemas" data-doc-link><?=$docText('Solución de problemas','Troubleshooting')?></a></nav>
                <?php elseif($id==='api-rest'):
                    $apiPublicRoot??=(isset($baseUrl)?rtrim($baseUrl,'/'):rtrim((string)(envConfig(zynkoEnvFile($root))['APP_URL']??''),'/')).'/api.php?r=';
                ?>
                    <details class="doc-faq" open><summary><?=$docText('Ejemplos de canales y mensajes','Channel and message examples')?></summary><?php require __DIR__.'/documentation-api-examples.php'; ?></details>
                    <details class="doc-faq"><summary><?=$docText('Referencia de endpoints de WhatsApp y NIVO','WhatsApp and NIVO endpoint reference')?></summary>
                    <?php
                    $waDocRoot=$apiPublicRoot;$waDocPublic=$docPublic;$waDocSkipOwnNumber=true;require __DIR__.'/whatsapp_api_docs.php';
                    ?></details>
                <?php elseif($id==='email-api'):require __DIR__.'/email-api-help.php';
                elseif($id==='canales-whatsapp'):
                    $waDocPublic=$docPublic;require __DIR__.'/whatsapp_own_number_help.php';?>
                    <details class="doc-faq"><summary>Messenger · <?=$docText('Vincular una página','Link a Page')?></summary>
                    <ol><li><?=$docText('En Canales, abra Vincular canal y elija Vincular Messenger. Se requiere un administrador o propietario con acceso a la página.','In Channels, open Link channel and choose Link Messenger. An administrator or owner with Page access is required.')?></li>
                    <li><?=$docText('Autorice en Facebook, vuelva a ZYNKO, seleccione la página y pulse Confirmar vinculación. No comparta contraseñas ni tokens.','Authorize on Facebook, return to ZYNKO, choose the Page and confirm. Never share passwords or tokens.')?></li>
                    <li><?=$docText('Verifique un mensaje entrante y responda desde Bandeja. Si el permiso venció, use Reconectar página en el canal original. Próximamente indica que la vinculación aún no está habilitada.','Verify an incoming message and reply from Inbox. If access expires, use Reconnect Page on the original channel. Coming soon means linking is not enabled yet.')?></li></ol></details>
                    <details class="doc-faq"><summary>Coexistence · <?=$docText('Importación opcional','Optional import')?></summary>
                    <p><?=$docText('Si la opción está disponible al conectar un número nuevo, seleccione contactos, historial o ambos y pulse Continuar. Comenzar desde cero u Omitir importación conserva los datos existentes. Si falta confirmación, revise el progreso con soporte antes de intentar otra operación.','When available for a new number, choose contacts, history or both and continue. Starting fresh or skipping import preserves existing data. Ask support to check progress if confirmation is missing.')?></p></details>
                    <p><?=$docText('La mensualidad de ZYNKO no incluye el consumo facturable de Meta. Tu empresa conserva su cuenta y método de pago.','The ZYNKO subscription does not include billable Meta usage. Your company retains its own account and payment method.')?></p>
                    <div class="doc-related"><a href="?page=channels#activationGuide"><?=$docText('Asistente de vinculación','Connection assistant')?></a>
                    <a href="?page=billing#commercialServices"><?=$docText('Costos y servicios','Costs and services')?></a></div>
                    <a href="commercial.php"><?=$docText('Condiciones comerciales y cargos de Meta','Commercial terms and Meta fees')?></a>
                <?php elseif($id==='nivo-web-chat'):?>
                    <div class="doc-code-head"><b><?=$docText('Ejemplo de instalación','Installation example')?></b><button type="button" class="doc-action" data-copy-target="doc-widget-example"><i class="fa-regular fa-copy" aria-hidden="true"></i><?=$docText('Copiar','Copy')?></button></div>
                    <pre id="doc-widget-example"><code>&lt;script src=&quot;<?=$docEscape(rtrim((string)($baseUrl??'https://tu-dominio-zynko.example'),'/'))?>/nivo-widget.js&quot; data-zynko-key=&quot;CLAVE_UNICA_DEL_SITIO&quot; async&gt;&lt;/script&gt;</code></pre>
                    <p><?=$docText('Sustituye la clave de ejemplo por la de tu sitio autorizado.','Replace the sample key with the one for your authorized site.')?></p>
                <?php elseif($id==='guia-editor-nivo'):require __DIR__.'/nivo-flow-help.php';
                elseif($id==='requisitos-php'&&$docInstitutional):require __DIR__.'/runtime-help.php';
                elseif($id==='solucion-problemas'):?>
                    <?php foreach($docFaq as [$q,$qEn,$a,$aEn]):?><details class="doc-faq"><summary><?=$docText($q,$qEn)?></summary><p><?=$docText($a,$aEn)?></p></details><?php endforeach;?>
                <?php elseif($id==='historial-versiones'):?>
                    <?php if(!$docReleases):?><p><?=$docText('El historial no está disponible en esta instalación.','Version history is unavailable in this installation.')?></p><?php endif;?>
                    <?php foreach($docReleases as $i=>$release):
                        $releaseVisible=$docInstitutional||($release['public']??false)===true||in_array($release['version']??'',['2.31.198','2.31.197','2.31.196','2.31.195','2.31.194','2.31.193','2.31.192','2.31.190','2.31.189','2.31.188','2.31.187','2.31.186','2.31.185','2.31.184','2.31.183','2.31.182','2.31.181','2.31.180','2.31.179','2.31.178'],true);
                        $releaseId=($docPublic?'public-release-':'docs-v-').$i;?>
                    <details class="doc-faq" id="<?=$releaseId?>"><summary>v<?=$docEscape($release['version'])?><?php if($releaseVisible):?> · <?=$docText($release['title'],$release['title_en']??$release['title'])?><?php endif;?></summary>
                        <?php if($releaseVisible):?>
                        <ul><?php foreach((zynkoLanguage()==='en'?($release['changes_en']??$release['changes']??[]):($release['changes']??[])) as $change):?><li><?=$docEscape($change)?></li><?php endforeach;?></ul>
                        <?php else:?><p><?=$docText('Las notas completas de esta versión se consultan con una cuenta institucional autorizada.','The full notes for this release require an authorized institutional account.')?></p><?php endif;?>
                    </details>
                    <?php endforeach;?>
                <?php endif;?>
                <?php if($next!==null):?><footer class="doc-related"><a href="#<?=$next?>" data-doc-link><?=$docText('Siguiente','Next')?> · <?=$docText($docTopics[$next][1],$docTopics[$next][2])?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></footer><?php endif;?>
            </article>
        <?php endforeach;?>
        <?php foreach($docProducts as $key=>[$es,$en,$summaryEs,$summaryEn]):?>
            <article class="doc-article" id="guia-integracion-<?=$key?>" data-doc-article data-doc-parent="guia-integraciones">
                <h2 tabindex="-1"><?=$docText($es,$en)?></h2><p class="doc-summary"><?=$docText($summaryEs,$summaryEn)?></p>
                <div class="doc-related"><a href="#guia-integraciones" data-doc-link><?=$docText('Catálogo y conexiones','Catalog and connections')?></a>
                <?php if($key==='external'):?><a href="#api-rest" data-doc-link>API REST</a><?php endif;?></div>
            </article>
        <?php endforeach;?>
        </div>
    </div>
</section>
<script defer src="assets/js/documentation-center.js?v=<?=filemtime($root.'/public/assets/js/documentation-center.js')?>"></script>
