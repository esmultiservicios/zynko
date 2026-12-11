<?php
$runtimeText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$runtimeText('PHP en instalaciones administradas por tu equipo','PHP for self-hosted installations')?></b>
<p><?=$runtimeText(
    'Usa PHP 8.5 o una versión posterior validada, con soporte vigente, tanto en el servidor web como en la consola que ejecuta WebSocket y las tareas programadas. Revisa ambas versiones y las extensiones en Configuración → Salud del sistema antes de migrar.',
    'Use a supported PHP 8.5 or later validated version for both the web server and the CLI that runs WebSocket and scheduled tasks. Check both versions and their extensions in Settings → System Health before migrating.'
)?></p>
