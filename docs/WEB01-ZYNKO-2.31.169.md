# WEB01 · Activación y recuperación de ZYNKO 2.31.169

La publicación ordinaria desde 2.31.171 sigue la [guía del orquestador de cPanel](WEB01-ZYNKO-2.31.171.md). Este procedimiento se conserva para recuperar instalaciones anteriores y atender casos excepcionales.

Entorno confirmado por el operador: AlmaLinux 9, cPanel/WHM 138.0.40, MariaDB 10.11.20 y PHP 8.5.13. El punto de partida del checkout de cPanel es `6a19ae9`. Conservar el VirtualHost, PHP-FPM, el proxy WSS hacia `127.0.0.1:8080`, la cuenta del daemon y su configuración actual. Priorizar Microsoft Graph y SMTP. IMAP es opcional y PHP 8.6 queda para otra fase.

## cPanel y Terminal antes de la ventana

1. En **Git Version Control → Manage** del repositorio `/home/esmultiservicios/repositories/zynko`, usa **Update from Remote** cuando el commit de 2.31.169 esté autorizado y publicado en el remoto. Confirma el SHA completo. **Deploy HEAD Commit** verifica únicamente el candidato. La publicación autorizada se hace después desde Terminal. [Git Version Control de cPanel](https://docs.cpanel.net/cpanel/files/git-version-control/).
2. En **MultiPHP Manager** confirma PHP 8.5, PHP-FPM y el DocumentRoot `/home/esmultiservicios/public_html/zynkocloud.app`. Conserva manejadores y bloques generados en ambos `.htaccess`. Revisa que el proxy WSS activo siga en el VirtualHost. No cambies su destino ni el manejador para resolver una discrepancia del candidato.
3. En el `.env` externo existente conserva todos los valores y fija `ZYNKO_PHP_CLI=/opt/cpanel/ea-php85/root/usr/bin/php`. Mantén la ACL y la ruta autorizada. Si la instalación usa `ZYNKO_ENV_FILE`, debe resolver la misma configuración desde web, cron, preflight y Terminal. La selección explícita inválida bloquea el arranque en lugar de utilizar otro PHP.
4. Desde Terminal, prepara el candidato y el respaldo de archivos administrados. Sustituye `COMPOSER` por la ruta del Composer PHAR verificado, fuera del sitio público.

   ```bash
   umask 077
   PHP=/opt/cpanel/ea-php85/root/usr/bin/php
   REPO=/home/esmultiservicios/repositories/zynko
   LIVE=/home/esmultiservicios/public_html/zynkocloud.app
   COMPOSER=/RUTA/PRIVADA/composer.phar
   mkdir -p -m 700 "$HOME/zynko-releases"
   JOB=$(mktemp -d "$HOME/zynko-releases/2.31.169.XXXXXXXX")
   cd "$REPO"
   SHA=$(git rev-parse HEAD)
   git status --short
   "$PHP" -v
   "$PHP" "$COMPOSER" install --no-dev --prefer-dist --no-interaction
   "$PHP" "$COMPOSER" check-platform-reqs --no-dev
   /bin/bash bin/cpanel-preflight.sh "$LIVE"
   sha256sum database/upgrade-omnichannel.sql composer.lock > "$JOB/candidate.sha256"
   "$PHP" bin/cpanel-release.php prepare "$LIVE" "$JOB"
   diff -u "$JOB/before/.htaccess" "$JOB/candidate/.htaccess"
   ```

   `diff` devuelve 1 cuando hay cambios. Revisa también `public/.htaccess` si aparece en `release.json`. El publicador incorpora las reglas del candidato y conserva los bloques generados por cPanel. Si hay directivas locales fuera de esos bloques, revisa su función antes de aprobar el plan y conserva las necesarias en la configuración autorizada del VirtualHost o en el candidato revisado. Confirma permisos, Apache y el proxy vigente antes de congelar el sitio.

## Ventana autorizada y migración

1. Guarda la configuración actual con `crontab -l > "$JOB/crontab-antes.txt"`. En **Cron Jobs**, pausa las tareas de ZYNKO que escriben, incluido Service Monitor y cualquier supervisor externo que pueda arrancar el WebSocket. Conserva los cron de otros sistemas. Si hay un puente activo, pausa sus escrituras al sitio. Espera a que terminen las ejecuciones de ZYNKO que estaban en curso.
2. Desde la misma Terminal, activa el mantenimiento y detén WebSocket con el script del sitio anterior. Confirma desde el host que HTTP devuelve 503 y que no queda un proceso que tenga bloqueado el monitor. Verifica la identidad del daemon antes de actuar sobre otro proceso.

   ```bash
   "$PHP" "$REPO/bin/cpanel-release.php" freeze "$LIVE" "$JOB" "$SHA"
   /bin/bash "$LIVE/bin/manage-websocket.sh" stop
   curl -sS -o /dev/null -w '%{http_code}\n' https://zynkocloud.app/
   /usr/bin/flock -n -o "$LIVE/storage/service-monitor.lock" /bin/true
   ```

3. Con las escrituras detenidas, crea el respaldo desde cPanel o Terminal. Incluye base completa, archivos, almacenamiento privado y legado, sesiones, logs, `.user.ini`, configuración externa y configuración del hosting. El `.htaccess` original queda en `$JOB/before/.htaccess`. Conserva los valores de `APP_KEY`, TOTP, credenciales y tiempo real. Comprueba que el respaldo abre y restaura en una base aislada antes de continuar.

   ```bash
   mariadb-dump --host=HOST_DB --user=USUARIO_RESPALDO --password \
     --single-transaction --quick --routines --events --triggers --hex-blob \
     --default-character-set=utf8mb4 BASE_ZYNKO > "$JOB/database-before.sql"
   tar -C "$(dirname "$LIVE")" -cpf "$JOB/site-frozen.tar" "$(basename "$LIVE")"
   test -s "$JOB/database-before.sql" && tar -tf "$JOB/site-frozen.tar" >/dev/null
   sha256sum "$JOB/database-before.sql" "$JOB/site-frozen.tar" > "$JOB/backup.sha256"
   ```

   Respalda el `.env` externo y las configuraciones de Apache/FPM con las herramientas autorizadas del hosting. Conserva cada respaldo fuera del DocumentRoot. El marcador y la regla de mantenimiento del tar corresponden al sitio congelado y el publicador administra su retirada.
4. En **phpMyAdmin**, selecciona exclusivamente la base de ZYNKO y ejecuta primero `SELECT DATABASE(), VERSION(), @@sql_mode;`. Revisa las [consultas de prevalidación](ZYNKO-2.31.168-actualizacion.md#consultas-de-prevalidación-y-verificación). Los conteos no deben revelar valores privados. Verifica que `uq_api_idem` sea único, con `tenant_id,idempotency_key` en ese orden y sin prefijos, y que las claves de instalación existentes sean distintas. Un índice esperado con nombre ocupado por otra definición, duplicados o tokens legados pendientes de revisión detienen la ventana.
5. En **Importar**, selecciona **`database/upgrade-omnichannel.sql`** del commit aprobado. Como alternativa, ejecuta el mismo archivo desde Terminal. Comprueba su hash antes de usarlo. Usa una sola vía. Detente al primer error, registra la sentencia y mantén el mantenimiento. No actives `@zynko_apply_legacy_plan_defaults` para WEB01. Reserva `database/schema.sql` para instalaciones nuevas.

   ```bash
   cd "$REPO"
   sha256sum -c "$JOB/candidate.sha256"
   mariadb --host=HOST_DB --user=USUARIO_MIGRACION --password BASE_ZYNKO \
     < database/upgrade-omnichannel.sql
   "$PHP" bin/security-preflight.php
   ```

   El diferencial ensayado añade `plans.distinct_external_types` y seis índices secundarios. Conserva la tabla de idempotencia y su clave única ya presentes. Si los datos reales requieren transformaciones históricas, aplica los criterios de prevalidación antes de continuar. Repite las consultas de metadatos y compara las filas y configuraciones acordadas con el respaldo.

## Publicar, comprobar y abrir

1. Publica el plan exacto aprobado. El publicador valida el SHA, las rutas y los hashes. Modifica solo los archivos inventariados y conserva configuración privada, archivos ajenos al plan y runtime. En caso de interrupción, conserva `$JOB` y el estado `publishing`. El mismo comando reanuda ese plan con el mismo SHA.

   ```bash
   "$PHP" "$REPO/bin/cpanel-release.php" publish "$LIVE" "$JOB" "$SHA"
   "$PHP" "$REPO/bin/cpanel-release.php" verify "$LIVE" "$JOB" "$SHA"
   "$PHP" "$LIVE/bin/security-preflight.php"
   /bin/bash "$LIVE/bin/manage-websocket.sh" start
   "$PHP" "$LIVE/bin/websocket-probe.php"
   /bin/bash "$LIVE/bin/manage-websocket.sh" status
   /bin/bash "$LIVE/bin/install-service-monitor-cron.sh" --check
   /bin/bash "$LIVE/bin/install-zynko-tasks.sh" --check
   ```

2. En una ventana autorizada, prueba dos reinicios protegidos y confirma que el lock se puede adquirir inmediatamente después de cada uno. El estado debe mostrar el ejecutable real y `php_version=8.5.13`. Detén la activación si falla el handshake o hay un proceso de identidad desconocida.

   ```bash
   LOCK="$LIVE/storage/service-monitor.lock"
   (
     set -e
     for n in 1 2; do
       /usr/bin/flock -n -o "$LOCK" /bin/bash "$LIVE/bin/manage-websocket.sh" restart
       /usr/bin/flock -n -o "$LOCK" /bin/true
       /bin/bash "$LIVE/bin/manage-websocket.sh" status
     done
   )
   ```

3. Reabre tras aprobar la base, el preflight y los archivos. En **Cron Jobs** reemplaza la línea antigua del monitor por la que reporta `--check`. Si está gestionada por el instalador, usa `--apply` y verifica que haya **una sola** entrada. Restaura únicamente las tareas habilitadas de ZYNKO. Comprueba dos ejecuciones automáticas reales con `stat "$LIVE/storage/service-monitor.heartbeat"` y el log privado. El parámetro `-o` evita que el daemon herede el descriptor mientras `flock` conserva el bloqueo del monitor.

   ```bash
   "$PHP" "$REPO/bin/cpanel-release.php" resume "$LIVE" "$JOB" "$SHA"
   crontab -l
   stat "$LIVE/storage/service-monitor.heartbeat"
   ```

4. Verifica en el navegador login, 2FA, footer 2.31.169, Salud del sistema, PHP real del daemon, WSS y una descarga privada. Comprueba que las rutas directas privadas devuelven denegación. Confirma `crypto_credentials_v2=1` desde una sesión autorizada si el sistema tenía un recifrado pendiente. Verifica Graph o SMTP por el mecanismo existente, y NIVO e API con sus sondas autorizadas. Ejecuta las [pruebas reales de WhatsApp y Bandeja](ZYNKO-2.31.168-actualizacion.md#pruebas-reales-de-whatsapp-y-bandeja) únicamente en la ventana autorizada. WhatsApp compartido continúa suspendido.

## Recuperar y retirar el registro Git anterior

1. Ante un fallo, pausa los escritores externos y detén el daemon nuevo. Si el sitio ya reabrió, ejecuta primero `cpanel-release.php freeze` con el mismo `$LIVE`, `$JOB` y `$SHA` y confirma HTTP 503. Preserva y concilia las escrituras posteriores antes de recuperar datos. `rollback` comprueba el respaldo y devuelve los archivos del plan. Restaura base y almacenamiento del mismo respaldo si hubo un cambio incompatible o recifrado. Prueba primero la importación en una base nueva. Mantén la configuración externa y las claves del punto restaurado.

   ```bash
   "$PHP" "$REPO/bin/cpanel-release.php" rollback "$LIVE" "$JOB" "$SHA"
   "$PHP" "$REPO/bin/cpanel-release.php" verify "$LIVE" "$JOB" "$SHA"
   /bin/bash "$LIVE/bin/manage-websocket.sh" start
   "$PHP" "$LIVE/bin/websocket-probe.php"
   "$PHP" "$REPO/bin/cpanel-release.php" resume "$LIVE" "$JOB" "$SHA"
   ```

   Si el error ocurrió antes de ejecutar `publish`, el mismo `rollback` recupera los archivos del plan y permite reabrir después de comprobar la base. Reinstala el cron corregido con `flock -n -o` incluso al recuperar código anterior que todavía pueda heredar el bloqueo. Si necesitas volver a preparar la publicación, crea otro `$JOB` privado.
2. Una vez verificada la publicación y conservado el respaldo, entra en **cPanel → Git Version Control** y confirma que el registro antiguo corresponde exactamente a `/home/esmultiservicios/public_html/zynkocloud.app`. Usa **Remove** solo sobre ese registro. cPanel retira su administración y conserva los archivos. Comprueba que el sitio responde y que `/home/esmultiservicios/repositories/zynko` permanece registrado. Conserva `.git` para recuperación privada hasta una limpieza explícita posterior. [Comportamiento de Remove en cPanel](https://docs.cpanel.net/cpanel/files/git-version-control/).
