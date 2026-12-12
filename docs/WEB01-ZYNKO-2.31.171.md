# WEB01 · Publicación automática desde cPanel

## Operación habitual

En **cPanel → Git Version Control → ZYNKO – Staging → Manage → Pull or Deploy**, pulsa **Update from Remote** y después **Deploy HEAD Commit**. El primero actualiza `/home/esmultiservicios/repositories/zynko`. El segundo autoriza ejecutar `.cpanel.yml` y activar el commit comprobado en `/home/esmultiservicios/public_html/zynkocloud.app`. El remoto de desarrollo sigue siendo GitHub. Mantén el checkout de cPanel en modo pull y reserva los permisos de escritura en ese repositorio para su administración. Un push directo a un repositorio cPanel puede ejecutar su hook de publicación. [Guía oficial de publicación desde cPanel](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/).

El orquestador confirma la revisión activa, la ascendencia del candidato y las diferencias del plan. Instala Composer cuando el lock cambió o falta el caché, ejecuta preflight, verifica el SQL y adquiere los mismos locks que usan los cron de ZYNKO. Activa el mantenimiento 503, drena las solicitudes anteriores, respalda, verifica y publica. Si el código o la configuración del daemon cambió, o hay SQL pendiente, reinicia WebSocket si estaba activo. Tras reabrir, comprueba PHP web, versión, lectura de base de datos y WSS. Los bloqueos se liberan al terminar. Una nueva ejecución del mismo commit verifica el sitio y termina sin volver a publicar.

## Configuración inicial de WEB01

En Terminal, bloquea una sola vez el envío directo de referencias al checkout de cPanel. El pull desde GitHub queda habilitado. Este ajuste aplica solo a ZYNKO – Staging:

```bash
git -C /home/esmultiservicios/repositories/zynko config --local --replace-all receive.hideRefs refs/
```

