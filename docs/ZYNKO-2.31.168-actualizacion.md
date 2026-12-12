# ZYNKO v2.31.168 · Guía de actualización

Para activar en WEB01, usa el [procedimiento vigente de 2.31.169](WEB01-ZYNKO-2.31.169.md). Las consultas de prevalidación y la matriz de WhatsApp de esta guía siguen vigentes.

Candidato local del 11 de diciembre de 2026. La activación queda sujeta al ensayo con el esquema del destino, al preflight de WEB01 y a la ventana autorizada. WhatsApp compartido sigue suspendido hasta contar con confirmación expresa de Meta. El número de ES MULTISERVICIOS conserva su uso autorizado.

## Inventario del candidato

- Incluir el árbol de aplicación completo, los assets locales, `composer.json`, `composer.lock`, ambos SQL oficiales y la documentación. Incluir `app/Support/ApiMessageReceipt.php`, que vincula la idempotencia con el mensaje y concilia el estado confirmado, y `app/Support/ConversationAttachment.php`, que limita el acceso al archivo de la conversación. Incluir `app/Views/partials/whatsapp_own_number_help.php` y las ayudas que referencian las vistas.
- Preservar recepción de webhooks, atribución del remitente, continuidad de hilos, envío y estados, adjuntos privados y sondeo alternativo. Mantener aparte el historial independiente de API. Conservar el catálogo de integraciones, conexiones y auditoría, el diagnóstico, IZZY Empresarial nativo y el editor, conocimiento, menús y encuestas de NIVO.
- Incorporar las reglas de protección de `.htaccess` y `public/.htaccess` al candidato. Conservar los manejadores de cPanel, VirtualHosts y proxy de WEB01. Verificar desde HTTP que `storage`, las rutas directas de adjuntos históricos y los archivos internos estén denegados. Tratar cualquier acceso como bloqueo. Restaurar `storage/installed.lock` desde el entorno de destino y excluir archivos privados, sesiones, logs, cargas y datos de QA de los archivos que se distribuyan.
- Si se usa el puente QR legado, instalar sus dependencias con `npm ci --omit=dev` desde `bridge/whatsapp-qr` con su `package-lock.json`, en una copia de ensayo. Conservar el token y directorio de sesión externo. Coexistencia oficial usa la incorporación y Cloud API de Meta.

## Esquema que falta del destino

Solicitar la identidad del candidato actualmente desplegado, la versión del servidor y un volcado **solo estructura** de la base de ZYNKO con tablas, columnas, índices, restricciones, vistas, rutinas, eventos y triggers. Ejecutar desde un host autorizado, en un directorio privado y con un usuario que pueda leer esas definiciones. La opción `--password` pide la contraseña fuera de la línea de comandos. Revisar definiciones y `DEFINER` antes de compartir el archivo por una vía privada.

```bash
umask 077
mariadb-dump --host=HOST_DB --port=3306 --user=USUARIO_EXPORT --password \
  --no-data --routines --events --triggers --skip-lock-tables --no-tablespaces \
  --default-character-set=utf8mb4 BASE_ZYNKO > zynko-produccion-estructura.sql
mariadb --host=HOST_DB --port=3306 --user=USUARIO_EXPORT --password BASE_ZYNKO \
  -e "SELECT VERSION(), @@sql_mode, @@character_set_database, @@collation_database; SELECT setting_value FROM system_settings WHERE setting_key='app_version';"
```

Con cliente MySQL 8, usar `mysqldump` y agregar `--set-gtid-purged=OFF --column-statistics=0` antes del nombre de la base. En caso de privilegios insuficientes, solicitar la exportación al operador de la base. Una exportación parcial requiere identificar expresamente los objetos omitidos.

