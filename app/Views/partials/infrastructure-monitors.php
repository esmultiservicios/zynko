<?php
if(!zynkoInfrastructureAllowed())return;
$mt=static fn(string $es,string $en):string=>zynkoLanguage()==='en'?$en:$es;
$mh=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$infra=new ZynkoInfrastructureMonitor(appDb(),envConfig(zynkoEnvFile($root)),$tid,$root);
$monitors=$model=$history=$catalog=$counts=$notifications=[];
$ready=true;
$tabs=['summary'=>$mt('Resumen','Overview'),'monitors'=>$mt('Monitores','Monitors'),'status'=>$mt('Estado de servicios','Service status'),
       'incidents'=>$mt('Incidencias','Incidents'),'history'=>$mt('Historial','History'),
       'notifications'=>$mt('Notificaciones','Notifications'),'config'=>$mt('Configuración','Settings')];
$tabIcons=['summary'=>'fa-chart-pie','monitors'=>'fa-server','status'=>'fa-wave-square',
    'incidents'=>'fa-clipboard-list','history'=>'fa-clock-rotate-left','notifications'=>'fa-bell','config'=>'fa-gear'];
$editorTabs=[
    'general'=>['fa-sliders',$mt('General','General'),'primary'],
    'check'=>['fa-heart-pulse',$mt('Comprobación','Check'),'info'],
    'alerts'=>['fa-bell',$mt('Alertas','Alerts'),'warning'],
    'advanced'=>['fa-gear',$mt('Avanzado','Advanced'),'advanced'],
];
$tab=$incidentView?'incidents':(is_string($_GET['monitor_tab']??null)?$_GET['monitor_tab']:'summary');
if(!isset($tabs[$tab]))$tab='summary';
$url=static fn(string $pane,array $params=[]):string=>'?'.http_build_query(['page'=>'incidents','monitor_tab'=>$pane]+$params).'#infrastructure-monitors';
$monitorPage=max(1,min(10000,(int)($_GET['monitor_page']??1)));
$state=is_string($_GET['monitor_state']??null)?$_GET['monitor_state']:'';
$search=is_string($_GET['monitor_search']??null)?mb_substr(trim($_GET['monitor_search']),0,80):'';
$monitorEdit=max(0,(int)($_GET['monitor_edit']??0));
$monitorHistory=max(0,(int)($_GET['monitor_history']??0));
$mailSearch=is_string($_GET['mail_search']??null)?mb_substr(trim($_GET['mail_search']),0,100):'';
$mailStatus=is_string($_GET['mail_status']??null)?$_GET['mail_status']:'';
$mailPage=max(1,min(10000,(int)($_GET['mail_page']??1)));
$monitorCatalog=max(0,(int)($_GET['monitor_catalog']??0));
$dimensions=zynkoMonitorDimensions($_GET);
$dimensionGroups=[];
$catalogInfo=[
    'product'=>[$mt('Productos','Products'),$mt('Administra los productos y plataformas que deseas monitorear.','Manage the products and platforms you monitor.'),'fa-layer-group','teal',
        $mt('Nuevo producto','New product'),$mt('Editar producto','Edit product'),$mt('Detalle del producto','Product details'),
        $mt('Aún no hay productos','No products yet'),$mt('Registra un producto para organizar los servicios que deseas monitorear.','Register a product to organize your monitored services.')],
    'category'=>[$mt('Categorías','Categories'),$mt('Organiza y clasifica tus servicios monitoreados.','Organize and classify your monitored services.'),'fa-tag','blue',
        $mt('Nueva categoría','New category'),$mt('Editar categoría','Edit category'),$mt('Detalle de la categoría','Category details'),
        $mt('Aún no hay categorías','No categories yet'),$mt('Crea categorías para organizar tus monitores.','Create categories to organize your monitors.')],
    'group'=>[$mt('Grupos de notificación','Notification groups'),$mt('Organiza los destinatarios y responsables de las alertas.','Manage alert recipients and contacts.'),'fa-user-group','purple',
        $mt('Nuevo grupo','New group'),$mt('Editar grupo','Edit group'),$mt('Detalle del grupo','Group details'),
        $mt('Aún no hay grupos','No groups yet'),$mt('Crea grupos para recibir alertas de tus servicios.','Create groups to receive alerts for your services.')],
];
$catalogQueries=$catalogPages=$catalogPeople=[];
foreach($catalogInfo as $kind=>$info){
    $key='catalog_q_'.$kind;
    $catalogQueries[$key]=is_string($_GET[$key]??null)?mb_substr(trim($_GET[$key]),0,80):'';
    $key='catalog_p_'.$kind;
    $catalogQueries[$key]=max(1,min(10000,(int)($_GET[$key]??1)));
}
$limit=$tab==='summary'?8:20;
try{
    $targets=$infra->targets();
    $catalog=$infra->catalogs();
    foreach(array_keys($dimensions) as $kind)$dimensionGroups[$kind]=$infra->dimensionSummary($kind);
    $catalogPeople=$infra->catalogUsers();
    if($tab==='config'){
        foreach($catalogInfo as $kind=>$info){
            $catalogPages[$kind]=$infra->catalogPage($kind,$catalogQueries['catalog_q_'.$kind],$catalogQueries['catalog_p_'.$kind]);
        }
    }
    if(in_array($tab,['summary','monitors','status'],true)&&!$monitorHistory){
        $monitorTotal=$infra->countFiltered($state,$search,$monitorCatalog,$dimensions);
        $monitorPages=max(1,(int)ceil($monitorTotal/$limit));
        $monitorPage=min($monitorPage,$monitorPages);
        $monitors=$infra->list($monitorPage,$state,$search,$limit,$monitorCatalog,$dimensions);
        if($tab==='summary'){
            $counts=$infra->counts();
            $activeIncidentCount=array_sum($center->counts(['state'=>'active']));
            $availability=$infra->availability();
            $productSummary=$infra->productSummary();
            $hourlyAvailability=$infra->hourlyAvailability();
            $internalServices=(new ZynkoServiceMonitor(appDb(),$root,envConfig(zynkoEnvFile($root)),$tid))->currentStates();
        }
    }
    if($tab==='notifications')$notifications=$infra->notificationHistoryPage($mailSearch,$mailStatus,$mailPage);
    if($monitorEdit)$model=$infra->get($monitorEdit);
    if($tab==='history'&&!$monitorHistory)$historyFeed=$infra->historyPage((int)($_GET['history_page']??1));
    if($monitorHistory){
        $historyMonitor=$infra->get($monitorHistory);
        $history=$infra->history($monitorHistory);
    }
}catch(Throwable $error){
    $ready=false;
    error_log('ZYNKO monitoring view: '.get_class($error));
}
$feedback=$_SESSION['zynko_monitor_feedback']??null;
unset($_SESSION['zynko_monitor_feedback']);
$monitorStatus=[
    'up'=>$mt('Operativo','Operational'),'degraded'=>$mt('Degradado','Degraded'),'down'=>$mt('Fuera de servicio','Down'),
    'pending'=>$mt('Pendiente de configurar','Pending configuration'),'inactive'=>$mt('Inactivo','Inactive'),
    'unknown'=>$mt('Desconocido','Unknown'),'maintenance'=>$mt('En mantenimiento','Maintenance'),
];
$types=[
    'http'=>'HTTP / HTTPS','https'=>'HTTPS','rest'=>'API REST','tcp'=>'TCP','dns'=>'DNS','tls'=>'SSL / TLS',
    'websocket'=>'WebSocket','heartbeat'=>'Heartbeat','icmp'=>'ICMP / Ping','ssh'=>'SSH','ftp'=>'FTP','ftps'=>'FTPS · TLS',
    'ftps_explicit'=>$mt('FTPS · TLS explícito','FTPS · Explicit TLS'),'sftp'=>'SFTP','smtp'=>'SMTP','smtp_starttls'=>'SMTP · STARTTLS',
    'smtps'=>'SMTP · TLS','imap'=>'IMAP','imaps'=>'IMAP · TLS','pop3'=>'POP3','pop3s'=>'POP3 · TLS',
    'mysql'=>'MySQL / MariaDB','sqlserver'=>'SQL Server','redis'=>'Redis',
];
$protocolChecks=[...array_keys(InfrastructureProtocolProbe::PORTS),'sftp'];
$checkDetail=static function(string $reason)use($mt,$types,$protocolChecks):string{
    if(preg_match('/^http_(\d{3})$/D',$reason,$match))return 'HTTP '.$match[1];
    if(str_ends_with($reason,'_verified')&&in_array($type=substr($reason,0,-9),$protocolChecks,true)){
        return sprintf($type==='sftp'
            ?$mt('Acceso de lectura SFTP verificado.','Read-only SFTP access verified.')
            :$mt('El protocolo %s respondió correctamente.','The %s protocol responded correctly.'),$types[$type]);
    }
    return match($reason){
        'timeout'=>$mt('El destino excedió el tiempo límite. Revisa carga y conectividad.','The target timed out. Check load and connectivity.'),
        'latency'=>$mt('La respuesta superó el umbral de latencia.','Response exceeded the latency threshold.'),
        'dns','dns_or_destination_not_global'=>$mt('DNS no resolvió una dirección permitida. Revisa el nombre y sus registros.','DNS did not resolve to an approved address. Check the hostname and its records.'),
        'tls','tls_expired','tls_unverified','tls_expiring'=>$mt('Revisa vigencia, nombre y cadena del certificado TLS.','Check the TLS certificate expiration, name, and chain.'),
        'tcp_unreachable'=>$mt('No se alcanzó el puerto autorizado. Revisa servicio y firewall.','The approved port is unreachable. Check the service and firewall.'),
        'protocol_unexpected'=>$mt('La respuesta no coincide con el protocolo configurado. Revisa el destino, puerto y modo TLS.','The response did not match the configured protocol. Check the target, port, and TLS mode.'),
        'protocol_auth_required'=>$mt('El servicio respondió y requiere autenticación para comprobarse.','The service responded and requires authentication for verification.'),
        'sftp_dependency'=>$mt('El servidor requiere cURL con soporte SFTP y verificación known_hosts.','The server needs cURL with SFTP and known_hosts verification.'),
        'sftp_configuration'=>$mt('Revisa el archivo known_hosts y la credencial protegida en la configuración externa.','Check the known_hosts file and protected credential in external configuration.'),
        'sftp_host_key'=>$mt('La clave del servidor no coincide con known_hosts. Verifica la identidad del destino.','The server key did not match known_hosts. Verify the target identity.'),
        'heartbeat_missing'=>$mt('Agente sin comunicación reciente. Revisa su tarea, firma y reloj.','The agent has not reported recently. Check its task, signature, and clock.'),
        'heartbeat_fresh'=>$mt('Reporte firmado vigente.','A current signed report was received.'),
        'icmp_verified'=>$mt('El agente confirmó una respuesta ICMP.','The agent confirmed an ICMP response.'),
        'icmp_unreachable'=>$mt('El destino configurado no respondió al agente por ICMP.','The configured target did not respond to the agent over ICMP.'),
        'missing_auth'=>$mt('Falta el token autorizado en la configuración privada.','The approved token is missing from private configuration.'),
        'metric_missing'=>$mt('El agente no reportó esta métrica. Revisa su configuración.','The agent did not report this metric. Check its configuration.'),
        'metric_threshold'=>$mt('La métrica superó el umbral configurado.','The metric exceeded its configured threshold.'),
        'target_unconfigured','invalid_target'=>$mt('Revisa el destino en la configuración externa.','Review the target in external configuration.'),
        'content_mismatch'=>$mt('La respuesta difiere del contenido esperado.','The response did not match the expected content.'),
        'maintenance'=>$mt('Comprobación pospuesta por mantenimiento.','Check deferred for maintenance.'),
        'ws_authenticated'=>$mt('Handshake WebSocket autenticado.','Authenticated WebSocket handshake.'),
        'ws_auth_required'=>$mt('El servicio exige autenticación. Revisa el destino y su política.','The service requires authentication. Check the target and its policy.'),
        'dns_resolved'=>$mt('Resolución DNS confirmada.','DNS resolution verified.'),
        'tls_verified'=>$mt('Certificado y nombre TLS verificados.','TLS certificate and name verified.'),
        'tcp_verified'=>$mt('Conexión TCP verificada.','TCP connection verified.'),
        default=>$reason!==''?$reason:$mt('Sin comprobación','Unchecked'),
    };
};
$move=static fn(int $p):string=>$url($tab,['monitor_page'=>$p,'monitor_state'=>$state,'monitor_search'=>$search,'monitor_catalog'=>$monitorCatalog]+$dimensions);
$errors=[
 'monitor_csrf_expired'=>$mt('La sesión del formulario venció. Actualiza la página e inténtalo nuevamente.','The form session expired. Reload the page and try again.'),
 'monitor_product_service_required'=>$mt('Indica el producto y servicio.','Enter the product and service.'),
 'monitor_maintenance_date'=>$mt('Indica una fecha UTC válida.','Enter a valid UTC date.'),
 'monitor_content_requires_get'=>$mt('La comprobación de contenido requiere GET.','Use GET to check response content.'),
 'invalid_target'=>$mt('Revisa el tipo y formato del destino. La URL debe estar libre de credenciales o parámetros.','Check the target type and format. Use a URL without credentials or query parameters.'),
 'target_not_authorized'=>$mt('El host debe estar autorizado en la configuración externa.','The host must be approved in external configuration.'),
 'invalid_recipients'=>$mt('Indica hasta cinco direcciones de correo válidas.','Enter up to five valid email addresses.'),
 'catalog_duplicate'=>$mt('Este nombre ya está registrado en el catálogo, incluidos sus registros archivados.','This name already exists in the catalog, including archived entries.'),
 'invalid_catalog_fields'=>$mt('Escribe un nombre de hasta 100 caracteres y una descripción de hasta 500.','Enter a name of up to 100 characters and a description of up to 500.'),
 'catalog_busy'=>$mt('El catálogo se está actualizando. Vuelve a intentar.','The catalog is being updated. Try again.'),
 'catalog_disabled'=>$mt('Selecciona una entrada activa del catálogo.','Select an active catalog entry.'),
 'invalid_catalog_users'=>$mt('Elige integrantes activos de esta empresa con correo válido.','Choose active members of this company with a valid email address.'),
 'invalid_group_test_recipient'=>$mt('El destinatario debe pertenecer a un grupo activo.','The recipient must belong to an active group.'),
 'invalid_catalog'=>$mt('El registro del catálogo no está disponible.','The catalog entry is unavailable.'),
 'invalid_escalation_group'=>$mt('Selecciona un grupo de notificación para el escalamiento.','Select a notification group for escalation.'),
 'incident_alerts_disabled'=>$mt('Activa los avisos por correo y la creación de incidencias para usar recordatorios o escalamiento.','Enable email alerts and incident creation to use reminders or escalation.'),
 'catalog_has_history'=>$mt('El registro tiene monitores asociados o historial. Conserva ese vínculo o archiva el registro cuando corresponda.','The entry has associated monitors or history. Keep the association or archive the entry when appropriate.'),
 'catalog_in_use'=>$mt('Quita la referencia de los monitores antes de archivar.','Remove monitor references before archiving.'),
 'invalid_owner'=>$mt('Selecciona un integrante activo de esta empresa.','Select an active member of this company.'),
 'monitor_busy'=>$mt('Hay otra comprobación en curso.','Another check is running.'),
 'monitor_incident_active'=>$mt('Resuelve la incidencia técnica activa antes de archivar el monitor.','Resolve the open technical incident before archiving this monitor.'),
 'monitor_disabled'=>$mt('Activa el monitor antes de comprobarlo.','Enable the monitor before checking it.'),
 'monitor_maintenance'=>$mt('Las comprobaciones están suspendidas durante el mantenimiento.','Checks are suspended during maintenance.'),
 'mail_rate'=>$mt('Espera 30 segundos para enviar otra prueba.','Wait 30 seconds to send another test.'),
 'mail_failed'=>$mt('El proveedor rechazó la prueba. Consulta el historial de correo.','The provider rejected the test. Check the email history.'),
];
$protocolGroups=[
    $mt('Web y APIs','Web and APIs')=>['http','https','rest','websocket'],
    $mt('Redes y seguridad','Networks and security')=>['tcp','dns','tls'],
    $mt('Acceso y transferencia','Access and file transfer')=>['ssh','ftp','ftps','ftps_explicit','sftp'],
    $mt('Correo electrónico','Email')=>['smtp','smtp_starttls','smtps','imap','imaps','pop3','pop3s'],
    $mt('Bases de datos','Databases')=>['mysql','sqlserver','redis'],
    $mt('Agentes y recursos','Agents and resources')=>['heartbeat','icmp'],
];
$protocolIcons=[
    'http'=>['fa-globe','blue'],'https'=>['fa-shield-halved','teal'],'rest'=>['fa-code','purple'],
    'websocket'=>['fa-bolt','gold'],'tcp'=>['fa-network-wired','sky'],'dns'=>['fa-sitemap','blue'],'tls'=>['fa-lock','teal'],
    'ssh'=>['fa-terminal','purple'],'ftp'=>['fa-folder-open','gold'],'ftps'=>['fa-lock','teal'],
    'ftps_explicit'=>['fa-lock','teal'],'sftp'=>['fa-file-shield','blue'],
    'smtp'=>['fa-envelope','purple'],'smtp_starttls'=>['fa-envelope','teal'],'smtps'=>['fa-envelope','teal'],
    'imap'=>['fa-inbox','blue'],'imaps'=>['fa-inbox','teal'],'pop3'=>['fa-inbox','blue'],'pop3s'=>['fa-inbox','teal'],
    'mysql'=>['fa-database','blue'],'sqlserver'=>['fa-database','blue'],'redis'=>['fa-database','purple'],
    'heartbeat'=>['fa-heart-pulse','teal'],'icmp'=>['fa-network-wired','sky'],
];
$customProtocolGroups=array_slice($protocolGroups,0,2,true);
$approvedTargets=[];
foreach($targets as $key=>$target){
    $approvedTargets[ZynkoInfrastructureMonitor::targetType($target)][$key]=$target;
}
$storedTarget=json_decode((string)($model['target_config']??''),true)?:[];
$incidentAlerts=json_decode((string)($model['incident_alerts']??''),true)?:[];
?>
<section class="panel spaced infra-premium" id="infrastructure-monitors">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-solid fa-heart-pulse"></i></span>
        <div>
            <h1><?=$mt('Centro de incidencias y monitoreo','Incidents and monitoring')?></h1>
            <small><?=$mt('Supervisión operativa de productos y servicios.','Operational monitoring for products and services.')?></small>
        </div>
        <div class="infra-monitor-header-actions">
            <?php if($manager&&$incidentView):?>
                <a class="primary" href="?page=incidents&amp;new=1"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=zynkoUiText('Nueva incidencia')?></a>
            <?php endif?>
            <?php if($ready&&!$monitorEdit):?>
                <button type="button" class="primary" data-open="monitorEditor"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$mt('Nuevo monitor','New monitor')?></button>
            <?php endif?>
        </div>
    </div>
    <nav class="infra-monitor-nav" aria-label="<?=$mt('Centro de monitoreo','Monitoring center')?>">
        <?php foreach($tabs as $key=>$label):?><a class="infra-monitor-tab" data-infra-tab="<?=$key?>" href="<?=$mh($url($key))?>" <?=$tab===$key?'aria-current="page"':''?>><i class="fa-solid <?=$tabIcons[$key]?>" aria-hidden="true"></i> <?=$mh($label)?></a><?php endforeach?>
    </nav>
    <?php if($feedback):?>
        <?php $message=empty($feedback['ok'])?($errors[$feedback['code']??'']??$mt('No se pudo completar la operación. Revisa los campos.','The action failed. Review the fields.')):match($feedback['action']??''){
            'monitor_test','monitor_run'=>$checkDetail((string)$feedback['result']['reason']).' · '.(int)$feedback['result']['response_ms'].' ms',
            'monitor_institutional_initialize'=>sprintf($mt('Servicios pendientes agregados: %d','Pending services added: %d'),(int)$feedback['result']['created']),
            'monitor_email_test','monitor_catalog_email_test'=>$mt('El proveedor aceptó el correo de prueba.','The provider accepted the test email.'),
            default=>$mt('Cambio registrado.','Change saved.'),
        };?>
        <div class="notice" role="status"><?=$mh($message)?></div>
    <?php endif?>
    <?php if(!$ready):?>
        <p><?=$mt('Comprueba el SQL consolidado y el registro PHP.','Check the consolidated SQL and the PHP log.')?></p>
    <?php endif?>
    <?php if($ready&&in_array($tab,['summary','status','monitors'],true)&&!$monitorHistory):?>
    <?php if($tab==='summary'):
        $kpis=[
            ['blue','fa-server',array_sum($counts),$mt('Monitores','Monitors'),$mt('Servicios registrados','Registered services'),$url('monitors')],
            ['teal','fa-circle-check',$counts['up']??0,$monitorStatus['up'],$mt('Funcionan correctamente','Working as expected'),$url('monitors',['monitor_state'=>'up'])],
            ['amber','fa-triangle-exclamation',$counts['degraded']??0,$monitorStatus['degraded'],$mt('Rendimiento reducido','Reduced performance'),$url('monitors',['monitor_state'=>'degraded'])],
            ['red','fa-circle-exclamation',$counts['down']??0,$monitorStatus['down'],$mt('Requieren atención','Need attention'),$url('monitors',['monitor_state'=>'down'])],
            ['blue','fa-screwdriver-wrench',$counts['maintenance']??0,$monitorStatus['maintenance'],$mt('Mantenimiento programado','Scheduled maintenance'),$url('monitors',['monitor_state'=>'maintenance'])],
            ['teal','fa-chart-line',$availability===null?'—':number_format($availability,1,zynkoLanguage()==='en'?'.':',','').'%',
                $mt('Disponibilidad','Availability'),$mt('Últimos 30 días','Last 30 days'),$url('history')],
            ['gray','fa-power-off',$counts['inactive']??0,$monitorStatus['inactive'],$mt('Monitoreo deshabilitado','Monitoring disabled'),$url('monitors',['monitor_state'=>'inactive'])],
            ['purple','fa-circle-question',$counts['pending']??0,$monitorStatus['pending'],$mt('Falta configurar el destino','Target needs configuration'),$url('monitors',['monitor_state'=>'pending'])],
            ['red','fa-clipboard-list',$activeIncidentCount,$mt('Incidencias activas','Active incidents'),$mt('Incidencias abiertas','Open incidents'),$url('incidents',['state'=>'active'])],

        ];
    ?><div class="infra-kpi-layout"><div class="infra-monitor-kpis infra-overview-kpis">
        <?php foreach($kpis as [$tone,$icon,$value,$label,$description,$destination]):?>
            <a class="infra-kpi-<?=$tone?>" href="<?=$mh($destination)?>">
                <span class="infra-kpi-icon"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i></span>
                <i class="fa-solid fa-arrow-up-right-from-square infra-kpi-arrow" aria-hidden="true"></i>
                <b><?=$mh($value)?></b><strong><?=$mh($label)?></strong><small><?=$mh($description)?></small>
            </a>
        <?php endforeach?>
    </div></div>
    <?php if(!empty($productSummary)):?>
    <h3><?=$mt('Estado por producto','Status by product')?></h3>
    <div class="infra-monitor-kpis infra-product-summary">
      <?php foreach($productSummary as $product):?>
      <a class="infra-kpi-teal" href="<?=$mh($url('status',['monitor_search'=>$product['product']]))?>">
        <strong><?=$mh($product['product'])?></strong>
        <b><?=(int)$product['operational']?>/<?=(int)$product['total']?></b>
        <small><?=$mt('Servicios operativos','Operational services')?></small>
      </a>
      <?php endforeach?>
    </div>
    <section class="infra-availability">
      <h3><?=$mt('Disponibilidad institucional','Institutional availability')?> <small><?=$mt('Últimas 24 horas UTC','Last 24 hours UTC')?></small></h3>
      <?php foreach($productSummary as $product):?>
      <div class="infra-availability-row">
        <b><?=$mh($product['product'])?></b>
        <div class="infra-availability-slots">
          <?php for($slot=23;$slot>=0;--$slot):
            $hour=gmdate('Y-m-d H:00:00',time()-$slot*3600);
            $sample=$hourlyAvailability[$product['product']][$hour]??null;
            $tone=!$sample?'none':((int)$sample['down_samples']>0?'down':((int)$sample['degraded_samples']>0?'degraded':'up'));
            $labels=['none'=>$mt('Sin muestras','No samples'),'up'=>$mt('Operativo','Operational'),'degraded'=>$mt('Degradado','Degraded'),'down'=>$mt('Fuera de servicio','Down')];
          ?>
            <span role="img" class="infra-availability-<?=$tone?>" title="<?=$mh($hour)?> UTC · <?=$labels[$tone]?>" aria-label="<?=$mh($hour)?> UTC · <?=$labels[$tone]?>"></span>
          <?php endfor?>
        </div>
      </div>
      <?php endforeach?>
      <small><?=$mt('Cada bloque representa una hora con resultados registrados. Gris indica ausencia de muestras.','Each block represents an hour with recorded results. Gray indicates missing samples.')?></small>
    </section>
    <?php endif?>
    <?php endif?>
    <?php if($tab==='summary'&&!empty($internalServices)):?>
      <section class="infra-section-card">
        <h3><?=$mt('Servicios internos','Internal services')?></h3>
        <div class="infra-summary-tiles">
        <?php foreach($internalServices as $service):
          $stateIcon=match($service['current_status']){'up'=>'fa-circle-check','down'=>'fa-circle-exclamation','degraded'=>'fa-triangle-exclamation',default=>'fa-circle-question'};
        ?>
          <article class="infra-summary-tile" data-infra-state="<?=$mh($service['current_status'])?>">
            <h4><i class="fa-solid <?=$stateIcon?>" aria-hidden="true"></i> <?=$mh($service['service_name'])?></h4>
            <strong><?=$mh($monitorStatus[$service['current_status']]??$service['current_status'])?></strong>
            <small><?=$mh($service['last_checked_at']??'—')?></small>
          </article>
        <?php endforeach?>
        </div>
      </section>
    <?php endif?>
    <?php if($tab==='summary'):foreach(['server'=>['Servidor','Server'],'environment'=>['Ambiente','Environment']] as $kind=>[$es,$en]):?>
      <section class="infra-section-card">
      <h3><i class="fa-solid <?=$kind==='server'?'fa-server':'fa-layer-group'?>" aria-hidden="true"></i> <?=$mt($es,$en)?></h3>
      <?php if(empty($dimensionGroups[$kind])):?><small><?=$mt('Sin clasificación registrada.','No classification recorded.')?></small><?php else:?>
      <div class="infra-monitor-kpis infra-product-summary">
        <?php foreach($dimensionGroups[$kind] as $group):?>
        <a class="infra-kpi-teal" href="<?=$mh($url('status',[$kind=>$group['label']]))?>">
          <strong><?=$mh($group['label'])?></strong><b><?=(int)$group['operational']?>/<?=(int)$group['total']?></b>
        </a>
        <?php endforeach?>
      </div>
      <?php endif?>
    </section>
    <?php endforeach;endif?>
    <section class="infra-results-panel">
    <div class="infra-monitor-list-head">
    <h3 class="infra-monitor-list-title"><?=$mt('Estado de servicios','Service status')?></h3>
    <form class="infra-monitor-filters" method="get" action="./#infrastructure-monitors">
        <input type="hidden" name="page" value="incidents"><input type="hidden" name="monitor_tab" value="<?=$mh($tab)?>">
        <div class="zynko-section-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input name="monitor_search" maxlength="80" type="search" aria-label="<?=$mt('Buscar servicio','Find service')?>" placeholder="<?=$mt('Buscar servicio, producto, URL o etiqueta…','Find service, product, URL or tag…')?>" value="<?=$mh($search)?>">
        </div>
        <details class="infra-filter-options" <?=($state!==''||$monitorCatalog||array_filter($dimensions))?'open':''?>>
          <summary class="infra-filter-trigger"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=$mt('Filtros','Filters')?> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
          <div class="infra-filter-grid">
        <select class="select2" name="monitor_catalog" aria-label="<?=$mt('Producto o categoría','Product or category')?>">
          <option value="0"><?=$mt('Todos los productos y categorías','All products and categories')?></option>
          <?php foreach(['product','category'] as $kind):?>
            <optgroup label="<?=$kind==='product'?$mt('Productos','Products'):$mt('Categorías','Categories')?>">
              <?php foreach($catalog[$kind]??[] as $entry):?>
                <option value="<?=(int)$entry['id']?>" <?=(int)$entry['id']===$monitorCatalog?'selected':''?>><?=$mh($entry['name'])?></option>
              <?php endforeach?>
            </optgroup>
          <?php endforeach?>
        </select>
        <select class="select2" name="monitor_state" aria-label="<?=$mt('Estado','Status')?>">
            <option value=""><?=$mt('Todos los estados','All statuses')?></option>
            <?php foreach($monitorStatus as $k=>$label):?><option value="<?=$k?>" <?=$state===$k?'selected':''?>><?=$mh($label)?></option><?php endforeach?>
        </select>
        <?php foreach(['server'=>['Servidor','Server'],'environment'=>['Ambiente','Environment']] as $kind=>[$es,$en]):?>
        <select class="select2" name="<?=$kind?>" aria-label="<?=$mt($es,$en)?>">
          <option value=""><?=$mt('Todos','All')?> · <?=$mt($es,$en)?></option>
          <?php foreach($dimensionGroups[$kind]??[] as $group):?>
            <option value="<?=$mh($group['label'])?>" <?=$dimensions[$kind]===$group['label']?'selected':''?>><?=$mh($group['label'])?></option>
          <?php endforeach?>
        </select>
        <?php endforeach?>
          </div>
        </details>
        <button class="primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> <?=$mt('Aplicar filtros','Apply filters')?></button>
        <?php if($state!==''||$search!==''||$monitorCatalog||array_filter($dimensions)):?>
            <a class="infra-monitor-tab" href="<?=$mh($url($tab))?>"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=$mt('Limpiar','Clear')?></a>
        <?php endif?>
    </form></div>
    <div class="infra-monitor-data<?=$monitors?'':' infra-monitor-data-empty'?>" <?=$monitors?'tabindex="0"':''?> role="region" aria-label="<?=$mt('Estado de servicios','Service status')?>">
    <?php if(!$monitors):?>
        <div class="infra-monitor-empty">
            <span class="premium-card-head-icon"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></span>
            <b><?=$mt('No hay monitores para mostrar','No monitors to display')?></b>
            <p><?=$state!==''||$search!==''||$monitorCatalog||array_filter($dimensions)?$mt('Revisa los filtros de búsqueda.','Review your search filters.'):$mt('Configura un monitor para comenzar a supervisar tus servicios.','Set up a monitor to start monitoring your services.')?></p>
            <?php if(!$monitorEdit&&$state===''&&$search===''&&!$monitorCatalog&&!array_filter($dimensions)):?>
                <button type="button" class="primary" data-open="monitorEditor"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$mt('Nuevo monitor','New monitor')?></button>
            <?php endif?>
        </div>
    <?php else:?>
    <div class="infra-monitor-list" data-compact="<?=$tab==='summary'?'1':'0'?>">
    <?php foreach(array_slice($monitors,0,$limit) as $monitor):
        $id=(int)$monitor['id'];
        $visibleState=empty($monitor['enabled'])?'inactive':(!empty($monitor['maintenance_until'])&&$monitor['maintenance_until']>gmdate('Y-m-d H:i:s')?'maintenance':$monitor['state']);
        try{$target=$infra->targetFor($monitor);}catch(DomainException $error){$target=null;}
    ?>
        <article class="infra-monitor-row">
            <div class="infra-monitor-name"><h3><?=$mh($monitor['product'].' · '.$monitor['label'])?></h3><small><?=$mh($monitor['category_name']??'')?></small></div>
                <span class="status-badge <?=$visibleState==='up'?'connected':'warning'?>"><?=$mh($monitorStatus[$visibleState]??$visibleState)?></span>
            <p class="infra-monitor-response"><?=$mh($checkDetail((string)($monitor['reason']??'')))?><?php if(isset($monitor['response_ms'])):?> · <?=(int)$monitor['response_ms']?> ms<?php endif?></p>
            <?php if($tab!=='summary'):?><div class="infra-monitor-detail"><small><?=$mh($types[ZynkoInfrastructureMonitor::targetType($target)]??'—')?> · <?=$mh($monitor['owner_name']??'—')?> · <?=$mh(zynkoUiText(IncidentCenter::SEVERITIES[$monitor['severity']]))?></small>
            <small><?=$mt('Última','Last')?> <?=$mh($monitor['checked_at']??'—')?> · <?=$mt('Próxima','Next')?> <?=$mh($monitor['next_check_at'])?> UTC</small>
            <small><?=$mt('Disponibilidad por muestras','Sample availability')?> <?=$monitor['availability']===null?'—':$mh($monitor['availability']).'%'?></small></div><?php endif?>
            <div class="user-action-wrap">
              <button type="button" class="soft user-action-toggle" aria-expanded="false"><i class="fa-solid fa-list-check"></i> <?=$mt('Acciones','Actions')?> <i class="fa-solid fa-chevron-down action-chevron"></i></button>
              <div class="user-action-menu">
                <?php foreach([
                  [$url('history',['monitor_history'=>$id]),'fa-eye',$mt('Detalle e historial','Details and history')],
                  [$url('monitors',['monitor_edit'=>$id]),'fa-pen',$mt('Editar','Edit')],
                  [$url('monitors',['monitor_edit'=>$id,'editor_section'=>'alerts']),'fa-bell',$mt('Configurar alertas','Configure alerts')],
                  [$url('monitors',['monitor_edit'=>$id,'editor_section'=>'advanced']),'fa-calendar',$mt('Programar mantenimiento','Schedule maintenance')],
                ] as [$link,$icon,$title]):?><button type="button" data-monitor-link="<?=$mh($link)?>"><i class="fa-solid <?=$icon?>"></i><span><b><?=$mh($title)?></b></span></button><?php endforeach?>
                <button type="submit" form="monitorRow<?=$id?>" name="action" value="monitor_run" <?=in_array($visibleState,['inactive','maintenance'],true)?'disabled':''?>><i class="fa-solid fa-rotate"></i><span><b><?=$mt('Comprobar ahora','Check now')?></b></span></button>
                <button type="submit" form="monitorRow<?=$id?>" name="action" value="monitor_toggle"><i class="fa-solid fa-power-off"></i><span><b><?=$visibleState==='inactive'?$mt('Activar','Enable'):$mt('Desactivar','Disable')?></b></span></button>
              </div>
            </div>
            <form hidden id="monitorRow<?=$id?>" method="post" action="?page=incidents"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="monitor_id" value="<?=$id?>"></form>
        </article>
    <?php endforeach?>
    </div>
    <?php endif?>
    </div>
    <footer class="infra-monitor-list-foot">
        <small><?=$monitorTotal?sprintf($mt('%d–%d de %d monitores','%d–%d of %d monitors'),($monitorPage-1)*$limit+1,min($monitorPage*$limit,$monitorTotal),$monitorTotal):$mt('0 monitores','0 monitors')?></small>
        <?php if($monitorPages>1):?>
            <nav class="zynko-modal-pagination" aria-label="<?=$mt('Páginas de monitores','Monitor pages')?>">
                <?php if($monitorPage>1):?><a class="soft" href="<?=$mh($move($monitorPage-1))?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> <?=$mt('Anterior','Previous')?></a><?php endif?>
                <span aria-current="page"><?=$monitorPage?> / <?=$monitorPages?></span>
                <?php if($monitorPage<$monitorPages):?><a class="soft" href="<?=$mh($move($monitorPage+1))?>"><?=$mt('Siguiente','Next')?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif?>
            </nav>
        <?php endif?>
        <div class="infra-monitor-exports">
          <?php foreach(['excel'=>'Excel','pdf'=>'PDF'] as $format=>$label):?>
          <a class="primary infra-export-<?=$format?>" href="<?=$mh($url($tab,['monitor_export'=>$format,'monitor_state'=>$state,'monitor_search'=>$search,'monitor_catalog'=>$monitorCatalog]+$dimensions))?>"><i class="fa-solid fa-file-<?=$format?>" aria-hidden="true"></i> <?=$label?></a>
          <?php endforeach?>
        </div>
    </footer>
    </section>
    <?php elseif($ready&&$tab==='history'&&!$monitorHistory):?>
        <section class="infra-results-panel">
          <h3><?=$mt('Comprobaciones registradas','Recorded checks')?></h3>
          <?php if(!$historyFeed['rows']):?>
            <div class="infra-empty-fill"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><b><?=$mt('Sin comprobaciones registradas','No recorded checks')?></b></div>
          <?php else:?>
            <ul class="system-log-list infra-history-list">
              <?php foreach($historyFeed['rows'] as $entry):?>
              <li>
                <?php if(empty($entry['retired_at'])):?>
                <a href="<?=$mh($url('history',['monitor_history'=>(int)$entry['monitor_id']]))?>"><?=$mh($entry['product'].' · '.$entry['label'])?></a>
                <?php else:?><strong><?=$mh($entry['product'].' · '.$entry['label'])?></strong><?php endif?>
                <span><?=$mh($monitorStatus[$entry['state']]??$entry['state'])?> · <?=intval($entry['response_ms'])?> ms</span>
                <small><?=$mh($entry['checked_at'])?> UTC · <?=$mh($checkDetail($entry['reason']))?></small>
              </li>
              <?php endforeach?>
            </ul>
          <?php endif?>
          <footer class="infra-monitor-list-foot">
            <small><?=$historyFeed['total']?> <?=$mt('comprobaciones','checks')?></small>
            <?php if($historyFeed['pages']>1):?>
            <nav class="zynko-modal-pagination" aria-label="<?=$mt('Páginas de historial','History pages')?>">
              <?php if($historyFeed['page']>1):?><a class="soft" href="<?=$mh($url('history',['history_page'=>$historyFeed['page']-1]))?>"><?=$mt('Anterior','Previous')?></a><?php endif?>
              <span aria-current="page"><?=$historyFeed['page']?> / <?=$historyFeed['pages']?></span>
              <?php if($historyFeed['page']<$historyFeed['pages']):?><a class="soft" href="<?=$mh($url('history',['history_page'=>$historyFeed['page']+1]))?>"><?=$mt('Siguiente','Next')?></a><?php endif?>
            </nav>
            <?php endif?>
          </footer>
        </section>
    <?php elseif($ready&&$monitorHistory):?>
        <h3><?=$mh($historyMonitor['product'].' · '.$historyMonitor['label'])?></h3>
        <p><?=$mh($historyMonitor['description'])?></p>
        <h3><?=$mt('Historial del monitor','Monitor history')?></h3>
        <?php
        $measured=array_filter($history,static fn($entry)=>in_array($entry['state'],['up','down','degraded'],true));
        $available=count(array_filter($measured,static fn($entry)=>in_array($entry['state'],['up','degraded'],true)));
        $latencies=array_column($measured,'response_ms');
        if($measured):
        ?>
            <p><?=$mt('Disponibilidad de las últimas comprobaciones','Availability across recent checks')?> · <?=round($available/count($measured)*100,1)?>%</p>
            <meter value="<?=$available?>" min="0" max="<?=count($measured)?>" aria-label="<?=$mt('Comprobaciones disponibles','Available checks')?>"></meter>
            <p><?=$mt('Medición de respuesta','Response measurements')?> · <?=min($latencies)?>–<?=max($latencies)?> ms</p>
        <?php endif?>
        <ul class="system-log-list infra-monitor-data" tabindex="0" aria-label="<?=$mt('Historial del monitor','Monitor history')?>">
            <?php foreach($history as $entry):?><li><?=$mh($entry['checked_at'])?> UTC · <?=$mh($monitorStatus[$entry['state']]??$entry['state'])?> · <?=$mh($checkDetail($entry['reason']))?> · <?=(int)$entry['response_ms']?> ms</li><?php endforeach?>
        </ul>
        <?php if(!$history):?><p><?=$mt('Sin comprobaciones registradas.','No recorded checks.')?></p><?php endif?>
    <?php elseif($ready&&$tab==='notifications'):?>
        <?php require __DIR__.'/infrastructure-notifications.php';?>
    <?php elseif($ready&&$tab==='config'):?>
        <?php if(isMainOwnerOnly()&&mainTenantId(false)===$tid):?>
        <form method="post" action="?page=incidents"
            data-confirm-title="<?=$mt('¿Preparar inventario institucional?','Prepare institutional inventory?')?>"
            data-confirm="<?=$mt('Se agregarán únicamente los servicios que todavía no estén registrados.','Only services that are not yet registered will be added.')?>">
           <input type="hidden" name="csrf" value="<?=$mh(authCsrfToken())?>">
           <input type="hidden" name="action" value="monitor_institutional_initialize">
           <button class="primary" type="submit"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?=$mt('Preparar inventario institucional','Prepare institutional inventory')?></button>
        </form>
        <?php endif?>
        <?php require __DIR__.'/infrastructure-catalogs.php';?>
        <?php require __DIR__.'/platform-probes.php';?>
    <?php endif?>
