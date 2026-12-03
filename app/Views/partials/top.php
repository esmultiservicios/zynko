<?php

require_once __DIR__ . '/../../Support/Environment.php';
function zynkoUiText(string $text): string { static $dictionary = [
  'EMPRESA' => 'COMPANY',
  'Seguimiento operativo de los productos y servicios de tu empresa.' => 'Track the status of your company’s products and services.',
  'Nueva incidencia' => 'New incident',
  'Severidad' => 'Severity',
  'Producto y servicio' => 'Product and service',
  'Responsable' => 'Owner',
  'Desde' => 'Since',
  'Aplicar filtros' => 'Apply filters',
  'Limpiar filtros' => 'Clear filters',
  'Indicadores de incidencias' => 'Incident metrics',
  'En investigación' => 'Investigating',
  'En recuperación' => 'Recovering',
  'Resueltas o cerradas' => 'Resolved or closed',
  'Estado de servicios' => 'Service status',
  'Último estado confirmado y efectos de incidencias activas.' => 'Latest confirmed status and impact of active incidents.',
  'Aún no hay servicios registrados.' => 'There are no registered services yet.',
  'Registrar servicio o confirmar estado' => 'Register a service or confirm its status',
  'Producto' => 'Product',
  'Servicio' => 'Service',
  'Estado confirmado' => 'Confirmed status',
  'Guardar servicio' => 'Save service',
  'Editar incidencia' => 'Edit incident',
  'Solo el mensaje para clientes se usa como respuesta autorizada.' => 'Only the customer message is used as an authorized reply.',
  'Inicio en hora de Honduras' => 'Start time in Honduras',
  'Descripción' => 'Description',
  'Causa' => 'Cause',
  'Diagnóstico interno' => 'Internal diagnosis',
  'Evidencias y observaciones' => 'Evidence and notes',
  'Mensaje autorizado para clientes' => 'Approved customer message',
  'Mensaje de restablecimiento' => 'Recovery message',
  'Sin relación' => 'Unrelated',
  'Guardar incidencia' => 'Save incident',
  'Historial y vínculos auditados.' => 'Audited history and links.',
  'ID de conversación' => 'Conversation ID',
  'Vincular conversación' => 'Link conversation',
  'Conversaciones vinculadas' => 'Linked conversations',
  'Aún no hay conversaciones vinculadas.' => 'There are no linked conversations yet.',
  'Estado no disponible' => 'Status unavailable',
  'Vinculada' => 'Linked',
  'Última interacción' => 'Last interaction',
  'sin registro' => 'No record',
  'Historial' => 'History',
  'Incidencias registradas' => 'Recorded incidents',
  'resultado(s)' => 'result(s)',
  'No hay incidencias para estos filtros.' => 'No incidents match these filters.',
  'clientes' => 'customers',
  'Ver seguimiento' => 'View details',
  'Borrador' => 'Draft',
  'Confirmada' => 'Confirmed',
  'En solución' => 'Fixing',
  'En monitoreo' => 'Monitoring',
  'Resuelta' => 'Resolved',
  'Cerrada' => 'Closed',
  'Informativa' => 'Informational',
  'Media' => 'Medium',
  'Crítica' => 'Critical',
  'Desconocido' => 'Unknown',
  'Operativo' => 'Operational',
  'Degradado' => 'Degraded',
  'Interrupción parcial' => 'Partial outage',
  'Interrupción total' => 'Major outage',
  'Mantenimiento' => 'Maintenance',
  'Abierta' => 'Open',
  'Pendiente' => 'Pending',
  'Cambios registrados.' => 'Changes saved.',
  'No se pudieron guardar los cambios.' => 'Could not save the changes.',
  'Selecciona un estado válido.' => 'Select a valid status.',
  'Selecciona estado y severidad válidos.' => 'Select a valid status and severity.',
  'Indica una fecha de inicio válida.' => 'Enter a valid start date.',
  'El responsable no pertenece a esta empresa.' => 'The owner does not belong to this company.',
  'Incidencia no disponible.' => 'Incident unavailable.',
  'La transición de estado no está permitida.' => 'This status transition is unavailable.',
  'Una incidencia nueva debe iniciar como borrador, en investigación o confirmada.' => 'A new incident must begin as draft, investigating, or confirmed.',
  'Impacto inválido.' => 'Invalid impact.',
  'Servicio ajeno a la empresa.' => 'The service does not belong to this company.',
  'La incidencia o la conversación no están disponibles.' => 'The incident or conversation is unavailable.',
  'Completa el nombre o título con una longitud válida.' => 'Enter a name or title of the required length.',
  'Visitar sitio público' => 'Visit the public website',
  'Ver y administrar canales' => 'View and manage channels',
  'Ver canales: %d conectados de %d configurados' => 'View channels: %d of %d configured channels connected',
  'Pantalla completa · oculta la barra de tareas' => 'Full screen · hide the taskbar',
  'navegar' => 'navigate',
  'abrir' => 'open',
  'OMNICANAL' => 'OMNICHANNEL',
  'Bandeja' => 'Inbox',
  'Canales' => 'Channels',
  'Usuarios' => 'Users',
  'Empresas' => 'Companies',
  'NIVO · IA' => 'NIVO · AI',
  'Suscripción' => 'Subscription',
  'Correo y notificaciones' => 'Email and notifications',
  'Configuración' => 'Settings',
  'Inicio guiado' => 'Getting started',
  'Conversaciones' => 'Conversations',
  'Sin asignar' => 'Unassigned',
  'Canales conectados' => 'Connected channels',
  'Integraciones' => 'Integrations',
  'Conexión y estado' => 'Connection and status',
  'Configurar widget' => 'Configure widget',
  'Sitios autorizados' => 'Authorized sites',
  'Encuestas y satisfacción' => 'Surveys and satisfaction',
  'Directorio' => 'Directory',
  'Roles y equipos' => 'Roles and teams',
  'Directorio de empresas' => 'Company directory',
  'Configuración de NIVO' => 'NIVO settings',
  'Conocimiento' => 'Knowledge',
  'Automatizaciones' => 'Automations',
  'Transferencia humana' => 'Human handoff',
  'Proveedor de correo' => 'Email provider',
  'Empresa y marca' => 'Company and branding',
  'Experiencia' => 'Experience',
  'Sitio público · imágenes' => 'Public site · images',
  'Logs y diagnóstico' => 'Logs and diagnostics',
  'Documentación y versiones' => 'Documentation and versions',
  'Buscar conversaciones, contactos, usuarios, ajustes…' => 'Search conversations, contacts, users, settings…',
  'Visitar sitio' => 'Visit website',
  'Perfil y preferencias' => 'Profile and preferences',
  'Usuarios y equipo' => 'Users and team',
  'Cerrar sesión' => 'Log out',
  'Sin plan' => 'No plan',
  'Conecta y administra los canales de atención de tu empresa desde un solo lugar.' => 'Connect and manage your business communication channels in one place.',
  'Administrar catálogo' => 'Manage catalog',
  'Vincular canal' => 'Connect channel',
  'Configurados' => 'Configured',
  'Conectados' => 'Connected',
  'Solo se marca un canal como conectado después de validar su autorización real.' => 'A channel is marked connected only after its authorization is validated.',
  'Disponible en otro plan' => 'Available on another plan',
  'Administrar chat' => 'Manage chat',
  'Administrar correo' => 'Manage email',
  'Configurar correo' => 'Configure email',
  'Acciones' => 'Actions',
  'Configurar' => 'Configure',
  'Datos y credenciales del canal' => 'Channel details and credentials',
  'Validar' => 'Validate',
  'Comprobar la conexión real' => 'Verify the actual connection',
  'Ver QR' => 'View QR',
  'Vincular el dispositivo' => 'Link device',
  'Vincular' => 'Connect',
  'Ver estado' => 'View status',
  'Autorización oficial de Meta requerida' => 'Official Meta authorization required',
  'WhatsApp Business, Messenger e Instagram necesitan autorización real antes de marcarse como conectados.' => 'WhatsApp Business, Messenger and Instagram require authorization before being marked connected.',
  'Requerido' => 'Required',
  'Credenciales aisladas' => 'Isolated credentials',
  'Cada empresa conecta únicamente sus propias cuentas y credenciales.' => 'Each company connects only its own accounts and credentials.',
  'Validación real' => 'Connection verification',
  'ZYNKO verifica la autorización antes de cambiar el canal a Conectado.' => 'ZYNKO verifies authorization before marking a channel connected.',
  'Estado Pendiente' => 'Pending status',
  'Mientras falten permisos oficiales, el canal permanece Pendiente y no se simula una conexión.' => 'Channels remain pending until official permissions are granted; connections are never simulated.',
  'Conexión guiada' => 'Guided connection',
  'Un flujo claro para incorporar nuevos canales sin comprometer la seguridad.' => 'A clear workflow for connecting channels securely.',
  'Selecciona canal' => 'Choose channel',
  'Guarda identificadores' => 'Save identifiers',
  'Autoriza proveedor' => 'Authorize provider',
  'Validamos permisos' => 'Validate permissions',
  'Recibe mensajes' => 'Receive messages',
  'Vincular un canal' => 'Connect a channel',
  'Selecciona el canal que deseas incorporar a tu bandeja omnicanal.' => 'Select the channel to add to your omnichannel inbox.',
  'Cerrar' => 'Close',
  'Administrar catálogo de canales' => 'Manage channel catalog',
  'Visible' => 'Visible',
  'Mostrar canal' => 'Show channel',
  'Administrar' => 'Manage',
  'Guardar' => 'Save',
  'Configurar canal' => 'Configure channel',
  'Los datos quedan aislados por empresa.' => 'Data is isolated by company.',
  'Tipo de conexión' => 'Connection type',
  'Meta / proveedor oficial' => 'Meta / official provider',
  'WhatsApp por QR' => 'WhatsApp via QR',
  'Nombre del canal' => 'Channel name',
  'Identificador externo / cuenta' => 'External identifier / account',
  'Phone Number ID / Página' => 'Phone Number ID / Page',
  'Nombre o número visible' => 'Display name or number',
  'App ID de Meta' => 'Meta App ID',
  'Token de acceso / Bridge token' => 'Access token / Bridge token',
  'Ingresa el token de acceso del proveedor. Se guardará cifrado.' => 'Enter the provider access token. It will be stored encrypted.',
  'Verify token del webhook' => 'Webhook verify token',
  'Debe coincidir con el token de verificación configurado en Meta. No es el token de acceso.' => 'Must match the verification token configured in Meta. This is not the access token.',
  'URL del bridge QR' => 'QR bridge URL',
  'Session ID para WhatsApp QR' => 'WhatsApp QR session ID',
  'Webhook de entrada' => 'Incoming webhook',
  'Meta, Telegram o el bridge QR enviarán aquí los eventos entrantes. El canal debe validarse antes de marcarse como conectado.' => 'Meta, Telegram or the QR bridge will send incoming events here. The channel must be validated before being marked connected.',
  'Conexión real y verificable' => 'Verified connection',
  'ZYNKO soporta Meta Cloud API, Messenger, Instagram, Telegram Bot API y WhatsApp por QR mediante su bridge dedicado. Nunca marca un canal como conectado sin validarlo.' => 'ZYNKO supports Meta Cloud API, Messenger, Instagram, Telegram Bot API and WhatsApp QR through its dedicated bridge. Channels are never marked connected without validation.',
  'Cancelar' => 'Cancel',
  'Guardar configuración' => 'Save configuration',
  'Configuración y marca' => 'Settings and branding',
  'Administra identidad, idioma, apariencia y recursos sin editar código.' => 'Manage identity, language, appearance and resources without editing code.',
  'Identidad de la empresa' => 'Company identity',
  'Configuración aislada para la empresa actual.' => 'Settings isolated to the current company.',
  'Nombre de empresa' => 'Company name',
  'Título de la pestaña' => 'Tab title',
  'Idioma predeterminado' => 'Default language',
  'Zona horaria' => 'Time zone',
  'Branding administrable' => 'Branding management',
  'Arrastra, pega o selecciona. Los archivos se guardan por empresa.' => 'Drag, paste or select. Files are stored per company.',
  'Logo principal' => 'Primary logo',
  'Logo oscuro' => 'Dark logo',
  'Imagen de inicio de sesión' => 'Login image',
  'Preferencias de interfaz.' => 'Interface preferences.',
  'Tema' => 'Theme',
  'Sistema' => 'System',
  'Claro' => 'Light',
  'Oscuro' => 'Dark',
  'Ayuda contextual' => 'Contextual help',
  'Mostrar ayudas' => 'Show help',
  'Guardar cambios' => 'Save changes',
  'Los cambios se aplican a esta empresa.' => 'Changes apply to this company.',
  'Bandeja omnicanal' => 'Omnichannel inbox',
  'Todos tus canales, categorías, seguimiento y prioridades en una sola vista.' => 'All your channels, categories, follow-ups and priorities in one view.',
  'conversaciones' => 'conversations',
  'Canal' => 'Channel',
  'Todos los canales' => 'All channels',
  'Asignación' => 'Assignment',
  'Todos' => 'All',
  'Mis conversaciones' => 'My conversations',
  'Prioridad' => 'Priority',
  'Todas' => 'All',
  'Baja' => 'Low',
  'Alta' => 'High',
  'Urgente' => 'Urgent',
  'Categoría' => 'Category',
  'Todas las categorías' => 'All categories',
  'Vista' => 'View',
  'Activas' => 'Active',
  'Resueltas' => 'Resolved',
  'Archivadas' => 'Archived',
  'Atención' => 'Attention',
  'Sin leer' => 'Unread',
  'Con seguimiento' => 'With follow-up',
  'Esperando +15 min' => 'Waiting +15 min',
  'Restablecer' => 'Reset',
  'Vista guardada automáticamente' => 'View saved automatically',
  'Nueva' => 'New',
  'Seleccionar' => 'Select',
  'Asignarme' => 'Assign to me',
  'Resolver' => 'Resolve',
  'Archivar' => 'Archive',
  'Bandeja preparada' => 'Inbox ready',
  'No hay conversaciones en esta vista' => 'No conversations in this view',
  'Prueba otro filtro o espera nuevos mensajes de tus canales conectados.' => 'Try another filter or wait for new messages from connected channels.',
  'Inicio' => 'First',
  'Último' => 'Last',
  'Autoasignar' => 'Auto-assign',
  'Asignar' => 'Assign',
  'Resumir' => 'Summarize',
  'Categorizar' => 'Categorize',
  'Expandir' => 'Expand',
  'Más' => 'More',
  'NIVO IA' => 'NIVO AI',
  'para enviar' => 'to send',
  'Enviar' => 'Send',
  'Cliente 360°' => 'Customer 360°',
  'Asignado' => 'Assigned',
  'Estado' => 'Status',
  'Nombre' => 'Name',
  'WhatsApp / teléfono' => 'WhatsApp / phone',
  'Guardar contacto' => 'Save contact',
  'Más opciones' => 'More options',
  'Categorías, seguimiento y notas internas' => 'Categories, follow-up and internal notes',
  'Información del contacto' => 'Contact information',
  'Conversación' => 'Conversation',
  'Acciones rápidas' => 'Quick actions',
  'Abrir conversación' => 'Open conversation',
  'Marcar como no leída' => 'Mark as unread',
  'Finalizar chat' => 'Close chat',
  'Eliminar con autorización' => 'Delete with authorization',
  'Iniciar conversación' => 'Start conversation',
  'Contacto' => 'Contact',
  'Teléfono / identificador' => 'Phone / identifier',
  'Seleccionar…' => 'Select…',
  'Crear conversación' => 'Create conversation',
  'Asignar conversación' => 'Assign conversation',
  'Usuario' => 'User',
  'Gestionar conversación' => 'Manage conversation',
  'Reabrir' => 'Reopen',
  'Restaurar' => 'Restore',
  'Seguimiento' => 'Follow-up',
  'Fecha y hora' => 'Date and time',
  'Motivo' => 'Reason',
  'Notas internas' => 'Internal notes',
  'Guardar categorías' => 'Save categories',
  'Programar seguimiento' => 'Schedule follow-up',
  'Agregar nota' => 'Add note',
  'Respuestas rápidas' => 'Quick replies',
  'Biblioteca' => 'Library',
  'Título' => 'Title',
  'Atajo' => 'Shortcut',
  'Mensaje' => 'Message',
  'Adjunto opcional' => 'Optional attachment',
  'Seleccionar archivo' => 'Select file',
  'Descargar' => 'Download',
  'Nueva categoría' => 'New category',
  'Crear categoría' => 'Create category',
  'Centro de comandos' => 'Command center',
  'Navega por ZYNKO sin perder el contexto' => 'Navigate ZYNKO without losing context',
  'Buscar módulo o acción…' => 'Search module or action…',
  'Mensajes, multimedia, documentos y atención en tiempo real.' => 'Messages, media, documents and real-time support.',
  'Conversaciones de páginas de Facebook conectadas a la empresa.' => 'Conversations from connected Facebook Pages.',
  'Mensajes de Instagram mediante la autorización oficial de Meta.' => 'Instagram messaging with official Meta authorization.',
  'Chat inteligente propio de ZYNKO para instalar en sitios y portales.' => 'ZYNKO intelligent chat for websites and portals.',
  'Mensajería mediante bots y API oficial de Telegram.' => 'Messaging with bots and the official Telegram API.',
  'Centraliza conversaciones recibidas por correo electrónico.' => 'Centralize conversations received by email.',
  'Correo' => 'Email',
  'Pendiente de autorización' => 'Pending authorization',
  'Conectado' => 'Connected',
  'Requiere atención' => 'Needs attention',
  'Desconectado' => 'Disconnected',
  'Disponible' => 'Available',
  'Plan requerido' => 'Plan required',
  'Configurado · ' => 'Configured · ',
  'Se guardará cifrado' => 'Stored encrypted',
  'Mostrar token ingresado' => 'Show entered token',
  'Mostrar token de verificación' => 'Show verification token',
  'Token que configurarás en Meta' => 'Token to configure in Meta',
  'Copiar webhook' => 'Copy webhook',
  'Escribe un mensaje…' => 'Write a message…',
  'Escribe un mensaje' => 'Write a message',
  'Buscar cliente, teléfono, mensaje o' => 'Search customer, phone, message or',
  'Servicios críticos' => 'Critical services',
  'Control seguro y estado visible sin entrar al servidor.' => 'Secure control and visible status without server access.',
  'Ver salud completa' => 'View system health',
  'Monitoreo y alertas' => 'Monitoring and alerts',
  'WebSocket · Tiempo real' => 'WebSocket · Real time',
  'Iniciar' => 'Start',
  'Detener' => 'Stop',
  'Reiniciar' => 'Restart',
  'Canales configurados' => 'Configured channels',
  'Conversaciones abiertas' => 'Open conversations',
  'Actividad de mensajes' => 'Message activity',
  'Últimos 7 días' => 'Last 7 days',
  'Estado real configurado' => 'Actual configured status',
  'Seguridad de la cuenta' => 'Account security',
  'Contraseña, 2FA y sesiones' => 'Password, two-step verification and sessions',
  'Información personal e idioma' => 'Personal information and language',
  'Administra tu equipo de trabajo' => 'Manage your team',
  'Finaliza tu sesión de forma segura' => 'Securely sign out of your account',
  'Cuenta y suscripción' => 'Account and subscription',
  'Consulta el plan y la facturación' => 'View your plan and billing',
  'Volver a administración' => 'Return to administration',
  'Regresa a tu cuenta de administración' => 'Return to your administration account',
  'Propietario' => 'Owner',
  'Administrador' => 'Administrator',
  'Agente' => 'Agent',
  'Accesos' => 'Shortcuts',
  'Departamentos' => 'Departments',
  'Empresa y marca' => 'Company and branding',
  'Logs y diagnóstico' => 'Logs and diagnostics',
  'Sitio público · imágenes' => 'Public website · images',
  'Centro de incidencias' => 'Incident center',
  'Requiere otro plan' => 'Requires a different plan',
  'Contraer menú' => 'Collapse menu',
  'Menú' => 'Menu',
  'Ayuda' => 'Help',
]; return (zynkoLanguage()==='en') ? ($dictionary[$text]??$text) : $text; }

