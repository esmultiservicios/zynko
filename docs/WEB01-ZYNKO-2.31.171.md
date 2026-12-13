# WEB01 · Publicación automática desde cPanel

## v2.31.176 · Política vigente

WEB01 confirmó dos publicaciones consecutivas con **Update from Remote → Deploy HEAD Commit**. La segunda tardó 148 segundos y dejó v2.31.175 accesible con WebSocket operativo. SHA informado: `3fd6c80ab1ca6b935288bbfb03d405a690c3821d`.

En v2.31.176, el mismo SHA se verifica sin volver a publicar. Si todos los archivos modificados figuran en la lista de documentación privada y existe un manifiesto activo, el ejecutor verifica los archivos y la salud del sitio y registra el nuevo SHA. Esa ruta no abre mantenimiento ni reinicia WebSocket. La documentación privada queda actualizada en Staging.

Los recursos estáticos con rutas compartidas, los cambios mixtos o inciertos, PHP, WebSocket, configuración y SQL usan la ruta completa. Los recursos pueden estar en caché o utilizarse desde pestañas abiertas. Se mantienen los respaldos y bloqueos, el drenaje de 130 segundos y `allow_additive=false`.

Durante el mantenimiento, Apache sirve HTTP 503 con `Retry-After`. Un JSON estático con etapa, inicio y duración conocida permite mostrar el drenaje sin PHP ni MariaDB. Las etapas sin plazo usan progreso indeterminado. Si vence la estimación y continúa la misma etapa, se muestra «Finalizando actualización». La comprobación automática o manual retorna por GET cuando el sitio vuelve a responder.

**English.** The executor verifies a repeated SHA without renewing the release. An allowlisted private-docs change can advance the verified SHA without copying files or opening maintenance. Shared static URLs, runtime, mixed and uncertain changes use the full deployment. The maintenance page preserves HTTP 503, displays real phases and estimates only the known drain. Availability checks return visitors with a fresh GET.

## WEB01 · Publicación confirmada de v2.31.175

WEB01 publicó ZYNKO v2.31.175 (`561200c2e09167b30f38e16c46471b66fb521c98`) mediante **Update from Remote → Deploy HEAD Commit**. cPanel confirmó que **Last Deployed SHA** coincidía con HEAD.

La instalación de systemd fue exitosa. El ejecutor identificó WebSocket, verificó el propietario y los permisos de señalización, preparó 51 archivos, activó el mantenimiento y detuvo el daemon correctamente.

El registro Git anterior se retiró conservando los archivos de producción. El repositorio **ZYNKO - Staging** pasó a llamarse **ZYNKO** en cPanel y conserva `/home/esmultiservicios/repositories/zynko`. Producción sigue en `/home/esmultiservicios/public_html/zynkocloud.app`.

Quedan pendientes la aceptación funcional final y la validación de la siguiente publicación consecutiva.

### Referencia institucional para IZZY y CAMI

Mantener un checkout independiente del directorio publicado. cPanel autoriza el SHA mediante sus dos botones, remite una solicitud privada firmada y espera el resultado verificado del ejecutor. systemd supervisa el ejecutor y WebSocket bajo la cuenta de aplicación. Conservar la exclusión de escritores, los respaldos, el mantenimiento, la recuperación y la comprobación posterior. Cada aplicación debe definir sus propias rutas, unidades, credenciales y contrato de escritores.

La lectura de crontab falló dentro del worker con jailshell aunque funcionaba en Terminal. El despliegue rutinario usa el contrato de escritores en vigor y su comprobante sin leer ni editar Cron. Bajo VirtFS el worker obtenía un handshake autenticado y TCP abierto, pero no podía identificar al propietario del listener ni verificar la señalización. El ejecutor dedicado pudo comprobar ambas condiciones y efectuar la parada. UAPI registró los intentos anteriores como fallidos incluso cuando la interfaz aún mostraba «En progreso».

**English.** WEB01 published this commit through Update from Remote and Deploy HEAD Commit. cPanel matched Last Deployed SHA to HEAD. The repository is now named ZYNKO and both filesystem paths are unchanged. Final functional acceptance and the next consecutive deployment remain pending. Use this separation of cPanel authorization and systemd execution as the reference for IZZY and CAMI.

