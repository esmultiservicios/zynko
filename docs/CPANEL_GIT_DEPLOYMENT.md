# ZYNKO · Git Deployment correcto en cPanel

## Arquitectura

cPanel exige que el repositorio administrado tenga:

1. `.cpanel.yml` confirmado en el HEAD.
2. Una rama local o remota.
3. Working tree limpio.

ZYNKO no debe usar el mismo directorio para el repositorio administrado y para los archivos vivos de producción. La aplicación crea o modifica `.env`, `storage/installed.lock`, uploads, logs, caché y otros archivos runtime; si cualquiera de ellos está versionado o se modifica dentro del checkout administrado, cPanel deshabilita **Deploy HEAD Commit**.

Configuración recomendada:

- Repositorio cPanel: `$HOME/repositories/zynko`
- Producción / Document Root: `$HOME/public_html/zynkocloud.app`

## Tarea de preflight

La tarea cPanel usa `bin/cpanel-preflight.sh` para validar el checkout candidato, la separación del DocumentRoot, cambios locales y dependencias. Rechaza configuraciones `skip-worktree` en las reglas de acceso. La tarea no copia ni elimina archivos de producción.

La publicación autorizada se ejecuta por separado desde Terminal con `bin/cpanel-release.php`. La [guía de WEB01](WEB01-ZYNKO-2.31.169.md) mantiene la secuencia de respaldo y recuperación. El [complemento 2.31.170](WEB01-ZYNKO-2.31.170.md) explica el mantenimiento estático, las verificaciones nuevas y cómo simplificar futuras publicaciones conservando la aprobación.
