# ZYNKO · Git Deployment correcto en cPanel

## WEB01 · Publicación confirmada de v2.31.175

WEB01 publicó ZYNKO v2.31.175 (`561200c2e09167b30f38e16c46471b66fb521c98`) mediante **Update from Remote → Deploy HEAD Commit**. cPanel confirmó que **Last Deployed SHA** coincidía con HEAD.

La instalación de systemd fue exitosa. El ejecutor identificó WebSocket, verificó el propietario y los permisos de señalización, preparó 51 archivos, activó el mantenimiento y detuvo el daemon correctamente.

El registro Git anterior se retiró conservando los archivos de producción. El repositorio **ZYNKO - Staging** pasó a llamarse **ZYNKO** en cPanel y conserva `/home/esmultiservicios/repositories/zynko`. Producción sigue en `/home/esmultiservicios/public_html/zynkocloud.app`.

Quedan pendientes la aceptación funcional final y la validación de la siguiente publicación consecutiva.

### Referencia institucional para IZZY y CAMI

Mantener un checkout independiente del directorio publicado. cPanel autoriza el SHA mediante sus dos botones, remite una solicitud privada firmada y espera el resultado verificado del ejecutor. systemd supervisa el ejecutor y WebSocket bajo la cuenta de aplicación. Conservar la exclusión de escritores, los respaldos, el mantenimiento, la recuperación y la comprobación posterior. Cada aplicación debe definir sus propias rutas, unidades, credenciales y contrato de escritores.

La lectura de crontab falló dentro del worker con jailshell aunque funcionaba en Terminal. El despliegue rutinario usa el contrato de escritores en vigor y su comprobante sin leer ni editar Cron. Bajo VirtFS el worker obtenía un handshake autenticado y TCP abierto, pero no podía identificar al propietario del listener ni verificar la señalización. El ejecutor dedicado pudo comprobar ambas condiciones y efectuar la parada. UAPI registró los intentos anteriores como fallidos incluso cuando la interfaz aún mostraba «En progreso».

**English.** WEB01 published this commit through Update from Remote and Deploy HEAD Commit. cPanel matched Last Deployed SHA to HEAD. The repository is now named ZYNKO and both filesystem paths are unchanged. Final functional acceptance and the next consecutive deployment remain pending. Use this separation of cPanel authorization and systemd execution as the reference for IZZY and CAMI.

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