## 2.31.175 · Procedimiento vigente / Current procedure

Solo para WEB01 con main limpio, origin/main idéntico, receive.hideRefs=refs/, contrato registrado y comprobante reciente. Mantener PHP 8.5.13, PHP-FPM 120 s con track_finished, drain_seconds 130, allow_additive false y diagnose_only ausente o falso. Usar AlmaLinux 9 con systemd, sudo, flock y PHP CLI con POSIX. Sin ventana ni solicitudes en curso. Reservar más de 27 min 30 s de espera en el runner. El límite efectivo de cPanel queda por comprobar.

Tras incorporar el candidato a GitHub y pulsar Update from Remote, ejecutar una vez como root. El instalador verifica una copia privada de contenido fijo. Detenerse si falla el hash o cualquier comprobación. Solo la configuración de las unidades requiere root. Se rechazan archivos de unidad distintos. La comprobación inicial desde zynko-release.service exige visibilidad del proceso, conexión interna autenticada, HTTPS, WSS, base y contrato antes de habilitar el timer.

```bash
/bin/bash <<'ZYNKO'
set -euo pipefail
umask 077
cd /root
modo=install
f=$(mktemp /root/zynko-175.XXXXXXXX)
trap 'rm -f -- "$f"' EXIT
sudo -u esmultiservicios -H -- /bin/cat /home/esmultiservicios/repositories/zynko/ops/zynko-systemd.sh | /usr/bin/sed 's/\r$//' > "$f"
printf '%s  %s\n' bd6040cbd0521c83675726228869b9b2016e76a9da88527d6e9fab3dcc7c108c "$f" | /usr/bin/sha256sum -c -
/bin/bash "$f" "$modo"
ZYNKO
```

Esperar dos estados active y OK ZYNKO. El supervisor espera al primer stop controlado. Pulsar Deploy HEAD Commit. Para las siguientes versiones bastan Update from Remote y Deploy HEAD Commit. No ejecutar un segundo Update durante la espera. El timer comprueba trabajo cada 5 s. El Cron existente sigue acreditando los locks y el timer procesa los rescates bajo bloqueo. El controlador comprueba PID, propietario, ruta, capacidad de señalización y, tras la transición, MainPID y ejecutable. La unidad conserva el arranque del daemon incluso si se revierte el código. No usar el control manual de versiones anteriores durante la transición.

Contrato privado en ~/credentials/zynko/releases con clave executor.key 0600, HMAC por aplicación y rutas, SHA, identificador aleatorio y vigencia de 60 s para aceptar. Conservar los recibos. No autentica personas distintas que comparten el mismo UID. Restringir la cuenta y proteger main. El consumidor solo admite la operación fija del proyecto. Cada aplicación futura requiere ámbito, clave, directorios y unidades propios. La protección del sistema limita escrituras a los árboles declarados y temporales privados. No otorga aislamiento de lectura entre aplicaciones del mismo usuario.

La unidad tiene 25 min de ejecución. Al interrumpirse, el siguiente ciclo prioriza pending.json. No se reejecuta una solicitud reclamada. El recibo receipt-ID.json firmado vale 0 solo tras la comprobación final, 1 ante fallo o 75 ante interrupción o caducidad. Ante falta de recibo se informa error. Contrastar ID y SHA con launcher.jsonl, events.jsonl y journalctl -u zynko-release.service. Un fallo tras reapertura requiere comprobar el estado activo antes de reintentar. No restaurar datos sobre escrituras posteriores.

Reversión del supervisor sin publicación en curso. Repetir el bloque con modo=rollback. Se deshabilitan solo las unidades de ZYNKO, se archiva la clave, se conservan contrato, recibos, base y código y se vuelve al arranque local si no había parada manual. Las publicaciones quedan suspendidas hasta reinstalar. El rollback de código en una ventana fallida sigue a cargo del orquestador.

**English.** Install once from synchronized Staging using the pinned block above. Expect two active units and OK ZYNKO. The publisher checks its real execution context before enabling the timer. Use Update from Remote then Deploy HEAD Commit. Do not update while waiting. The account is the trust boundary. The worker submits a signed request and waits up to 1,650 seconds. Match SHA and receipt ID. Zero means verified, 1 means failure and 75 means interrupted or expired. Check the journal and private events before retrying. With no active work use modo=rollback to remove supervision and restore local control. Do not overwrite later data.