</section>
<?php if(!$ready)return;?>
<div class="modal-shell" id="monitorEditor" aria-hidden="true">
    <div class="modal-card zynko-premium-editor" role="dialog" aria-modal="true" aria-labelledby="monitorEditorTitle">
        <div class="modal-head">
            <div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-heart-pulse"></i></span>
                <span class="modal-title-copy"><b id="monitorEditorTitle"><?=$monitorEdit?$mt('Editar monitor','Edit monitor'):$mt('Nuevo monitor','New monitor')?></b>
                    <small><?=$mt('Configura una comprobación de un destino autorizado.','Set up a check for an approved target.')?></small></span></div>
            <button class="modal-close" type="button" aria-label="<?=$mt('Cerrar','Close')?>"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="zynko-modal-scroll-body">
            <div class="infra-monitor-nav" role="tablist" aria-label="<?=$mt('Configuración del monitor','Monitor setup')?>">
                <?php foreach($editorTabs as $key=>[$icon,$label,$tone]):?>
                <button type="button" data-zynko-tone="<?=$tone?>" role="tab" id="monitor-tab-<?=$key?>" aria-controls="monitor-pane-<?=$key?>" aria-selected="<?=$key==='general'?'true':'false'?>" data-monitor-tab="<?=$key?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i><span><?=$mh($label)?></span></button>
                <?php endforeach?>
            </div>
            <form method="post" action="?page=incidents" id="infraMonitorForm" data-editor-section="<?=$mh(is_string($_GET['editor_section']??null)?$_GET['editor_section']:'general')?>">
                <input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="monitor_id" value="<?=$monitorEdit?>"><input type="hidden" name="notification_choices" value="1">
                <div class="settings-grid" role="tabpanel" id="monitor-pane-general" aria-labelledby="monitor-tab-general" data-monitor-pane="general">
                    <div class="full zynko-editor-section" data-zynko-tone="primary"><i class="fa-solid fa-server" aria-hidden="true"></i><div><h3><?=$mt('Información del servicio','Service information')?></h3><p><?=$mt('Identificación y clasificación del monitor.','Identify and classify the monitor.')?></p></div></div>
                    <div class="field"><label for="monitor-catalog-product"><?=$mt('Producto','Product')?></label>
                    <div class="zynko-select-with-action"><select id="monitor-catalog-product" name="product_id" data-select2-icons><option value="0" data-icon="fa-cube" data-tone="teal"><?=$mt('Escribir el nombre','Enter product name')?></option>
                    <?php foreach($catalog['product'] as $entry):if(empty($entry['enabled'])&&$entry['name']!==($model['product']??''))continue;?><option value="<?=(int)$entry['id']?>" data-icon="fa-cube" data-tone="teal" <?=($model['product']??'')===$entry['name']?'selected':''?>><?=$mh($entry['name'])?></option><?php endforeach?>
                    </select><button class="infra-catalog-add" data-zynko-tone="primary" type="button" data-monitor-catalog="product" data-title="<?=$mt('Nuevo producto','New product')?>" aria-label="<?=$mt('Nuevo producto','New product')?>" title="<?=$mt('Nuevo producto','New product')?>"><i class="fa-solid fa-plus" aria-hidden="true"></i></button></div></div>
                    <div class="field"><label for="monitor-catalog-category"><?=$mt('Categoría','Category')?></label>
                    <div class="zynko-select-with-action"><select id="monitor-catalog-category" name="category_id" data-select2-icons><option value="0" data-icon="fa-tag" data-tone="blue"><?=$mt('Sin categoría','No category')?></option>
                    <?php foreach($catalog['category'] as $entry):if(empty($entry['enabled'])&&(int)$entry['id']!==(int)($model['category_id']??0))continue;?><option value="<?=(int)$entry['id']?>" data-icon="fa-tag" data-tone="blue" <?=(int)($model['category_id']??0)===(int)$entry['id']?'selected':''?>><?=$mh($entry['name'])?></option><?php endforeach?>
                    </select><button class="infra-catalog-add" data-zynko-tone="primary" type="button" data-monitor-catalog="category" data-title="<?=$mt('Nueva categoría','New category')?>" aria-label="<?=$mt('Nueva categoría','New category')?>" title="<?=$mt('Nueva categoría','New category')?>"><i class="fa-solid fa-plus" aria-hidden="true"></i></button></div></div>
                    <label class="field" data-custom-product><span><?=$mt('Nombre del producto','Product name')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-cube" aria-hidden="true"></i><input name="product" maxlength="100" value="<?=$mh($model['product']??'')?>"></span></label>
                    <label class="field"><span><?=$mt('Nombre del servicio','Service name')?> <span class="security-required" aria-hidden="true">*</span></span><span class="zynko-editor-input"><i class="fa-solid fa-layer-group" aria-hidden="true"></i><input name="label" maxlength="100" value="<?=$mh($model['label']??'')?>" required></span></label>
                    <label class="field full"><?=$mt('Descripción','Description')?><span class="zynko-editor-input"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><textarea name="description" data-no-rte="1" rows="2" maxlength="500"><?=$mh($model['description']??'')?></textarea></span></label>
                    <div class="full zynko-editor-section" data-zynko-tone="info"><i class="fa-solid fa-network-wired" aria-hidden="true"></i><div><h3><?=$mt('Destino y protocolo','Destination and protocol')?></h3><p><?=$mt('Configuración de conectividad y seguridad.','Configure connectivity and security.')?></p></div></div>
                    <?php foreach(['server'=>['Servidor','Server'],'environment'=>['Ambiente','Environment']] as $kind=>[$es,$en]):?>
                    <label class="field"><?=$mt($es,$en)?><input name="inventory_<?=$kind?>" maxlength="80" value="<?=$mh($storedTarget['_inventory'][$kind]??'')?>"></label>
                    <?php endforeach?>
                    <label class="field full"><?=$mt('Destino autorizado','Approved destination')?><select name="target_code" data-select2-icons>
                        <option value="@custom" data-icon="fa-sliders" data-tone="blue"><?=$mt('Configurar URL, host o puerto','Set URL, host or port')?></option>
                        <?php foreach($protocolGroups as $group=>$protocols):
                            if(!array_intersect($protocols,array_keys($approvedTargets)))continue;?>
                        <optgroup label="<?=$mh($group)?>">
                            <?php foreach($protocols as $type):[$protocolIcon,$protocolTone]=$protocolIcons[$type];
                                foreach($approvedTargets[$type]??[] as $key=>$target):?>
                                <option value="<?=$mh($key)?>" data-check-type="<?=$mh($type)?>" data-icon="<?=$mh($protocolIcon)?>" data-tone="<?=$mh($protocolTone)?>" <?=($model['target_code']??'')===$key?'selected':''?>><?=$mh($target['label']??$key)?> · <?=$mh($types[$type])?></option>
                            <?php endforeach;endforeach?>
                        </optgroup>
                        <?php endforeach?>
                    </select></label>
                    <label class="field" data-custom-target><?=$mt('Tipo de comprobación','Check type')?><select name="target_type" data-select2-icons>
                        <?php foreach($customProtocolGroups as $group=>$protocols):?>
                        <optgroup label="<?=$mh($group)?>">
                            <?php foreach($protocols as $type):[$protocolIcon,$protocolTone]=$protocolIcons[$type];?>
                            <option value="<?=$type?>" data-icon="<?=$protocolIcon?>" data-tone="<?=$protocolTone?>" <?=($storedTarget['variant']??$storedTarget['type']??'http')===$type?'selected':''?>><?=$mh($types[$type])?></option>
                            <?php endforeach?>
                        </optgroup>
                        <?php endforeach?>
                    </select></label>
                    <?php $storedHost=(string)($storedTarget['host']??'');if(str_contains($storedHost,':'))$storedHost='['.$storedHost.']';?>
                    <label class="field" data-custom-target><span><?=$mt('URL o host:puerto','URL or host:port')?> <span class="security-required" aria-hidden="true">*</span></span><input name="destination" maxlength="512" value="<?=$mh($storedTarget['url']??($storedHost.(!empty($storedTarget['port'])?':'.$storedTarget['port']:'')))?>"></label>
                    <div class="field full">
                        <label class="switch-line infra-monitor-switch">
                            <input type="checkbox" name="enabled" value="1" role="switch" aria-labelledby="monitorEnabledTitle" aria-describedby="monitorEnabledHelp" <?=!empty($model['enabled']??1)?'checked':''?>>
                            <span class="switch-control" aria-hidden="true"></span>
                            <span class="switch-label-text"><strong id="monitorEnabledTitle"><?=$mt('Monitor habilitado','Monitor enabled')?></strong>
                                <small id="monitorEnabledHelp"><?=$mt('Ejecutar comprobaciones automáticamente.','Run checks automatically.')?></small></span>
                        </label>
                    </div>
                </div>
                <div class="settings-grid" role="tabpanel" id="monitor-pane-check" aria-labelledby="monitor-tab-check" data-monitor-pane="check" hidden>
                    <label class="field" data-monitor-http><?=$mt('Método HTTP','HTTP method')?><select name="method"><option>GET</option><option <?=($model['method']??'')==='HEAD'?'selected':''?>>HEAD</option></select></label>
                    <?php foreach([
                        'expected_http'=>[$mt('Código HTTP esperado','Expected HTTP status'),200,200,599],
                        'interval_seconds'=>[$mt('Frecuencia (segundos)','Interval (seconds)'),60,60,86400],
                        'timeout_ms'=>[$mt('Tiempo máximo (ms)','Timeout (ms)'),1500,300,3000],
                        'degradation_ms'=>[$mt('Umbral de latencia (ms)','Latency threshold (ms)'),1000,100,3000],
                        'failure_threshold'=>[$mt('Fallos consecutivos','Consecutive failures'),2,1,10],
                        'recovery_threshold'=>[$mt('Éxitos para recuperar','Successes for recovery'),2,1,10],
                    ] as $name=>[$label,$default,$min,$max]):?>
                    <label class="field" <?=$name==='expected_http'?'data-monitor-http':''?>><?=$mh($label)?><input type="number" name="<?=$name?>" min="<?=$min?>" max="<?=$max?>" value="<?=(int)($model[$name]??$default)?>" required></label>
                    <?php endforeach?>
                    <label class="field full" data-monitor-http><?=$mt('Contenido esperado','Expected content')?><input name="expected_text" maxlength="160" value="<?=$mh($model['expected_text']??'')?>"></label>
                </div>
                <div class="settings-grid" role="tabpanel" id="monitor-pane-alerts" aria-labelledby="monitor-tab-alerts" data-monitor-pane="alerts" hidden>
                    <label class="field"><?=$mt('Responsable','Owner')?><select name="owner_id" required>
                    <?php foreach($users as $operator):?><option value="<?=(int)$operator['id']?>" <?=(int)($model['owner_id']??$user['id'])===(int)$operator['id']?'selected':''?>><?=$mh($operator['name'])?></option><?php endforeach?>
                    </select></label>
                    <label class="field"><?=$mt('Criticidad','Severity')?><select name="severity">
                    <?php foreach(IncidentCenter::SEVERITIES as $key=>$label):?><option value="<?=$key?>" <?=($model['severity']??'high')===$key?'selected':''?>><?=$mh(zynkoUiText($label))?></option><?php endforeach?>
                    </select></label>
                    <label class="field"><?=$mt('Destinatarios separados por comas','Comma-separated recipients')?><input name="recipients" maxlength="600" value="<?=$mh($model['recipients']??'')?>"></label>
                    <div class="field"><label for="monitor-catalog-group"><?=$mt('Grupo de notificación','Notification group')?></label>
                    <div class="zynko-select-with-action"><select id="monitor-catalog-group" name="group_id"><option value="0"><?=$mt('Sin grupo','No group')?></option>
                    <?php foreach($catalog['group'] as $entry):if(empty($entry['enabled'])&&(int)$entry['id']!==(int)($model['group_id']??0))continue;?><option value="<?=(int)$entry['id']?>" <?=(int)($model['group_id']??0)===(int)$entry['id']?'selected':''?>><?=$mh($entry['name'])?></option><?php endforeach?>
                    </select><button class="infra-catalog-add" data-zynko-tone="primary" type="button" data-monitor-catalog="group" data-title="<?=$mt('Nuevo grupo','New group')?>" aria-label="<?=$mt('Nuevo grupo','New group')?>" title="<?=$mt('Nuevo grupo','New group')?>"><i class="fa-solid fa-plus" aria-hidden="true"></i></button></div></div>
                    <fieldset class="field full"><?php foreach([
                        'notify'=>$mt('Enviar avisos por correo','Send email alerts'),
                        'notify_down'=>$mt('Notificar caída','Notify on outage'),
                        'notify_degraded'=>$mt('Notificar degradación','Notify on degradation'),
                        'notify_up'=>$mt('Notificar recuperación','Notify on recovery'),
                        'create_incident'=>$mt('Generar incidencia automáticamente','Create an incident automatically'),
                    ] as $flag=>$label):?>
                    <label class="switch-line infra-monitor-switch">
                        <input type="checkbox" name="<?=$flag?>" value="1" role="switch" <?=!empty($model[$flag]??1)?'checked':''?>>
                        <span class="switch-control" aria-hidden="true"></span><span class="switch-label-text"><?=$mh($label)?></span>
                    </label>
                    <?php endforeach?></fieldset>
                    <h3 class="full infra-editor-heading"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <?=$mt('Seguimiento de incidencias','Incident follow-up')?></h3>
                    <label class="field"><?=$mt('Recordar cada (minutos)','Remind every (minutes)')?>
                        <input type="number" name="reminder_minutes" min="0" max="10080" value="<?=(int)($incidentAlerts['reminder_minutes']??0)?>">
                    </label>
                    <label class="field"><?=$mt('Escalar después de (minutos)','Escalate after (minutes)')?>
                        <input type="number" name="escalation_minutes" min="0" max="10080" value="<?=(int)($incidentAlerts['escalation_minutes']??0)?>">
                    </label>
                    <label class="field"><?=$mt('Grupo de escalamiento','Escalation group')?><select name="escalation_group_id">
                        <option value="0"><?=$mt('Sin grupo','No group')?></option>
                        <?php foreach($catalog['group'] as $entry):if(empty($entry['enabled'])&&(int)$entry['id']!==(int)($incidentAlerts['group_id']??0))continue;?><option value="<?=(int)$entry['id']?>" <?=(int)($incidentAlerts['group_id']??0)===(int)$entry['id']?'selected':''?>><?=$mh($entry['name'])?></option><?php endforeach?>
                    </select></label>
                    <p class="field-help full"><?=$mt('Usa 0 para desactivar cada aviso. Se aplican mientras la incidencia automática sigue abierta. El escalamiento se envía una vez por incidencia.','Use 0 to disable each alert. Follow-up applies while an automatic incident remains open. Escalation is sent once per incident.')?></p>
                </div>
                <div class="settings-grid" role="tabpanel" id="monitor-pane-advanced" aria-labelledby="monitor-tab-advanced" data-monitor-pane="advanced" hidden>
                    <label class="field"><?=$mt('Mantenimiento hasta (UTC)','Maintenance until (UTC)')?><input type="datetime-local" name="maintenance_until" value="<?=$mh(str_replace(' ','T',substr((string)($model['maintenance_until']??''),0,16)))?>"></label>
                </div>
                <section id="monitorTestResult" class="infra-test-result security-callout" aria-live="polite" hidden>
                    <i class="fa-solid fa-heart-pulse" aria-hidden="true"></i>
                    <div>
                        <strong data-monitor-verdict></strong>
                        <dl data-monitor-facts></dl>
                        <p data-monitor-diagnostic></p>
                    </div>
                </section>
            </form>
        </div>
        <div class="modal-actions">
            <?php if($monitorEdit):?>
                <button class="soft" type="submit" name="action" value="monitor_retire" form="infraMonitorForm" formnovalidate><i class="fa-solid fa-box-archive"></i> <?=$mt('Archivar','Archive')?></button>
            <?php endif?>
            <button class="soft modal-close" data-zynko-tone="secondary" type="button"><i class="fa-solid fa-xmark"></i> <?=$mt('Cancelar','Cancel')?></button>
            <button class="soft" data-zynko-tone="info" type="submit" formnovalidate name="action" value="monitor_test" form="infraMonitorForm"><i class="fa-solid fa-plug"></i> <?=$mt('Probar conexión','Test connection')?></button>
            <button class="primary" data-zynko-tone="primary" type="submit" name="action" value="monitor_save" form="infraMonitorForm"><i class="fa-solid fa-floppy-disk"></i> <?=$mt('Guardar monitor','Save monitor')?></button>
        </div>
    </div>