Esta opción se aplica a la recepción de un push y deja intacto el acceso de lectura. [Referencia de `receive.hideRefs`](https://git-scm.com/docs/git-config#Documentation/git-config.txt-receivehideRefs).

1. Conserva PHP 8.5.13, Composer en `/home/esmultiservicios/bin/composer`, el proxy WSS y la configuración externa existente. La cuenta cPanel ejecuta todo con su propio usuario y acceso exclusivo a ZYNKO. Verifica que `mariadb-dump`, `tar` y `crontab` estén disponibles para esa cuenta. El usuario de MariaDB necesita leer y respaldar los objetos de ZYNKO y, solo si se habilitan, ejecutar las adiciones compatibles en esa misma base. El preflight y el código verifican los objetos antes de activar una versión.
2. Confirma con la configuración efectiva de PHP-FPM que las solicitudes de escritura que ya ingresaron tienen un límite duro. En `/home/esmultiservicios/credentials/zynko/deploy.json`, con permisos `0600`, registra una espera como mínimo igual a ese límite y si autorizas las clases SQL compatibles. Este ejemplo corresponde a un límite verificado de hasta 65 segundos:

   ```json
   {"drain_seconds": 65, "allow_additive": true}
   ```

   El margen admitido es de 15 a 180 segundos. Si PHP-FPM no impone un límite dentro de ese margen o hay escritores externos sin exclusión mutua, corrige esa condición antes de activar la automatización. `allow_additive: false` permite las versiones de código y bloquea las que incluyan migraciones compatibles pendientes.
3. Conserva una sola entrada de Service Monitor con `flock -n -o` y `storage/service-monitor.lock`. Los cron adicionales de ZYNKO deben usar su lock de `storage` según `bin/install-zynko-tasks.sh`. Mantén esos scripts en las entradas existentes y no cambies el cron de IZZY o CAMI. En **Cron Jobs**, instala una vez el rescate automático cada minuto:

   ```cron
   * * * * * /bin/bash /home/esmultiservicios/repositories/zynko/bin/cpanel-deploy.sh --recover >> /home/esmultiservicios/credentials/zynko/deploy-recovery.log 2>&1
   ```

   El rescate se retira inmediatamente cuando no hay trabajo o el orquestador sigue activo. Conserva el directorio de credenciales privado y verifica acceso de escritura y espacio para sus respaldos. Si una ventana falla, consulta su resultado antes de sincronizar otra revisión del orquestador.

## SQL y criterios de detención

**2.31.170, 2.31.171 y 2.31.172 no requieren DDL desde 2.31.169.** La diferencia en `database/schema.sql` es el valor inicial de `app_version` para instalaciones nuevas. `database/upgrade-omnichannel.sql` es idéntico. El orquestador verifica la base activa y actualiza la versión registrada tras comprobar el sitio desplegado.

`database/deployment-migrations.json` fija el hash del incremental, la línea base de 2.31.169 y el hash del esquema que excluye la semilla de versión. Las futuras adiciones compatibles se declaran con identificador único y definición exacta. `ZynkoDeploymentMigrations::definition()` genera la sección idempotente que debe añadirse al SQL oficial, y la definición final debe quedar en `schema.sql`. Una migración aplicada queda registrada en `system_settings.deploy.migration.<id>` con su hash. El motor verifica también que la estructura coincida con esa definición.

La política admite adiciones de columnas anulables sin datos de relleno e índices secundarios no únicos en tablas InnoDB existentes, con `LOCK=NONE`. Las eliminaciones, reemplazos, cambios de columnas existentes, modificaciones de datos, diferencias en el historial SQL, recifrados y migraciones incompatibles requieren una ventana excepcional. Los manifiestos, las incompatibilidades verificables y la ausencia de autorización se rechazan antes del mantenimiento. El primer alta de la automatización requiere que el preflight confirme el esquema 2.31.169 o posterior de WEB01.

## Verificación, registros y recuperación

Cada ventana guarda su SHA, versión anterior, versión nueva, etapas, duración y recuperación en `~/credentials/zynko/releases/<ventana>/events.jsonl`. El respaldo privado incluye la base SQL, el archivo tar de datos persistentes, la configuración original y los archivos administrados por el plan. `backup.sha256` permite verificar la integridad de la copia. El plan reproduce los manejadores cPanel de ambos `.htaccess`. Si hay reglas locales adicionales con diferencias frente a la revisión activa, la publicación se detiene para que se incorporen al candidato o al VirtualHost revisado.

Si falla la verificación, el orquestador congela y restaura los archivos administrados, preserva los datos posteriores y reabre la versión anterior. Las adiciones compatibles que alcanzaron a ejecutarse quedan registradas y se omiten en el reintento. Un corte del proceso deja una ventana pendiente para la tarea de rescate de Cron. Si los archivos se pudieron restaurar pero alguno de los servicios sigue indisponible, el sitio queda reabierto y se registra esa diferencia. Si el sistema de archivos o el respaldo no permite recuperar los archivos de forma segura, la tarea de rescate conserva el registro y reintenta. La importación de un respaldo SQL se reserva para una recuperación excepcional con conciliación de escrituras.

### Diagnóstico de cPanel desde 2.31.172 / cPanel troubleshooting as of 2.31.172

- **ES.** La publicación comprueba el crontab de la cuenta efectiva con `/bin/crontab -l`, sin shell interactivo y con un entorno mínimo. Usa `/usr/bin/crontab` solo si la primera ruta no está disponible. Un fallo de lectura detiene la publicación antes del mantenimiento. El registro privado indica la ruta, el estado, el tipo de shell configurado en la cuenta y una categoría de stderr sin copiar tareas ni credenciales.
- **EN.** Deployment reads the effective account's crontab with `/bin/crontab -l`, without an interactive shell and with a minimal environment. It uses `/usr/bin/crontab` only if the first path is unavailable. A failed read stops deployment before maintenance. The private log records the path, exit status, configured account shell type, and a stderr category without copying scheduled jobs or credentials. [cPanel VirtFS reference](https://docs.cpanel.net/knowledge-base/accounts/virtfs-jailed-shell/#csf-or-lfd-alerts)
- **ES.** Si cPanel sigue mostrando el intento en curso después de que el lanzador haya terminado, consulta `VersionControlDeployment retrieve` mediante UAPI para identificar `log_path`, y correlaciona su hora con `~/.cpanel/logs/user_task_runner.log` y el `events.jsonl` privado. Revisa el estado del intento anterior antes de volver a pulsar Deploy. Los archivos internos de la cola pertenecen a cPanel.
- **EN.** If cPanel still shows a deployment in progress after the launcher has exited, use UAPI `VersionControlDeployment retrieve` to find `log_path`. Match its timestamp against `~/.cpanel/logs/user_task_runner.log` and the private `events.jsonl`. Check the prior attempt before clicking Deploy again. cPanel owns its internal queue state. [cPanel deployment log reference](https://support.cpanel.net/hc/en-us/articles/360052409153-Git-Version-Control-Information-about-the-most-recent-deployment-is-unavailable)
