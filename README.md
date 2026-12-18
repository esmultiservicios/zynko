# ZYNKO · Bandeja omnicanal

[Versión comercial e historial](docs/CHANGELOG.json) · [Publicaciones y recuperación](docs/CPANEL_GIT_DEPLOYMENT.md)

**Clasificaciones de Bandeja.** Organiza las conversaciones por cuenta, equipo, etapa y seguimiento. Guarda vistas personales, de equipo o de empresa según permisos. [Guía ES/EN](docs/CLASIFICACIONES_BANDEJA.md).

**Editor de Bandeja.** Recupera archivos, notas de voz y texto asociado al reabrir el mismo hilo. Los archivos preparados aparecen en filas compactas y los visores se abren a petición. Instagram con Facebook Login transmite adjuntos privados por Graph API. Información del mensaje muestra los acuses por adjunto. [Editor y publicación ES/EN](docs/EDITOR_OMNICANAL.md).

**Verificación en dos pasos.** Mi cuenta → Seguridad permite registrar un número de WhatsApp verificado y elegir el método preferido cuando la empresa autoriza Cloud API y una plantilla Authentication. El autenticador y los códigos de recuperación siguen disponibles. [Guía ES/EN y publicación](docs/SEGURIDAD_2FA.md).

**Gestión comercial.** Clientes reúne directorio, productos de interés y agenda. El expediente de Cliente 360° es compartido con Bandeja. Aplique el SQL consolidado y conserve el Cron de seguimientos existente. [Guía ES/EN y publicación](docs/CLIENTES_COMERCIAL.md).

**Actualización desde v2.31.197.** Aplicar los bloques de contexto comercial, Threads e identidad de integración API del SQL consolidado durante mantenimiento. Ejecutar el preflight antes de activar el candidato. Mantener el consumidor de seguimientos por minuto. [Publicación y validación de canales](docs/CPANEL_GIT_DEPLOYMENT.md).