</div>
<?php require __DIR__.'/infrastructure-catalog-editor.php';?>
<script src="assets/js/monitor-catalogs.js?v=<?=filemtime(__DIR__.'/../../../public/assets/js/monitor-catalogs.js')?>" defer></script>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const form=document.getElementById('infraMonitorForm');
    const editor=document.getElementById('monitorEditor');
    const tabs=[...editor.querySelectorAll('[data-monitor-tab]')];
    const panes=[...form.querySelectorAll('[data-monitor-pane]')];
    const reveal=(field,show)=>{field.hidden=!show;field.style.display=show?'':'none';};
    const activate=(requested,focus=false)=>{
        const name=tabs.some(tab=>tab.dataset.monitorTab===requested)?requested:'general';
        for(const tab of tabs){
            const selected=tab.dataset.monitorTab===name;
            tab.setAttribute('aria-selected',String(selected));
            tab.tabIndex=selected?0:-1;
            if(selected&&focus)tab.focus();
        }
        for(const pane of panes)reveal(pane,pane.dataset.monitorPane===name);
    };
    for(const [index,tab] of tabs.entries()){
        tab.addEventListener('click',()=>activate(tab.dataset.monitorTab));
        tab.addEventListener('keydown',event=>{
            const go={ArrowLeft:(index+tabs.length-1)%tabs.length,ArrowRight:(index+1)%tabs.length,Home:0,End:tabs.length-1}[event.key];
            if(go===undefined)return;
            event.preventDefault();activate(tabs[go].dataset.monitorTab,true);
        });
    }
    const updateTarget=()=>{
        const target=form.elements.target_code;
        const custom=target.value==='@custom';
        const protocol=custom?form.elements.target_type.value:target.selectedOptions[0]?.dataset.checkType;
        const http=['http','https','rest'].includes(protocol);
        for(const field of form.querySelectorAll('[data-custom-target]'))reveal(field,custom);
        for(const field of form.querySelectorAll('[data-monitor-http]')){
            reveal(field,http);
            field.querySelector('select,input').disabled=!http;
        }
        form.elements.destination.disabled=!custom;
        form.elements.destination.required=custom;
    };
    const updateProduct=()=>{
        const custom=form.elements.product_id.value==='0';
        reveal(form.querySelector('[data-custom-product]'),custom);
        form.elements.product.required=custom;
    };
    form.elements.target_code.addEventListener('change',updateTarget);
    form.elements.target_type.addEventListener('change',updateTarget);
    updateTarget();
    form.elements.product_id.addEventListener('change',updateProduct);updateProduct();
    activate(form.dataset.editorSection);
    form.addEventListener('invalid',event=>{
        const pane=event.target.closest('[data-monitor-pane]');
        if(pane)activate(pane.dataset.monitorPane);
    },true);
    for(const button of document.querySelectorAll('[data-monitor-link]')){
        button.addEventListener('click',()=>location.assign(button.dataset.monitorLink));
    }
    const errors=<?=json_encode($errors,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?>;
    const states=<?=json_encode($monitorStatus,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?>;
    const resultElement=document.getElementById('monitorTestResult');
    const verdict=resultElement.querySelector('[data-monitor-verdict]');
    const facts=resultElement.querySelector('[data-monitor-facts]');
    const diagnosis=resultElement.querySelector('[data-monitor-diagnostic]');
    const checkLabels=<?=json_encode($types,JSON_THROW_ON_ERROR)?>;
    const detailLabels=<?=json_encode(array_combine(
        $codes=array_merge(['timeout','latency','dns','dns_or_destination_not_global','tls','tls_expired','tls_unverified','tls_expiring','tcp_unreachable','heartbeat_missing',
            'heartbeat_fresh','missing_auth','metric_missing','metric_threshold','target_unconfigured','invalid_target','content_mismatch','maintenance','ws_authenticated',
            'ws_auth_required','dns_resolved','tls_verified','tcp_verified','transport','response_too_large','protocol_unexpected','protocol_auth_required',
            'sftp_dependency','sftp_configuration','sftp_host_key','icmp_verified','icmp_unreachable'],array_map(static fn($type)=>$type.'_verified',$protocolChecks)),
        array_map($checkDetail,$codes)
    ),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?>;
    const testLabel=<?=json_encode($mt('Comprobando…','Checking…'))?>;
    const failedLabel=<?=json_encode($mt('No se pudo comprobar el destino.','Could not check the target.'))?>;
    const locale=<?=json_encode(zynkoLanguage()==='en'?'en-US':'es-HN')?>;
    let runningTest=null;
    const invalidateTest=()=>{
        runningTest?.abort();
        resultElement.hidden=true;
    };
    const snapshot=()=>JSON.stringify([...new FormData(form)]);
    const original=snapshot();
    let confirmingClose=false;
    const confirmClose=async event=>{
        if(snapshot()===original)return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if(confirmingClose)return;
        confirmingClose=true;
        editor.inert=true;
        try{
            const confirmation=await Swal.fire({
                title:<?=json_encode($mt('¿Descartar cambios?','Discard changes?'))?>,
                text:<?=json_encode($mt('Los cambios del monitor aún no se han guardado.','The monitor changes have not been saved.'))?>,
                icon:'warning',showCancelButton:true,
                confirmButtonText:<?=json_encode($mt('Descartar cambios','Discard changes'))?>,
                confirmButtonIcon:'fa-solid fa-trash-can',
                cancelButtonText:<?=json_encode($mt('Seguir editando','Keep editing'))?>
            });
            if(!confirmation.isConfirmed)return;
            invalidateTest();
            form.reset();
            updateTarget();
            updateProduct();
            if(window.jQuery)jQuery(form).find('select').trigger('change.select2');
            activate(form.dataset.editorSection);
            window.ZynkoModal.close(editor);
        }finally{
            editor.inert=false;
            confirmingClose=false;
            if(editor.classList.contains('open'))window.ZynkoModal.focus(editor);
        }
    };
    editor.addEventListener('click',event=>{
        if(event.target.closest('.modal-close'))confirmClose(event);
    },true);
    editor.addEventListener('keydown',event=>{
        if(event.key==='Escape'&&!editor.querySelector('.select2-container--open'))confirmClose(event);
    },true);
    form.addEventListener('input',invalidateTest);
    form.addEventListener('change',invalidateTest);
    const addFact=(label,value)=>{
        if(value===undefined||value===null||value==='')return;
        const field=document.createElement('div');
        const term=document.createElement('dt'),data=document.createElement('dd');
        term.textContent=label;data.textContent=value;
        field.append(term,data);facts.append(field);
    };
    form.addEventListener('submit',async event=>{
        if(event.submitter?.value!=='monitor_test')return;
        event.preventDefault();
        if(runningTest)return;
        const button=event.submitter;
        const data=new FormData(form);
        data.set('action','monitor_test');
        const request=new AbortController();
        runningTest=request;
        let expired=false;
        const timeout=setTimeout(()=>{expired=true;request.abort();},8000);
        button.disabled=true;
        resultElement.hidden=false;
        resultElement.removeAttribute('data-state');
        verdict.textContent=testLabel;
        facts.replaceChildren();
        diagnosis.textContent='';
        try{
            const response=await fetch(form.getAttribute('action'),{method:'POST',body:data,credentials:'same-origin',
                headers:{Accept:'application/json'},signal:request.signal});
            const feedback=await response.json();
            if(request.signal.aborted)return;
            if(!response.ok||!feedback.ok)throw new Error(errors[feedback.code]||failedLabel);
            const result=feedback.result, status=/^http_(\d+)$/.exec(result.reason);
            resultElement.dataset.state=result.state;
            verdict.textContent=states[result.state]??failedLabel;
            addFact(<?=json_encode($mt('Servicio','Service'))?>,data.get('label'));
            addFact(<?=json_encode($mt('Protocolo','Protocol'))?>,checkLabels[result.check_type]);
            addFact(<?=json_encode($mt('Destino','Destination'))?>,result.destination);
            addFact(<?=json_encode($mt('Origen','Origin'))?>,result.origin==='agent'?<?=json_encode($mt('Agente autorizado','Approved agent'))?>:<?=json_encode($mt('Servidor ZYNKO','ZYNKO server'))?>);
            addFact(<?=json_encode($mt('Hora de comprobación','Check time'))?>,new Date(result.checked_epoch*1000).toLocaleString(locale));
            addFact(<?=json_encode($mt('Respuesta','Response'))?>,result.response_ms+' ms');
            addFact(<?=json_encode($mt('HTTP esperado','Expected HTTP'))?>,result.expected_http);
            addFact(<?=json_encode($mt('HTTP recibido','Received HTTP'))?>,status?.[1]);
            diagnosis.textContent=detailLabels[result.reason]??(status?'HTTP '+status[1]:result.reason);
        }catch(error){
            if(request.signal.aborted&&!expired)return;
            resultElement.dataset.state='down';
            verdict.textContent=failedLabel;
            diagnosis.textContent=expired?detailLabels.timeout:(error.message||failedLabel);
        }finally{
            clearTimeout(timeout);
            runningTest=null;
            button.disabled=false;
            if(!resultElement.hidden)resultElement.scrollIntoView({block:'nearest'});
        }
    });
    <?php if($monitorEdit):?>window.ZynkoModal?.open('#monitorEditor');<?php endif?>
});
</script>
