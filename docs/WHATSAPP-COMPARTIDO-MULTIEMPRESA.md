## Infraestructura · v2.31.178

Administración cifrada de sondas API y NIVO desde Monitoreo operativo. Se conservan systemd para WebSocket y las publicaciones, y el Cron existente para comprobaciones y alertas. Pendiente la aceptación funcional en WEB01.

# WhatsApp multiempresa · Alcance y plan maestro

## Infraestructura · v2.31.177

Se corrigió la entrada directa desde el Dashboard y la sincronización de secciones en Configuración, NIVO IA y NIVO Web Chat. Queda pendiente la matriz autenticada de todos los accesos en Laragon.

## Infraestructura · v2.31.176

WEB01 confirmó dos publicaciones consecutivas con **Update from Remote → Deploy HEAD Commit**. La segunda tardó 148 segundos y dejó v2.31.175 accesible con WebSocket operativo. SHA informado: `3fd6c80ab1ca6b935288bbfb03d405a690c3821d`.

Clasificación conservadora de cambios y mantenimiento bilingüe con etapas reales. Pendientes la aceptación funcional final y la verificación de v2.31.176 en WEB01.

## Infraestructura · 2.31.175

WEB01 publicó ZYNKO v2.31.175 (`561200c2e09167b30f38e16c46471b66fb521c98`) mediante **Update from Remote → Deploy HEAD Commit**. cPanel confirmó que **Last Deployed SHA** coincidía con HEAD.

La instalación de systemd fue exitosa. El ejecutor identificó WebSocket, verificó el propietario y los permisos de señalización, preparó 51 archivos, activó el mantenimiento y detuvo el daemon correctamente.

El registro Git anterior se retiró conservando los archivos de producción. El repositorio **ZYNKO - Staging** pasó a llamarse **ZYNKO** en cPanel y conserva `/home/esmultiservicios/repositories/zynko`. Producción sigue en `/home/esmultiservicios/public_html/zynkocloud.app`.

Quedan pendientes la aceptación funcional final y la validación de la siguiente publicación consecutiva.

La arquitectura de despliegue es la [referencia institucional para IZZY y CAMI](WEB01-ZYNKO-2.31.171.md).

## Estado y elegibilidad

