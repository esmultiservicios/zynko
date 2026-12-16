# Inventario para la reestructuración integral de ZYNKO

Base de revisión: árbol local v2.31.198. Inventario documental de rutas, vistas, permisos y servicios. La disponibilidad para una empresa concreta depende de su configuración, plan, rol y autorizaciones del proveedor. La propuesta queda pendiente de aprobación. Las rutas de la matriz usan el parámetro page.

| Menú y rutas actuales | Pantallas y configuración actual | Ubicación principal propuesta |
|---|---|---|
| Dashboard · dashboard | Indicadores, atención operativa y administración legal institucional | **Inicio → Resumen**. Accesos rápidos al trabajo. Edición legal en **Plataforma → Portal y contenido** |
| Bandeja → Conversaciones / Sin asignar · inbox, inbox&assignment=unassigned | Mensajes, filtros, asignación, transferencia, categorías, notas, seguimiento, Cliente 360°, avisos, adjuntos, editor y trazabilidad | **Operación → Bandeja**. Sin asignar como filtro. **Operación → Clientes** sería el directorio principal cuando se apruebe su pantalla. Cliente 360° conserva su acceso contextual |
| Canales → Canales conectados / Conexión y estado · channels, channels#connection | Catálogo, alta, credenciales, validación, vínculo, reconexión y salud. WhatsApp Cloud y Coexistence, Messenger, Instagram, Threads público y demás conectores según su disponibilidad. Administración de plantillas de WhatsApp | **Comunicaciones → Canales**. **Comunicaciones → Plantillas WhatsApp** usa la misma fuente y delimita por cuenta y canal |
| Canales → Integraciones · integrations | Catálogo de aplicaciones, detalles y conexiones, claves, scopes, políticas, webhooks firmados, historial API | **Integraciones → Aplicaciones / Claves y permisos / Webhooks salientes / Historial API**. Enlaces contextuales desde Canales |
| NIVO Web Chat → Widget / Sitios / Encuestas · webchat, webchat#installations, surveys | Experiencia, instalaciones, sitios, vista previa y satisfacción. Recepción en Bandeja | **Comunicaciones → Web Chat** para widget, instalaciones y configuración de encuesta. **Análisis → Satisfacción** para resultados |
| NIVO IA → Configuración / Política / Flujos / Conocimiento / Aprendizaje / Automatizaciones / Transferencia · chatbot, #attention-policy, #conversation-flows, #knowledge, #learning, #handoff, automations | Política de atención, conocimiento, soluciones, módulos, aprendizaje supervisado, multimedia IA, flujos y simulador. Automatizaciones aloja reglas sociales, campañas y perfiles de llamadas | **NIVO y automatización → Atención / Conocimiento / Flujos y simulador / Automatizaciones**. **Comunicaciones → Campañas** para campañas. Los perfiles de llamadas se gestionan desde el canal compatible |
| Correo y notificaciones → Proveedor · email, email#mail-history | Preferencias de sonido y escritorio, proveedores, remitentes por propósito, recepción, pruebas e historial | **Comunicaciones → Correo** para transportes, identidades, recepción e historial. **Mi cuenta → Notificaciones** para preferencias, con controles rápidos en Bandeja |
| Usuarios → Directorio / Roles y equipos / Departamentos · users#usersDirectoryPanel, users#teams, users#departments | Altas, edición, equipo, roles, departamentos y sesiones administradas | **Organización → Personas y acceso**. Sesiones propias en **Mi cuenta → Seguridad** |
| Empresas → Directorio · companies#companyGrid | Empresas, usuarios por empresa y asignación de plan | **Plataforma → Empresas**. En la ficha, enlace contextual al área comercial |
| Suscripción · billing | Consulta de suscripción, planes, solicitudes y asignaciones según rol | **Organización → Suscripción** para la empresa. **Plataforma → Planes y suscripciones** para catálogo y asignaciones |
| Configuración → Empresa y marca / Experiencia · settings#identity, #branding, #experience | Identidad, marca y preferencias de experiencia | **Organización → Empresa y marca**. **Mi cuenta → Preferencias** para lo personal |
| Configuración → Salud / Monitoreo / Logs y Centro de incidencias · settings#server-health, #service-monitor, #server-environment, #meta-platform, logs, incidents | Monitor, alertas, salud, registros, incidencias, entorno, credenciales de plataforma y mantenimiento | **Operación → Incidencias** para atención. **Plataforma → Salud y operación técnica** para monitor, entorno y Meta. **Plataforma → Auditoría y diagnóstico** para registros |
| Configuración → Sitio público / Documentación · public-showcase, documentation y secciones de sitio, FAQ, SEO y versión en settings | Recursos y edición del portal, ayuda compartida ES/EN y versiones | **Plataforma → Portal y contenido** para edición. **Ayuda → Documentación y versiones** para consulta según audiencia |
| Inicio guiado · onboarding | Activación y enlaces por etapa | **Inicio → Puesta en marcha**, con enlaces a los propietarios de cada configuración |
| Menú de cuenta · security | Perfil, contraseña, autenticador, recuperación, sesiones y dispositivos. Reautenticación y expiración compartidas | **Mi cuenta → Perfil / Seguridad / Preferencias** |
| Reportes distribuidos | Indicadores de Dashboard, satisfacción, historiales y exportaciones por módulo. El router no declara una pantalla reports | **Análisis → Indicadores / Satisfacción / Exportaciones** como índice futuro. Exportar desde el listado original sigue siendo un acceso rápido |
| Portal público · home, login, register, verify-email, forgot-password, reset-password | Sitio, acceso, registro y recuperación. Condiciones, privacidad, eliminación y comercial tienen entradas propias | **Portal público → Producto / Ayuda / Acceso**, conservando URLs y controles |