Usar `database/upgrade-omnichannel.sql` para instalaciones existentes y `database/schema.sql` para instalación nueva. Comparar primero el volcado con ambos archivos. Verificar tablas e índices de seguridad de cuenta, autorización y límites API, `api_message_history`, `api_idempotency` y su clave única, recibos y estados, instalaciones, visitantes, encuestas, flujos y fuentes NIVO, conexiones y monitoreo. Revisar en la copia las conversiones de tokens, la codificación de mensajes y el estado `uncertain` de campañas. La versión del footer por sí sola no identifica qué DDL ya se ejecutó. El diferencial exacto depende del volcado y del ensayo. Mantener el SQL oficial como único punto de actualización.

### Consultas de prevalidación y verificación

Seleccionar la base de ensayo y ejecutar primero el inventario. Las consultas siguientes son de lectura. La salida evita mostrar valores de credenciales, tokens, claves de instalación y recibos.

```sql
SELECT VERSION(), @@sql_mode, @@character_set_database, @@collation_database;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('plans', 'agent_presence', 'conversations', 'quick_replies', 'webchat_security_events');

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       CHARACTER_SET_NAME, COLLATION_NAME, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, tc.CONSTRAINT_TYPE,
       k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
       r.UPDATE_RULE, r.DELETE_RULE
FROM information_schema.TABLE_CONSTRAINTS AS tc
LEFT JOIN information_schema.KEY_COLUMN_USAGE AS k
  USING (CONSTRAINT_SCHEMA, TABLE_NAME, CONSTRAINT_NAME)
LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
  USING (CONSTRAINT_SCHEMA, TABLE_NAME, CONSTRAINT_NAME)
WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
ORDER BY tc.TABLE_NAME, tc.CONSTRAINT_NAME, k.ORDINAL_POSITION;
```

Si el inventario confirma la existencia de las tablas y columnas de cada consulta, ejecutar estos conteos antes de migrar. Los grupos duplicados deben dar cero. Si `api_idempotency` ya existe, comprobar que `uq_api_idem` sea único y cubra las dos columnas completas en orden `tenant_id, idempotency_key`. `CREATE TABLE IF NOT EXISTS` conserva la tabla existente, incluida cualquier discrepancia con la definición esperada.

```sql
SELECT COUNT(*) AS grupos_duplicados_api
FROM (
    SELECT tenant_id, idempotency_key FROM api_idempotency
    GROUP BY tenant_id, idempotency_key HAVING COUNT(*) > 1
) AS duplicates;

SELECT COUNT(*) AS grupos_duplicados_instalacion
FROM (
    SELECT installation_key FROM webchat_installations
    WHERE installation_key IS NOT NULL AND installation_key <> ''
    GROUP BY installation_key HAVING COUNT(*) > 1
) AS duplicates;

SELECT COUNT(*) AS instalaciones_sin_clave
FROM webchat_installations
WHERE installation_key IS NULL OR installation_key = '';

SELECT COUNT(*) AS visitantes_candidatos_a_conversion
FROM webchat_visitors WHERE token_expires_at IS NULL;

SELECT COUNT(*) AS configuraciones_con_valor_nulo
FROM system_settings WHERE setting_value IS NULL;

SELECT status, COUNT(*) AS filas FROM campaign_recipients GROUP BY status;

SELECT setting_key, setting_value FROM system_settings
WHERE setting_key IN ('app_version', 'commercial_plan_config_2_31_154', 'crypto_credentials_v2');
```

Si falta una columna, registrar el conteo como pendiente y revisar el DDL que la introduce. Desde 2.31.169, los cambios históricos de límites comerciales solo se activan por autorización explícita con `@zynko_apply_legacy_plan_defaults=1`. Cualquier duplicado, valor nulo incompatible con una conversión a `NOT NULL`, estado de campaña fuera del enum destino o índice con nombre correcto y definición distinta exige resolver el caso en la copia antes de activar. Verificar también los tokens candidatos a conversión y los identificadores de instalación ausentes con la estructura desplegada.