$lang=zynkoLanguage(); $appVersion='2.31.155'; try{$vq=appDb()->prepare("SELECT setting_value FROM system_settings WHERE setting_key='app_version' LIMIT 1");$vq->execute();$vv=$vq->fetchColumn();if(is_string($vv)&&trim($vv)!==''&&version_compare(trim($vv),$appVersion,'>'))$appVersion=trim($vv);}catch(Throwable $e){} $brand='ZYNKO'; $bot='NIVO'; $company=$_SESSION['user']['company']??'Empresa'; $displayName=$_SESSION['user']['name']??'Usuario'; $role=$_SESSION['user']['role']??'agent'; $branding=[];$planLabel='Sin plan';$userTheme='system';$contextHelp=1;$uiPreferences=[]; try{$q=appDb()->prepare('SELECT * FROM branding_settings WHERE tenant_id=?');$q->execute([$_SESSION['user']['tenant_id']]);$branding=$q->fetch()?:[];$brand=$branding['app_title']?:'ZYNKO';$q=appDb()->prepare('SELECT sp.name,ts.status FROM tenant_subscriptions ts JOIN subscription_plans sp ON sp.id=ts.plan_id WHERE ts.tenant_id=?');$q->execute([$_SESSION['user']['tenant_id']]);if($pl=$q->fetch())$planLabel=$pl['name'].' · '.ucfirst($pl['status']);$q=appDb()->prepare('SELECT theme,context_help,ui_preferences_json FROM user_preferences WHERE user_id=?');$q->execute([$_SESSION['user']['id']]);if($pref=$q->fetch()){$userTheme=$pref['theme']?:'system';$contextHelp=(int)$pref['context_help'];$decoded=json_decode((string)($pref['ui_preferences_json']??''),true);if(is_array($decoded))$uiPreferences=$decoded;}}catch(Throwable $e){}
$initials=''; foreach(preg_split('/\s+/',trim($displayName)) as $part){if($part!=='')$initials.=mb_strtoupper(mb_substr($part,0,1)); if(mb_strlen($initials)>=2)break;} if($initials==='')$initials='U';
$rtEnv=envConfig(zynkoEnvFile($root)); $rtPayload=['tenant_id'=>(int)($_SESSION['user']['tenant_id']??0),'user_id'=>(int)($_SESSION['user']['id']??0),'exp'=>time()+43200]; $rtJson=json_encode($rtPayload,JSON_UNESCAPED_SLASHES); $rtB64=rtrim(strtr(base64_encode($rtJson),'+/','-_'),'='); $rtKey=$rtEnv['APP_KEY']??''; $rtSig=preg_match('/^[a-f0-9]{64}$/i',$rtKey)?hash_hmac('sha256',$rtB64,hex2bin($rtKey),true):''; $rtToken=$rtB64.'.'.rtrim(strtr(base64_encode($rtSig),'+/','-_'),'='); $rtHost=$rtEnv['WS_PUBLIC_HOST']??($_SERVER['HTTP_HOST']??'127.0.0.1'); $rtHost=preg_replace('/:\d+$/','',$rtHost); $rtPort=(int)($rtEnv['WS_PUBLIC_PORT']??($rtEnv['WS_PORT']??8080)); $rtScheme=strtolower(trim((string)($rtEnv['WS_PUBLIC_SCHEME']??''))); if(!in_array($rtScheme,['ws','wss'],true))$rtScheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'wss':'ws'; $rtUrl=trim((string)($rtEnv['WS_PUBLIC_URL']??'')); if($rtUrl==='')$rtUrl=$rtScheme==='wss'?'wss://'.$rtHost.'/ws':'ws://'.$rtHost.':'.$rtPort;
$channelHealth=['total'=>0,'connected'=>0,'warning'=>0]; try{$q=appDb()->prepare("SELECT COUNT(*) total,SUM(status='connected') connected,SUM(status='warning') warning FROM channels WHERE tenant_id=?");$q->execute([$_SESSION['user']['tenant_id']]);$channelHealth=array_merge($channelHealth,$q->fetch()?:[]);}catch(Throwable $e){}
$platformOwner=isPlatformOwner();$zynkoPlanContext=zynkoPlanContext(appDb(),(int)($_SESSION['user']['tenant_id']??0),$platformOwner);$impersonating=zynkoIsImpersonating();$platformContext=$_SESSION['zynko_platform_context']??null;
$menus=[
'dashboard'=>['fa-solid fa-chart-line','Dashboard',[]],
'inbox'=>['fa-solid fa-inbox','Bandeja',[['?page=inbox','Conversaciones','fa-comments'],['?page=inbox&assignment=unassigned','Sin asignar','fa-user-clock']]],
'channels'=>['fa-solid fa-comments','Canales',[['?page=channels','Canales conectados','fa-link'],['?page=integrations','Integraciones','fa-plug'],['?page=channels#connection','Conexión y estado','fa-signal']]],
'webchat'=>['fa-solid fa-message','NIVO Web Chat',[['?page=webchat','Configurar widget','fa-sliders'],['?page=webchat#installations','Sitios autorizados','fa-globe'],['?page=surveys','Encuestas y satisfacción','fa-star']]],
'users'=>['fa-solid fa-users','Usuarios',[['?page=users#usersDirectoryPanel','Directorio','fa-address-book'],['?page=users#teams','Roles y equipos','fa-people-group'],['?page=users#departments','Departamentos','fa-building-user']]],
'companies'=>['fa-solid fa-building-shield','Empresas',[['?page=companies#companyGrid','Directorio de empresas','fa-building']]],
'chatbot'=>['fa-solid fa-wand-magic-sparkles',$bot.' · IA',[['?page=chatbot','Configuración de NIVO','fa-robot'],['?page=chatbot#knowledge','Conocimiento','fa-book-open'],['?page=automations','Automatizaciones','fa-diagram-project'],['?page=chatbot#handoff','Transferencia humana','fa-headset']]],
'billing'=>['fa-solid fa-credit-card','Suscripción',[]],
'email'=>['fa-solid fa-envelope','Correo y notificaciones',[['?page=email','Proveedor de correo','fa-paper-plane']]],
'settings'=>['fa-solid fa-gear','Configuración',[['?page=settings','Empresa y marca','fa-building'],['?page=settings#experience','Experiencia','fa-sliders'],...(isMainOwnerOnly()?[['?page=public-showcase','Sitio público · imágenes','fa-images']]:[]),['?page=logs','Logs y diagnóstico','fa-list-check'],['?page=documentation','Documentación y versiones','fa-book']]],
'onboarding'=>['fa-solid fa-compass','Inicio guiado',[]]];
if(zynkoCanViewIncidents())$menus['incidents']=['fa-solid fa-triangle-exclamation','Centro de incidencias',[]];
$menuTones=['dashboard'=>'sky','inbox'=>'teal','channels'=>'teal','webchat'=>'blue',
    'users'=>'purple','companies'=>'blue','chatbot'=>'purple','billing'=>'gold',
    'email'=>'sky','settings'=>'slate','onboarding'=>'teal','incidents'=>'amber'];
