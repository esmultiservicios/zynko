<?php
$runtimeText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$runtimeText('PHP en instalaciones administradas por tu equipo','PHP for self-hosted installations')?></b>
<p><?=$runtimeText(
    'Usa PHP 8.5 o una versión posterior validada, con soporte vigente, tanto en el servidor web como en la consola que ejecuta WebSocket y las tareas programadas. Revisa ambas versiones y las extensiones en Administración de plataforma → Salud del sistema antes de migrar.',
    'Use a supported PHP 8.5 or later validated version for both the web server and the CLI that runs WebSocket and scheduled tasks. Check both versions and their extensions in Platform administration → System health before migrating.'
)?></p>
<p><?=$runtimeText(
    'Salud del sistema → Sondas funcionales permite comprobar una clave API dedicada con health:read y un sitio autorizado de NIVO. Las pruebas solo comprueban acceso y lectura. Durante el mantenimiento, ZYNKO devuelve HTTP 503 y ofrece Comprobar disponibilidad. El administrador retira el mantenimiento administrativo desde Terminal.',
    'System Health → Functional probes checks a dedicated API key with health:read and an authorized NIVO site. The checks verify access and read capability. During maintenance, ZYNKO returns HTTP 503 and offers Check availability. The administrator ends administrative maintenance from Terminal.'
)?></p>
<p><?=$runtimeText(
    'En ZYNKO – Staging de cPanel, usa Update from Remote y después Deploy HEAD Commit. Espera el resultado firmado del ejecutor de systemd para ese commit antes de volver a actualizar. Conserva el contrato de escritores existente. Antes del mantenimiento, el proceso comprueba el rescate programado, los permisos de respaldo y WebSocket. Si se detiene, revisa los eventos worker_check y websocket del registro privado antes de reintentar.',
    'In cPanel’s ZYNKO – Staging repository, select Update from Remote and then Deploy HEAD Commit. Wait for the systemd executor’s signed result for that commit before updating again. Keep the existing writer contract. Before maintenance the executor checks scheduled recovery, backup permissions and WebSocket. If deployment stops, review worker_check and websocket in the private log before retrying.'
)?></p>
<p><?=$runtimeText(
    'En Administración de plataforma → Salud del sistema, revisa la versión real del proceso WebSocket y la última ejecución exitosa del monitor. Si WebSocket conecta pero el monitor no se actualiza, comprueba que cron use el PHP del proyecto y flock -n -o. Para correo usa Microsoft Graph o SMTP según tu configuración. IMAP es opcional.',
    'In Platform administration → System health, check the WebSocket process’s actual PHP version and the monitor’s last successful run. If WebSocket connects but the monitor is stale, check that cron uses the project PHP and flock -n -o. Use Microsoft Graph or SMTP as configured. IMAP is optional.'
)?></p>

<b><?=$runtimeText('Sondas autenticadas en Monitoreo operativo','Authenticated probes in Operational monitoring')?></b>
<p><?=$runtimeText(
    'Como propietario institucional, abre Centro de incidencias → Monitoreo operativo y alertas → Configuración. Crea una clave dedicada en Integraciones con canal conectado, vencimiento y únicamente health:read. Guarda la clave y pulsa Probar API. Selecciona un sitio HTTPS autorizado de NIVO, guárdalo y pulsa Probar NIVO. Guardar el sitio sustituye el token privado. Revocar invalida el token NIVO o la clave dedicada de API y desactiva la configuración anterior del entorno. Un HTTP 401 indica autenticación rechazada, un 403 indica permisos o instalación no autorizados y un fallo de HTTPS o HTTP 5xx requiere revisar disponibilidad.',
    'As the institutional owner, open Incident Center → Operational monitoring and alerts → Settings. Create a dedicated key in Integrations with a connected channel, an expiry date and only health:read. Save it and select Test API. Select an authorized HTTPS NIVO site, save it and select Test NIVO. Saving the site replaces the private token. Revoking invalidates the NIVO token or dedicated API key and disables legacy environment fallback. HTTP 401 means rejected authentication, 403 means insufficient permission or an unauthorized installation, and an HTTPS failure or HTTP 5xx requires an availability check.'
)?></p>
<p><?=$runtimeText(
    'En WEB01, systemd supervisa WebSocket y ejecuta publicaciones. El Cron de Service Monitor conserva sus comprobaciones y alertas. Para diagnosticar las sondas desde consola, usa el PHP del proyecto con bin/service-monitor.php --functional-only. Revisa etapa, HTTP, cURL y duración. Una ejecución solapada no produce una muestra.',
    'On WEB01, systemd supervises WebSocket and executes deployments. Service Monitor Cron retains its scheduled checks and alerts. For CLI probe diagnostics, use the project PHP with bin/service-monitor.php --functional-only. Review the stage, HTTP status, cURL code and elapsed time. An overlapping run does not create a sample.'
)?></p>