En MariaDB 10.11.20 aislada, deshabilitar el programador de eventos antes de importar el volcado de estructura. Sembrar datos ficticios con dos empresas, instalaciones y claves distintas, recibos por empresa, configuraciones de planes personalizadas, estados de campaña y flujos existentes. Tomar una referencia privada de recuentos e identificadores y de las huellas de los valores que deban permanecer idénticos. Ejecutar el SQL oficial dos veces sin `--force`. Comparar DDL, índices, restricciones, recuentos y huellas tras cada ejecución y documentar cualquier transformación prevista. Repetir el inventario y ejecutar el preflight sobre esa misma copia antes de autorizar una actualización.

## Requisitos operativos

| Componente | Requisito de activación |
| --- | --- |
| PHP | Usar PHP 8.5.13 validado en Laragon o una versión soportada ensayada con el mismo candidato. Comprobar por separado VirtualHost, CLI, WebSocket y cron. El mínimo de arranque que comprueba ZYNKO es 8.1. Habilitar PDO MySQL, cURL, OpenSSL, mbstring, XMLWriter, JSON, sesiones, Fileinfo e iconv. Verificar Argon2id, AES-256-GCM, `proc_open`, CA confiables e IMAP con TLS si el buzón lo requiere. |
| Composer | Usar Composer actualizado con el PHP del proyecto. Instalar desde `composer.lock` y pasar `check-platform-reqs --no-dev`. El candidato incluye seis paquetes bloqueados verificados por el preflight. |
| MariaDB | MariaDB 10.11.20 fue comprobada en QA anterior. Ensayar sobre la misma versión, juego de caracteres y `sql_mode` del destino. Usar InnoDB y `utf8mb4`. Prever permisos DDL para el operador de migración y comprobar el usuario de aplicación por separado. |
| WebSocket y cron | Mantener el daemon PHP en loopback, `WS_PUBLIC_URL` en WSS y el proxy con `Sec-WebSocket-Protocol`. Fijar `ZYNKO_PHP_CLI` y comprobar una sola tarea de Service Monitor por minuto. Las tareas adicionales se habilitan individualmente desde `bin/zynko-schedules.conf`. |
| Almacenamiento y configuración | Configuración externa privada resuelta por `ZYNKO_ENV_FILE` confiable si se requiere. Mantener `APP_KEY`, claves TOTP, de credenciales y de tiempo real actualmente en uso. Conservar almacenamiento con permisos de escritura para la aplicación y lectura autenticada desde `channel-media.php` o el endpoint de NIVO. Validar Fileinfo, límites de aplicación y PHP, espacio y restauración de archivos históricos y nuevos. |
| Instalador | Solo en instalaciones nuevas. Usar `public` como DocumentRoot, HTTPS y `ZYNKO_INSTALL_TOKEN` externo de 64 caracteres hexadecimales con autenticación HTTP privada. Comprobar `storage/installed.lock` y retirar el token al completar. Mantener bloqueado el instalador en la actualización. |

## Orden de actualización y recuperación

1. **Ensayo.** Prepara un candidato separado, con la configuración externa y el PHP del entorno de ensayo. Sobre una copia restaurada, ejecuta el SQL oficial dos veces sin `--force`, revisa errores, índices y preservación de filas. Confirma espacio, permisos, TLS, login, API y una descarga autenticada. Registra el manifiesto del candidato y los checksums de los SQL. El preflight completo debe pasar sobre la copia.

   ```bash
   cd /RUTA/CANDIDATO
   PHP=/RUTA/PHP-CLI
   COMPOSER=/RUTA/composer.phar
   "$PHP" "$COMPOSER" install --no-dev --prefer-dist --no-interaction
   "$PHP" "$COMPOSER" check-platform-reqs --no-dev
   "$PHP" bin/security-preflight.php --runtime-only
   sha256sum composer.lock database/schema.sql database/upgrade-omnichannel.sql
   ```