$shortcutTones=[
    'fa-comments'=>'teal','fa-user-clock'=>'amber','fa-link'=>'teal','fa-plug'=>'blue','fa-signal'=>'amber',
    'fa-sliders'=>'blue','fa-globe'=>'teal','fa-star'=>'gold','fa-address-book'=>'blue','fa-people-group'=>'purple',
    'fa-building-user'=>'teal','fa-building'=>'blue','fa-robot'=>'purple','fa-book-open'=>'blue',
    'fa-diagram-project'=>'purple','fa-headset'=>'teal','fa-paper-plane'=>'sky','fa-images'=>'purple',
    'fa-list-check'=>'amber','fa-book'=>'teal',
];
foreach($menus as $key=>&$menu){
  $menu[1]=zynkoUiText($menu[1]);
  foreach($menu[2] as &$submenu){
    $submenu[1]=zynkoUiText($submenu[1]);
    $submenu[3]=$shortcutTones[$submenu[2]]??$menuTones[$key]??'blue';
  }
  unset($submenu);
}
unset($menu);
$roleLabel=zynkoUiText(['owner'=>'Propietario','admin'=>'Administrador','supervisor'=>'Supervisor','agent'=>'Agente'][$role]??ucfirst($role));
$languageLink=static function(string $locale) use($page):string{
    $params=['action'=>'lang','lang'=>$locale,'page'=>$page??'dashboard'];
    foreach(['id','conversation','assignment','security_panel','q','kind','outcome','from','until','advanced','size','p','history_page','history_size','history_q','mail_page','mail_size','mail_q'] as $key){
        if(is_string($_GET[$key]??null))$params[$key]=$_GET[$key];
    }
    return htmlspecialchars('?'.http_build_query($params),ENT_QUOTES,'UTF-8');
};
$accountRow=static function(?string $href,string $id,string $icon,string $tone,string $title,string $description):void {
    $tag=$href===null?'button':'a';
    $attrs=$href===null?'type="button"':'href="'.htmlspecialchars($href,ENT_QUOTES,'UTF-8').'"';
    if($id!=='')$attrs.=' id="'.$id.'"';
    echo '<'.$tag.' '.$attrs.' class="zynko-account-option">';
    echo '<i class="fa-solid '.$icon.' zynko-semantic-icon" data-tone="'.$tone.'" aria-hidden="true"></i>';
    echo '<span><b>'.htmlspecialchars(zynkoUiText($title)).'</b><small>'.htmlspecialchars(zynkoUiText($description)).'</small></span>';
    echo '<i class="fa-solid fa-chevron-right zynko-account-chevron" aria-hidden="true"></i></'.$tag.'>';
};
$title=zynkoUiText($title);$planLabel=zynkoUiText($planLabel);
if(!$platformOwner&&($zynkoPlanContext['plan_code']??'')==='api_only'){foreach(array_keys($menus) as $moduleCode)if(!zynkoPlanAllowsPage($zynkoPlanContext,$moduleCode))unset($menus[$moduleCode]);}
$sidebarParentMap=['surveys'=>'webchat','logs'=>'settings','automations'=>'chatbot','integrations'=>'channels','documentation'=>'settings','public-showcase'=>'settings'];
$sidebarActiveMenu=$sidebarParentMap[$page]??$page
?>
<!doctype html><html lang="<?=$lang?>" class="select2-preload"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content"><meta name="theme-color" content="#0f172a"><meta name="robots" content="noindex,nofollow,noarchive"><title><?=htmlspecialchars($title)?> · <?=$brand?></title><link rel="icon" href="<?=htmlspecialchars($branding['favicon_path']??'assets/img/favicon.svg')?>"><link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css"><link rel="stylesheet" href="assets/css/app.css?v=<?=filemtime(__DIR__.'/../../../public/assets/css/app.css')?>"><link rel="stylesheet" href="assets/vendor/select2/select2.min.css?v=<?=filemtime(__DIR__.'/../../../public/assets/vendor/select2/select2.min.css')?>"><link rel="stylesheet" href="assets/css/zynko-ui.css?v=<?=filemtime(__DIR__.'/../../../public/assets/css/zynko-ui.css')?>"><script>window.ZYNKO_THEME=<?=json_encode($userTheme)?>;window.ZYNKO_CONTEXT_HELP=<?=json_encode((bool)$contextHelp)?>;window.ZYNKO_UI_PREFS=<?=json_encode($uiPreferences,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;(function(){var t=window.ZYNKO_THEME||localStorage.getItem('zynko.theme')||'system';localStorage.setItem('zynko.theme',t);var dark=t==='dark'||(t==='system'&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches);if(dark)document.documentElement.classList.add('theme-dark');})();window.ZYNKO_REALTIME={url:<?=json_encode($rtUrl,JSON_UNESCAPED_SLASHES)?>,token:<?=json_encode($rtToken)?>};window.ZYNKO_DEBUG=false;window.ZYNKO_COMPANY=<?=json_encode($company,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;</script></head>
<body class="<?=($page==='inbox')?'page-inbox':''?>"><?php if($page==='inbox'):?>
<script>
/* Apply saved Inbox geometry before the first visible elements are parsed. */
(function(){
  const key='zynko.inbox.layout.<?= (int)($_SESSION['user']['tenant_id']??0) ?>-<?= (int)($_SESSION['user']['id']??0) ?>';
  let prefs={},expanded=false;
  try{const saved=JSON.parse(localStorage.getItem(key)||'{}');if(saved&&typeof saved==='object'&&!Array.isArray(saved))prefs=saved;}catch(_){}
  try{expanded=localStorage.getItem('zynko.inbox.chatExpanded')==='1';}catch(_){}
  const phoneQuery='(max-width:600px), (max-height:500px) and (max-width:950px) and (pointer:coarse)';
  const phone=!!window.matchMedia&&window.matchMedia(phoneQuery).matches;
  const server=window.ZYNKO_UI_PREFS||{};
  for(const [name,cls] of [['hidden','sidebar-hidden'],['collapsed','sidebar-collapsed']]){
    const pref='sidebar.'+name;let value='0';
    if(Object.prototype.hasOwnProperty.call(server,pref))value=String(server[pref]);
    else try{value=localStorage.getItem('zynko.'+pref)||'0';}catch(_){}
    document.body.classList.toggle(cls,value==='1');
  }
  document.body.classList.toggle('zynko-phone',phone);
  const initial={key,prefs,expanded,phone};
  initial.prepareToolbar=function(el){
    el.classList.toggle('inbox-filters-hidden',!!prefs.filters);
    el.classList.toggle('phone-filters-open',phone);
  };
  initial.prepareLayout=function(el,hasConversation){
    el.classList.toggle('chat-expanded',expanded);
    el.classList.toggle('inbox-client-hidden',!!prefs.client&&!phone);
    if(phone){
      const view=hasConversation&&new URLSearchParams(location.search).has('conversation')?'chat':'list';
      el.dataset.phoneView=view;
      document.body.classList.toggle('phone-chat-active',view!=='list');
    }
  };
  initial.prepareControls=function(root){
    const tr=(es,en)=>document.documentElement.lang==='en'?en:es;
    root.querySelectorAll('[data-inbox-toggle]').forEach(b=>{
      const isFilter=b.dataset.inboxToggle==='filters',hidden=!!prefs[b.dataset.inboxToggle];
      const label=isFilter?(hidden?tr('Mostrar filtros','Show filters'):tr('Ocultar filtros','Hide filters')):(hidden?tr('Mostrar Cliente 360°','Show Client 360°'):tr('Ocultar Cliente 360°','Hide Client 360°'));
      b.setAttribute('aria-expanded',String(!hidden));b.setAttribute('aria-label',label);if(!isFilter)b.title=label;
      const icon=b.querySelector('i');if(icon)icon.className='fa-solid '+(isFilter?(hidden?'fa-chevron-down':'fa-chevron-up'):(hidden?'fa-chevron-left':'fa-chevron-right'));
    });
    const b=root.querySelector('#chatExpandBtn');if(b&&expanded){
      b.innerHTML='<i class="fa-solid fa-compress"></i> '+tr('Restaurar','Restore');
      b.setAttribute('aria-expanded','true');b.title=tr('Restaurar vista completa','Restore full view');
    }
  };
  window.ZynkoInboxInitial=initial;
})();
</script>
<?php endif?><div class="app"><aside id="sidebar"><div class="brand"><?php if(!empty($branding['logo_path'])):?><img src="<?=htmlspecialchars($branding['logo_path'])?>" class="brand-logo" alt=""><?php else:?><span class="brandmark">ZY</span><?php endif?><div><b><?=$brand?></b><small>Omnichannel SaaS</small></div><button class="side-collapse" id="sideCollapse" title="<?=zynkoUiText('Contraer menú')?>"><i class="fa-solid fa-angles-left"></i></button></div><nav><?php foreach($menus as $p=>$n): if($p==='companies'&&!$platformOwner)continue; if(!$platformOwner&&($zynkoPlanContext['plan_code']??'')==='api_only'&&!zynkoPlanAllowsPage($zynkoPlanContext,$p))continue; $planLocked=$p!=='incidents'&&!$platformOwner&&!zynkoPlanAllowsPage($zynkoPlanContext,$p); ?><a class="<?=$sidebarActiveMenu===$p?'active ':''?><?=$planLocked?'plan-locked':''?>" href="?page=<?=$p?>" data-menu="<?=$p?>" data-tone="<?=$menuTones[$p]??'blue'?>" <?=$planLocked?'data-plan-locked="1"':''?>><span><i class="<?=$n[0]?>"></i></span><b><?=$n[1]?></b><?php if($planLocked):?><i class="fa-solid fa-lock plan-menu-lock" title="<?=zynkoUiText('Requiere otro plan')?>"></i><?php elseif($n[2]):?><i class="fa-solid fa-chevron-right"></i><?php else:?><i></i><?php endif?></a><?php endforeach;?></nav><div class="aside-company"><small><?=zynkoUiText('EMPRESA')?></small><b><?=htmlspecialchars($company)?></b><span><?=htmlspecialchars($planLabel)?></span><small class="app-version"><i class="fa-solid fa-code-branch"></i> ZYNKO v<?=htmlspecialchars($appVersion)?></small></div></aside>
<div class="flyout" id="flyout" data-section-label="<?=htmlspecialchars(zynkoUiText('Accesos'),ENT_QUOTES,'UTF-8')?>"></div><div class="main"><header><div class="top-left"><button id="menu" aria-label="<?=zynkoUiText('Menú')?>"><i class="fa-solid fa-bars"></i></button><?php if(($zynkoPlanContext['plan_code']??'')!=='api_only'):?><button class="global-search" id="globalSearch"><i class="fa-solid fa-magnifying-glass"></i><span><?=zynkoUiText('Buscar conversaciones, contactos, usuarios, ajustes…')?></span><kbd>Ctrl K</kbd></button><?php endif?></div><div class="header-actions"><a class="header-public-site" href="?page=home" target="_blank" rel="noopener" title="<?=zynkoUiText('Visitar sitio público')?>"><i class="fa-solid fa-arrow-up-right-from-square"></i><span><?=zynkoUiText('Visitar sitio')?></span></a><a class="realtime-pill realtime-pill-link" id="realtimePill" href="?page=channels" data-total="<?= (int)$channelHealth['total'] ?>" data-connected="<?= (int)$channelHealth['connected'] ?>" data-warning="<?= (int)$channelHealth['warning'] ?>" title="<?=zynkoUiText('Ver y administrar canales')?>" aria-label="<?=htmlspecialchars(sprintf(zynkoUiText('Ver canales: %d conectados de %d configurados'),(int)$channelHealth['connected'],(int)$channelHealth['total']))?>"><i class="fa-solid fa-circle"></i><span>Canales <?= (int)$channelHealth['connected'] ?>/<?= (int)$channelHealth['total'] ?> · Auto</span></a><button id="fullscreenBtn" title="<?=zynkoUiText('Pantalla completa · oculta la barra de tareas')?>" aria-pressed="false"><i class="fa-solid fa-expand"></i></button><button id="theme" title="<?=zynkoUiText('Tema')?>"><i class="fa-solid fa-circle-half-stroke"></i></button><details class="header-language lang-menu"><summary aria-label="Idioma / Language"><i class="fa-solid fa-globe" aria-hidden="true"></i><span><?=strtoupper($lang)?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="lang-options"><a href="<?=$languageLink('es')?>" lang="es" aria-current="<?=$lang==='es'?'true':'false'?>">Español <?php if($lang==='es'):?><i class="fa-solid fa-check"></i><?php endif?></a><a href="<?=$languageLink('en')?>" lang="en" aria-current="<?=$lang==='en'?'true':'false'?>">English <?php if($lang==='en'):?><i class="fa-solid fa-check"></i><?php endif?></a></div></details><button class="help" id="helpBtn" title="<?=zynkoUiText('Ayuda')?>"><i class="fa-solid fa-circle-question"></i></button><div class="user-menu-wrap"><button class="user-chip" id="userMenuBtn" aria-controls="userDropdown" aria-expanded="false"><?php if(!empty($_SESSION['user']['avatar_path'])):?><img class="avatar-img top-avatar" src="<?=htmlspecialchars($_SESSION['user']['avatar_path'])?>" alt=""><?php else:?><span class="avatar"><?=htmlspecialchars($initials)?></span><?php endif?><span class="user-copy"><b><?=htmlspecialchars($displayName)?></b><small><?=htmlspecialchars($roleLabel)?></small></span><i class="fa-solid fa-chevron-down"></i></button><div class="user-dropdown" id="userDropdown"><div class="user-dropdown-head"><span class="avatar big"><?=htmlspecialchars($initials)?></span><div><b><?=htmlspecialchars($displayName)?></b><small><?=htmlspecialchars($_SESSION['user']['email']??'')?></small></div></div><?php
$accountRow('?page=security','','fa-shield-halved','teal','Seguridad de la cuenta','Contraseña, 2FA y sesiones');
if(($zynkoPlanContext['plan_code']??'')!=='api_only'){
    if($platformOwner||zynkoPlanAllowsPage($zynkoPlanContext,'settings'))$accountRow('?page=settings','','fa-user-gear','blue','Perfil y preferencias','Información personal e idioma');
    if($platformOwner||zynkoPlanAllowsPage($zynkoPlanContext,'users'))$accountRow('?page=users','','fa-users-gear','purple','Usuarios y equipo','Administra tu equipo de trabajo');
}else{
    $accountRow('?page=billing','','fa-credit-card','gold','Cuenta y suscripción','Consulta el plan y la facturación');
}
if($impersonating)$accountRow('?action=return_platform','','fa-arrow-left','amber','Volver a administración','Regresa a tu cuenta de administración');
$accountRow(null,'logoutBtn','fa-right-from-bracket','red','Cerrar sesión','Finaliza tu sesión de forma segura');
?></div></div></div></header><?php if($impersonating):?><div class="platform-assist-banner"><span><i class="fa-solid fa-user-secret"></i></span><div><b>Modo asistencia</b><small>Estás viendo ZYNKO como <?=htmlspecialchars($displayName)?> · <?=htmlspecialchars($company)?>. Tus acciones se ejecutan dentro de esta empresa.</small></div><a href="?action=return_platform"><i class="fa-solid fa-arrow-left"></i> Volver a mi administración</a></div><?php endif?><main>
<script>window.ZYNKO_MENUS=<?=json_encode(array_map(fn($x)=>$x[2],$menus),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;</script>