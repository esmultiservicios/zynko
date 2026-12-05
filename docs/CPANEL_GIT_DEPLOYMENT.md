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

Para preparar dependencias, migrar, verificar Apache y activar una versión con una ruta de recuperación, sigue la [guía de WEB01](WEB01-ZYNKO-2.31.165-r12.md).
