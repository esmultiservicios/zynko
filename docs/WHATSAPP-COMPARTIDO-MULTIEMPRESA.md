## v2.31.181 · Tarjeta de empresa y suscripción

El pie del menú lateral usa el nombre de la empresa de la sesión y la suscripción registrada para esa empresa. El estado se presenta en ES/EN y se distingue del nombre del plan. El período de gracia se identifica en ámbar y una consulta fallida se distingue de la ausencia de suscripción. La versión se muestra por separado. La entrega es local y no requiere cambios de base de datos.

## v2.31.180 · Corrección visual de monitoreo

**Centro de documentación.** El sitio público y el panel usan un índice compartido de guías. Los detalles de integración abren la ficha del producto por su enlace directo. Los procedimientos de infraestructura y las notas históricas completas requieren la cuenta propietaria institucional. Las guías operativas y los ejemplos API conservan sus fuentes compartidas.

**Navegación de Integraciones.** Catálogo y Detalles abren la configuración de conexión con el mismo modal. El controlador de viewport mantiene aislada la capa inferior, y el guardado sincroniza los datos de la empresa sin recargar la página. Las tarjetas de exportación y el menú Acciones conservan su presentación aprobada.

**Catálogo Premium de Integraciones.** La actividad 18 conserva el registro de conexiones, el control institucional de disponibilidad y las comprobaciones de permisos. El catálogo consulta el estado de la empresa activa y muestra los cinco productos. POS, CAMI Clínico y CAMI Laboratorio se mantienen planificados. NIVO Universal Data Engine se documenta como compatibilidad futura. El registro vigente distingue instalaciones y carece de un campo separado de ambiente. No hay migración.

**Estándar Premium compartido.** La paleta semántica y el tratamiento de selección y foco se centralizan en la hoja de estilos de interfaz. SweetAlert usa una confirmación compacta con acciones semánticas. Los formularios normales conservan Expandir/Restaurar. El catálogo del monitor reutiliza Select2 con el control Agregar junto al selector. La aceptación integral requiere revisar también los diálogos secundarios y las variantes con datos de cada módulo.

WEB01 confirmó v2.31.179 publicada con siete servicios internos operativos y cero degradados. La aceptación visual fue rechazada. v2.31.180 ajusta el Centro Premium con un contenedor que crece con la página, indicadores uniformes, tarjetas de servicios y navegación diferenciada. Historial presenta las comprobaciones registradas con paginación y enlace al detalle del monitor.

Se conserva la procedencia de los datos de disponibilidad, el inventario y las sondas y sus credenciales. El cambio al esquema de instalación actualiza el valor inicial de versión. No hay migración estructural.

**QA visual autenticado.** En Laragon aislado con PHP 8.5.13, Edge recorrió las siete pestañas a 390, 820 y 1440 px con 0, 2 y 27 registros de QA. Las 63 vistas conservaron su pestaña activa y presentaron 0 px de desbordamiento horizontal en el área principal. Con viewport de 900 px, el contenedor dejó como máximo 20 px hasta el borde inferior para estados vacíos y con pocos registros. Con 27 registros, su altura creció entre 1410 y 5503 px según la vista. Se comprobó que Historial lee y pagina las comprobaciones, y que la paginación de monitores y el filtro Servidor conservan el destino correcto. El buscador permanece visible con Filtros cerrado. Se verificó el selector preconfigurado de Salud funcional en Integraciones.

Se corrigió la salida temprana de las pestañas de monitoreo que omitía el cierre, el pie y el cálculo de altura del contenedor. El cierre compartido se usa también en Incidencias. Las capturas de las siete pestañas con cero y 27 registros, los resúmenes a 390 y 820 px y `mediciones.json` están en la carpeta local de evidencias `zynko-231180`. Los datos de las capturas pertenecen exclusivamente al laboratorio temporal retirado. Queda pendiente la aceptación visual del operador en WEB01.


- **Navegador real.** Edge con perfil temporal y sesión institucional de QA recorrió las siete pestañas autenticadas del Centro, las dos tarjetas de sondas e Integraciones a 390, 820 y 1440 px. Se verificó que el contenedor principal no desbordara horizontalmente, la paginación a la segunda página, la aplicación del filtro Servidor desde el formulario y el perfil avanzado de Integraciones con solo `health:read`. El ensayo anterior con cero, dos y cuarenta filas complementa la verificación de altura, centrado y crecimiento. Se retiraron el perfil, las sesiones y la base aislada.
- **Resultado.** Validación local completada para el alcance anterior. La puesta en producción queda sujeta al SHA publicado, la configuración autorizada de los destinos y la comprobación de entrega con los proveedores. Sin incremento de versión ni cambios en WEB01.

