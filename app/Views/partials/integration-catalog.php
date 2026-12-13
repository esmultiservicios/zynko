<?php
$catalogCopy=[
    'izzy_enterprise'=>[
        ['IZZY Empresarial','IZZY Empresarial'],
        ['Facturación, documentos y comunicación empresarial.','Billing, documents and business communication.'],
        'blue',
    ],
    'izzy_pos'=>[
        ['IZZY POS','IZZY POS'],
        ['Punto de venta, pedidos y notificaciones.','Point of sale, orders and notifications.'],
        'amber',
    ],
    'cami'=>[
        ['CAMI Clínico','CAMI Clinical'],
        ['Atenciones médicas, citas y comunicación con pacientes.','Clinical care, appointments and patient communication.'],
        'teal',
    ],
    'cami_lab'=>[
        ['CAMI Laboratorio','CAMI Laboratory'],
        ['Muestras, resultados y notificaciones de laboratorio.','Samples, results and laboratory notifications.'],
        'violet',
    ],
    'external'=>[
        ['API externa','External API'],
        ['Integración con sistemas de terceros mediante API REST.','Connect third-party systems through the REST API.'],
        'blue',
    ],
];
$connectionGroups=array_fill_keys(array_keys(IntegrationConnections::CATALOG),[]);
foreach($connections as $connection){
    if(isset($connectionGroups[$connection['product_code']]))$connectionGroups[$connection['product_code']][]=$connection;
}
$latestActivity=[];
foreach($history as $entry){
    $event=json_decode($entry['context_json']??'',true);
    $connectionId=(int)($event['connection_id']??0);
    if($connectionId>0)$latestActivity[$connectionId]??=$entry['created_at'];
}
$catalogStatuses=[];
foreach(IntegrationConnections::CATALOG as $product=>[,,$state]){
    $configured=array_filter($connectionGroups[$product],static fn($row)=>$row['status']!=='revoked');
    $catalogStatuses[$product]=match(true){
        $state==='future'=>['muted',$it('Planificada','Planned')],
        ($availability[$product]??1)!=1=>['danger',$it('Deshabilitada','Disabled')],
        $configured!==[]=>['info',$it('Configurada','Configured')],
        $state==='pilot'=>['info',$it('Piloto existente','Existing pilot')],
        default=>['success',$it('Disponible','Available')],
    };
}
?>
<label class="api-search-wrap ic-catalog-search">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search" data-ic-search placeholder="<?=$it('Buscar sistema o integración…','Search systems or integrations…')?>" aria-label="<?=$it('Buscar sistema o integración','Search systems or integrations')?>">
</label>
<div class="ic-catalog-list">
<?php foreach(IntegrationConnections::CATALOG as $product=>[,$icon,$state]):
    [$name,$description,$tone]=$catalogCopy[$product];
    [$badge,$status]=$catalogStatuses[$product];
    $enabled=($availability[$product]??1)==1;
?>
    <article class="ic-catalog-card" data-ic-card="<?=$product?>">
        <div class="ic-catalog-card-head">
            <span class="zynko-semantic-icon ic-product-icon" data-tone="<?=$tone?>"><i class="fa-solid <?=$ih($icon)?>" aria-hidden="true"></i></span>
            <div><h3><?=$it(...$name)?></h3><p><?=$it(...$description)?></p></div>
            <span class="ui-badge <?=$badge?>"><?=$status?></span>
        </div>
        <div class="ic-catalog-actions">
            <?php if($central&&$state!=='future'):?>
            <div class="user-action-wrap">
                <button type="button" class="user-action-toggle" aria-haspopup="menu" aria-expanded="false"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span><?=$it('Acciones','Actions')?></span><i class="fa-solid fa-chevron-down action-chevron" aria-hidden="true"></i></button>
                <div class="user-action-menu" role="menu">
                    <button type="button" role="menuitem" data-ic-command="catalog" data-product="<?=$product?>" data-enabled="<?=$enabled?'0':'1'?>">
                        <i class="fa-solid <?=$enabled?'fa-ban':'fa-circle-check'?>" aria-hidden="true"></i>
                        <span><b><?=$enabled?$it('Deshabilitar en catálogo','Disable in catalog'):$it('Habilitar en catálogo','Enable in catalog')?></b><small><?=$it('Cambia la disponibilidad de este producto.','Change availability for this product.')?></small></span>
                    </button>
                </div>
            </div>
            <?php endif;?>
            <button type="button" data-zynko-tone="info" data-open="integrationDetails" data-ic-details="<?=$product?>"><i class="fa-solid fa-eye" aria-hidden="true"></i> <?=$it('Ver detalles','View details')?><span class="sr-only"> · <?=$it(...$name)?></span></button>
            <?php if(!empty($canConfigure[$product])):?>
            <button type="button" data-zynko-tone="primary" data-ic-configure="<?=$product?>"><i class="fa-solid fa-gear" aria-hidden="true"></i> <?=$it('Configurar','Configure')?></button>
            <?php endif;?>
        </div>
    </article>
<?php endforeach;?>
</div>
<p class="empty-compact" role="status" data-ic-empty hidden><?=$it('No se encontraron integraciones.','No integrations found.')?></p>
<?php require __DIR__.'/integration-catalog-details.php';?>
