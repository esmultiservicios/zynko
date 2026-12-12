<?php
$runtimeText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$runtimeText('PHP en instalaciones administradas por tu equipo','PHP for self-hosted installations')?></b>
<p><?=$runtimeText(
    'Usa PHP 8.5 o una versión posterior validada, con soporte vigente, tanto en el servidor web como en la consola que ejecuta WebSocket y las tareas programadas. Revisa ambas versiones y las extensiones en Configuración → Salud del sistema antes de migrar.',
    'Use a supported PHP 8.5 or later validated version for both the web server and the CLI that runs WebSocket and scheduled tasks. Check both versions and their extensions in Settings → System Health before migrating.'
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
    'En Configuración → Salud del sistema, revisa la versión real del proceso WebSocket y la última ejecución exitosa del monitor. Si WebSocket conecta pero el monitor no se actualiza, comprueba que cron use el PHP del proyecto y flock -n -o. Para correo usa Microsoft Graph o SMTP según tu configuración. IMAP es opcional.',
    'In Settings → System Health, check the WebSocket process’s actual PHP version and the monitor’s last successful run. If WebSocket connects but the monitor is stale, check that cron uses the project PHP and flock -n -o. Use Microsoft Graph or SMTP as configured. IMAP is optional.'
)?></p>
