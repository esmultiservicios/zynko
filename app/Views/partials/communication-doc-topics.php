<?php
declare(strict_types=1);

// Shared customer guidance. Keep system administration and private runbooks out of this catalog.
return [
 'navegacion-premium'=>['compass','Navegación Premium','Premium navigation',
    'La barra lateral agrupa las funciones por responsabilidad. El plan y el rol determinan qué accesos aparecen.',
    'The sidebar groups features by responsibility. Your plan and role determine which links are available.','dashboard',[
    ['Inicio muestra indicadores. Bandeja gestiona conversaciones; Clientes abre la búsqueda, Cliente 360° y seguimientos.','Home shows indicators. Inbox manages conversations; Clients opens search, Customer 360 and follow-ups.'],
    ['Comunicaciones reúne canales, correo, plantillas y campañas. NIVO IA, NIVO Web Chat y Automatización tienen sus propias secciones.','Communications groups channels, email, templates and campaigns. NIVO AI, NIVO Web Chat and Automation have their own sections.'],
    ['APIs e Integraciones reúne credenciales, webhooks e historial. Reportes, Facturación y pagos, Organización y Ayuda completan el menú. Administración de plataforma depende del rol.','APIs and Integrations groups credentials, webhooks and history. Reports, Billing and payments, Organization and Help complete the menu. Platform administration depends on your role.'],
    ['Use el buscador global para llegar a una sección autorizada. Abra Mi cuenta para Perfil, Seguridad, Preferencias y Notificaciones.','Use global search to find an authorized section. Open My account for Profile, Security, Preferences and Notifications.'],
 ]],
 'clientes-seguimiento'=>['address-card','Clientes y seguimiento','Clients and follow-up',
    'Clientes reúne la búsqueda de contactos, Cliente 360° y las actividades vinculadas a la conversación.',
    'Clients groups contact search, Customer 360 and conversation activities.','inbox#contact-directory',[
    ['Abra Clientes → Directorio de clientes y busque el contacto. Seleccione su conversación y abra Cliente 360°.','Open Clients → Client directory and search for the contact. Select the conversation and open Customer 360.'],
    ['Use Actividades para consultar notas y Seguimientos para programar una fecha con responsable. Los recordatorios se destinan al responsable.','Use Activities to review notes and Follow-ups to schedule a date and assignee. Reminders are for the assignee.'],
    ['Si no aparece una conversación, compruebe empresa, canal, filtros y asignación. Solicite los permisos correspondientes al administrador.','If a conversation is missing, check company, channel, filters and assignment. Ask an administrator for the required permissions.'],
 ]],
 'guia-nivo-operacion'=>['robot','Configurar NIVO IA','Set up NIVO AI',
    'NIVO usa conocimiento aprobado por empresa y respeta la política de atención y la intervención humana.',
    'NIVO uses approved knowledge per company and follows the service policy and human intervention.','chatbot#knowledge',[
    ['En NIVO IA → Conocimiento, revise y apruebe las fuentes de su empresa. Ajuste Política de atención y Transferencia humana con un rol autorizado.','In NIVO AI → Knowledge, review and approve company sources. Configure Service policy and Human handoff with an authorized role.'],
    ['En Automatización → Editor de flujos, abra un borrador y use Simulador para probar un saludo, una consulta y un seguimiento. Guarde antes de publicar.','In Automation → Flow editor, open a draft and use Simulator to test a greeting, a question and a follow-up. Save before publishing.'],
    ['Si NIVO no responde, revise plan, canal, fuentes aprobadas y pausa por intervención humana. Pruebe primero en su simulador.','If NIVO does not answer, check plan, channel, approved sources and pause on human intervention. Test in your simulator first.'],
 ]],
 'widget-nivo-configuracion'=>['message','Instalar NIVO Web Chat','Install NIVO Web Chat',
    'El widget se instala con una clave exclusiva del sitio autorizado y usa el conocimiento de esa empresa.',
    'The widget uses its authorized site key and the knowledge of the company that owns it.','webchat#installations',[
    ['Abra NIVO Web Chat → Sitios autorizados. Añada el dominio exacto y copie el fragmento de instalación del sitio.','Open NIVO Web Chat → Authorized sites. Add the exact domain and copy the site installation snippet.'],
    ['Configure el saludo y la privacidad. Inserte el fragmento antes del cierre de body o en la sección global de scripts de su CMS.','Set greeting and privacy. Insert the snippet before the closing body tag or in the global script area of your CMS.'],
    ['Si el widget no aparece, revise el dominio, clave del sitio, rutas excluidas y último uso. Verifique la transferencia a Bandeja con una sesión de prueba.','If the widget is missing, check the domain, site key, excluded paths and last usage. Verify handoff to Inbox with a test session.'],
 ]],
 'threads'=>['at','Threads','Threads',
    'Threads gestiona interacciones públicas autorizadas. Un conector habilitado todavía requiere autorización de la cuenta.',
    'Threads manages authorized public interactions. An enabled connector still requires account authorization.','channels',[
    ['Abra Comunicaciones → Canales. Si Threads está deshabilitado, solicite al administrador revisar el catálogo, el plan y los cupos.','Open Communications → Channels. If Threads is disabled, ask an administrator to check the catalog, plan and channel limits.'],
    ['Pulse Vincular canal → Threads e inicie OAuth. Autorice la cuenta correcta. Las respuestas y menciones compatibles se muestran como interacciones públicas.','Select Link channel → Threads and start OAuth. Authorize the correct account. Supported replies and mentions appear as public interactions.'],
    ['Si se vence el acceso, use Reconectar sobre el canal existente. Revise la autorización en Meta antes de intentarlo otra vez. Threads no ofrece mensajes privados desde ZYNKO.','If access expires, reconnect the existing channel. Check Meta authorization before retrying. Threads private messages are unavailable in ZYNKO.'],
 ]],
 'whatsapp-api'=>['paper-plane','WhatsApp API','WhatsApp API',
    'WhatsApp API usa una credencial de integración, un canal permitido y plantillas aprobadas cuando correspondan.',
    'WhatsApp API uses an integration credential, an allowed channel and approved templates when required.','integrations#api-whatsapp',[
    ['Vaya a APIs e Integraciones → Credenciales y permisos. Consulte v1/channels y v1/whatsapp/templates con los scopes correspondientes.','Go to APIs and Integrations → Credentials and permissions. Query v1/channels and v1/whatsapp/templates with the required scopes.'],
    ['Use el nombre, idioma y parámetros de la plantilla aprobada para ese canal. Conserve el encabezado Idempotency-Key.','Use the name, language and parameters of the approved template for that channel. Keep the Idempotency-Key header.'],
    ['Si se pierde el acuse, consulte v1/requests/status con la operación, canal y clave originales. Revise Salud del webhook si falta la entrada en Bandeja.','If an acknowledgement is lost, query v1/requests/status with the original operation, channel and key. Check Webhook health if an inbound message is missing from Inbox.'],
 ]],
 'correo-electronico'=>['envelope','Correo electrónico y transportes','Email and transports',
    'El Centro de correo separa los transportes SMTP y Microsoft Graph de las identidades de remitente.',
    'The Email Center separates SMTP and Microsoft Graph transports from sender identities.','email#mail-overview',[
    ['Abra Comunicaciones → Correo electrónico → Transportes. Seleccione SMTP o Microsoft Graph. El proveedor principal conserva las notificaciones y la recepción.','Open Communications → Email → Transports. Select SMTP or Microsoft Graph. The primary provider keeps notifications and inbound mail.'],
    ['Configure SMTP con TLS o autorice el buzón en Microsoft Graph. Para recepción configure Graph entrante o IMAP y valide la conexión por separado.','Configure SMTP with TLS or authorize the mailbox in Microsoft Graph. For incoming mail, configure inbound Graph or IMAP and test it separately.'],
    ['Si el correo falla, revise Diagnóstico e Historial. Una aceptación del proveedor indica que recibió la solicitud de envío.','If mail fails, check Diagnostics and History. Provider acceptance means it accepted the send request.'],
 ]],
 'email-identidades'=>['address-card','Identidades para Email API','Email API sender identities',
    'Email API admite remitentes verificados y autorizados por aplicación, ambiente y propósito.',
    'Email API supports verified senders authorized by application, environment and purpose.','email#mail-identities',[
    ['Abra Comunicaciones → Correo electrónico → Identidades de remitentes. Asocie el buzón con el transporte y ejecute Enviar prueba a mi correo.','Open Communications → Email → Sender identities. Associate the mailbox with its transport and select Send test to my email.'],
    ['Abra Aplicaciones autorizadas. Seleccione la integración, el ambiente y el propósito. Puede elegir una identidad predeterminada para ese ámbito.','Open Authorized applications. Select the integration, environment and purpose. You can choose a default identity for that scope.'],
    ['Si cambian las credenciales del transporte, verifique de nuevo la identidad. Ante un 403, confirme el plan, el scope y el ambiente de la credencial.','If transport credentials change, verify the identity again. For HTTP 403, check the plan, scope and credential environment.'],
 ]],
 'email-api'=>['code','Email API, plantillas y adjuntos','Email API, templates and attachments',
    'Email API admite texto y HTML, plantillas versionadas y adjuntos privados con caducidad.',
    'Email API supports text and HTML, versioned templates and private attachments with expiration.','integrations#api-email',[
    ['Cree una clave Email API sin canal de mensajería. Consulte v1/email/identities con el ambiente y propósito antes de enviar.','Create an Email API key without a messaging channel. Query v1/email/identities with the environment and purpose before sending.'],
    ['Para usar una plantilla, indique su versión y variables. Los adjuntos en línea admiten PDF, PNG, JPG y TXT, hasta cinco archivos y 1.5 MB en total.','To use a template, provide its version and variables. Inline attachments support PDF, PNG, JPG and TXT, up to five files and 1.5 MB total.'],
    ['Use la misma Idempotency-Key si se pierde el acuse. Ante estado incierto, concilie con evidencia del proveedor antes de reenviar.','Keep the same Idempotency-Key after a lost acknowledgement. For an uncertain status, reconcile using provider evidence before retrying.'],
 ]],
 'webhooks-diagnostico'=>['share-nodes','Webhooks y diagnóstico','Webhooks and diagnostics',
    'Los eventos autenticados informan cambios de una integración autorizada. El historial REST permite recuperar el estado después de una interrupción.',
    'Authenticated events report changes for an authorized integration. REST history recovers the state after an interruption.','integrations#outgoing-webhooks',[
    ['Abra APIs e Integraciones → Webhooks salientes. Elija la credencial y los eventos del servicio. Para Email API seleccione Estado de correo.','Open APIs and Integrations → Outgoing webhooks. Choose the credential and service events. For Email API, select Email status.'],
    ['En el receptor, valide la firma HMAC con el cuerpo original y la vigencia. Deduzca duplicados por event_id. Si estuvo Offline, consulte el estado de la solicitud.','In the receiver, verify the HMAC signature over the original body and check its age. Deduplicate by event_id. If offline, query request status.'],
    ['Ante un 401 revise la credencial. Ante un 403 confirme scopes y plan. Ante un 409 revise idempotencia o conciliación. Para infraestructura use Salud del sistema con un rol autorizado.','For 401, check the credential. For 403, check scopes and plan. For 409, check idempotency or reconciliation. For infrastructure, use System health with an authorized role.'],
 ]],
];
