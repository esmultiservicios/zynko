# ZYNKO · Git Deployment correcto en cPanel

Desde 2.31.171, **Deploy HEAD Commit** ejecuta el orquestador completo. La 2.31.172 corrige la invocación de cron y registra su resultado. Usa la [guía vigente de WEB01](WEB01-ZYNKO-2.31.171.md). Las instrucciones de Terminal de 2.31.169 y 2.31.170 quedan como referencia de recuperación excepcional.

## Arquitectura

cPanel exige que el repositorio administrado tenga:

1. `.cpanel.yml` confirmado en el HEAD.
2. Una rama local o remota.
3. Working tree limpio.

El repositorio administrado y los archivos activos de ZYNKO se mantienen en directorios separados. La configuración privada reside fuera de ambos. Las cargas, los logs y los archivos de ejecución pertenecen al sitio activo. El checkout administrado debe quedar limpio para que cPanel habilite **Deploy HEAD Commit**.

Configuración recomendada:

- Repositorio cPanel: `$HOME/repositories/zynko`
- Producción / Document Root: `$HOME/public_html/zynkocloud.app`

## Preflight independiente

Para validar por separado el checkout candidato, la separación del DocumentRoot, los cambios locales y las dependencias, está disponible `bin/cpanel-preflight.sh`. Este preflight rechaza configuraciones `skip-worktree` en las reglas de acceso y no publica archivos.

El orquestador llama al publicador existente desde **Deploy HEAD Commit**. La tarea espera el resultado y devuelve su código de salida. Si la cola sigue mostrando el intento en curso después de que termine la tarea, correlaciona el registro del despliegue con el de la cola. La Terminal queda para el alta inicial y los diagnósticos o recuperaciones excepcionales.
