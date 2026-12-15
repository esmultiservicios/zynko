# Matriz de capacidades omnicanal · ZYNKO V2.31.103

| Capacidad | Estado en ZYNKO | Nota operativa |
|---|---|---|
| SaaS multiempresa | Operativo | Aislamiento por tenant, planes, usuarios y roles. |
| CRM omnicanal | Operativo | Contactos, identidades, conversaciones, categorías, etiquetas y seguimiento. |
| Bandeja WhatsApp | Preparada/operativa con proveedor | Requiere canal WhatsApp autorizado. |
| NIVO IA / chatbot | Operativo | Reglas, conocimiento, OpenAI opcional y handoff. |
| Automatización de conversaciones | Operativo | Flujos activos se evalúan al recibir mensajes por Web Chat y API. |
| API / Webhooks | Operativo | API autenticada y webhooks salientes. |
| Instagram Messaging | Preparado | Requiere autorización oficial de Meta. |
| Instagram Comment-to-DM | Configurable | Reglas persistentes; ejecución externa depende de permisos de Instagram/Meta. |
| Facebook Messenger | Preparado | Requiere autorización oficial de Meta. |
| Constructor visual | Operativo | Disparador, canal, condición y acción estructurados. |
| Campañas WhatsApp | Operativo en preparación/segmentación | Audiencias persistentes; despacho exige canal y plantillas oficiales cuando corresponda. |
| Llamadas WhatsApp + IA | Configurable | Perfil NIVO listo; la llamada requiere Calling API/proveedor compatible habilitado. |
| Telegram + chatbot | Arquitectura preparada | Catálogo y NIVO contemplan Telegram; no se simula conexión mientras falte conector real. |
| Múltiples agentes | Operativo | Roles, equipos, asignación y sesiones. |
| WhatsApp por QR | No se presenta como API Oficial Meta | El QR de WhatsApp Web y Cloud API oficial son mecanismos diferentes; no se incluye un puente no oficial disfrazado de integración Meta. |

## Principio de estado real

ZYNKO no debe mostrar un canal o entrega como conectada/enviada si el proveedor no confirmó la operación. Las funciones dependientes de Meta, WhatsApp Calling u otros servicios externos se activan únicamente con credenciales y permisos reales.


## Integraciones añadidas en V2.31.103
- WhatsApp Cloud API: envío/recepción mediante Graph API y webhook por canal.
- WhatsApp por QR: servicio bridge Node.js con sesión persistente, QR, recepción y envío.
- Messenger e Instagram Messaging: entrada por webhooks Meta y salida por Graph API.
- Instagram Comment-to-DM: evento de comentario enlazado a reglas sociales activas.
- Telegram: Bot API para envío y webhook para recepción.
- Campañas de WhatsApp: preparación de audiencia y despacho real por lotes; soporta plantillas Meta cuando se configura `template_name`.
- Llamadas WhatsApp + NIVO IA: webhook de orquestación que registra sesiones y entrega al proveedor el perfil de voz, prompt y política de handoff. La capa de audio/transporte sigue siendo responsabilidad de Meta/proveedor compatible.

## Plan de desarrollo · Llamadas omnicanal en Bandeja

**Estado en v2.31.195** · Diseño, investigación e implementación futura pendientes. La orquestación de perfiles de voz de NIVO descrita arriba tiene su propio alcance operativo.

### Diseño pendiente

- Incorporar llamadas de voz entrantes y salientes, videollamadas y uso compartido de pantalla según las capacidades autorizadas para cada canal.
- Usar las referencias visuales adjuntas del 14 de diciembre de 2026 para el encabezado de conversación y los visores. El encabezado reserva acciones compactas con iconos semánticos para voz, video y pantalla. El visor compacto de voz incluye identidad del interlocutor, estado confirmado, duración, silencio, selección de audio y finalización. El visor de video incluye vista del participante, controles de micrófono, cámara, audio, pantalla y finalización. Ambos deben poder minimizarse y ampliarse sin interrumpir la llamada.
- Diseñar avisos de llamada entrante con acciones de aceptar y rechazar. Mostrar el historial en la conversación con dirección, participantes, responsables, marcas de tiempo y resultado confirmado.

### Investigación pendiente

- Evaluar WhatsApp Calling API y verificar por separado los permisos y capacidades oficiales de Messenger e Instagram. Para NIVO Web Chat, evaluar WebRTC, señalización, conectividad y permisos de captura. Aplicar la misma evaluación a futuros canales.
- Verificar por canal disponibilidad de voz entrante y saliente, video, pantalla, eventos de estado y requisitos de autorización. Confirmar restricciones de cuenta, consentimiento y compatibilidad de dispositivos antes de comprometer el alcance.

### Implementación futura

- Diseñar un ciclo de llamada compartido con adaptadores por canal. Reutilizar la identidad de la conversación y los componentes de notificación, visor y auditoría. Validar permisos de operador y pertenencia a empresa en cada acción, evento y consulta del historial. Aplicar deduplicación de eventos y proteger los registros y recursos de medios por empresa.
- Mostrar una acción únicamente cuando el canal y la empresa estén autorizados y exista un recorrido funcional verificado. El estado de llamada, la duración y el desenlace deben reflejar eventos confirmados.