<b><?=$runtimeText('Inventario de monitoreo institucional','Institutional monitoring inventory')?></b>
<p><?=$runtimeText(
    'En Centro de incidencias → Configuración, el propietario institucional puede preparar el inventario. Cada servicio sin destino queda pendiente. Edita el monitor, elige un destino autorizado y prueba la comprobación antes de activar alertas. En Resumen, las horas grises no tienen muestras.',
    'In Incident Center → Settings, the institutional owner can prepare the inventory. Services without a target remain pending. Edit a monitor, select an authorized target and test it before enabling alerts. On Overview, gray hours have no samples.'
)?></p>

<p><?=$runtimeText(
    'En Estado de servicios, combina los filtros de producto o categoría, servidor, ambiente y estado. Excel descarga una hoja XML de SpreadsheetML y PDF descarga un informe paginado. Ambos incluyen todas las coincidencias de tu ámbito, sin credenciales ni direcciones de los destinos. Edita cada monitor para asignar servidor y ambiente. La sonda API avisa cuando su clave vigente vence dentro de 14 días.',
    'Under Service status, combine product or category, server, environment, and status filters. Excel downloads a SpreadsheetML XML workbook and PDF downloads a paginated report. Both include all matches within your scope and omit credentials and target addresses. Edit each monitor to set its server and environment. The API probe warns when its valid key expires within 14 days.'
)?></p>

<p><?=$runtimeText(
    'En el Centro de incidencias, Resumen presenta indicadores y disponibilidad por hora a partir de muestras reales. En Estado de servicios, abre Filtros para combinar criterios. Historial muestra comprobaciones registradas y permite abrir el detalle del monitor. Excel y PDF conservan los filtros activos.',
    'In the Incident Center, Overview shows indicators and hourly availability from recorded samples. In Service status, open Filters to combine criteria. History lists recorded checks and links to each monitor. Excel and PDF preserve the active filters.'
)?></p>

<b><?=$runtimeText('Acciones y formularios Premium','Premium actions and forms')?></b>
<p><?=$runtimeText(
    'En Nuevo monitor, abre General para identificar el servicio, Comprobación para definir frecuencia y tiempos, Alertas para elegir destinatarios y Avanzado para programar mantenimiento. Usa Probar conexión para verificar el destino y Guardar monitor para registrar los cambios. El botón dorado Expandir ocupa el espacio disponible. Restaurar conserva el formulario y la selección. Use la X gris para salir o espere si la operación impide el cierre. Las confirmaciones se cierran con sus acciones o con Escape cuando está permitido.',
    'In New monitor, use General to identify the service, Check to set the interval and timeouts, Alerts to select recipients, and Advanced to schedule maintenance. Use Test connection to verify the target and Save monitor to store the changes. The gold Expand button fills the available space. Restore keeps the form and selection. Use the slate X to exit or wait if the operation prevents closing. Close confirmations using their actions or Escape when available.'
)?></p>