2. **Congelar escrituras.** Restringe el tráfico web, API y webhooks durante la ventana. Mantén el punto de entrada de webhooks en modo de reintento temporal cuando no pueda persistir mensajes. Pausa cron y supervisores que puedan reiniciar el daemon. Desde la versión activa, ejecuta `bash bin/manage-websocket.sh stop` y verifica el estado. Guarda la configuración de cron, Apache y del proxy antes de cambiar rutas.
3. **Respaldar y verificar.** Con las escrituras detenidas, respalda base completa, código activo, almacenamiento privado y legado, configuraciones externas y `installed.lock` en la misma ventana. Comprueba integridad y que la copia pueda abrirse y restaurarse. Mantén ese punto anterior disponible para recuperación.

   ```bash
   umask 077
   mariadb-dump --host=HOST_DB --user=USUARIO_RESPALDO --password \
     --single-transaction --quick --routines --events --triggers --hex-blob \
     --default-character-set=utf8mb4 BASE_ZYNKO > /RUTA/PRIVADA/zynko-antes.sql
   test -s /RUTA/PRIVADA/zynko-antes.sql && sha256sum /RUTA/PRIVADA/zynko-antes.sql
   ```

4. **Migrar y activar con acceso restringido.** Desde el candidato, aplica el SQL que pasó el ensayo. Si falla, detén la activación y revisa qué DDL se aplicó. Activa el candidato mediante el mecanismo aprobado del servidor, conservando la configuración externa, rutas persistentes y manejadores. Abre la aplicación con el propietario, confirma `crypto_credentials_v2=1` y la versión en footer y Salud del sistema. Revisa PHP y ejecuta las comprobaciones siguientes.

   ```bash
   mariadb --host=HOST_DB --user=USUARIO_MIGRACION --password BASE_ZYNKO \
     < database/upgrade-omnichannel.sql
   mariadb --host=HOST_DB --user=USUARIO_VERIFICACION --password BASE_ZYNKO \
     -e "SELECT setting_key,setting_value FROM system_settings WHERE setting_key IN ('app_version','crypto_credentials_v2');"
   "$PHP" bin/security-preflight.php
   bash bin/manage-websocket.sh start
   bash bin/manage-websocket.sh status
   "$PHP" bin/websocket-probe.php
   bash bin/install-zynko-tasks.sh --check
   crontab -l
   "$PHP" bin/service-monitor.php --functional-only
   ```

5. **Validar y reabrir.** Confirmar login, 2FA, API autenticada, NIVO, adjuntos denegados sin permiso, aplicación web por HTTPS y WSS en navegador. Reanudar la programación autorizada con el binario correcto y comprobar una ejecución automática en el log. Abrir el tráfico y ejecutar la matriz de WhatsApp con un destinatario autorizado. Registrar incidencias y conciliación de eventos recibidos durante la ventana.
6. **Recuperar si falla un criterio.** Mantener o restablecer la restricción de tráfico, pausar escritores y detener el daemon candidato. Preservar y conciliar todas las escrituras posteriores al punto de recuperación, incluido cualquier envío ya aceptado por Meta. Restaurar código, base, archivos y claves del mismo respaldo si hubo migración o recifrado que la versión anterior no pueda leer. Validar el respaldo importándolo primero en una base nueva y confirmando su integridad. Restaurar la selección PHP, VirtualHost, proxy y cron anteriores. Arrancar el daemon de la versión anterior y repetir preflight, login, sondeo y WSS antes de abrir. La [guía de WEB01](WEB01-ZYNKO-2.31.165-r12.md) cubre cPanel y la identidad de procesos.

## Pruebas reales de WhatsApp y Bandeja

Usar el propietario autorizado, un número elegible, una cuenta Meta con permisos, webhook verificado y suscrito, un agente autorizado y un destinatario de prueba que dio su consentimiento. Registrar el resultado sin exponer teléfonos completos, contenido de clientes, tokens, firmas ni enlaces privados. Ejecutar estas pruebas en una ventana autorizada después de la validación técnica.

