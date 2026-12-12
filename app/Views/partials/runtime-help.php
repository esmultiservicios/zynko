<?php
$runtimeText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$runtimeText('PHP en instalaciones administradas por tu equipo','PHP for self-hosted installations')?></b>
<p><?=$runtimeText(
    'Usa PHP 8.5 o una versión posterior validada, con soporte vigente, tanto en el servidor web como en la consola que ejecuta WebSocket y las tareas programadas. Revisa ambas versiones y las extensiones en Configuración → Salud del sistema antes de migrar.',
    'Use a supported PHP 8.5 or later validated version for both the web server and the CLI that runs WebSocket and scheduled tasks. Check both versions and their extensions in Settings → System Health before migrating.'
)?></p>
<p><?=$runtimeText(
    'Para actualizar desde cPanel, sincroniza el repositorio separado y ejecuta su preflight. El administrador autoriza la publicación después de verificar el respaldo y la migración. Conserva la configuración privada, las cargas y el PHP del dominio.',
    'To update from cPanel, synchronize the separate repository and run its preflight. The administrator authorizes publishing after verifying the backup and migration. Keep private configuration, uploads, and the domain’s PHP handler.'
)?></p>
<p><?=$runtimeText(
    'En Configuración → Salud del sistema, revisa la versión real del proceso WebSocket y la última ejecución exitosa del monitor. Si WebSocket conecta pero el monitor no se actualiza, comprueba que cron use el PHP del proyecto y flock -n -o. Para correo usa Microsoft Graph o SMTP según tu configuración. IMAP es opcional.',
    'In Settings → System Health, check the WebSocket process’s actual PHP version and the monitor’s last successful run. If WebSocket connects but the monitor is stale, check that cron uses the project PHP and flock -n -o. Use Microsoft Graph or SMTP as configured. IMAP is optional.'
)?></p>