Los webhooks salientes autenticados vinculan empresa, integración y canal y usan el Service Monitor existente. Aplicar el bloque SQL `Authenticated integration events` antes de activar el código. [Contrato y operación](docs/CONTRATO_INTEGRACION_APLICACIONES.md#eventos-salientes-autenticados).

El catálogo REST `GET v1/whatsapp/templates` permite vincular plantillas aprobadas por canal con el permiso `whatsapp:templates:read`. [Contrato de integración](docs/CONTRATO_INTEGRACION_APLICACIONES.md#catálogo-de-plantillas-aprobadas).

La rotación de una clave API conserva los acuses, la idempotencia y el historial de su integración. Obtener el identificador en `v1/health` y conciliar acuses mediante `v1/requests/status`. [Contrato común](docs/CONTRATO_INTEGRACION_APLICACIONES.md).


**Actualización desde v2.31.196.** Publicar el candidato con el preflight habitual. Esta versión reutiliza las tablas, respuestas institucionales y tarea de seguimientos existentes. [Continuidad y validación](docs/ZYNKO-2.31.165-r12-continuidad.md).


NIVO reconoce turnos sociales sin consultar conocimiento y aplica la pausa configurada ante ecos externos verificables de Instagram. Threads integra actividad pública con autorización OAuth o token de usuario. [Configuración de Threads](docs/THREADS-198.md). [Continuidad y validación](docs/ZYNKO-2.31.165-r12-continuidad.md).

Las reacciones se agrupan por mensaje cuando se dispone del identificador original. El clip abre el menú del canal y el micrófono se integra en el editor. Cliente 360° permite programar un aviso privado para un responsable.

**Actualización desde 2.31.195**. Aplicar el bloque final de seguimiento del SQL consolidado antes de activar el código. Configurar el consumidor de recordatorios y revisar la precarga institucional opcional. [Guía operativa, diagnóstico y aceptación](docs/BANDEJA-196.md).

## Funcionalidades conservadas de v2.31.195

El clip de Bandeja abre el centro multimedia del canal. Los archivos y las capturas se revisan antes de enviar. La grabación requiere permiso de micrófono y un formato admitido por el navegador y el canal. WhatsApp oficial admite compartir puntos fijos y fichas de contacto. [Capacidades, límites y publicación ES/EN](docs/ATENCION-192.md#centro-multimedia-v231195).

La distribución de Correo y notificaciones usa el ancho disponible. Bandeja enfoca el área editable al iniciar una conversación en escritorio y al completar acciones de escritura.

Diálogo compacto con reingreso seguro y recuperación autorizada de la conversación y del borrador. La actualización desde v2.31.193 completa conserva el delta SQL.

La reproducción privada distingue Play de Descargar, reconoce Ogg/Opus sin extensión e integra la vista de video. Correo y notificaciones conserva la configuración personal en un formulario compacto. Desde v2.31.192 publicada, la actualización es de código. [Publicación y comprobaciones](docs/ATENCION-192.md#publicación-de-v231193).

[Multimedia, formato de mensajes y requisitos de publicación ES/EN](docs/ATENCION-192.md#multimedia-y-formato-de-bandeja--v231192). El SQL manual de 192 incluye ahora la tabla de trabajos multimedia. La reproducción no requiere IA. El consumo externo permanece desactivado por defecto.

[Atención, sesiones administrativas y publicación ES/EN](docs/ATENCION-192.md). Al actualizar desde 2.31.191, aplicar antes del código el bloque final de atención de `database/upgrade-omnichannel.sql`. El manifiesto comprueba las tablas de pausas y deduplicación de eventos y los índices obligatorios de Bandeja `idx_inbox_scope` e `idx_inbox_rank`. Consulte el [ensayo y la actualización de Bandeja](docs/ATENCION-192.md#rendimiento-de-bandeja). Mantener la política de migración manual y las claves privadas existentes.

La autorización comercial de la empresa propietaria requiere vincular su ID y UUID en el entorno privado. Sin esa coincidencia se sigue aplicando la suscripción. El acceso institucional no confiere roles ni autoriza a Meta. Messenger admite eventos de página, selección y reconexión. En Bandeja se puede plegar el editor sin desmontar el borrador.

[Guía para clientes ES/EN](docs/VINCULACION-191.md) · [Preparación interna](docs/OPERACION-191.md) · [Conciliación selectiva](docs/BANDEJA-TRAZABILIDAD.md)

El paso de 2.31.190 a 2.31.191 no requería delta estructural. Respeta preflight, recuperación y recarga del proceso WebSocket mediante el procedimiento oficial. No iniciar importaciones institucionales.

## ZYNKO v2.31.190 · Ecos de WhatsApp Business y emojis

Los ecos autenticados de Coexistence se persisten antes del acuse HTTP. Con PHP-FPM el mismo procesador intenta despachar el lote después de responder. El monitor conserva la recuperación. Consulta los tiempos en Salud del webhook. El selector de Bandeja y el simulador busca en español e inglés y conserva tono y recientes en el navegador por cuenta.

Desde v2.31.189 no se requiere delta, cambio de cron, servicio nuevo ni solicitud de sincronización. Incluye los recursos locales de emojis al publicar. [Operación y conciliación](docs/BANDEJA-TRAZABILIDAD.md) · [Publicación](docs/CPANEL_GIT_DEPLOYMENT.md)

# ZYNKO v2.31.189 · Bandeja y WhatsApp Coexistence

- La Bandeja compara el UTC trazado y presenta la hora de la empresa. La hora civil de los mensajes anteriores se conserva cuando no hay evidencia de su zona de origen.
- Los ecos salientes del canal institucional autorizado continúan en la Bandeja. Se registran los resultados de enrutamiento y deduplicación sin almacenar texto en el diagnóstico. Los envíos independientes conservan su ámbito de API.
- El mantenimiento conserva HTTP 503 y `Retry-After` y reabre la URL original mediante GET. Desde v2.31.188 no hay delta SQL nuevo. Consulta el [diagnóstico y la recuperación selectiva](docs/BANDEJA-TRAZABILIDAD.md#231189--fechas-y-ecos-de-coexistence) y el [procedimiento de publicación](docs/CPANEL_GIT_DEPLOYMENT.md).

## v2.31.188 · Recuperación de Bandeja

- La comparación de las citas de WhatsApp usa la misma colación que la clave indexada de recibos. MariaDB puede cargar el hilo completo y el panel devuelve HTTP 503 si falla su renderizado.
- El [procedimiento de publicación](docs/CPANEL_GIT_DEPLOYMENT.md#231188--aceptación-de-bandeja--inbox-release-checks) verifica la lectura real antes y después de copiar el candidato. Ejecuta también la prueba autenticada en una base aislada.
- Desde v2.31.187 no hay un delta SQL adicional. Desde v2.31.186 verifica y aplica el bloque manual de trazabilidad vigente si falta.

## v2.31.187 · Bandeja omnicanal y trazabilidad

- La Bandeja presenta el origen verificable del mensaje, las citas, los cambios notificados por Coexistence, los destacados privados y el seguimiento disponible. Conserva los componentes originales del editor y del chat.
- Los nuevos registros de trazabilidad llevan UTC. La Bandeja presenta su hora con la zona de la empresa y conserva la hora civil de registros anteriores sin zona acreditada.
- La actualización requiere el bloque manual **Inbox message trace v1** de [upgrade-omnichannel.sql](database/upgrade-omnichannel.sql). Sigue la [guía de actualización y validación](docs/BANDEJA-TRAZABILIDAD.md) antes de publicar.

## v2.31.186 · Recepción de WhatsApp y notificaciones Premium

- El número institucional verificado de WhatsApp Coexistence recibe nuevas conversaciones de personas en Bandeja incluso si la suscripción institucional es Solo API. Los envíos independientes de API conservan su separación. El diagnóstico y la recuperación selectiva están en la [guía operativa del 6844](docs/WHATSAPP-COEXISTENCIA-6844.md#diagnóstico-y-recuperación-selectiva-en-v231186).
- Los avisos de operaciones comparten un componente accesible de ocho variantes. El panel de Canales ofrece un acceso directo a **Salud del webhook** desde el Centro de comandos según el permiso y los canales de la empresa.
- La recepción y los avisos no requieren un delta SQL, cambios de Cron ni reinicio manual. La actualización acumulada desde v2.31.184 incluye el control de cuarentena de WebSocket de v2.31.185. Usa la publicación completa de cPanel para que el orquestador vuelva a iniciar y verifique el daemon si estaba activo. El preflight debe seguir verificando que estén aplicados los deltas oficiales anteriores.

## v2.31.185 · Instalación y recuperación ante desastres

La recuperación usa los respaldos existentes de WHM, verifica las copias cifradas y mantiene los canales y procesos en cuarentena mientras se revisan los datos restaurados. Consulta la [guía de instalación y recuperación](docs/INSTALACION-Y-RECUPERACION.md).

La recuperación del canal institucional admite una credencial ya autorizada para la misma app y los mismos activos de Meta. El operador la entrega por entrada estándar y ZYNKO la guarda cifrada. La recuperación no inicia el historial. cPanel comprueba el delta manual antes de publicar y conserva `allow_additive=false`. Sigue el [procedimiento ordenado de WEB01](docs/WHATSAPP-COEXISTENCIA-6844.md#v231184--procedimiento-operativo-en-web01).

Los webhooks de sincronización se guardan cifrados y se procesan por lotes desde el monitor existente. El canal muestra el progreso informado por Meta y los lotes pendientes o con incidencias. La activación requiere aplicar el delta oficial, validar la autorización y comprobar la recepción y el procesamiento del webhook antes de solicitar el historial.

La vinculación reconoce la cuenta de mensajería de Embedded Signup v4 y v5. La solicitud inicial de contactos e historial permanece deshabilitada hasta validar el procesamiento de ambos webhooks. El estado de la activación del número corporativo y los pasos de recuperación están en la [guía de Coexistence](docs/WHATSAPP-COEXISTENCIA-6844.md).

El pie del menú lateral muestra la empresa actual, el plan contratado y el estado registrado de la suscripción en ES/EN. El período de gracia tiene un badge ámbar. La versión aparece centrada debajo de la tarjeta. El menú contraído conserva los indicadores de empresa y estado.

WEB01 confirmó v2.31.179 publicada con siete servicios internos operativos y cero degradados. La aceptación visual fue rechazada. v2.31.180 ajusta el Centro Premium con un contenedor que crece con la página, indicadores uniformes, tarjetas de servicios y navegación diferenciada. Historial presenta las comprobaciones registradas con paginación y enlace al detalle del monitor.

Se conserva la procedencia de los datos de disponibilidad, el inventario y las sondas y sus credenciales. El cambio al esquema de instalación actualiza el valor inicial de versión. No hay migración estructural.

Los componentes Premium usan iconos a la izquierda y colores según la acción. SweetAlert mantiene las confirmaciones compactas. Los modales de edición conservan Expandir/Restaurar. En Nuevo monitor, General identifica el servicio, Comprobación define las pruebas, Alertas administra los avisos y Avanzado reúne el mantenimiento programado. Usa **Probar conexión** antes de **Guardar monitor**. Las pestañas distinguen la selección con el fondo y el peso del texto, con un contorno independiente para el teclado.

En **Canales → Integraciones → Catálogo**, busca un sistema y abre **Ver detalles** para consultar capacidades, requisitos y documentación. **Configurar** abre el formulario de la empresa en la misma pantalla. Desde Detalles conserva la pestaña y, al guardar, actualiza el registro mostrado. El catálogo muestra IZZY Empresarial como piloto, API externa como producto disponible sujeto al plan y los productos de POS y CAMI como planificados. El estado del catálogo puede cambiar por disponibilidad y configuración real.

El Centro de documentación reúne las guías públicas y del panel. Busca por tema o endpoint y usa el índice para abrir un artículo. El panel abre la ficha de cada producto desde Detalles de integración. La cuenta propietaria institucional accede a las instrucciones de infraestructura y a las notas completas de versiones anteriores.

# ZYNKO v2.31.179 · Monitoreo institucional

WEB01 confirmó v2.31.178 con siete servicios operativos, cero degradados y cero caídos. API ZYNKO y NIVO Web Chat pasaron las sondas HTTPS de autorización y lectura. El operador resolvió el HTTP 403 autorizando la IPv6 real de WEB01.

El resumen usa resultados persistidos por producto y hora, con gris para ausencia de muestras. Los servicios internos reutilizan la última revisión registrada. El propietario institucional puede preparar el inventario desde Configuración. Las entradas sin destino quedan pendientes y excluidas de la ejecución programada. Configura cada destino por el flujo existente y comprueba su autorización antes de habilitar alertas. Las sondas se administran en tarjetas y Salud funcional selecciona únicamente health:read.

La exportación usa todos los resultados que coinciden con los filtros y conserva el ámbito institucional. Excel se entrega en SpreadsheetML XML con celdas de texto y PDF en formato PDF. Servidor y ambiente se editan en el monitor y se guardan en su configuración JSON existente. Los que carecen de etiquetas quedan disponibles en el listado sin filtro. Los siete servicios internos, cuando están configurados y registrados, aparecen desde Service Monitor sin generar comprobaciones duplicadas.

Los monitores conservan detección de latencia, comprobaciones consecutivas, recuperación y cola de alertas por transición. Las sondas TLS existentes degradan ante vencimiento próximo. La sonda API institucional registra degradación si la clave sigue siendo válida pero vence dentro de 14 días. El token dedicado de NIVO no tiene fecha de vencimiento y se sustituye desde el panel.

No hay DDL adicional. En producción se requiere el SQL consolidado vigente, PHP del proyecto con iconv para el PDF y una sesión institucional autorizada. Los destinos externos y métricas privadas requieren autorización explícita. No se debe instalar un agente ni abrir puertos para publicar el código. La aceptación de entrega real de correo por Graph/SMTP, la revisión integral de las pantallas autenticadas y el ensayo final de publicación siguen pendientes.

# ZYNKO v2.31.178 · Sondas de monitoreo

En Centro de incidencias → Monitoreo operativo y alertas → Configuración, el propietario institucional puede guardar, probar, sustituir y revocar las credenciales de las sondas API y NIVO. Se almacenan cifradas en la base existente. La configuración anterior del entorno se utiliza hasta que se guarda o revoca la sonda desde el panel.

# ZYNKO v2.31.177 · Navegación del Dashboard

Los enlaces a Salud del sistema, Monitoreo y Aprendizaje abren su sección. Los selectores de Configuración, NIVO IA y NIVO Web Chat sincronizan la sección con el historial del navegador y conservan las ediciones en memoria.

# ZYNKO v2.31.176 · Publicación y mantenimiento

Consulta la [política de publicación y mantenimiento](docs/CPANEL_GIT_DEPLOYMENT.md).

WEB01 confirmó dos publicaciones consecutivas con **Update from Remote → Deploy HEAD Commit**. La segunda tardó 148 segundos y dejó v2.31.175 accesible con WebSocket operativo. SHA informado: `3fd6c80ab1ca6b935288bbfb03d405a690c3821d`.

## Publicación confirmada en WEB01

WEB01 publicó ZYNKO v2.31.175 (`561200c2e09167b30f38e16c46471b66fb521c98`) mediante **Update from Remote → Deploy HEAD Commit**. cPanel confirmó que **Last Deployed SHA** coincidía con HEAD.

La instalación de systemd fue exitosa. El ejecutor identificó WebSocket, verificó el propietario y los permisos de señalización, preparó 51 archivos, activó el mantenimiento y detuvo el daemon correctamente.

El registro Git anterior se retiró conservando los archivos de producción. El repositorio **ZYNKO - Staging** pasó a llamarse **ZYNKO** en cPanel y conserva `/home/esmultiservicios/repositories/zynko`. Producción sigue en `/home/esmultiservicios/public_html/zynkocloud.app`.

Quedan pendientes la aceptación funcional final y la validación de la siguiente publicación consecutiva.

Consulta la [referencia técnica para ZYNKO, IZZY y CAMI](docs/WEB01-ZYNKO-2.31.171.md).

Con la preparación inicial de WEB01, **ZYNKO → Update from Remote → Deploy HEAD Commit** solicita la publicación del HEAD de main y espera el recibo firmado. El ejecutor y WebSocket corren como esmultiservicios. La primera transición se realiza en mantenimiento. Sin DDL nuevo en esta versión. [Instalación, comprobaciones y reversión](docs/WEB01-ZYNKO-2.31.171.md).

After one-time setup, use the same two cPanel buttons. Wait for the signed final result. A queued request does not confirm publication.

## Antecedente v2.31.174

En **ZYNKO – Staging**, usa **Update from Remote** y luego **Deploy HEAD Commit**. La versión 2.31.174 reutiliza el contrato de escritores de 2.31.173. Comprueba el controlador de WebSocket desde Staging sobre el proceso del sitio activo y registra el diagnóstico del worker antes del mantenimiento. La actualización desde 2.31.169 sigue sin requerir DDL. [Guía de WEB01](docs/WEB01-ZYNKO-2.31.171.md)

## ZYNKO v2.31.170 · Mantenimiento y Salud del sistema

- [Mantenimiento 503, sondas y diagnóstico de reinicios](docs/WEB01-ZYNKO-2.31.170.md).
- El perfil del navbar se abre al pasar el puntero en escritorio y conserva el control por toque, clic y teclado.

## ZYNKO v2.31.169 · Actualización controlada para WEB01

- [Procedimiento de activación, SQL y recuperación en WEB01](docs/WEB01-ZYNKO-2.31.169.md).
- WEB01 usa PHP 8.5.13 en Web, PHP-FPM, cron y WebSocket. El monitor requiere `flock -n -o` para impedir que WebSocket herede su bloqueo.

## ZYNKO v2.31.168 · Candidato acumulado

Incluye WhatsApp con número propio, continuidad en Bandeja, Integraciones por empresa, NIVO y las correcciones de seguridad acumuladas. La validación de coexistencia y entrega real con Meta queda pendiente. WhatsApp compartido sigue suspendido.

- [Preparación, requisitos, migración, pruebas reales y recuperación](docs/ZYNKO-2.31.168-actualizacion.md).
- [Continuidad y resultados de QA](docs/ZYNKO-2.31.165-r12-continuidad.md).
- Ayuda ES/EN en el sitio público → **Documentación e integración** y en **Documentación** del administrador.

## Historial · Convención de base de datos de la entrega API v029

## PHP para instalaciones administradas por tu equipo

Usa PHP 8.5 o una versión posterior validada y con soporte vigente para el VirtualHost y los procesos CLI. El mínimo de arranque permanece en PHP 8.1 por compatibilidad durante actualizaciones. Comprueba PHP web y CLI por separado en **Configuración → Salud del sistema**, junto con PDO MySQL, cURL, OpenSSL, mbstring, XMLWriter, JSON, sesiones, Fileinfo, Argon2id y AES-256-GCM.

Ejecuta Composer actualizado con el binario seleccionado, instala desde `composer.lock` y comprueba `composer check-platform-reqs --no-dev` y `php bin/security-preflight.php`. Configura `ZYNKO_PHP_CLI` en el archivo privado y selecciona ese mismo binario explícitamente para WebSocket y las tareas programadas. En Laragon cambia el manejador del VirtualHost de ZYNKO de forma independiente de los demás sitios.

Para esta entrega, **únicamente** se modifica `database/schema.sql` y se agrega la migración de plan API a `database/upgrade-omnichannel.sql`. No publicar SQL acumulativos en la raíz. En el repositorio, eliminar los tres SQL históricos de raíz mediante `git rm` antes del commit. La integración de mensajería y los demás archivos de v029 no cambian respecto del ZIP original.

# ZYNKO v2.31.141

- Refuerza la persistencia del WebSocket con arranque desacoplado y verificación extendida.
- Instala automáticamente un monitor cada minuto en cPanel para detectar caídas, autorrecuperar WebSocket y enviar alertas por transición de estado.
- Registra y notifica también los cambios manuales de estado ejecutados desde el panel; un Detener manual se respeta y no es revertido por la autorrecuperación.
- El monitor conserva la caída original aunque logre recuperar WebSocket en la misma ejecución, por lo que el administrador recibe el incidente y su recuperación.
- Evita el falso error visual que podía aparecer si el puerto tardaba unos segundos adicionales en quedar confirmado.
- No requiere cambios de base de datos.

# ZYNKO v2.31.132


## ZYNKO v2.31.132 · Espaciado premium en documentación pública

- Corrige el ritmo vertical entre la tarjeta de documentación versionada y la tarjeta de URL base publicada.
- Mantiene Select2 local en el selector de versiones y conserva el rediseño premium de v2.31.131.
- Añade separación responsive para evitar bloques pegados en escritorio, tablet y móvil.
- Conserva íntegramente las mejoras conversacionales de NIVO incluidas en v2.31.131.
- No requiere cambios adicionales de base de datos sobre v2.31.130.

- Documentación versionada premium con Select2 local.
- NIVO híbrido prioriza el orquestador conversacional, memoria y RAG antes de reglas rígidas.
- Evita respuestas mezcladas ES/EN y volcados repetitivos de conocimiento.
- No requiere UPDATE adicional sobre la base ya actualizada a v2.31.130.

## V2.31.130 · NIVO conversacional multiempresa, memoria y RAG semántico

- Sustituye el flujo comercial hardcodeado por un orquestador conversacional general y multiempresa.
- Agrega memoria estructurada por conversación: intención, entidades, necesidades, preguntas pendientes y estado comercial.
- Agrega prospectos generados desde la conversación sin enviar mensajes automáticos invasivos.
- Agrega RAG por fragmentos (`nivo_knowledge_chunks`) con recuperación híbrida léxica + embeddings cuando OpenAI está habilitado.
- Mantiene aislamiento estricto por `tenant_id` en memoria, prospectos, chunks y recuperación.
- La recomendación comercial debe elegir el plan más económico que cubra las necesidades conocidas; si falta información, NIVO pregunta antes de recomendar.
- Preguntas laterales conservan el contexto comercial anterior.
- Handoff humano requiere intención explícita o una causa real; mencionar “persona/agente/humano” dentro de una pregunta no transfiere por sí solo.
- La Bandeja muestra un bloque **Contexto NIVO** con resumen, producto, ciudad, negocio, usuarios, sucursales, plan, estado, demo y seguimiento sugerido cuando esos datos existen.
- Incluye `bin/nivo-rag-sync.php` para regenerar los fragmentos del conocimiento por tenant.
- **Requiere ejecutar `database/upgrade-omnichannel.sql` una vez en el servidor.**

## V2.31.129 · Mensajes humanos limpios y emojis corregidos
- Corrige los saludos automáticos al asignar una conversación para que no guarden Markdown ni secuencias `\n` literales.
- El encabezado del mensaje humano se presenta como `Agente - Nombre - Empresa` y el cuerpo queda separado, limpio y natural.
- Mantiene compatibilidad visual con mensajes antiguos que ya tenían `**...**\n` guardado, limpiándolos al mostrarlos sin modificar el historial de base de datos.
- Corrige las categorías del selector de emojis con símbolos visibles, separación clara y estados activos legibles.
- No requiere cambios de base de datos.

## V2.31.128 · NIVO contextual, adjuntos y Bandeja estabilizada

- NIVO prioriza respuestas directas para IZZY, CAMI y ZYNKO, comparaciones y escenarios de negocio frecuentes.
- La palabra “persona/humano/agente” dentro de una pregunta informativa ya no dispara una transferencia por sí sola; el handoff requiere intención explícita.
- NIVO Web Chat permite hasta 5 adjuntos por mensaje mediante selección, arrastrar/soltar o pegar desde el portapapeles, con miniaturas para imágenes.
- Los adjuntos quedan persistidos en la conversación y se muestran en Bandeja; las imágenes se amplían en modal y otros archivos se abren/descargan.
- Se restauró la apertura delegada de los modales de Bandeja, incluido “Más opciones” de Cliente 360°.
- Los botones de acción de los modales principales de Bandeja se consolidaron visualmente en el footer.
- El Resumen rápido ahora tiene cierre explícito.
- Inicio / Último conservan su fondo oscuro en hover.
- El selector de emojis separa encabezado, categorías y contenido para eliminar solapamientos.
- No requiere actualización de base de datos.

## V2.31.127 · Showcase público actualizado y administrable por Owner

- Se sustituyó la galería pública por las capturas actuales entregadas para ZYNKO.
- Las capturas incluidas pasan por una limpieza visual conservadora para ocultar códigos extensos y zonas de cuenta que no deben publicarse.
- El Owner principal dispone de **Configuración → Sitio público · imágenes** para administrar la galería sin editar código.
- Cada tarjeta permite arrastrar y soltar, pegar desde el portapapeles o seleccionar JPG/PNG/WEBP, además de editar área, título y descripción.
- Las imágenes personalizadas se almacenan en `public/uploads/showcase/` y su configuración en `storage/public-showcase.json`; ambos son runtime y no ensucian Git.
- No requiere actualización de base de datos.

## V2.31.125 · Espaciado premium en revisión automática
- Se rediseñó únicamente la tarjeta “Revisión automática recomendada cada 5 minutos” de Configuración.
- El icono, título y texto ahora respetan márgenes internos, separación y alineación consistentes.
- Se eliminó la dependencia de estilos genéricos de `.field` para evitar que el contenido quede pegado o salte de línea de forma incorrecta.
- Se mantiene responsive en escritorio, tablet y móvil.
- No requiere cambios de base de datos.

## V2.31.124 · Navegación funcional y fidelidad visual de NIVO

- Los submenús de Usuarios apuntan a secciones reales: Directorio y Roles/Equipos.
- Roles y equipos agrupa usuarios por responsabilidad y permite filtrar el directorio con un clic.
- El acceso “Sin asignar” de Bandeja usa el filtro real `assignment=unassigned`.
- Se elimina el acceso duplicado/no distintivo de Usuarios por empresa del flyout de Empresas.
- La vista previa administrativa de NIVO fuerza Expandir y Cerrar en la misma línea, igual al widget publicado.
- Restablecer se ajusta ópticamente sin modificar tamaño, altura ni comportamiento de los Select2.

## V2.31.123 · Restablecer alineado sin tocar Select2

- Corrige estructuralmente la alineación del botón Restablecer en la Bandeja.
- Conserva intactos los tamaños, anchos, tipografía y comportamiento de todos los Select2.
- El contenedor de Restablecer replica la misma fila de etiqueta (17 px + 4 px de separación) que los filtros, por lo que el botón queda en la misma línea visual que los selectores.
- En tablet y móvil se elimina el espaciador y Restablecer conserva ancho completo.

## V2.31.122 · Restablecer alineado sin tocar los filtros

- Revierte la regla de V2.31.121 que modificaba internamente los Select2 de la Bandeja.
- Conserva Canal, Asignación, Prioridad, Categoría, Vista y Atención exactamente con su diseño anterior.
- Alinea únicamente el botón Restablecer al borde inferior de los selectores.
- Mantiene el comportamiento responsive y el scrollbar premium del menú lateral.

## V2.31.121 · Alineación definitiva de filtros en Bandeja

- Alinea de forma exacta el botón Restablecer con los seis selectores de la Bandeja omnicanal.
- Unifica altura de etiqueta y control en una misma rejilla para evitar desplazamientos por Select2 o por diferencias de line-height.
- Mantiene comportamiento responsive: en tablet/móvil el botón conserva ancho completo sin romper la distribución.

## V2.31.120 · Navegación lateral premium y compacta

- Encuestas deja de ocupar una entrada principal y queda dentro de NIVO Web Chat.
- Logs deja de ocupar una entrada principal y queda dentro de Configuración.
- Automatizaciones queda como acceso de NIVO IA.
- Integraciones queda como acceso de Canales.
- El menú lateral mantiene resaltado el módulo padre cuando se navega a cualquiera de esos submódulos.
- El scrollbar del sidebar usa un diseño oscuro/teal discreto, redondeado y coherente con ZYNKO.
- Los flyouts de submenús reciben un estilo premium con iconografía y separación uniforme.

## V2.31.119 · Turnstile canónico y gráficas más claras

- La nota “Cambio seguro” y avisos similares mantienen el icono alineado a la izquierda del texto con mejor proporción visual.
- Cloudflare Turnstile deja de pedir un hostname opcional y fija como dominio protegido `https://zynkocloud.app/`.
- El servidor guarda y valida `zynkocloud.app` como hostname canónico para Turnstile.
- Los gráficos muestran el valor visible en cada barra para una lectura más profesional.

## V2.31.117 · Consistencia operativa y UI administrativa

- WebSocket usa controles inteligentes: Iniciar solo cuando está detenido; Detener/Reiniciar solo cuando está activo.
- Dashboard y Configuración explican con el mismo detalle qué significa “Reinicio recomendado”.
- Vista previa administrativa de NIVO replica la disposición vertical Expandir/Cerrar del widget publicado.
- KPIs de Integraciones recuperan diseño premium y movimiento; tarjetas de Automatizaciones también tienen microinteracción.
- Filtros de Bandeja alinean Restablecer con todos los selectores.
- Analítica pública amplía el gráfico para aprovechar la altura del panel lateral.
- Encuestas aparece como módulo visible en el menú administrativo.
- Correo explica que “Permitir vincular” requiere recepción entrante real (IMAP o Graph webhook/subscription).
- .gitignore se amplía para runtime genérico y archivos temporales del hosting/editor.

## V2.31.115 · Monitoreo preventivo y continuidad operativa

- Alertas por correo ante caídas/recuperaciones de WebSocket, API, NIVO Web Chat, NIVO IA, BD y canales.
- Autorrecuperación WebSocket y monitor CLI para Cron Jobs.
- Estado por puerto real cuando el hosting oculta PID/procesos.
- `.gitignore` reforzado contra locks, PID, marcadores, logs, caché, sesiones y temporales runtime.
- Panel administrativo para revisar estados e historial sin entrar al servidor.

## V2.31.114 · Estado WebSocket sincronizado

Dashboard, Configuración y el indicador global de canales reflejan el mismo estado WebSocket confirmado. Después de iniciar, detener o reiniciar, ZYNKO actualiza el estado visible y recalcula Salud integral automáticamente.

## V2.31.113 · WebSocket verificable + deploy limpio + salud comprensible

- Estado WebSocket real: proceso + puerto + endpoint público, sin falsos mensajes de éxito.
- Inicio/Reinicio desde panel con comprobación posterior independiente.
- Glosario en Salud para WebSocket, servicio/daemon, PID y proxy `/ws`.
- `.gitignore` protege el repositorio de `.env`, PID, logs y archivos runtime que pueden bloquear cPanel Deploy.
- NIVO Web Chat evita caché obsoleta del widget y la vista previa del administrador puede expandirse/restaurarse.

## V2.31.112 · Consolidación operativa, encuestas y documentación versionada

- Salud WebSocket más precisa y control desde panel con múltiples métodos permitidos por el hosting.
- Dashboard y analítica con cabeceras uniformes, estados con formato y KPIs con movimiento.
- Vista previa administrativa de NIVO Web Chat alineada con el widget publicado.
- Módulo de Encuestas y satisfacción con métricas, filtros y acceso a la conversación.
- Documentación versionada en panel y sitio público con historial seleccionable.
- Selector de emojis estabilizado y experiencia responsive preservada.
- Correo diferenciado correctamente entre envío/notificaciones y recepción omnicanal.

## V2.31.112 · Dashboard operativo + control seguro de servicios
- Accesos rápidos configurables por usuario.
- Centro de servicios con estado, iniciar, detener y reiniciar WebSocket con confirmación SweetAlert2.
- Recomendación automática de reinicio cuando archivos operativos cambian después del último arranque.
- Auditoría y duración de acciones del servicio.
- Salud integral accesible desde Dashboard y Configuración.

## V2.31.110 · NIVO preciso + CRM de conversaciones + UX estable
- Respuestas determinísticas para intenciones clave (IZZY, ZYNKO, WhatsApp, inventario, restaurantes) con normalización tolerante a errores comunes.
- Categorías CRM por conversación y acceso visible desde la cabecera del chat.
- Eliminación segura con campo de contraseña visible y enfocado.
- Emoji picker con X y cierre al hacer clic fuera.
- Chat expandible/restaurable, scroll inteligente y cierre/encuesta sin obligar a pulsar “Iniciar nuevo chat”.
- Salud del servidor y filtros de Bandeja ordenados.

## V2.31.110 · NIVO bilateral + salud integral del servidor

- Corrige la detección de saludos para que `Hola, ¿qué es ES MULTISERVICIOS?` no se reduzca a un saludo genérico.
- NIVO procesa la intención completa y prioriza reglas/conocimiento de empresa y soluciones.
- El widget solo deduplica mensajes cuyo tipo real es `greeting`; una respuesta legítima ya no se oculta por contener “Soy NIVO…”.
- Configuración permite administrar `WS_HOST` y normaliza `localhost` a `127.0.0.1` en producción.
- Añade Salud integral del servidor con DB, WebSocket interno/público, proxy, PID, PHP, storage, URL y canales.
- La Bandeja recupera el dominio de origen desde `webchat_visitors` cuando una conversación antigua no tiene aún registro de seguridad.

## V2.31.110 · Entrega confirmada y anti-spam no destructivo
- Corrige una causa real de mensajes visibles solo en el widget: el anti-spam podía descartar preguntas repetidas y aun responder HTTP como si hubieran sido recibidas.
- Ningún mensaje se considera enviado si no quedó persistido. Repetir preguntas ya no bloquea por sí solo una conversación.
- Widget, Bandeja y NIVO conservan WebSocket como tiempo real y BD como fuente de verdad.

## V2.31.110 · Comunicación bilateral durable y omnicanal

- La Bandeja ya no depende exclusivamente del WebSocket: reconcilia periódicamente contra la base de datos.
- NIVO Web Chat conserva WebSocket para inmediatez y agrega reconciliación de integridad aunque el socket figure conectado.
- Cada mensaje Web Chat publica eventos de mensaje y de conversación, pero la BD permanece como fuente de verdad.
- Cuando un humano tiene asignada una conversación, NIVO deja de responder automáticamente en Web Chat y canales externos.
- Las respuestas NIVO generadas desde WhatsApp, Messenger, Instagram o Telegram se despachan por el gateway real del canal cuando éste está autorizado.
- La conversación, el historial y el orden de mensajes se reconstruyen por ID persistido, evitando depender de memoria de navegador.

## V2.31.103 · Mensajería NIVO Web Chat resiliente

- Restaura y blinda el ciclo emisor/receptor de NIVO Web Chat.
- Garantiza respuesta explícita cuando NIVO conserva el control y ningún humano está asignado.
- Mantiene WebSocket como transporte principal y activa polling de recuperación únicamente cuando el socket no está disponible.
- Reconcilia el historial después de enviar para recuperar respuestas que lleguen durante latencia de proxy/proveedor.
- Conserva la persistencia en BD como fuente de verdad y evita duplicados al re-renderizar.

## V2.31.103 · Conectores omnicanal completos y WhatsApp QR

Esta versión conecta la bandeja/CRM con Meta Cloud API (WhatsApp, Messenger e Instagram), Telegram Bot API y un bridge dedicado para WhatsApp por QR. También incorpora despacho real de campañas, webhooks entrantes para NIVO/automatizaciones, Comment-to-DM y orquestación de perfiles de llamadas WhatsApp + IA.

## V2.31.101 · Automatizaciones omnicanal y crecimiento

Esta versión incorpora un centro de automatizaciones con constructor visual, reglas sociales, campañas de WhatsApp y perfiles de llamadas con NIVO IA. También integra los flujos activos al procesamiento real de mensajes de NIVO en Web Chat y API.

Los conectores externos continúan respetando el principio de no simular estados: WhatsApp, Messenger, Instagram, llamadas y Comment-to-DM solo pueden completar entregas cuando la cuenta/proveedor oficial correspondiente está autorizado. El emparejamiento de WhatsApp por QR no se presenta como API Oficial de Meta porque son mecanismos distintos; ZYNKO mantiene la conexión oficial como vía principal.

## V2.31.100 · Limpieza visual de Configuración
- Corrige la duplicación del icono de servidor en la cabecera “Servidor y dominio”.
- Protege las cabeceras con iconografía propia frente al mejorador universal de tarjetas.
- Mantiene intacta la lógica de configuración, .env, permisos, WebSocket y base de datos.


## V2.31.99 · Sitio principal NIVO único

- El sitio principal de ZYNKO se vincula únicamente al dominio canónico configurado en `seo_site_url` / `APP_URL`.
- Se consolidan automáticamente instalaciones antiguas generadas por alias o dominios históricos.
- Los sitios autorizados manualmente, como IZZY y ES MULTISERVICIOS, se conservan intactos.
- Visitar ZYNKO desde un alias ya no crea otra tarjeta `Sitio principal ZYNKO`.

## V2.32.01 · Mensajería bilateral realtime sin pérdida de estado

- La mensajería usa `messages` como fuente de verdad y `realtime_events` como outbox durable para WebSocket.
- Los eventos `message.created` transportan el mensaje canónico completo (`message_id`, conversación, remitente, cuerpo, adjuntos, estado y fecha), evitando reconstrucciones ambiguas en el navegador.
- El primer mensaje del Web Chat, el saludo inicial, la conversación y sus eventos realtime se confirman en la misma transacción.
- El WebSocket de visitantes ya no queda atado a `conversation_id=0`: resuelve dinámicamente la conversación del `visitor_id`, por lo que el mismo socket sigue vivo desde antes del primer mensaje.
- Widget y Bandeja insertan los mensajes recibidos por WebSocket directamente y en orden por `message_id`; no dependen de polling periódico para la comunicación normal.
- Cuando un WebSocket se reconecta, se hace una resincronización canónica para recuperar cualquier gap sin borrar el historial local.
- El daemon WebSocket usa cola de salida por cliente para evitar frames parciales en sockets no bloqueantes.
- Producción HTTPS usa por defecto `wss://<dominio>/ws`, con proxy interno hacia `ws://127.0.0.1:8080`; el puerto 8080 puede permanecer privado.
- El despliegue cPanel reinicia el daemon mediante `bin/restart-websocket.sh` para que los cambios de realtime entren en vigor después de publicar.
- La API de canales externos también publica eventos completos, dejando la misma base preparada para WhatsApp, Messenger y futuras integraciones.
- No requiere cambios estructurales de base de datos ni ejecutar UPDATE SQL.

## V2.32.00 · Historial persistente, Bandeja sincronizada y NIVO IA coherente

- El primer mensaje del visitante, el saludo inicial y la creación de la conversación se persisten de forma atómica para evitar conversaciones parciales o historiales incompletos.
- El widget usa como fuente de verdad el historial completo devuelto por el servidor después de cada envío y evita borrar la conversación visible ante una respuesta temporal vacía del polling.
- Si una instalación conserva un visitante válido pero pierde el vínculo `conversation_id`, el backend intenta recuperar de forma segura la conversación activa del mismo contacto, tenant y widget.
- La Bandeja recibe los eventos de creación/mensaje por WebSocket y resincroniza al reconectar o volver a enfocar la ventana; no depende de polling periódico para el flujo normal.
- Las respuestas de capacidades de NIVO enumeran dinámicamente las soluciones configuradas del tenant (por ejemplo IZZY, CAMI y ZYNKO), no solo ZYNKO.
- La consulta combinada sobre **NIVO Web Chat y NIVO IA** tiene una respuesta explícita y no depende de que una regla parcial gane la coincidencia.
- Se conserva el aislamiento por tenant y no se comparte conocimiento entre empresas distintas.
- No requiere cambios estructurales de base de datos ni ejecutar UPDATE SQL.

## Base de datos — convención vigente de actualización

- `database/schema.sql`: definición completa del esquema para instalaciones nuevas; **no ejecutar sobre bases existentes**.
- `database/upgrade-omnichannel.sql`: único archivo de actualizaciones (CREATE/ALTER/INSERT/UPDATE) para una instalación existente. La actualización ZYNKO API v029 está al final, es aditiva y preserva los datos anteriores.
- Antes de actualizar: respaldar la base, seleccionar explícitamente la base ZYNKO correcta y validar el motor SQL. La sección API v029 utiliza `ADD COLUMN IF NOT EXISTS` y `CREATE INDEX IF NOT EXISTS` propios de MariaDB; comprobar compatibilidad antes de ejecutarla en MySQL.
- Los archivos históricos `ZYNKO_UPDATE_DB_COMPLETO.sql`, `ZYNKO_UPDATE_DB_COMPLETO_LOCAL.sql` y `ZYNKO_UPDATE_DB_COMPLETO_SERVER.sql` se retiran de la raíz y **no deben ejecutarse junto con el upgrade vigente**. Si una instalación antigua requiere recuperar migraciones anteriores, verificar previamente el historial aplicado en su base y no asumir que schema.sql es un migrador.
- Solo el archivo del esquema y el upgrade dentro de `database/` serán mantenidos en futuras entregas. Las credenciales y datos reales no van al repositorio.


## V2.31.96 · NIVO Web Chat + NIVO IA: comunicación bilateral y handoff real
- Cada mensaje del visitante se persiste en la Bandeja antes de ejecutar NIVO y los eventos WebSocket son aceleradores: si el realtime falla, el chat sigue operativo mediante polling.
- NIVO ya no transfiere por desconocimiento por defecto; continúa conversando, usando reglas y Fuentes web aprobadas, y registra dudas para aprendizaje supervisado.
- Cuando el visitante pide atención humana, ZYNKO intenta asignar inmediatamente al agente disponible con menor carga; si no hay uno, deja la conversación en cola sin perder mensajes.
- El widget reconecta WebSocket automáticamente y soporta `WS_PUBLIC_URL` / `WS_PUBLIC_PORT` para producción HTTPS detrás de proxy TLS.
- Aprendizaje supervisado ahora permite **Responder y enseñar** directamente desde la pregunta pendiente; la respuesta se publica como conocimiento exclusivo de la empresa.
- La identidad de NIVO se resuelve desde el tenant real, evitando respuestas con la empresa equivocada.

## V2.31.95 · NIVO Web Chat + NIVO IA: respuesta garantizada, handoff persistente y Bandeja en tiempo real

- Corrige el silencio del Web Chat cuando una consulta válida llega a NIVO IA y una consulta interna de conocimiento falla.
- Las preguntas sobre ES MULTISERVICIOS, IZZY, CAMI y ZYNKO tienen una ruta de resolución garantizada para el tenant principal, manteniendo prioridad para reglas y conocimiento aprobado.
- Las búsquedas en `knowledge_sources` son defensivas: una incompatibilidad heredada ya no tumba todo el motor ni deja al visitante esperando.
- El estado `pending` de atención humana ya no se sobrescribe a `open` cuando el visitante sigue escribiendo. El banner de handoff permanece hasta que un agente resuelva/reabra la conversación.
- Cada mensaje válido se persiste antes de ejecutar NIVO y publica evento realtime con vista previa.
- La Bandeja actualiza la lista de conversaciones por WebSocket y también por polling de respaldo cada 5 segundos sin recargar toda la página.
- La encuesta continúa apareciendo únicamente al finalizar realmente el chat (visitante, agente o cierre por inactividad), no durante un handoff.
- Se conservan Finalizar chat, encuesta 1–5 estrellas, comentario, nuevo chat, Inicio/Último, perfil editable, inactividad, anti-spam, aprendizaje supervisado y aislamiento por tenant.
- No requiere cambios estructurales de base de datos.

## V2.31.94 · NIVO IA: conocimiento confiable y handoff seguro

- NIVO resuelve preguntas sobre la empresa y soluciones del tenant usando reglas, catálogo y fuentes web aprobadas.
- Las fuentes web se consultan aunque una instalación heredada tenga el flag `knowledge_enabled` desactualizado.
- Preguntas como “qué es ES MULTISERVICIOS”, “qué es IZZY”, “qué es CAMI” y “qué es ZYNKO” tienen resolución por entidad antes del fallback.
- Las soluciones configuradas en `nivo_solutions` se usan como conocimiento estructurado cuando corresponde.
- La transferencia automática ya no ocurre por un único fallo aislado: requiere al menos 3 fallos consecutivos, salvo solicitud explícita de un humano.
- El aislamiento por `tenant_id` se mantiene en reglas, fuentes, soluciones y aprendizaje.
- La encuesta se solicita al finalizar el chat o por cierre de inactividad; una transferencia humana no finaliza la conversación ni dispara encuesta por sí sola.

## V2.31.93 · Historial cronológico estable de NIVO

- El saludo inicial se crea una sola vez al nacer la conversación.
- Widget y Bandeja fuerzan el saludo como primer mensaje del historial.
- La Bandeja ya no inserta ni reconstruye saludos al abrir conversaciones antiguas.
- Se agregó normalización defensiva en el widget para evitar saludos duplicados heredados.
- Inicio / Último conservan la navegación del historial y el chat abre en el último mensaje.
- La edición de nombre/correo mediante el chip de perfil permanece disponible durante la conversación.
- Se preservan cierre manual, encuesta, nuevo chat, inactividad, handoff, anti-spam y NIVO IA.
- No hay cambios estructurales de base de datos.

## V2.31.92 · Restauración definitiva de Finalizar chat + encuesta

- Se mantiene visible el bloque premium **Finalizar chat** mientras el widget esté abierto y la sesión no esté cerrada.
- Se restaura el flujo completo: confirmación → cierre real → mensaje final → encuesta 1–5 estrellas → comentario opcional → iniciar nuevo chat.
- Si el visitante todavía no ha enviado ningún mensaje, Finalizar chat simplemente cierra la sesión visual sin crear una conversación vacía ni una encuesta falsa.
- Después del primer mensaje, el cierre usa la conversación persistida y conserva todo el historial.
- Se mantienen Inicio / Último, handoff humano, perfil, anti-spam, NIVO IA y el resto de mejoras existentes.
- No requiere cambios estructurales de base de datos.

## V2.31.90 · Finalización visible y handoff comunicado al visitante

- NIVO Web Chat mantiene **Finalizar chat** visible incluso cuando el visitante abre la edición de su perfil.
- La acción de finalización conserva confirmación, historial, encuesta y creación de un nuevo chat.
- Cuando NIVO solicita atención humana, el visitante recibe una explicación dentro del chat y un estado persistente de **Atención humana solicitada**.
- Una conversación en estado `pending` conserva nuevos mensajes para el agente sin continuar respuestas automáticas de NIVO.
- El correo de handoff y el estado visible para el visitante quedan sincronizados.
- No requiere cambios estructurales de base de datos.

## V2.31.89 · Continuidad real de NIVO Web Chat

- Corrige re-presentaciones/saludos duplicados durante refrescos del chat.
- Conserva contexto para preguntas de seguimiento como “explícame las funciones”.
- Inicio / Último navegan el historial real sin que polling robe la posición.
- Finalizar chat vuelve a mantenerse visible y conserva encuesta + nuevo chat.
- El formulario de perfil no desplaza las acciones cuando ya existe conversación.
- No requiere cambios estructurales de base de datos.

## V2.31.88 · Formulario público protegido y validación real de correo

- Validación frontend + backend del correo.
- Detección de errores comunes como `gmail.con`, `gmial.com`, `hotmal.com` y similares.
- Sugerencias visibles sin corregir automáticamente la dirección.
- Validación de dominio y registros MX con fallback ante fallos temporales del resolver DNS.
- Bloqueo de dominios de correo temporal/desechable.
- Verificador externo opcional configurable desde `.env` con fallback local.
- Honeypot, rate limit por sesión/IP, detección de duplicados y scoring anti-spam.
- Cloudflare Turnstile sigue disponible como capa adicional.
- El visitante no recibe correos de confirmación; la consulta se envía únicamente al administrador.
- Nueva auditoría `public_contact_security_events`.
- Documentación en `docs/PUBLIC_CONTACT_SECURITY.md`.

## V2.31.87 · NIVO Web Chat anti-spam + trazabilidad

- Protección anti-spam multiempresa antes de crear conversaciones.
- Honeypot invisible, rate limit por huella anónima, repetición, enlaces y user-agent automatizado.
- Registro de eventos de seguridad sin guardar IP en texto plano.
- Conversaciones sospechosas visibles en Bandeja con origen y estado de seguridad.
- Spam de alto riesgo se descarta antes de ensuciar la Bandeja.
- Mensajes humanos simples siguen llegando a NIVO IA.
- Cierre por inactividad reforzado también del lado servidor.
- Umbrales configurables desde NIVO Web Chat.
- Tablas de seguridad creadas defensivamente en runtime y documentadas en schema/update acumulativo.

## V2.31.86 · NIVO IA multiempresa + aprendizaje supervisado + documentación completa

### MULTIEMPRESA
- Se reforzó el aislamiento por `tenant_id` en reglas, conocimiento, soluciones, módulos, fuentes web y búsquedas de NIVO.
- NIVO Web Chat resuelve el tenant desde su instalación/conversación y utiliza únicamente el conocimiento de esa empresa.
- Se endurecieron joins y validaciones para evitar referencias cruzadas entre soluciones/módulos de tenants distintos.

### 10 MEJORAS DE NIVO IA
1. Contexto reciente de conversación para preguntas de seguimiento.
2. Recuperación de hasta 3 fuentes relevantes por respuesta.
3. Desduplicación de contenido web sincronizado.
4. Cola de aprendizaje por tenant para preguntas sin respuesta segura.
5. Priorización de dudas por número de ocurrencias.
6. Respuestas humanas candidatas desde la Bandeja.
7. Aprobación/rechazo humano antes de publicar conocimiento aprendido.
8. Conversación continua con `0 = sin límite fijo` de respuestas automáticas.
9. Fallback aclaratorio antes de transferir a humano.
10. Trazabilidad de fuentes y conocimiento aprobado por empresa.

### DOCUMENTACIÓN
- Se reescribió `docs/NIVO_IA.md` con arquitectura multiempresa, fuentes web, aprendizaje, contexto, recuperación y seguridad.
- Se reescribió `docs/NIVO_WEB_CHAT.md` con instalación, CORS, historial, cierre, encuestas, NIVO IA y aislamiento por tenant.
- Se agregó `docs/NIVO_MULTIEMPRESA_APRENDIZAJE.md`.
- La documentación pública explica cómo NIVO Web Chat identifica el tenant y usa únicamente el conocimiento de esa empresa.

### BASE DE DATOS
- `nivo_learning_queue` se crea defensivamente en runtime para instalaciones existentes.
- `database/schema.sql` incluye la tabla para instalaciones nuevas.
- El acumulativo contiene el bloque V2.31.86, pero esta versión no obliga a ejecutarlo para empezar a usar la mejora porque el runtime crea la estructura faltante.

## V2.31.85 · Fuentes web UTF8MB4 + modal limpio

- Corrige `knowledge_sources` para contenido web Unicode/emoji con `utf8mb4`.
- Refuerza la sincronización web en instalaciones antiguas.
- Al guardar una fuente web, el modal se cierra y el formulario se limpia antes de recargar.
- Mantiene `database/upgrade-omnichannel.sql` acumulativo para producción.

## V2.31.83 · UTF-8/emoji seguro en NIVO Web Chat

- Corrige producción cuando MySQL/MariaDB tenía `messages.body` heredado con charset distinto de `utf8mb4`.
- NIVO puede guardar saludos y mensajes con emojis sin lanzar `SQLSTATE[22007]/1366 Incorrect string value`.
- `webchat-api.php` verifica defensivamente la columna `messages.body` y la migra a `utf8mb4` si detecta una instalación antigua.
- Todas las conexiones principales fuerzan `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci`.
- El historial de actualizaciones de `database/upgrade-omnichannel.sql` contempla las columnas de texto críticas de chat y conocimiento.
- No se eliminan mensajes ni conversaciones existentes.

## V2.31.82 · NIVO continuo y controles premium del widget

- NIVO ya no deja en silencio consultas principales de IZZY/CAMI/ZYNKO por límites automáticos internos.
- Las consultas comerciales de ES MULTISERVICIOS se resuelven de forma determinística y guiada.
- Si se alcanza un límite de respuestas automáticas, NIVO informa claramente en lugar de quedar mudo.
- El widget estrena navegación de historial premium con controles compactos Inicio / Último.
- Finalizar chat ahora usa una acción premium con descripción clara y flujo de satisfacción.
- Iniciar nuevo chat también utiliza una acción premium consistente.
- Se conserva el historial completo, encuesta, cierre y nueva conversación de V2.31.79.
- No requiere cambios de base de datos respecto a V2.31.79.


- NIVO Web Chat y Bandeja conservan y consultan el historial completo en orden cronológico desde el saludo inicial.
- Se agregó navegación directa **Inicio / Último** para revisar conversaciones largas sin perder el punto actual.
- El saludo inicial de NIVO se persiste como mensaje `greeting`, evitando confundirlo con respuestas posteriores generadas en el mismo segundo.
- NIVO ya no silencia preguntas de Web Chat por `cooldown`; el rate limit sigue protegiendo contra abuso.
- Se reforzaron las respuestas sobre ES MULTISERVICIOS, IZZY, CAMI y ZYNKO con lenguaje más claro para clientes.
- El visitante puede **Finalizar chat**, calificar la atención de 1 a 5 estrellas, dejar comentario e iniciar una conversación nueva.
- Desde Bandeja, **Finalizar chat** conserva el historial y solicita encuesta automáticamente para conversaciones Web Chat.
- Cliente 360° muestra el estado/resultado de satisfacción cuando existe.
- Requiere aplicar la migración correspondiente de `database/upgrade-omnichannel.sql` para crear `conversation_surveys`.

## V2.31.78 · Emoji picker estable

- Tamaño fijo en escritorio: 390 × 300 px.
- Mantiene posición al cambiar de categoría.
- El contenido excedente usa scroll vertical interno sin redimensionar el popup.
- En móvil conserva tamaño responsivo controlado.

## V2.31.78 · Switches activos visibles y consistentes

- Bandeja: Cliente 360° mantiene visibles los datos principales y agrupa Categorías, Seguimiento y Notas internas dentro de “Más opciones”.
- El panel adicional queda cerrado por defecto y se despliega únicamente cuando el agente lo necesita.
- Seguimiento deja de quedar pegado al borde inferior y conserva separación visual correcta.
- NIVO Web Chat mantiene la alineación de icono al lado de título/subtítulo aplicada en V2.31.70.
- No requiere cambios de base de datos.

## V2.31.70 · Bandeja a altura completa

- La Bandeja usa toda la altura disponible del viewport en escritorio.
- Se elimina el scroll vertical exterior de la página dentro de Bandeja.
- Lista de conversaciones, mensajes y Cliente 360 mantienen sus propios scrolls internos cuando son necesarios.
- Se elimina el espacio muerto debajo de las columnas de la Bandeja.
- El ajuste aplica también en modo Full Screen sin alterar la navegación persistente.
- En móvil se conserva el flujo vertical natural y responsive.
- No requiere cambios de base de datos.


## V2.31.70
- Bandeja: margen inferior adicional para Seguimiento dentro de Cliente 360°.
- NIVO Web Chat: cabeceras con icono alineado al lado del título/subtítulo en escritorio y móvil.
- Sin cambios de base de datos.


### V2.31.82
- El Widget NIVO y la Bandeja abren por defecto en el mensaje más reciente.
- Los controles Inicio / Último continúan disponibles para navegar el historial sin alterar el comportamiento manual posterior.

## ZYNKO

## V2.31.110 · WebSocket autorrecuperable + expansión visible
- Web Chat comprueba el daemon antes de anunciar WSS; si el proceso cayó tras un reemplazo manual, intenta reiniciarlo de forma segura.
- Si el hosting impide reinicio automático, el widget usa reconciliación HTTP sin bucle de errores WebSocket en consola.
- El botón Expandir queda visible también en viewport estrecho/DevTools y puede restaurar el tamaño.
- El script de reinicio valida que el puerto realmente quedó escuchando antes de reportar éxito.
 V2.31.110
- Inactividad estable: un solo aviso, cierre automático configurable y sin bucles de seguimiento.
- Scroll inteligente: respuestas largas se posicionan desde el inicio del mensaje; respuestas cortas permanecen al final.
- Salud integral amplía diagnóstico con hora/zona horaria PHP y MySQL, además de WebSocket, proxy y puertos.
- Producción e instalaciones nuevas usan WS_HOST=127.0.0.1 para evitar resolución IPv6 de localhost.
- El perfil del visitante se conserva tras cerrar si “Recordar nombre/correo” está activo; si se desactiva, se limpia al cerrar.


## ZYNKO V2.31.110
- NIVO Web Chat más alto, responsive y con expansión real a pantalla completa/restauración.
- WebSocket con configuración IPv4 consistente para local/producción, salud integral y reinicio controlado desde Configuración.
- Encuesta ampliada a 3 preguntas y resultados visibles en Cliente 360°.
- Eliminación autorizada de conversaciones con campo de contraseña nativo y auditable.
- Selector de emojis cerrable con X o clic fuera; filtros CRM alineados; categorías por conversación preservadas.
- Mantiene scroll inteligente, cierre por inactividad, reconciliación HTTP y comunicación bilateral durable.

## Administración y recuperación de tareas del servidor (v024)

ZYNKO conserva sus herramientas operativas en `bin/`. La presencia de un script **no significa** que deba ejecutarse por cron. Las tareas existentes y los servicios de otros proyectos deben conservarse durante cualquier restauración.

| Script operativo | Uso | Programación |
|---|---|---|
| `bin/service-monitor.php` | Monitorización, recuperación WebSocket y cola de canales | Instalado por `bin/install-service-monitor-cron.sh`, cada minuto |
| `bin/campaign-dispatch.php` | Despacho de campañas | Disponible; no habilitado automáticamente |
| `bin/email-inbound-poll.php` | Consulta de correo entrante | Disponible; no habilitado automáticamente |
| `bin/nivo-knowledge-sync.php` | Sincronización del conocimiento de NIVO | Disponible; no habilitado automáticamente |
| `bin/nivo-rag-sync.php` | Sincronización RAG | Disponible; no habilitado automáticamente |
| `bin/manage-websocket.sh` y `bin/restart-websocket.sh` | Administración del WebSocket | Utilidades de control, no cron |

**Recuperación después de restaurar el proyecto:**

1. Recuperar el código actualizado, la base de datos, los archivos persistentes y `.env` desde sus respaldos seguros respectivos.
2. Como `root`, ejecutar `bash bin/install-logrotate.sh` para restaurar la configuración de rotación de los logs.
3. En una instalación que todavía no tenga el monitor, el propietario de cPanel puede instalarlo una vez con `bash bin/install-service-monitor-cron.sh`. La publicación rutinaria solo comprueba las entradas existentes.
4. Consultar `bash bin/audit-server-jobs.sh` y `bash bin/install-zynko-tasks.sh --check` para identificar la programación real y las tareas adicionales disponibles.
5. **Solo después de aprobar frecuencias y activaciones**, editar `bin/zynko-schedules.conf` y ejecutar `bash bin/install-zynko-tasks.sh --apply` como `root` o propietario. Este instalador gestiona únicamente su bloque de tareas adicionales, sin reemplazar los cron de IZZY ni el bloque del monitor.
6. Como `root`, ejecutar `bash bin/backup-server-config.sh` para guardar la configuración administrativa fuera de `public_html`, en `~/zynko-server-backups` del propietario del proyecto. Conservar una copia adicional fuera de WEB01.
7. Validar `crontab -u esmultiservicios -l`, `systemctl is-active logrotate.timer` y `bash bin/manage-websocket.sh status`.

El manifiesto `bin/zynko-schedules.conf` incluye frecuencias **de ejemplo, deshabilitadas**, no cron aprobados. Las tareas nuevas deben revisarse antes de incorporarlas al instalador y a dicho manifiesto. El respaldo registra automáticamente el inventario de scripts `.php` y `.sh` actuales de `bin/`, pero no los activa.

**Precaución:** el respaldo administrativo puede contener un crontab con tareas de otros sistemas. No restaurarlo íntegramente sin comparar la programación actual. El archivo de respaldo no incluye `.env`, credenciales, mensajes ni base de datos.


### ZYNKO v035 — Plan gratuito independiente y NIVO IA local

- **Planes:** `is_free_plan` identifica cualquier plan sin mensualidad, con nombre y límites propios. `is_default_free` sigue identificando únicamente el plan otorgado por defecto a nuevos registros. El importe de otros planes no se modifica durante la migración. El campo nuevo se incorpora mediante `database/upgrade-omnichannel.sql` (MySQL 8 y MariaDB).
- **Interfaz:** NIVO IA y Configuración incluyen navegación y búsqueda por secciones; los formularios y acciones originales se reutilizan sin duplicación.
- **Horario humano:** el sábado puede usar un rango independiente (`saturday_start` y `saturday_end`, por defecto 08:00–12:00); el horario de lunes a viernes permanece separado. El horario no se activa ni marca automáticamente para empresas existentes.
- **Conocimiento:** NIVO conserva la prioridad de reglas y fuentes aprobadas. Cuando una consulta no se resuelve, puede generar una sugerencia basada exclusivamente en conocimiento aprobado, siempre pendiente de revisión humana antes de publicarse. No aprende de mensajes de visitantes sin aprobación.
- **Canales:** el selector NIVO consulta el catálogo conectado a la plataforma, respetando códigos anteriores; no convierte automáticamente un canal pendiente en operativo.
- **Proveedores externos:** Meta Business Agent no es un endpoint de inferencia equivalente a OpenAI o Claude. Su habilitación y transferencia de control de hilos WhatsApp requieren autorización real de Meta, configuración del número y pruebas de handover. Esta entrega **no activa** Meta Business Agent ni Claude como proveedores de respuestas. Tampoco habilita cargos adicionales de tokens.
- **Despliegue:** instalar primero en un entorno de pruebas, respaldar la base, ejecutar el upgrade en `database/upgrade-omnichannel.sql` una sola vez y comprobar la creación/edición de planes, fechas y el flujo de NIVO antes de publicar. La v035 no incluye credenciales.
### Instalación web / Web installation

Para una instalación nueva, genera 32 bytes aleatorios, codifícalos en 64 caracteres hexadecimales y entrega el valor a PHP mediante la variable privada de despliegue `ZYNKO_INSTALL_TOKEN`. Usa HTTPS o el servidor de desarrollo en loopback. Al abrir el instalador, autentícate como `installer` con ese valor. Conserva la misma sesión hasta finalizar y retira la variable al terminar.

For a new installation, generate 32 random bytes, encode them as 64 hexadecimal characters and supply the value to PHP through the private deployment variable `ZYNKO_INSTALL_TOKEN`. Open the installer over HTTPS or a loopback development server, authenticate as `installer` with that value, and finish setup in the same browser session. Remove the variable after setup.

Incluye `storage/uploads` y los adjuntos históricos de `public/uploads` en el respaldo privado coordinado con la base de datos. Apache debe aplicar las reglas de acceso del proyecto antes de abrir el sitio. En otro servidor web, deniega el acceso estático a los directorios de conversaciones y respuestas rápidas.

Include `storage/uploads` and historical attachments under `public/uploads` in private backups taken together with the database. Enable the project's Apache access rules before opening the site. On other web servers, deny static requests to conversation and quick-reply upload directories.


El instalador registra el identificador de la empresa de plataforma en la configuración privada mediante `ZYNKO_PLATFORM_TENANT_ID`. En una instalación anterior donde la empresa principal se creó después de otra empresa, configura esta variable con el ID verificado de la empresa principal antes de activar esta versión.

The installer records the platform tenant identifier in the private deployment configuration as `ZYNKO_PLATFORM_TENANT_ID`. On an existing installation where the platform tenant was created after another tenant, set this variable to the verified platform tenant ID before activation.

### Email API

[Contrato de Email API](docs/CONTRATO_EMAIL_API.md) con identidades verificadas, plantillas versionadas, adjuntos privados, cola y eventos autenticados. Aplicar el delta consolidado y verificar el preflight del candidato. El Service Monitor procesa la cola.

### Continuidad de NIVO IA

El [contrato de NIVO Universal](docs/CONTRATO_NIVO_CONTINUIDAD.md) describe la vinculación privada, el descubrimiento de capacidades, la consulta mediante APIs del consumidor y la continuidad entre módulos para IZZY Empresarial, Restaurante POS, CAMI, MoniSys y otras aplicaciones. Administre el acceso en **APIs e Integraciones → Conexiones → NIVO privado**.

Para sitios públicos, use **NIVO Web Chat → Instalación en sitios web**. Cada instalación utiliza un código, un perfil y una selección de conocimiento público propios. El [contrato de instalación de NIVO Web Chat](docs/CONTRATO_NIVO_WEB_CHAT.md) cubre dominios, diagnóstico, Bandeja y publicación.
### Bandeja, navegación y diagnóstico de Coexistencia

Los controles de Bandeja conservan la conversación al cambiar de panel. Cliente 360° enlaza con los mismos formularios que usa el expediente comercial. En Comunicaciones, la validación de Coexistencia muestra el resultado de Meta por separado del estado local y la actividad de mensajes. [Guía de diagnóstico ES/EN](docs/WEB01-COEXISTENCIA-DIAGNOSTICO.md) · [Procedimiento de publicación](docs/CPANEL_GIT_DEPLOYMENT.md#eliminación-controlada-y-recuperación-del-publicador-web01).
