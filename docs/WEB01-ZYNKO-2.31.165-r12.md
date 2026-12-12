# ZYNKO 2.31.165-r12 en WEB01

## Instalación, actualización y recuperación

1. Prepara un candidato separado del DocumentRoot activo. En cPanel conserva intactos los manejadores PHP y la configuración Apache administrada por el servidor. Usa `public` como DocumentRoot en instalaciones nuevas. Para instalaciones existentes, conserva el DocumentRoot, las reglas de acceso y las rutas que ya funcionan.
2. Respalda la base, archivos, almacenamiento y configuración externa en un directorio privado. Comprueba que puedes abrir el respaldo y restaurarlo en un entorno aislado. Registra qué versión, tareas y VirtualHosts recupera ese punto.
3. Selecciona PHP ≥ 8.1 en MultiPHP Manager. Comprueba el binario CLI de esa versión con `php -v`, `php --ini` y `php -m`. EasyApache puede proporcionar un binario como `/opt/cpanel/ea-php82/root/usr/bin/php`. Usa la misma versión para Composer, cron y WebSocket.
4. Descarga y verifica el instalador con el hash publicado por [Composer](https://getcomposer.org/doc/faqs/how-to-install-composer-programmatically.md). Si el INI de CLI deshabilita `allow_url_fopen`, usa la opción temporal `php -d allow_url_fopen=1 composer-setup.php` para ese instalador verificado. No cambies el INI de Apache.
5. Conserva el `.env` externo y sus claves existentes. Para una ruta distinta a la predeterminada fija `ZYNKO_ENV_FILE` en el entorno confiable de despliegue, web y cron. Usa ruta absoluta, sin symlinks ni copias dentro del DocumentRoot. Mantén permisos 0600 bajo la cuenta de la aplicación en Linux o una ACL equivalente en Windows. En una reinstalación o migración restaura primero las claves originales, el almacenamiento y la base. Perder las claves puede impedir descifrar configuraciones de integraciones y secretos TOTP.
6. Instala las dependencias desde `composer.lock` con el PHP seleccionado. Ejecuta la validación del candidato.

```bash
php composer.phar install --no-dev --prefer-dist --no-interaction
php composer.phar check-platform-reqs --no-dev
php bin/security-preflight.php --runtime-only
```

7. Para una base existente, prueba `database/upgrade-omnichannel.sql` en una copia y aplícalo a la base autorizada con un respaldo vigente. Para una instalación nueva ejecuta el instalador y verifica después el mismo SQL consolidado. Repite `php bin/security-preflight.php` con la base que usará el candidato. Revisa Configuración → Salud del sistema → Requisitos y dependencias. Si hay un obligatorio fallido, detén la activación.
8. Git de cPanel debe apuntar a la copia candidata. La tarea de `.cpanel.yml` solo verifica el candidato y el DocumentRoot configurado. Ajusta la ruta del argumento del preflight a la ruta vigente de esa cuenta. Revisa los conflictos locales con `git status`, `git diff -- .htaccess public/.htaccess` y `git ls-files -v -- .htaccess public/.htaccess` antes de actualizar. Resuelve el conflicto conservando los bloques PHP de cPanel. Evita ocultar cambios con `skip-worktree` y evita restablecimientos destructivos.
9. Usa la operación de activación aprobada para ese servidor en una ventana de mantenimiento. Preserva la ruta de almacenamiento, proxy, manejadores PHP, cron y configuración externa. Con la versión anterior todavía disponible, verifica login convencional, 2FA, Recordarme, API, NIVO, recepción y persistencia de WhatsApp e Inbox por sondeo cuando el tiempo real está desconectado. Ante una falla revierte el código y los manejadores anteriores. Restaura la base y el almacenamiento coordinadamente desde el mismo punto solo si la recuperación lo exige.

## EasyApache 4 y WebSocket

### Orden de activación para el cierre de seguridad

- `ZYNKO_CREDENTIALS_KEY` y `ZYNKO_REALTIME_KEY` pueden quedar omitidas o vacías si la instalación aún usa las claves derivadas de `APP_KEY`. Si ya tienen valores en uso, consérvalos.
- `ZYNKO_TRUSTED_HTTPS_PROXIES` queda vacía cuando PHP recibe `HTTPS=on`. Si el proxy termina TLS y PHP depende de `X-Forwarded-Proto`, configura únicamente las IP exactas del proxy, exige que reemplace ese encabezado y restringe el acceso al backend.
- Conserva `APP_KEY`, `ZYNKO_TOTP_KEY` y `ZYNKO_TOTP_PREVIOUS_KEY` si existe. Mantén `APP_URL` como URL pública HTTPS y `WS_PUBLIC_URL` como URL pública WSS del proxy existente.

1. Incluye los seis archivos `Zynko*.php` de `app/Support`. El preflight comprueba que estén presentes. En el candidato verifica PHP web y CLI, CA, cURL y ejecución de `proc_open` para el resolvedor DNS. Si se usa correo IMAP, verifica la extensión y el certificado del buzón real. Confirma el contrato de [configuración del integrador de llamadas](API_INTEGRATION.md#configuración-del-integrador-de-llamadas-de-whatsapp) y el reenvío de `Sec-WebSocket-Protocol` por el proxy sin registrar su valor.
2. Cierra el tráfico y pausa las tareas que escriben. Desde la versión activa, detén el daemon con `bash bin/manage-websocket.sh stop`. Verifica un respaldo privado y coordinado de código, base, almacenamiento y configuración externa. Aplica `database/upgrade-omnichannel.sql` sobre la base existente. Conserva `APP_KEY`, la clave de 2FA y las credenciales externas.
3. Activa el código con acceso restringido. Abre una página normal con el propietario de plataforma para ejecutar el recifrado transaccional. Confirma que `system_settings` contiene `crypto_credentials_v2=1` y que el registro de PHP no indica una migración pendiente. Desde el código nuevo, ejecuta `bash bin/manage-websocket.sh start`. Prueba el handshake interno y público, y la recuperación por HTTP. Reanuda tareas y tráfico al terminar la verificación.
4. Si falla la activación, mantén cerrado el tráfico, detén el daemon nuevo y restaura el código, la base, el almacenamiento y la configuración del mismo respaldo. El SQL transforma los tokens de visitantes y el código anterior requiere las credenciales previas al recifrado. Inicia el daemon anterior desde su propio directorio. Si ya hubo tráfico, preserva y concilia sus escrituras antes de restaurar.

Usa el PHP de MultiPHP para Composer y el preflight del candidato. Después del SQL y del acceso del propietario, ejecuta desde la versión activada:

```bash
php bin/security-preflight.php
bash bin/manage-websocket.sh status
php bin/websocket-probe.php
```

En la base autorizada, comprueba `SELECT setting_value FROM system_settings WHERE setting_key='crypto_credentials_v2';`. El valor esperado es `1`. Confirma desde el navegador el WSS público y que la Bandeja recibe el mismo mensaje una sola vez cuando reconcilia por HTTP.

El proxy SSL activo pertenece al VirtualHost de cPanel. Si una directiva proxy en `.htaccess` produce EA4-418 o un rechazo de contexto, el administrador de WEB01 debe revisar el include userdata persistente del dominio y preservar las reglas vigentes. Consulta [includes de VirtualHost de EasyApache 4](https://docs.cpanel.net/ea4/apache/modify-apache-virtual-hosts-with-include-files/).

```apache
ProxyPassMatch "^/ws/?$" "ws://127.0.0.1:8080/"
```

La ruta típica para SSL es `/etc/apache2/conf.d/userdata/ssl/2_4/USUARIO/DOMINIO/`. Usa la ruta y módulos efectivos del servidor. El administrador de Apache valida el VirtualHost y reinicia Apache solo en una ventana autorizada. Mantén `WS_HOST=127.0.0.1`, el puerto correspondiente al proxy y una URL pública `wss://DOMINIO/ws`. El puerto interno queda en loopback.

```bash
bash bin/manage-websocket.sh status
php bin/websocket-probe.php
bash bin/manage-websocket.sh start
bash bin/manage-websocket.sh stop
bash bin/manage-websocket.sh restart
```

- Estado 0 confirma el handshake interno y el proceso identificado. El 3 indica detenido. El 4 indica que la operación o comprobación falló. El 5 indica conflicto o identidad insuficiente. El 6 indica que otra operación tiene el bloqueo. El 2 corresponde a requisitos de ejecución.
- Ante conflicto revisa PID, propietario, ejecutable y ruta real. Solo se envía SIGTERM a procesos propios cuya identidad se verifica. Si un proceso legado ya no coincide con la ruta activa, el operador debe identificarlo en su versión original. Consulta `storage/logs/websocket.log` y los diagnósticos de Salud del sistema.
- Un fallo en `wss://` con handshake local válido indica que también debe revisarse el proxy, TLS o la ruta pública. Una conexión TCP o un HTTP 401 no certifican que el WebSocket de ZYNKO esté operativo.

## Cron, Service Monitor y respaldo

Configura una sola tarea cada minuto bajo la cuenta correspondiente. Sustituye las rutas por las verificadas en el host y conserva las tareas existentes de otras aplicaciones.

```cron
* * * * * /usr/bin/flock -n -o /RUTA/ZYNKO/storage/service-monitor.lock /RUTA/PHP-CLI /RUTA/ZYNKO/bin/service-monitor.php >> /RUTA/ZYNKO/storage/logs/service-monitor.log 2>&1
```

Comprueba la salida, la antigüedad del heartbeat, las colas existentes y el historial del Centro de monitoreo. Revisa `timedatectl show -p NTPSynchronized --value` donde esté disponible. Si cPanel o VirtFS impiden verificar NTP, consulta al administrador del sistema. El resultado de PHP/MySQL solo mide la diferencia entre ambos relojes.

Para que API y NIVO Web Chat aparezcan operativos en Salud del sistema, configura sus sondas autenticadas en el `.env` externo:

- `ZYNKO_MONITOR_API_KEY` es una clave vigente para el sondeo, vinculada a un canal conectado de la empresa principal y con el único permiso `health:read`. Autoriza la IP efectiva del proceso monitor y comprueba que el proxy conserve `Authorization`. Este permiso no otorga acceso a mensajes ni al envío.
- `ZYNKO_MONITOR_WEBCHAT_TOKEN` es un secreto exclusivo de 64 caracteres hexadecimales, independiente de las claves de cifrado. `ZYNKO_MONITOR_WEBCHAT_KEY` es la clave pública de una instalación existente y habilitada de la empresa principal. `ZYNKO_MONITOR_WEBCHAT_ORIGIN` es su origen HTTPS autorizado, sin ruta. Si el widget está deshabilitado, el sondeo se reporta como inactivo y estas variables pueden quedar vacías.
- Ejecuta `php bin/service-monitor.php --functional-only`. Esta revisión verifica ambos contratos desde el PHP CLI y devuelve código distinto de cero si una sonda activa está degradada o caída. La sonda Web Chat verifica instalación, dominio, plan y lectura del almacenamiento sin agregar visitantes, chats ni mensajes. La API conserva el control de cuota de su clave de salud. El modo de revisión no envía alertas, no procesa colas ni registra cambios del monitor. El cron habitual mantiene las alertas por transición.
- En Salud del sistema, HTTP 401/403 confirma conectividad HTTPS y señala credencial o permiso faltante. Fallos de certificado, red, HTTP 404 o 5xx requieren revisar la disponibilidad. Un HTTP 200 solo es operativo si devuelve el resultado funcional esperado de la empresa principal.

Configura monitores y agentes según la guía WIN01. Tras una migración renueva los destinos autorizados cuando cambien las IP, prueba alertas con destinatarios de prueba y confirma recepción de respaldos en un medio independiente. Mantén juntos la base, el almacenamiento, las claves y el inventario de cron del punto de recuperación.

## Diagnóstico de recepción de Meta

Para la verificación GET del callback global, ZYNKO usa META_WEBHOOK_VERIFY_TOKEN y, si falta, META_VERIFY_TOKEN. Los callbacks específicos conservan su token del canal. Para POST, la firma se valida con el secreto del canal cuando existe. Si el canal usa la app principal, aplica META_APP_SECRET. Los tokens de System User se registran como autorización del canal con el almacenamiento protegido de ZYNKO. La versión Graph usa META_GRAPH_VERSION válida. META_CONFIG_ID corresponde al flujo de Embedded Signup.

En Meta verifica que la app esté suscrita al WABA correcto y que la conexión ZYNKO conserve el Phone Number ID de la línea autorizada. Comprueba messages en el objeto WhatsApp. Para Messenger, revisa standby y messaging_handovers en la página y conserva la propiedad de la conversación según la autorización aprobada. Los eventos pasivos no deben disparar NIVO ni reclamar el hilo.

En ZYNKO consulta Canales → Recepción de WhatsApp. Se registran el último webhook autorizado, último entrante, último saliente y resultado del procesamiento sin conservar el cuerpo, el token ni la firma. Una conexión con envío exitoso todavía requiere una recepción de prueba. La Bandeja conserva su actualización por HTTP; el aviso de escritorio también consulta eventos guardados cuando no hay WebSocket. Permite los avisos en el navegador con HTTPS y comprueba la política de notificaciones del sistema operativo.

Para la prueba real, envía un mensaje desde ZYNKO y respóndelo desde el teléfono con un texto único. En Meta confirma la entrega POST de `messages` al callback exacto. HTTP 403 implica revisar la firma y el secreto de la app asignada. HTTP 200 con `unmatched_asset` implica revisar WABA, Phone Number ID y UUID si el callback es específico. `ambiguous_asset` indica una asignación duplicada. `no_new_events` requiere distinguir una entrega repetida, un cambio de estado o una política del canal. `processed` confirma procesamiento y debe contrastarse con el último entrante y la conversación de la empresa. Si el entrante está guardado y la Bandeja no lo muestra, verifica filtros, conversación abierta, la actualización HTTP y el 101 de WSS. Comprueba una notificación de escritorio por mensaje con los permisos del navegador habilitados. Comparte horas UTC, resultado y estado HTTP sin incluir el cuerpo, la firma ni tokens.

### Conciliar la conversación API 29 con la Bandeja 27

Las dos conversaciones de este incidente comparten empresa 1, canal 2 y contacto 27. La 27 es omnicanal y la 29 es independiente. La reparación mueve únicamente entrantes cuya asociación incorrecta se confirmó. Conserva ambas conversaciones, sus asignaciones, notas, incidentes y auditoría. Los ID de los mensajes y sus recibos se conservan. El historial de eventos anterior queda como evidencia de la ubicación original.

Tras respaldar y actualizar el código, pausa las escrituras y las tareas. Ejecuta primero estas consultas en la base autorizada. Identifica el conjunto exacto de mensajes de la 29 afectados por el incidente. Comprueba individualmente cuáles aportan al contador de no leídos. Si hay respuestas explícitas de una integración independiente, consérvalas en la 29.

```sql
SELECT id, tenant_id, channel_id, contact_id, status, api_only, assigned_user_id,
       team_id, unread_count, archived_at, deleted_at
FROM conversations WHERE tenant_id=1 AND channel_id=2 AND contact_id=27
ORDER BY api_only,id;

SELECT m.id, m.uuid, m.direction, m.sender_type, m.status, m.sent_at,
       h.delivery_mode, (o.message_id IS NOT NULL) AS has_outbox
FROM messages m
LEFT JOIN api_message_history h ON h.tenant_id=m.tenant_id AND h.message_id=m.id
LEFT JOIN channel_outbox o ON o.tenant_id=m.tenant_id AND o.message_id=m.id
WHERE m.tenant_id=1 AND m.conversation_id IN (27,29) ORDER BY m.sent_at,m.id;
```

En una sola sesión, crea la lista temporal revisada. La fila de ejemplo contiene el entrante confirmado 206. Confirma el indicador de no leído, añade solo los demás ID revisados y sustituye `@operator_id` por el ID autorizado. El procedimiento se detiene sin cambios si los datos esperados difieren o existe un trabajo de NIVO pendiente para un mensaje seleccionado. Ejecuta y revisa por bloques.

```sql
CREATE TEMPORARY TABLE reconcile_wa_messages (
  message_id BIGINT UNSIGNED PRIMARY KEY,
  was_unread TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
INSERT INTO reconcile_wa_messages VALUES (206,1);
SET @operator_id=NULL;

START TRANSACTION;
SELECT id FROM tenants WHERE id=1 FOR UPDATE;
SELECT id,api_only,unread_count FROM conversations
WHERE tenant_id=1 AND id IN (27,29) ORDER BY id FOR UPDATE;
SELECT m.id FROM messages m JOIN reconcile_wa_messages s ON s.message_id=m.id
WHERE m.tenant_id=1 AND m.conversation_id=29 FOR UPDATE;

SELECT COUNT(*),COALESCE(SUM(was_unread),0) INTO @wanted,@unread
FROM reconcile_wa_messages;
SELECT COUNT(*) INTO @matched
FROM messages m JOIN reconcile_wa_messages s ON s.message_id=m.id
WHERE m.tenant_id=1 AND m.conversation_id=29 AND m.direction='in' AND m.sender_type='contact' AND s.was_unread IN (0,1);
SELECT EXISTS(SELECT 1 FROM channel_outbox o JOIN reconcile_wa_messages s ON s.message_id=o.message_id WHERE o.tenant_id=1) INTO @outbox;
SELECT EXISTS(SELECT 1 FROM api_message_history h JOIN reconcile_wa_messages s ON s.message_id=h.message_id WHERE h.tenant_id=1) INTO @api_history;
SELECT EXISTS(SELECT 1 FROM nivo_flow_jobs j JOIN reconcile_wa_messages s ON s.message_id=j.message_id WHERE j.tenant_id=1 AND j.status='pending') INTO @pending_job;
SET @valid = @wanted>0
 AND EXISTS(SELECT 1 FROM tenant_users WHERE tenant_id=1 AND user_id=@operator_id AND role_code IN ('owner','admin'))
 AND EXISTS(SELECT 1 FROM channels WHERE id=2 AND tenant_id=1 AND type='whatsapp')
 AND (SELECT COUNT(*) FROM contact_identities WHERE tenant_id=1 AND channel_id=2 AND contact_id=27)=1
 AND EXISTS(SELECT 1 FROM conversations WHERE id=27 AND tenant_id=1 AND channel_id=2 AND contact_id=27 AND api_only=0 AND status IN ('open','pending') AND deleted_at IS NULL AND archived_at IS NULL)
 AND EXISTS(SELECT 1 FROM conversations WHERE id=29 AND tenant_id=1 AND channel_id=2 AND contact_id=27 AND api_only=1 AND deleted_at IS NULL AND unread_count>=@unread)
 AND @matched=@wanted AND @outbox=0 AND @api_history=0 AND @pending_job=0;
SELECT @valid AS listo_para_conciliar,@wanted AS mensajes,@unread AS no_leidos;

UPDATE messages m JOIN reconcile_wa_messages s ON s.message_id=m.id
SET m.conversation_id=27 WHERE @valid=1 AND m.tenant_id=1 AND m.conversation_id=29;
SET @moved=ROW_COUNT();
SET @applied=(@valid=1 AND @moved=@wanted);
UPDATE nivo_flow_turns t JOIN reconcile_wa_messages s ON s.message_id=t.message_id
SET t.conversation_id=27 WHERE @applied=1 AND t.tenant_id=1 AND t.conversation_id=29;
UPDATE nivo_flow_jobs j JOIN reconcile_wa_messages s ON s.message_id=j.message_id
SET j.conversation_id=27 WHERE @applied=1 AND j.tenant_id=1 AND j.conversation_id=29 AND j.status IN ('completed','failed');
UPDATE conversations c
SET unread_count=CASE WHEN id=27 THEN unread_count+@unread ELSE unread_count-@unread END,
    last_message_at=COALESCE((SELECT MAX(m.sent_at) FROM messages m WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id),c.created_at)
WHERE @applied=1 AND c.tenant_id=1 AND c.id IN (27,29);
INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json)
SELECT 1,c.id,@operator_id,'whatsapp_reconcile',
       JSON_OBJECT('from',29,'to',27,'unread',@unread,'message_ids',(SELECT JSON_ARRAYAGG(message_id) FROM reconcile_wa_messages))
FROM conversations c WHERE @applied=1 AND c.tenant_id=1 AND c.id IN (27,29);
SET @audits=ROW_COUNT();
SELECT @applied AS aplicado,@moved AS movidos,@audits AS registros_auditoria;
SELECT m.id,m.conversation_id,m.status FROM messages m JOIN reconcile_wa_messages s ON s.message_id=m.id WHERE m.tenant_id=1;
SELECT id,api_only,unread_count,assigned_user_id,team_id FROM conversations WHERE tenant_id=1 AND id IN (27,29);
```

Ejecuta `COMMIT` solo si `aplicado=1`, el total movido coincide con la lista, se crearon dos registros de auditoría, los mensajes seleccionados pertenecen a la 27 y los contadores y asignaciones coinciden con la revisión. En cualquier otro caso ejecuta `ROLLBACK`. Al reabrir primero la Bandeja, envía y recibe un mensaje nuevo y comprueba que ambos usen la conversación 27. Conserva la 29 para el tráfico independiente que corresponda y para el historial original.

Referencias oficiales de Meta:
- https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/subscribed_apps
- https://developers.facebook.com/docs/graph-api/webhooks/getting-started/
- https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-messenger/

## Verificación externa separada

- **Autenticadores físicos.** Usa dos cuentas de prueba. En cada una, abre Centro de seguridad → Verificación en dos pasos y escanea el QR local con Google Authenticator o Microsoft Authenticator. Completa la activación, vuelve a iniciar sesión, confirma que Recordarme solicita el segundo factor y verifica un código de recuperación de un solo uso. Conserva evidencia sin incluir claves, QR o códigos.
- **Meta e IZZY.** Con una WABA y un número de prueba autorizados, confirma la app suscrita y el evento messages en Meta. Envía un mensaje desde el teléfono, revisa el diagnóstico de Canales y su persistencia en la Bandeja. Prueba la cuenta con WebSocket activo y luego con la conexión interrumpida en staging. Haz la prueba con un cliente IZZY autorizado y conserva solo los IDs de solicitud sanitizados.
- **WEB01.** En staging con EasyApache y la misma versión de PHP, ejecuta start/status/restart/stop y confirma que el PID corresponde al usuario y a la ruta esperados. Comprueba el 101 autenticado local y por WSS. Comprueba NTP mediante el mecanismo del servidor y registra la ejecución del cron y el heartbeat.
- **WIN01.** Usa DPAPI con la cuenta de la tarea programada. Valida una ventana controlada de indisponibilidad de staging desde WIN01 y luego recupera el servicio. Confirma que el relay independiente emite una caída y una recuperación, y que no las repite mientras no cambie el estado.