**Indicador cPanel.** El log oficial y UAPI registraron fallo en v2.31.174. No prueban que siga ejecutándose. Correlacionar por hora y SHA con ~/.cpanel/logs/user_task_runner.log y ~/.cpanel/logs/vc_TIMESTAMP_git_deploy.log. Si retrieve ya indica fallo y solo la interfaz persiste, documentar el ID y la respuesta para soporte de cPanel. No editar la cola. [Registros oficiales](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-advanced-configuration-and-troubleshooting/).

Las secciones anteriores a 2.31.175 se mantienen como historial.

## 2.31.174 · Diagnóstico del worker / Worker diagnostics

El contrato de 2.31.173 ya habilitado continúa vigente. La vía habitual ejecuta las comprobaciones automáticamente. Para un ensayo excepcional desde el mismo worker, añade temporalmente `"diagnose_only": true` al objeto de `~/credentials/zynko/deploy.json`, conservando los otros valores y permisos. Pulsa **Deploy HEAD Commit**. Comprueba el evento `diagnosed` y retira esa propiedad antes de autorizar la publicación. El ensayo requiere vendor preparado. Genera un plan y archivos privados, prueba las operaciones de archivos temporales y los bloqueos, sin detener procesos, activar mantenimiento, aplicar SQL ni publicar. Una ventana pendiente queda a cargo del rescate.

En `events.jsonl`, revisa `worker_check` y `websocket`. El controlador del checkout usa el servidor, configuración y PID de producción. Comprueba UID real y efectivo y argumentos mediante procfs, con alternativa de ps para inspección. Registra TCP, número de procesos identificados, permiso de señal mediante señal cero y handshake interno. La prueba independiente de WSS verifica TLS y HTTP 101. Un conflicto de identidad bloquea la operación. El permiso para señal cero no demuestra que el servidor acepte TERM, ni que permita mantener procesos tras concluir la tarea. Solo la publicación autorizada prueba esa parte.

Existing writer enrollment remains valid. For a one-off diagnostic run set `"diagnose_only": true` in the private deployment policy, keep the other settings, select **Deploy HEAD Commit**, and check for `diagnosed`. Remove this property before publishing. This mode needs a prepared vendor tree. It checks temporary file access, backup tools, locks, TCP, process identity, signal permissions and internal and public handshakes without changing live code or stopping the daemon. See `worker_check` and `websocket` in the private journal.

## Operación habitual

Para distinguir una tarea terminada de un indicador pendiente, compara la hora Unix de `~/credentials/zynko/releases/launcher.jsonl` y el código de salida con el mensaje final en `~/.cpanel/logs/vc_TIMESTAMP_git_deploy.log`. Si ambos concluyeron y el panel sigue en progreso, revisa el mismo intento en `~/.cpanel/logs/user_task_runner.log` y en UAPI. Si falta la marca final, investiga una interrupción del lanzador antes de atribuirla a la interfaz. Conserva la cola de cPanel y el registro de recuperación.

En **cPanel → Git Version Control → ZYNKO – Staging → Manage → Pull or Deploy**, pulsa **Update from Remote** y después **Deploy HEAD Commit**. El primero actualiza `/home/esmultiservicios/repositories/zynko`. El segundo autoriza ejecutar `.cpanel.yml` y activar el commit comprobado en `/home/esmultiservicios/public_html/zynkocloud.app`. El remoto de desarrollo sigue siendo GitHub. Mantén el checkout de cPanel en modo pull y reserva los permisos de escritura en ese repositorio para su administración. Un push directo a un repositorio cPanel puede ejecutar su hook de publicación. [Guía oficial de publicación desde cPanel](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/).

El orquestador confirma la revisión activa y el candidato. Comprueba Composer, Git, SQL, permisos de respaldo, tar, HTTPS y WSS desde el worker. Adquiere los bloqueos de los escritores, activa el mantenimiento HTTP 503 y lo verifica en cada punto de entrada de escritura. Detiene WebSocket y confirma que dejó de escuchar. Espera el límite comprobado de PHP-FPM antes de respaldar y publicar. Si WebSocket estaba activo, lo inicia y verifica su identidad; si estaba detenido deliberadamente, conserva ese estado. Tras reabrir, verifica PHP web, versión, lectura de base y WSS. Una nueva ejecución del mismo commit verifica el sitio sin volver a publicar.

