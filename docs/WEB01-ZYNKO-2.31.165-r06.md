# ZYNKO 2.31.165-r06 · Actualización controlada de WEB01

Paquete acumulativo preparado sobre **2.31.164** `fd85028`. Verificar la versión del Dashboard y, si el sitio usa Git, comparar `git -C "$APP_DIR" rev-parse HEAD`. Si la versión difiere o existen modificaciones operativas, comparar y hacer un ensayo con una copia antes de programar la actualización. La revisión r06 todavía requiere aceptación visual y pruebas autorizadas con proveedores. Esta guía queda preparada para cuando se apruebe esa ventana.

## Identificar el entorno

En cPanel → Dominios, confirmar dominio y DocumentRoot. En WHM → MultiPHP Manager, verificar el PHP asignado al dominio y su pool FPM. Utilizar el usuario de la cuenta de cPanel y el PHP CLI correspondiente, normalmente el binario de esa versión en `/opt/cpanel/ea-phpNN/root/usr/bin/php`. Si existen DocumentRoot compartidos, revisar qué dominios quedarían afectados antes de cambiar un handler. [MultiPHP Manager](https://docs.cpanel.net/cpanel/software/multiphp-manager-for-cpanel/)

Definir variables con datos confirmados:

```bash
umask 077
read -r -p 'Directorio del código ZYNKO: ' APP_DIR
read -r -p 'DocumentRoot confirmado en cPanel: ' DOCROOT
read -r -p 'Binario PHP CLI confirmado: ' PHP_BIN
read -r -p 'Dominio HTTPS de ZYNKO: ' ZYNKO_DOMAIN
read -r -p 'Host MariaDB: ' DB_HOST
read -r -p 'Puerto MariaDB: ' DB_PORT
read -r -p 'Nombre completo de la base: ' DB_NAME
read -r -p 'Usuario de la base: ' DB_USER
PRIVATE_DIR=/home/esmultiservicios/credentials/zynko
APP_DIR=$(realpath -e "$APP_DIR")
DOCROOT=$(realpath -e "$DOCROOT")
test -f "$APP_DIR/database/upgrade-omnichannel.sql" && test -x "$PHP_BIN"
id
stat -c '%U %G %a %n' "$APP_DIR" "$DOCROOT"
"$PHP_BIN" -v
"$PHP_BIN" -m
command -v mariadb mariadb-dump composer unzip rsync chronyc
mariadb --version
df -h "$APP_DIR" "$HOME"
du -sh "$APP_DIR"
crontab -l
ps -eo user,pid,args | awk '$0 ~ /websocket\/server[.]php/ && $0 !~ /awk/'
timedatectl status
chronyc tracking
```

Mantener las consultas de cron y procesos en una terminal privada. Registrar el usuario de WebSocket sin copiar argumentos sensibles al informe. Confirmar capacidad de lectura del archivo privado por PHP web y trabajadores con el usuario de servicio. PHP 8.1 o superior, PDO MySQL, OpenSSL AES-GCM, Argon2id, XMLWriter y las extensiones que exige Composer deben estar disponibles. Probar el mismo release y archivo SQL contra una copia en MariaDB con la versión de WEB01.

## Respaldar y verificar

Crear el respaldo fuera de APP_DIR y DocumentRoot. Confirmar espacio para el respaldo completo, una copia de restauración y el staging. Suspender modificaciones de esquema durante el volcado. Si hay tablas no transaccionales, acordar una ventana consistente antes de respaldar. [MariaDB dump](https://mariadb.com/docs/server/clients-and-utilities/backup-restore-and-import-clients/mariadb-dump)

```bash
BACKUP=$(mktemp -d "$HOME/zynko-respaldo.XXXXXXXX")
case "$BACKUP/" in "$DOCROOT/"*|"$APP_DIR/"*) exit 1;; esac
rsync -a -- "$APP_DIR/" "$BACKUP/app/"
crontab -l > "$BACKUP/crontab.txt"
read -r -p 'Ruta actual del .env privado: ' OLD_ENV
test -r "$OLD_ENV" && install -m 600 -- "$OLD_ENV" "$BACKUP/.env"
mariadb-dump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p \
  --single-transaction --quick --triggers --no-tablespaces "$DB_NAME" > "$BACKUP/zynko.sql"
test -s "$BACKUP/zynko.sql"
(cd "$BACKUP" && sha256sum zynko.sql .env > SHA256SUMS && sha256sum -c SHA256SUMS)
```

Respaldar aparte en la misma ubicación privada los archivos específicos del vhost, proxy/WebSocket y servicios que administra WHM. Verificar que el respaldo de aplicación contiene el código, almacenamiento, configuración y dependencias anteriores. Antes de tocar WEB01, restaurar el volcado a una base de ensayo nueva, iniciar una copia con credenciales privadas de ensayo y comprobar que puede descifrar las credenciales existentes que sea procedente validar.

## Preparar credenciales privadas

Mantener el `.env` en `/home/esmultiservicios/credentials/zynko/.env`. Si ya existe, actualizar desde la copia protegida mediante un editor privado. Si se traslada desde otra ruta, conservar sus valores mediante copia autorizada:

```bash
install -d -m 700 -- "$PRIVATE_DIR"
test -r "$BACKUP/.env"
if [ ! -e "$PRIVATE_DIR/.env" ]; then
  install -m 600 -- "$BACKUP/.env" "$PRIVATE_DIR/.env"
fi
test ! -L "$PRIVATE_DIR/.env"
stat -c '%U %G %a %n' "$PRIVATE_DIR" "$PRIVATE_DIR/.env"
```

Propietario habitual: usuario de cPanel que ejecuta PHP y CLI. Mantener `0700/0600` cuando coinciden los usuarios. Si el proceso WebSocket utiliza una cuenta distinta, configurar acceso de lectura con un grupo o ACL específico para ese servicio y revisar el acceso a los directorios padre. No abrir permisos globales. Si se utiliza `ZYNKO_ENV_FILE`, propagarlo solo desde la configuración del servicio o proceso. Mantener la misma ruta efectiva para PHP-FPM, CLI, cron y WebSocket.

Usar `.env.example` como plantilla y confirmar estos grupos sin imprimir los valores:

- **Obligatorios**: `APP_ENV=production`, `APP_URL=https://[dominio confirmado]`, `APP_KEY`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `ZYNKO_TOTP_KEY`.
- **Conservar**: `APP_KEY` original, claves TOTP existentes, parámetros DB, `WS_HOST`, `WS_PORT`, `WS_PUBLIC_HOST`, `WS_PUBLIC_PORT`, `WS_PUBLIC_SCHEME`, `WS_PUBLIC_URL`, configuración de proveedor Meta y SEO. Conservar también toda variable existente aplicada por la instalación, aunque no figure en la plantilla.
- **Opcionales por integración**: `META_APP_ID`, `META_APP_SECRET`, `META_GRAPH_VERSION`, `META_WEBHOOK_VERIFY_TOKEN` y `META_VERIFY_TOKEN` según el endpoint configurado. Mantener solo los valores aprobados para WEB01. Para SEO, conservar `SEO_SITE_NAME`, `SEO_DESCRIPTION`, `SEO_LOCALE` y `SEO_TWITTER`.
- **Rotación TOTP**: `ZYNKO_TOTP_PREVIOUS_KEY` vacía si no hubo rotación. Si ya existe, conservarla hasta verificar que ningún autenticador depende de ella.

Recuperar la APP_KEY desde la configuración privada vigente o su respaldo autorizado. La comprobación de formato no comprueba descifrado. Nunca regenerar APP_KEY para corregir un error de lectura. Solo si la base todavía no tiene secretos TOTP cifrados, r06 admite generar una clave independiente y dirigirla a un archivo de trabajo privado, para luego incorporarla a la configuración con un editor:

```bash
KEY_WORK=$(mktemp "$PRIVATE_DIR/totp-key.XXXXXXXX")
"$PHP_BIN" -r 'echo "ZYNKO_TOTP_KEY=", bin2hex(random_bytes(32)), PHP_EOL;' > "$KEY_WORK"
chmod 600 "$KEY_WORK"
```

Confirmar el conteo en `account_authenticators` si la tabla existe. Conservar la clave activa en un respaldo protegido. Retirar el archivo temporal por el procedimiento de secretos del servidor tras verificar la copia.

## Staging, SQL y activación

Transferir el acumulativo y su manifiesto a un directorio privado. Validar SHA-256, inspeccionar el contenido y ensayar sobre una copia de la aplicación. El incremental es para la base local r05. El acumulativo asume 2.31.164.

```bash
read -r -p 'ZIP acumulativo validado: ' RELEASE_ZIP
unzip -t "$RELEASE_ZIP"
sha256sum "$RELEASE_ZIP"
STAGE=$(mktemp -d "$HOME/zynko-stage.XXXXXXXX")
unzip -q "$RELEASE_ZIP" -d "$STAGE"
"$PHP_BIN" -l "$STAGE/public/index.php"
"$PHP_BIN" -l "$STAGE/app/Views/security.php"
"$PHP_BIN" "$(command -v composer)" install --working-dir="$STAGE" --no-dev --prefer-dist --no-interaction
"$PHP_BIN" "$(command -v composer)" check-platform-reqs --working-dir="$STAGE" --no-dev
```

Verificar antes los accesos y estructuras de la base esperada con `SELECT DATABASE(), VERSION()`. Establecer mantenimiento del dominio y pausar solo los procesos ZYNKO que puedan escribir durante la actualización. Confirmar copia de recuperación antes de proceder.

```bash
mariadb -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p "$DB_NAME" \
  -e 'SELECT DATABASE(), VERSION()'
mariadb -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p "$DB_NAME" \
  < "$STAGE/database/upgrade-omnichannel.sql" > "$BACKUP/upgrade.log" 2>&1
```

Si SQL devuelve error, detener la activación y revisar el registro privado. El DDL puede quedar aplicado parcialmente. Las secciones nuevas son aditivas y reejecutables. Corregir la causa y repetir primero en la copia. Verificar las seis tablas `account_*` y las cinco de incidencias mediante los diagnósticos. Las secciones comerciales anteriores tienen sus propios marcadores, por lo que se debe comparar la configuración de planes del ensayo antes y después.

Inspeccionar `rsync -an --itemize-changes` desde staging. Aplicar la lista del manifiesto. Proteger `storage/`, `public/uploads/`, el `.env`, configuraciones de proxy, archivos de cPanel y overrides de `.htaccess`. Si el destino tiene reglas de servidor personalizadas, fusionar sus cambios manualmente en staging. No copiar los manifiestos de despliegue dentro del sitio público.

```bash
rsync -an --itemize-changes --exclude='.env' --exclude='storage/' --exclude='public/uploads/' \
  --exclude='MANIFIESTO*' -- "$STAGE/" "$APP_DIR/"
```

Ejecutar la misma orden con `-a` en lugar de `-an` al aprobar el listado. El acumulativo no requiere borrar archivos de la base 2.31.164. Si se aplicó antes r03 y existen las dos migraciones separadas, confirmar que no hay referencias activas y archivarlas en privado tras contrastar el manifiesto. Reinstalar/reiniciar solo los procesos ZYNKO afectados. Para WebSocket, revisar la ruta original de `bin/manage-websocket.sh`, el usuario y parámetros del servicio antes de reiniciarlo desde su propio gestor. Recargar solo el pool PHP del dominio si OPcache conserva código anterior. Mantener cron actual y comprobar su PHP, directorio y usuario. Evitar activar cron nuevos en la ventana sin ensayo previo.

## Diagnóstico y aceptación

```bash
cd "$APP_DIR"
"$PHP_BIN" bin/security-preflight.php
"$PHP_BIN" bin/login-diagnostic.php
crontab -l
ss -ltn
curl -sSI "https://$ZYNKO_DOMAIN/"
for resource in .env credentials/zynko/.env bin/login-diagnostic.php; do
  curl -s -o /dev/null -w '%{http_code}\n' "https://$ZYNKO_DOMAIN/$resource"
done
```

Los dos diagnósticos deben terminar con código 0. Verificar la fuente horaria por separado. Los recursos privados deben responder 403 o 404. No ejecutar Service Monitor para probar sintaxis en un sistema con cola pendiente, ya que procesa envíos. Validarlo durante el ensayo o con cola controlada. Comprobar el canal WebSocket desde una sesión autorizada y revisar el servicio y cron conforme al inventario. No activar 2FA obligatorio al publicar.

Ejecutar en este orden con cuentas de prueba: sitio, login, Dashboard, Centro de seguridad, activación TOTP en Google y Microsoft con altas independientes, Recordarme, recuperación y rechazo de reutilización, reautenticación, contraseña, revocación, filtros e historial, alertas, WebSocket, API de lectura, webhook, NIVO, monitor y cron. Utilizar recursos autorizados de Meta e IZZY. Verificar por separado la entrega de cualquier mensaje autorizado. Cerrar mantenimiento solo con acceso y servicios comprobados. Revisar App Review con la cuenta titular antes de ampliar tráfico comercial.

## Reversión

Detener si fallan el diagnóstico, acceso, lectura de cifrados, aislamiento, cola, o verificación del esquema. Mantener la ventana y registrar la fase alcanzada. Restaurar aplicación y dependencias desde el respaldo verificado, conservando las configuraciones privadas compatibles. Comparar cambios de archivos locales para evitar perder ajustes operativos. No eliminar tablas aditivas ni cuentas nuevas por defecto. Si se requiere restaurar base, ensayar en otra base y preservar primero una copia de los datos posteriores a la actualización. Coordinar los cambios de credenciales, servicios y cron con los usuarios responsables. Volver a 2.31.164 puede quitar la exigencia de 2FA ya activada. Mantener el acceso restringido hasta recuperar una versión compatible o aprobar expresamente ese riesgo.

