<?php
$detailTabs=[
    'general'=>['primary','fa-circle-info',$it('General','Overview')],
    'capabilities'=>['info','fa-layer-group',$it('Capacidades','Capabilities')],
    'requirements'=>['warning','fa-shield-halved',$it('Requisitos','Requirements')],
    'documentation'=>['advanced','fa-book-open',$it('Documentación','Documentation')],
];
$restCapabilities=[
    'health:read'=>['GET v1/health/functional',$it('Lectura funcional del canal','Functional channel read')],
    'channels:read'=>['GET v1/channels',$it('Consultar canales','List channels')],
    'whatsapp:send'=>['POST v1/whatsapp/send',$it('Envío individual por WhatsApp','Individual WhatsApp send')],
    'whatsapp:bulk'=>['POST v1/whatsapp/send',$it('Envío masivo autorizado por WhatsApp','Authorized bulk WhatsApp send')],
    'whatsapp:templates:read'=>['GET v1/whatsapp/templates',$it('Catálogo de plantillas aprobadas','Approved template catalog')],
    'whatsapp:status'=>['GET v1/whatsapp/status',$it('Consulta de estados de entrega','Read delivery status')],
    'nivo:context'=>['POST v1/nivo/context',$it('Consultar fuentes aprobadas de NIVO','Read approved NIVO sources')],
];
$definedScopes=ZynkoAccessPolicy::scopeCatalog();
?>
<div class="modal-shell" id="integrationDetails" data-zynko-viewport aria-hidden="true">
    <div class="modal-card zynko-premium-editor ic-detail-card" role="dialog" aria-modal="true" aria-labelledby="ic-detail-title">
        <div class="modal-head">
            <div class="modal-title-with-icon">
                <span class="modal-title-icon ic-product-icon zynko-semantic-icon" data-ic-detail-icon><i class="fa-solid fa-plug" aria-hidden="true"></i></span>
                <div class="modal-title-copy"><b id="ic-detail-title"><?=$it('Detalles de integración','Integration details')?></b><small data-ic-detail-description></small></div>
            </div>
            <button type="button" class="modal-close" aria-label="<?=$it('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="zynko-modal-scroll-body ic-detail-body">
            <dl class="ic-detail-facts" data-ic-facts></dl>
            <div class="ic-detail-tabs" role="tablist" aria-label="<?=$it('Detalles de integración','Integration details')?>">
                <?php foreach($detailTabs as $key=>[$color,$tabIcon,$tabName]):?>
                <button type="button" role="tab" id="ic-detail-tab-<?=$key?>" aria-controls="ic-detail-pane-<?=$key?>" aria-selected="<?=$key==='general'?'true':'false'?>" tabindex="<?=$key==='general'?'0':'-1'?>" data-ic-tone="<?=$color?>" data-ic-detail-tab="<?=$key?>">
                    <i class="fa-solid <?=$tabIcon?>" aria-hidden="true"></i><span><?=$tabName?></span>
                </button>
                <?php endforeach;?>
            </div>
            <?php foreach(array_keys($detailTabs) as $key):?>
            <section id="ic-detail-pane-<?=$key?>" class="ic-detail-pane" data-ic-detail-pane="<?=$key?>" role="tabpanel" tabindex="0" aria-labelledby="ic-detail-tab-<?=$key?>" <?=$key==='general'?'':'hidden'?>></section>
            <?php endforeach;?>
        </div>
        <div class="modal-actions">
            <button type="button" class="modal-close" data-zynko-tone="secondary"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=$it('Cerrar','Close')?></button>
            <button type="button" data-ic-show-docs data-zynko-tone="info"><i class="fa-solid fa-book-open" aria-hidden="true"></i> <?=$it('Documentación','Documentation')?></button>
            <button type="button" data-ic-detail-setup data-zynko-tone="primary" hidden><i class="fa-solid fa-gear" aria-hidden="true"></i> <?=$it('Configurar','Configure')?></button>
        </div>
    </div>
</div>
<?php foreach(IntegrationConnections::CATALOG as $product=>[,$icon,$state]):
    [$name,$description,$tone]=$catalogCopy[$product];
    [, $status]=$catalogStatuses[$product];
    $native=$product==='izzy_enterprise';
    $external=$product==='external';
    $planned=$state==='future';