## Configuración inicial de WEB01

En Terminal, bloquea una sola vez el envío directo de referencias al checkout de cPanel. El pull desde GitHub queda habilitado. Este ajuste aplica solo a ZYNKO – Staging:

```bash
git -C /home/esmultiservicios/repositories/zynko config --local --replace-all receive.hideRefs refs/
```

Esta opción se aplica a la recepción de un push y deja intacto el acceso de lectura. [Referencia de `receive.hideRefs`](https://git-scm.com/docs/git-config#Documentation/git-config.txt-receivehideRefs).

1. Conserva PHP 8.5.13, Composer en `/home/esmultiservicios/bin/composer`, el proxy WSS, jailshell y la configuración externa existente. Confirma que Apache sirve este DocumentRoot y aplica sus reglas también a las rutas directas y webhooks. El worker verifica que el usuario MariaDB pueda respaldar los objetos de ZYNKO y que tar pueda crear y leer el archivo de prueba en el directorio privado.
2. Confirma el límite duro efectivo de PHP-FPM, incluso después de terminar la respuesta (`request_terminate_timeout_track_finished=yes`). Registra `drain_seconds` al menos cinco segundos por encima, en `/home/esmultiservicios/credentials/zynko/deploy.json`, con permisos `0600`. Para los 120 segundos ya comprobados en WEB01, conserva:

   ```json
   {"drain_seconds": 130, "allow_additive": false}
   ```

   El margen admitido es de 15 a 180 segundos. `allow_additive: false` conserva el bloqueo de migraciones pendientes. El contrato presupone que no hay acceso de escritura externo por SQL, eventos de MariaDB, procesos sin lock, un bridge QR local activo ni VHosts alternos que eludan el mantenimiento. Compruébalo antes de confirmarlo. Si existe alguno, requiere una ventana especial con su propio procedimiento de exclusión.
3. Conserva una sola entrada de Service Monitor con `flock -n -o` y `storage/service-monitor.lock`. Los cron adicionales de ZYNKO deben usar su lock de `storage` según `bin/install-zynko-tasks.sh`. Mantén esos scripts en las entradas existentes y no cambies el cron de IZZY o CAMI. En **Cron Jobs**, instala una vez el rescate automático cada minuto:

   ```cron
   * * * * * /bin/bash /home/esmultiservicios/repositories/zynko/bin/cpanel-deploy.sh --recover >> /home/esmultiservicios/credentials/zynko/deploy-recovery.log 2>&1
   ```

4. Después de **Update from Remote** a v2.31.173 y antes de **Deploy HEAD Commit**, ejecuta **una sola vez** desde Terminal de la cuenta de cPanel:

   ```bash
   /bin/bash /home/esmultiservicios/repositories/zynko/bin/cpanel-deploy.sh --enroll-writers 120 --confirm-exclusive-writers
   ```

   El alta lee los cron existentes y valida solo las tareas de ZYNKO. No los modifica. Guarda el contrato en `~/credentials/zynko/releases/writers.json`. Espera la siguiente ejecución programada del rescate. Su comprobante privado confirma que ve los mismos archivos de bloqueo que el worker. Si falta, venció o cambió un bloqueo, el despliegue se detiene antes del mantenimiento. Revalida el contrato si cambia el límite de PHP-FPM o el inventario de escritores; conserva los archivos de lock, aunque estén vacíos.

**One-time setup (EN).** After pulling v2.31.173, verify the effective PHP-FPM hard limit and that it applies after the response finishes. Check that all external writers are excluded and that the existing monitor and recovery schedule match the ZYNKO installation. Run the command in step 4 from the account’s cPanel Terminal, using the verified limit, and wait for the next scheduled recovery check-in. Routine deployments never call crontab. Re-enroll only when the PHP-FPM limit or writer inventory changes.

## SQL y criterios de detención

**Desde 2.31.169 hasta 2.31.173 no se requiere DDL.** La diferencia en `database/schema.sql` es el valor inicial de `app_version` para instalaciones nuevas. `database/upgrade-omnichannel.sql` es idéntico. El orquestador verifica la base activa y actualiza la versión registrada tras comprobar el sitio desplegado.

`database/deployment-migrations.json` fija el hash del incremental, la línea base de 2.31.169 y el hash del esquema que excluye la semilla de versión. Las futuras adiciones compatibles se declaran con identificador único y definición exacta. `ZynkoDeploymentMigrations::definition()` genera la sección idempotente que debe añadirse al SQL oficial, y la definición final debe quedar en `schema.sql`. Una migración aplicada queda registrada en `system_settings.deploy.migration.<id>` con su hash. El motor verifica también que la estructura coincida con esa definición.

La política admite adiciones de columnas anulables sin datos de relleno e índices secundarios no únicos en tablas InnoDB existentes, con `LOCK=NONE`. Las eliminaciones, reemplazos, cambios de columnas existentes, modificaciones de datos, diferencias en el historial SQL, recifrados y migraciones incompatibles requieren una ventana excepcional. Los manifiestos, las incompatibilidades verificables y la ausencia de autorización se rechazan antes del mantenimiento. El primer alta de la automatización requiere que el preflight confirme el esquema 2.31.169 o posterior de WEB01.

## Verificación, registros y recuperación

Cada ventana guarda su SHA, versión anterior, versión nueva, etapas, duración y recuperación en `~/credentials/zynko/releases/<ventana>/events.jsonl`. El respaldo privado incluye la base SQL, el archivo tar de datos persistentes, la configuración original y los archivos administrados por el plan. `backup.sha256` permite verificar la integridad de la copia. El plan reproduce los manejadores cPanel de ambos `.htaccess`. Si hay reglas locales adicionales con diferencias frente a la revisión activa, la publicación se detiene para que se incorporen al candidato o al VirtualHost revisado.

Si falla la verificación, el orquestador congela y restaura los archivos administrados, preserva los datos posteriores y reabre la versión anterior. Las adiciones compatibles que alcanzaron a ejecutarse quedan registradas y se omiten en el reintento. Un corte del proceso deja una ventana pendiente para la tarea de rescate de Cron. Si los archivos se pudieron restaurar pero alguno de los servicios sigue indisponible, el sitio queda reabierto y se registra esa diferencia. Si el sistema de archivos o el respaldo no permite recuperar los archivos de forma segura, la tarea de rescate conserva el registro y reintenta. La importación de un respaldo SQL se reserva para una recuperación excepcional con conciliación de escrituras.

### Diagnóstico de cPanel / cPanel troubleshooting

- **ES.** WEB01 confirmó que el worker de cPanel con jailshell rechazaba la lectura de cron que sí funcionaba en Terminal. Desde v2.31.173, la publicación usa el contrato privado y el comprobante del rescate; la tarea escribe `ZYNKO cPanel: resultado=<código>` al terminar y devuelve ese mismo código.
- **EN.** The WEB01 cPanel worker rejected a crontab read that worked in Terminal. As of v2.31.173, deployments use the private contract and scheduled recovery proof. The task emits `ZYNKO cPanel: resultado=<code>` at completion and exits with the same status.
- **ES.** Si cPanel sigue mostrando el intento en curso después de que el lanzador haya terminado, consulta `VersionControlDeployment retrieve` mediante UAPI para identificar `log_path`, y correlaciona su hora con `~/.cpanel/logs/user_task_runner.log` y el `events.jsonl` privado. Revisa el estado del intento anterior antes de volver a pulsar Deploy. Los archivos internos de la cola pertenecen a cPanel.
- **EN.** If cPanel still shows a deployment in progress after the launcher has exited, use UAPI `VersionControlDeployment retrieve` to find `log_path`. Match its timestamp against `~/.cpanel/logs/user_task_runner.log` and the private `events.jsonl`. Check the prior attempt before clicking Deploy again. cPanel owns its internal queue state. [Deployment log reference](https://support.cpanel.net/hc/en-us/articles/360052409153-Git-Version-Control-Information-about-the-most-recent-deployment-is-unavailable) · [Queue and deployment storage](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-advanced-configuration-and-troubleshooting/)
