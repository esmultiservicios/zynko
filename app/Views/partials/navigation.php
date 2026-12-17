<?php
// Navigation references existing screens. The router remains the authority for access.
$restrictedPlan=($zynkoPlanContext['plan_code']??'')==='api_only'&&!$platformOwner;
$adminHistory=zynkoCanReadAdministrativeHistory();
$attentionAdmin=in_array($role,['owner','admin'],true)&&!$impersonating;
$canAccessNavigationRoute=static function(string $route) use($platformOwner,$adminHistory,$zynkoPlanContext):bool {
    if($route==='incidents')return zynkoCanViewIncidents();
    if($route==='companies')return $platformOwner;
    if($route==='public-showcase')return isMainOwnerOnly();
    if(in_array($route,['email','logs','integrations'],true)&&!$adminHistory)return false;
    if($route==='webchat'&&!zynkoPlanAllowsChannel($zynkoPlanContext,'webchat'))return false;
    return $route==='security'||$platformOwner||zynkoPlanAllowsPage($zynkoPlanContext,$route);
};
$navigation=[
    'dashboard'=>['house','Inicio','sky',[
        ['dashboard','Resumen','chart-line'],
        ['onboarding','Inicio guiado','compass'],
    ]],
    'inbox'=>['inbox','Bandeja','teal',[
        ['inbox','Conversaciones','comments'],
        ['inbox&assignment=unassigned','Sin asignar','user-clock'],
    ]],
    'clients'=>['address-book','Clientes','teal',[
        ['clients','Directorio de clientes','address-book'],
        ['clients&view=agenda','Seguimientos','bell'],
        ['clients&view=catalog','Productos y servicios de interés','tags'],
    ]],
    'channels'=>['comments','Comunicaciones','teal',[
        ['channels','Canales conectados','link'],
        ['channels#connection','Conexión y estado','signal'],
        ...($canViewWebhookHealth?[['channels#channelWebhookHealth','Salud del webhook','heart-pulse']]:[]),
        ['email#mail-overview','Correo electrónico','envelope'],
        ['email#inboundMailConfigForm','Recepción de correo','inbox'],
        ['channels#channel-directory','Plantillas por canal','file-lines'],
        ['automations#campaigns','Campañas','bullhorn'],
        ['automations#calls','Perfiles de llamadas','phone'],
    ]],
    'chatbot'=>['wand-magic-sparkles','NIVO IA','purple',[
        ['chatbot','Configuración de NIVO','robot'],
        ...($attentionAdmin?[['chatbot#attention-policy','Política de atención','clock']]:[]),
        ['chatbot#knowledge','Conocimiento','book-open'],
        ['chatbot#learning','Aprendizaje pendiente','graduation-cap'],
        ['chatbot#solutions','Soluciones y herramientas','toolbox'],
        ['chatbot#external-ai','Proveedor de IA','microchip'],
        ['chatbot#handoff','Transferencia humana','headset'],
    ]],
    'webchat'=>['message','NIVO Web Chat','blue',[
        ['webchat','Configurar widget','sliders'],
        ['webchat#installations','Sitios autorizados','globe'],
    ]],
    'automations'=>['diagram-project','Automatización','purple',[
        ...($attentionAdmin?[
            ['chatbot#conversation-flows','Editor de flujos','diagram-project'],
            ['chatbot&flow_view=presets#conversation-flows','Plantillas de flujos','layer-group'],
            ['chatbot&flow_view=simulation#conversation-flows','Simulador','flask'],
        ]:[]),
        ['automations#builder','Automatizaciones','bolt'],
        ['automations#social','Reglas sociales','list-check'],
        ['chatbot#rules','Reglas de NIVO','filter'],
    ]],
    'integrations'=>['plug','APIs e Integraciones','blue',[
        ['integrations#integration-connections','Catálogo de aplicaciones','boxes-stacked'],
        ['integrations&connections=1#integration-connections','Aplicaciones y conexiones','link'],
        ['integrations#api-credentials','Credenciales y permisos','key'],
        ['integrations#outgoing-webhooks','Webhooks salientes','share-nodes'],
        ['integrations#api-history','Historial API','clock-rotate-left'],
        ['integrations#api-whatsapp','Diagnóstico y guía API','code'],
    ]],
    'reports'=>['chart-column','Reportes','sky',[
        ['dashboard#operational-metrics','Indicadores operativos','chart-line'],
        ['surveys','Encuestas y satisfacción','star'],
        ['email#mail-history','Historial de correo','envelopes-bulk'],
    ]],
    'billing'=>['credit-card','Facturación y pagos','gold',[
        ['billing','Suscripción','credit-card'],
    ]],
    'settings'=>['building','Organización','slate',[
        ['settings#identity','Empresa','building'],
        ['settings#branding','Marca','palette'],
        ['users#usersDirectoryPanel','Directorio de usuarios','address-book'],
        ['users#teams','Roles y equipos','people-group'],
        ['users#departments','Departamentos','building-user'],
    ]],
    'platform'=>['building-shield','Administración de plataforma','amber',[
        ['companies#companyGrid','Directorio de empresas','building'],
        ...($platformOwner?[['billing#platform-plans','Planes','list-check']]:[]),
        ['incidents','Centro de incidencias','triangle-exclamation'],
        ...($platformOwner?[
            ['settings#server-health','Salud del sistema','heart-pulse'],
            ['settings#service-monitor','Monitoreo y alertas','tower-broadcast'],
            ['settings#meta-platform','Configuración de Meta','plug-circle-check'],
        ]:[]),
        ['logs','Logs y diagnóstico','list-check'],
        ...(isMainOwnerOnly()?[
            ['public-showcase','Sitio público · imágenes','images'],
            ['settings#public-site-manager','Portal y contenido','globe'],
            ['settings#server-environment','Entorno del servidor','server'],
        ]:[]),
    ]],
    'help'=>['circle-question','Ayuda','blue',[
        ['documentation','Documentación y versiones','book'],
    ]],
];
$menus=[];
$menuTones=[];
$menuHrefs=[];
$navigationMatches=[];
foreach($navigation as $key=>[$icon,$label,$tone,$entries]){
    $available=[];
    $locked=[];
    foreach($entries as [$target,$caption,$glyph]){
        $route=preg_split('/[&#]/',$target,2)[0];
        $subTone=match($glyph){
            'calendar-days','calendar-day','envelope','file-lines','book','book-open','code','compass'=>'blue',
            'robot','brain','diagram-project','flask','microchip','graduation-cap','people-group','layer-group'=>'purple',
            'bell','clock','triangle-exclamation','user-clock'=>'amber',
            'address-book','heart-pulse','link','inbox','comments','circle-check'=>'teal',
            default=>$tone,
        };
        $entry=['?page='.$target,zynkoUiText($caption),'fa-'.$glyph,$subTone];
        if($canAccessNavigationRoute($route)){
            $available[]=$entry;
        }elseif(!$restrictedPlan&&!in_array($route,['incidents','companies','public-showcase','webchat'],true)
            &&($adminHistory||!in_array($route,['email','integrations','logs'],true))){
            $locked[]=$entry;
        }
    }
    if(!$available&&!$locked)continue;
    $visible=$available?:$locked;
    $menus[$key]=['fa-solid fa-'.$icon,zynkoUiText($label,'navigation'),$available];
    $menuTones[$key]=$tone;
    $menuHrefs[$key]=$visible[0][0];
    foreach($available as [$url])$navigationMatches[]=[$key,$url];
}
$sidebarParentMap=['surveys'=>'reports','logs'=>'platform','companies'=>'platform','incidents'=>'platform',
    'public-showcase'=>'platform','documentation'=>'help','email'=>'channels','users'=>'settings','onboarding'=>'dashboard'];
$sidebarActiveMenu=$sidebarParentMap[$page]??$page;