## v2.31.179 · Monitoreo institucional

### Validación final en Laragon · 13 de diciembre de 2026

- **Descargas autenticadas.** Excel SpreadsheetML y PDF respondieron por HTTPS como adjuntos, aplicaron el filtro combinado de servidor y ambiente y excluyeron los monitores fuera del filtro. La sesión de otra empresa obtuvo HTTP 403 en ambas descargas. El PDF se generó con `iconv` en PHP 8.5.13.
- **Vencimientos.** Una clave dedicada con siete días de vigencia restante superó la lectura autenticada y dejó la sonda API degradada por vencimiento próximo. Al ampliar la vigencia en QA se registró recuperación. NIVO continuó operativo. Un certificado TLS de siete días con confianza y nombre verificados produjo `tls_expiring` y un solo aviso en cola al repetir la comprobación. El token NIVO vigente carece de fecha de caducidad por diseño.
- **Publicación y recuperación.** Se ejecutó el publicador actual contra el par histórico verificable e06acca → d648278 en Apache aislado. Se comprobaron HTTP 503, Retry-After y el JSON de progreso sin caché. La alteración deliberada del archivo principal hizo fallar la verificación. El rollback restauró los archivos originales, el handler y el servicio HTTP. Un segundo intento publicó y reabrió correctamente, conservó el archivo persistente de QA y retiró el progreso temporal. El ensayo no ejecutó el worker real de cPanel ni publicó un SHA de 2.31.179.
- **Notificaciones y alcance externo.** La cola queda comprobada. La entrega Graph y SMTP requiere configuración vigente, remitente permitido y destinatario de QA autorizado. No se hicieron envíos. En QA se registraron cinco fuentes internas disponibles. La evidencia de WEB01 para las siete corresponde a 2.31.178. Se conserva la lectura de la fuente interna existente. Los destinos privados, las métricas y la verificación de las siete fuentes en WEB01 requieren configuración y autorización de producción.
- **Requisitos.** PHP 8.5 del proyecto con `iconv`, esquema consolidado vigente, propietario institucional autorizado para configurar sondas y políticas de IP acordes a la salida real. No hay DDL nuevo. Mantener la configuración de cPanel, systemd, Cron, PHP-FPM y WebSocket. Confirmar aceptación al publicar el SHA de la versión.


WEB01 confirmó v2.31.178 con siete servicios operativos, cero degradados y cero caídos. API ZYNKO y NIVO Web Chat pasaron las sondas HTTPS de autorización y lectura. El operador resolvió el HTTP 403 autorizando la IPv6 real de WEB01.

El resumen usa resultados persistidos por producto y hora, con gris para ausencia de muestras. Los servicios internos reutilizan la última revisión registrada. El propietario institucional puede preparar el inventario desde Configuración. Las entradas sin destino quedan pendientes y excluidas de la ejecución programada. Configura cada destino por el flujo existente y comprueba su autorización antes de habilitar alertas. Las sondas se administran en tarjetas y Salud funcional selecciona únicamente health:read.

La exportación usa todos los resultados que coinciden con los filtros y conserva el ámbito institucional. Excel se entrega en SpreadsheetML XML con celdas de texto y PDF en formato PDF. Servidor y ambiente se editan en el monitor y se guardan en su configuración JSON existente. Los que carecen de etiquetas quedan disponibles en el listado sin filtro. Los siete servicios internos, cuando están configurados y registrados, aparecen desde Service Monitor sin generar comprobaciones duplicadas.

Los monitores conservan detección de latencia, comprobaciones consecutivas, recuperación y cola de alertas por transición. Las sondas TLS existentes degradan ante vencimiento próximo. La sonda API institucional registra degradación si la clave sigue siendo válida pero vence dentro de 14 días. El token dedicado de NIVO no tiene fecha de vencimiento y se sustituye desde el panel.

No hay DDL adicional. En producción se requiere el SQL consolidado vigente, PHP del proyecto con iconv para el PDF y una sesión institucional autorizada. Los destinos externos y métricas privadas requieren autorización explícita. No se debe instalar un agente ni abrir puertos para publicar el código. La aceptación de entrega real de correo por Graph/SMTP y la publicación del SHA de v2.31.179 en WEB01 siguen pendientes.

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
