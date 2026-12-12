# ZYNKO · Git Deployment correcto en cPanel

## 2.31.175 · Staging

La tarea en primer plano firma el SHA completo y espera al ejecutor privado de systemd. Mantén la rama main sincronizada y no actualices el checkout hasta recibir el resultado. Consulta el procedimiento vigente de [instalación y reversión](WEB01-ZYNKO-2.31.171.md). Las referencias anteriores al worker como ejecutor son históricas.

The foreground task signs the exact HEAD and waits for a matching receipt. Leave Staging unchanged throughout deployment. Systemd manages both the publisher and WebSocket under the hosting account.

**Deploy HEAD Commit** ejecuta el orquestador. Desde v2.31.173 la tarea usa el contrato privado y el comprobante del rescate programado. La lectura del crontab solo forma parte del alta inicial desde Terminal. [Guía vigente de WEB01](WEB01-ZYNKO-2.31.171.md)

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