La modalidad compartida para terceros queda sin activaciones ni tráfico. La política exige una identidad y afiliación veraces, consentimiento y respeto de la baja. Para iniciar conversaciones o enviar fuera de la ventana de servicio se requieren plantillas aprobadas. Un prefijo con el nombre comercial dentro del mensaje no acredita la elegibilidad del número, de la cuenta ni de la plantilla para este modelo. La documentación pública consultada no confirma la autorización de esta combinación de número, cuenta y empresas. [Política de mensajería de WhatsApp Business](https://whatsappbusiness.com/policy/).

La alternativa disponible es incorporar cada empresa mediante su propia cuenta y número, usando la conexión de WhatsApp de ZYNKO y el flujo de incorporación que corresponda. Para operaciones como proveedor, revisar la verificación de Tech Provider y los permisos de la aplicación en Meta. La Bandeja y la API conservan sus contratos y derechos por empresa y plan. [WhatsApp Business Platform para desarrolladores](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview/) · [Requisitos de Tech Providers](https://developers.facebook.com/docs/development/release/tech-providers).

Antes de habilitar el modelo compartido se necesita evidencia de elegibilidad para la cuenta y el número de ES MULTISERVICIOS, la relación autorizada con las empresas, el perfil visible, las categorías de mensajes, el consentimiento y las plantillas que cubrirían ese uso.

## Alcance vigente

2.31.174 incorpora diagnóstico previo de WebSocket desde el worker de Staging. Falta comprobar el resultado de la tarea y el cierre de la cola en WEB01 antes de las pruebas reales de canales.

La versión 2.31.173 retira el acceso a crontab del worker de publicación y lo sustituye por un contrato de alta inicial, bloqueos y una confirmación reciente del rescate programado. La validación del worker y la cola en WEB01 antecede a las pruebas externas de canales. WhatsApp compartido continúa suspendido. [Guía de WEB01](WEB01-ZYNKO-2.31.171.md)

La versión 2.31.170 mantiene suspendido WhatsApp compartido. El [complemento de WEB01](WEB01-ZYNKO-2.31.170.md) documenta la preparación de la próxima ventana sin cambiar el alcance comercial pendiente.

La versión 2.31.169 conserva la suspensión de WhatsApp compartido. El [procedimiento de WEB01](WEB01-ZYNKO-2.31.169.md) cubre la activación autorizada y remite a la matriz de número propio para la ventana de validación externa.

Se suspende el desarrollo exclusivo del número compartido. Se retiraron el prototipo de enrutamiento y su prueba sintética. El número oficial de ES MULTISERVICIOS queda reservado para sus operaciones autorizadas. Se conserva la documentación de elegibilidad como registro interno y la guía pública describe el número propio.

El candidato v2.31.168 conserva este alcance. El siguiente hito operativo es ensayar el SQL oficial con la estructura desplegada y validar número propio con Meta y un teléfono autorizado. La [guía del candidato](ZYNKO-2.31.168-actualizacion.md) detalla respaldo, recuperación y los criterios de coexistencia, continuidad, adjuntos y tiempo real. Los pendientes de la modalidad compartida siguen condicionados a la aprobación expresa de Meta.

Para número propio se reutilizan Canales, la verificación de Meta, ChannelIngress, Bandeja y el historial independiente de la API. En Laragon se reprodujo un caso específico: el webhook traía una cita con recibo válido, pero el selector de conversación excluía el estado Resuelta y la respuesta podía terminar en otro hilo. Las citas que coinciden en empresa, canal y contacto pueden reabrir ese hilo original; las citas a conversaciones eliminadas y los mensajes sin cita mantienen sus reglas previas. La reapertura no reasigna el agente ni modifica la visibilidad de solo API.

## Plan maestro de implementación condicional

1. **Identidad y configuración central.** Resolver el identificador de número desde el canal principal confirmado de ES MULTISERVICIOS. Mantener titularidad y credenciales en el canal principal. Un canal lógico autorizado representa a una empresa y nunca recibe el token ni una copia del canal físico. La administración del propietario debe aplicar autorización central, CSRF, planes, estados, cuotas y auditoría. Las pantallas de las maquetas quedan pendientes de integración.
2. **Despacho y trazabilidad.** Usar el despacho existente y crear una asociación persistente con número de Meta, identificador oficial de mensaje, empresa, canal lógico, destinatario y conversación al confirmar el envío. Hacer idempotentes la reserva de cuota y la asociación ante reintentos. Destinar el saldo reservado a un período definido y rechazar agotamiento, suspensión o revocación. Para la identificación comercial, usar el nombre verificado y el contenido autorizado por política. Las plantillas aprobadas conservan su estructura y los mensajes de la plataforma conservan su ruta.
3. **Entrada.** Verificar firma e identidad del webhook antes de resolver. Tratar la referencia como un dato del proveedor, nunca como texto libre. Registrar recepción idempotente antes de entregar. Si la asociación resulta ambigua, mantener el evento fuera de las Bandejas de las empresas. La futura verificación debe confirmar una relación sin enumerar empresas, contactos ni conversaciones de terceros. Solo después de una asignación verificada se debe usar el servicio de recepción existente.
4. **Transición.** Tras verificar el número propio, destinar nuevos envíos al nuevo canal. Conservar asociaciones previas para responder por el número anterior dentro de su autorización. La recepción, Bandeja, API, webhooks, campañas, automatizaciones y NIVO deben usar el canal lógico y el permiso efectivo de la empresa. Los clientes de solo API conservan ese alcance.
5. **Pruebas pendientes.** CRUD, cuotas, migraciones de MariaDB, cambios de número, adjuntos, concurrencia y deduplicación de webhooks, eventos de solo API y regresiones completas de NIVO/Bandeja. Validación del administrador, cliente y estados responsive a 1440, 820 y 390 px. La documentación ES/EN solo anuncia lo habilitado y deberá incorporar los recorridos reales cuando se implementen y validen.

## Validación de números propios

- `php tests/whatsapp-conversation-routing-integration.php` requiere una base aislada con sufijo `_lab`, el esquema oficial, `ZYNKO_TEST_DSN` y un archivo externo temporal de configuración que no apunte a credenciales operativas. Cubre el hilo resuelto, la entrega y el adjunto con eventos sintéticos. El tráfico del proveedor no es necesario para reproducir el caso.
- `php tests/meta-coexistence-smoke.php` comprueba el contrato con Graph simulado. El alta real de un número, confirmación de coexistencia en el teléfono, cumplimiento de permisos en una app de Meta, entrega bidireccional, descarga del binario y comprobación de WebSocket en la instalación operativa requieren un entorno autorizado con el proveedor.