?>
<template data-ic-product="<?=$product?>" data-title="<?=$it(...$name)?>" data-description="<?=$it(...$description)?>"
    data-tone="<?=$tone?>" data-icon="<?=$ih($icon)?>" data-setup="<?=!empty($canConfigure[$product])?$product:''?>">
    <div data-ic-content="facts">
        <div><i class="fa-solid fa-list-check zynko-semantic-icon" data-tone="teal" aria-hidden="true"></i><div><dt><?=$it('Estado del catálogo','Catalog status')?></dt><dd><?=$status?></dd></div></div>
        <div><i class="fa-solid fa-link zynko-semantic-icon" data-tone="blue" aria-hidden="true"></i><div><dt><?=$it('Tipo de integración','Integration type')?></dt><dd><?=$planned?$it('Conexión planificada','Planned connection'):($native?$it('API REST nativa firmada','Signed native REST API'):'API REST')?></dd></div></div>
    </div>
    <div data-ic-content="general">
        <section class="ic-detail-section">
        <h3><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?=$it('Propósito','Purpose')?></h3>
        <p><?=$it(...$description)?></p>
        </section>
        <?php if($canManage&&!$planned):?>
        <section class="ic-detail-section">
        <h3><i class="fa-solid fa-link" aria-hidden="true"></i> <?=$it('Conexiones de tu empresa','Connections for your company')?></h3>
        <?php if($connectionGroups[$product]):?>
        <p><?=$it('El registro distingue instalaciones. No guarda un ambiente por separado.','Records distinguish installations. A separate environment is not stored.')?></p>
        <ul class="ic-detail-list">
            <?php foreach($connectionGroups[$product] as $row):
                $effectiveState=match(true){
                    $row['status']==='revoked'=>$it('Revocada','Revoked'),
                    ($availability[$product]??1)!=1=>$it('Catálogo deshabilitado','Catalog disabled'),
                    $external&&empty($row['key_valid'])=>$it('Clave no vigente','Invalid or expired key'),
                    $row['status']==='enabled'=>$it('Habilitada','Enabled'),
                    default=>$it('Deshabilitada','Disabled'),
                };
                $probeState=match($row['test_result']){
                    'up'=>$it('Lectura verificada','Read verified'),
                    'degraded'=>$it('Sondeo degradado','Check degraded'),
                    'down'=>$it('Sondeo fallido','Check failed'),
                    default=>$it('Sin prueba registrada','No check recorded'),
                };
                $lastActivity=$latestActivity[(int)$row['id']]??$row['updated_at'];
            ?>
            <li>
                <div><a href="?page=integrations&amp;connections=1#ic-connection-<?=(int)$row['id']?>"><?=$ih($row['label'])?></a>
                    <small><?=$it('Instalación','Installation')?> · <?=$ih($row['installation_ref'])?></small>
                    <small><?=$it('Último sondeo','Last check')?> · <?=$probeState?><?=empty($row['verified_at'])?'':' · '.$ih($row['verified_at'])?></small>
                    <?php if($lastActivity):?><small><?=$it('Actividad reciente','Recent activity')?> · <?=$ih($lastActivity)?></small><?php endif;?>
                </div>
                <span class="ui-badge muted"><?=$effectiveState?></span>
            </li>
            <?php endforeach;?>
        </ul>
        <?php else:?><div class="empty-compact ic-detail-empty"><i class="fa-solid fa-plug" aria-hidden="true"></i><b><?=$it('Sin conexiones registradas','No registered connections')?></b><span><?=$it('Tu empresa aún no tiene conexiones registradas para este producto.','Your company has no registered connections for this product yet.')?></span></div><?php endif;?>
        </section>
        <?php endif;?>
    </div>
    <div data-ic-content="capabilities">
        <h3><?=$it('Capacidades de integración','Integration capabilities')?></h3>
        <ul class="ic-detail-list">
            <?php if($planned):?>
            <li><span><i class="fa-solid <?=$ih($icon)?>" aria-hidden="true"></i> <?=$it(...$description)?></span><span class="ui-badge muted"><?=$it('Planificada','Planned')?></span></li>
            <?php endif;?>
            <?php if($native):?>
            <li><div><i class="fa-solid fa-book-open" aria-hidden="true"></i> <?=$it('NIVO: consultar guías aprobadas de Facturación','NIVO: read approved Billing guides')?><small><code>izzy:billing-help:read</code></small></div><span class="ui-badge info"><?=$it('Piloto','Pilot')?></span></li>
            <?php endif;?>
            <?php if(!$planned):?>
                <?php if($native):?><li><span><?=$it('La mensajería REST de ZYNKO se habilita por separado con un plan API y sus permisos.','ZYNKO REST messaging is enabled separately through an API plan and its scopes.')?></span></li><?php endif;?>
                <?php foreach($restCapabilities as $scope=>[$endpoint,$capability]):if(!isset($definedScopes[$scope])||($native&&!str_starts_with($scope,'whatsapp:')))continue;?>
                <li><div><i class="<?=$ih($definedScopes[$scope][2])?>" aria-hidden="true"></i> <?=$capability?><small><code><?=$ih($scope)?></code></small></div><span class="ui-badge success"><?=$it('Permiso API existente','Existing API scope')?></span></li>
                <?php endforeach;?>
            <?php endif;?>
            <li><div><i class="fa-solid fa-database" aria-hidden="true"></i> NIVO Universal Data Engine</div><span class="ui-badge muted"><?=$it('Compatibilidad planificada','Planned compatibility')?></span></li>
        </ul>
    </div>
    <div data-ic-content="requirements">
        <h3><?=$it('Requisitos y permisos','Requirements and permissions')?></h3>
        <?php if($planned):?>
        <p><?=$it('Los requisitos de conexión y los permisos se publicarán cuando exista una integración habilitada.','Connection requirements and scopes will be published when the integration is enabled.')?></p>
        <?php elseif($native):?>
        <ul>
            <li><?=$it('Permiso de administración de Integraciones para configurar la conexión.','Integration administration permission to configure the connection.')?></li>
            <li><?=$it('Instalación nativa registrada para la empresa, sitio autorizado y origen HTTPS canónico.','Native installation registered to the company, an authorized site and a canonical HTTPS origin.')?></li>
            <li><?=$it('Firma de instalación válida, permiso de lectura de Facturación y una guía aprobada para el sondeo funcional.','A valid installation signature, Billing read permission and an approved guide for the functional check.')?></li>
        </ul>
        <?php else:?>
        <ul>
            <li><?=$it('Plan API vigente y permiso de administración de Integraciones.','An active API plan and Integration administration permission.')?></li>
            <li><?=$it('Clave vigente de esta empresa, limitada a un canal habilitado y a las operaciones necesarias. Para probar la conexión incluye','A valid key for this company, restricted to an enabled channel and the scopes required. To test the connection, include')?> <code>health:read</code>.</li>
            <li><?=$it('Utiliza HTTPS, protege la credencial y aplica las restricciones de origen, IP y tasa de la clave.','Use HTTPS, protect the credential and apply the key’s origin, IP and rate restrictions.')?></li>
        </ul>
        <?php endif;?>
    </div>
    <div data-ic-content="documentation">
        <h3><?=$it('Documentación y configuración','Documentation and setup')?></h3>
        <?php if($planned):?>
        <p><?=$it('Todavía no hay endpoints ni instrucciones de configuración para esta integración.','There are no endpoints or setup instructions for this integration yet.')?></p>
        <?php else:?>
        <ol>
            <li><?=$native?$it('Usa el identificador de una instalación nativa autorizada para tu empresa.','Use the identifier of an authorized native installation for your company.'):$it('En la administración de API, selecciona una clave de tu empresa con los permisos necesarios.','In API administration, select a key for your company with the scopes you need.')?></li>
            <li><?=$it('Abre Configurar y guarda la conexión.','Select Configure and save the connection.')?></li>
            <li><?=$it('En Acciones, prueba la conexión y habilítala después de verificar la lectura.','Under Actions, test the connection. Enable it after verifying the functional read.')?></li>
        </ol>
        <?php if($native):?><p><code>POST v1/native/help</code> · <?=$it('Consulta y sondeo firmados de guías autorizadas.','Signed read and check for authorized guides.')?></p>
        <?php else:?>
        <ul class="ic-detail-list">
            <?php foreach($restCapabilities as $scope=>[$endpoint,$capability]):if(!isset($definedScopes[$scope]))continue;?>
            <li><div><code><?=$ih($endpoint)?></code><small><?=$capability?> · <code><?=$ih($scope)?></code></small></div></li>
            <?php endforeach;?>
        </ul>
        <?php endif;?>
        <?php endif;?>
        <a data-zynko-tone="info" href="?page=documentation#guia-integracion-<?=$ih($product)?>"><i class="fa-solid fa-book" aria-hidden="true"></i> <?=$it('Abrir la guía de integraciones','Open the integration guide')?></a>
    </div>
</template>
<?php endforeach;?>
<script defer src="assets/js/integration-catalog.js?v=<?=filemtime($root.'/public/assets/js/integration-catalog.js')?>"></script>