| Prueba | Procedimiento y evidencia esperada |
| --- | --- |
| Coexistencia | Desde Canales, abrir la incorporación oficial, seleccionar el número elegible y autorizar desde el celular. Confirmar en ZYNKO el canal independiente y su suscripción al webhook. Confirmar que el número sigue operativo en WhatsApp Business y que el canal previo y Messenger conservan su estado. Si Meta no ofrece la modalidad, registrar el bloqueo y detener esa incorporación. |
| Envío y estado | Desde Bandeja enviar un texto de prueba con referencia única. Verificar que llega al teléfono y que el estado de entrega se actualiza al recibir el evento de Meta. Si se usa API, verificar por separado el historial independiente y conciliar reintentos con la misma clave y carga. |
| Respuesta y continuidad | Responder primero sin cita en el hilo abierto. Luego resolver el hilo y responder con cita al envío anterior. Confirmar el mismo identificador de conversación, un mensaje y un aviso por respuesta y persistencia tras recargar. Comparar canal, dirección y estado con el registro de webhook sanitizado. |
| Adjuntos | Enviar desde el teléfono un PDF y una imagen de QA. Revisar remitente, tarjeta, ícono, resumen de lista y aviso. Abrir ambos con la cuenta autorizada. Confirmar que la URL directa o una sesión sin acceso no devuelve el archivo. |
| Tiempo real | Con Bandeja abierta, comprobar el handshake WSS y la llegada de un evento con el mensaje visible sin recargar. En el cliente de prueba, interrumpir WSS, esperar el sondeo HTTP y reconectar. Confirmar persistencia y ausencia de duplicados. |

El historial de [continuidad](ZYNKO-2.31.165-r12-continuidad.md) documenta las pruebas aisladas anteriores. La prueba con Meta y un teléfono real, el buzón IMAP con cadena aceptada y las comprobaciones específicas de WEB01 siguen pendientes.

## Ayuda y control del cambio

- **Clientes.** Las guías compartidas ES/EN aparecen en **Documentación e integración** del sitio público y **Documentación** del administrador. La guía de WhatsApp cubre requisitos, conexión, Bandeja, historial API, adjuntos y diagnóstico de recepción. La de Integraciones cubre catálogo, prueba, actividad y operaciones de lectura. La del editor de NIVO cubre modos de menú, plantillas, borrador, simulación, publicación, conocimiento y encuesta. La configuración de una conexión queda sujeta a los permisos y al plan aplicable.
- **Operadores e integradores.** Consultar [API](API_INTEGRATION.md), [seguridad de Bandeja](INBOX_SECURITY_REVIEW.md), [NIVO Web Chat](NIVO_WEB_CHAT.md), [requisitos y operación de WEB01](WEB01-ZYNKO-2.31.165-r12.md), [correo entrante](EMAIL_INBOUND.md) y [Coexistencia](WHATSAPP-COEXISTENCIA-6844.md).
- **Antes del commit futuro.** Revisar `git status --short --untracked-files=all`, `git diff HEAD --stat` y `git diff HEAD --check`. Incluir explícitamente los archivos nuevos del inventario y excluir archivos privados o de QA. Revisar los dos `.htaccess` tanto en el repositorio como en el candidato de cPanel antes de activar.

**Título sugerido**

`ZYNKO v2.31.168: consolidar WhatsApp, Bandeja, NIVO y seguridad`

**Descripción sugerida**

> Consolida WhatsApp con número propio, continuidad del hilo y acceso a adjuntos. Integra el catálogo, las conexiones y el diagnóstico por empresa, y las mejoras del editor, conocimiento y encuestas de NIVO. Refuerza autorización, almacenamiento privado e idempotencia de la API. Sincroniza el SQL oficial, la versión y la ayuda ES/EN. Documenta el ensayo, recuperación y pruebas con Meta pendientes. Mantiene suspendido WhatsApp compartido.