## Permisos, rutas técnicas y accesos duplicados

- La [navegación](../app/Views/partials/top.php) combina menú lateral, submenús, cuenta y accesos contextuales. El [router](../public/index.php) verifica sesión, rol y plan. El [control de planes](../app/Support/Plan.php) limita módulos y canales y distingue acceso institucional y plan solo API.
- Correo, Integraciones y Logs requieren propietario o administrador sin suplantación para historial administrativo. Empresas exige plataforma y Sitio público, propietario institucional. Incidencias admite supervisores con acceso a Bandeja para consulta y reserva cambios para propietario o administrador sin suplantación. Bandeja conserva restricciones por empresa, conversación, rol y departamento. Las operaciones sensibles mantienen CSRF y confirmación de identidad.
- La API REST usa api.php?r=v1/… con Bearer, scopes y vínculo de empresa, integración y canal. El catálogo de plantillas, historial, estados y conciliación permanecen en ese contrato. provider-webhook.php, los callbacks de Threads, webchat-api.php, channel-media.php, release-health.php, monitor-agent.php e install.php son entradas técnicas con sus controles propios.
- Conexión y salud se consultan desde Canales, indicadores y monitor. La ficha de canal posee su configuración. Integraciones posee las claves y suscripciones. La ficha de empresa ofrece contexto del plan y el área de suscripción posee sus cambios. Logs, incidencias e historial de correo describen hechos distintos y enlazan entre sí conservando filtros cuando corresponda.
- Las plantillas de WhatsApp, las respuestas rápidas, los borradores NIVO y las plantillas de correo tienen propietarios distintos. Los accesos de selección desde Bandeja o desde una aplicación apuntan al catálogo autorizado correspondiente.

## Modales y piezas reutilizables

| Pantalla | Modales y controles identificados |
|---|---|
| Bandeja | Nueva conversación, contacto, asignación, transferencia, acciones, Cliente 360°, respuestas rápidas, información de mensaje, reenvío, multimedia y categorías |
| Canales e Integraciones | Catálogo, administración y configuración de canal, detalles y configuración de conexión, consultar/crear/mostrar/editar clave API y alta de webhook |
| NIVO y Web Chat | Fuente web, conocimiento, solución, módulo y regla, diseñador y simulador, automatizaciones, reglas sociales, campañas, perfil de llamada, vista previa e instalación |
| Empresas, Usuarios, Suscripción y Dashboard | Alta de empresa, plan y usuarios de empresa, alta y edición de usuario, sesiones, editor de plan y administración legal |
| Compartidos | ZynkoModal y foco, Select2, confirmaciones e identidad, sesión expirada, buscador global, notificaciones, menús Acciones, Detalle/Miniatura, paginación, Excel/PDF y compositor omnicanal |

En una fase aprobada, conservar las rutas directas y anclas con alias compatibles. Verificar entradas directas, historial del navegador, permisos, reautenticación, enlaces rápidos, temas y tamaños antes de activar cambios de navegación.

## Correo actual y brechas

| Área | Implementación vigente | Brecha para el servicio externo |
|---|---|---|
| Envío | NotificationService ejecuta SMTP TLS/SSL o Microsoft Graph. Correo y notificaciones administra proveedores, activación y pruebas | Admisión y contrato Email API, permisos por aplicación y elección explícita del transporte autorizado |
| Credenciales y remitentes | Proveedor activo por empresa, secretos cifrados. Graph admite rutas por propósito para notificaciones, seguridad, suscripciones y soporte, con prueba por buzón. SMTP usa su remitente configurado | Varias identidades verificadas por empresa y aplicación. Separar identidad de remitente, credencial de transporte y clave API |
| Recepción | InboundEmailService y bin/email-inbound-poll.php consultan IMAP o Graph y alimentan el canal de correo en Bandeja. IMAP depende de su extensión y Graph de autorización de lectura | La política de recepción permanece separada del envío externo |
| Plantillas y adjuntos | EmailTemplates renderiza correo institucional de acceso, altas, suscripción y monitor. El transporte activo admite recursos inline CID. EmailService.reference.php es una referencia, no evidencia de disponibilidad de una API de adjuntos | Plantillas versionadas por empresa/aplicación y adjuntos privados con límites, validación y caducidad |
| Colas e historial | notification_log y email#mail-history registran el transporte y el resultado. Seguimientos y monitores tienen procesos específicos programados. El servicio activo de notificaciones ejecuta y registra sus envíos | Cola durable general de Email API, deduplicación, acuses recuperables y estados diferenciados |
| Entrega | La aceptación SMTP o Graph registra el resultado de ese transporte | Entrega y rebote requieren evidencias propias del proveedor. Reutilizar el servicio de eventos firmados para publicar estados verificables |

[Correo entrante y remitentes Graph](EMAIL_INBOUND.md) · [Plan Maestro](PLAN_MAESTRO_ZYNKO.md).
