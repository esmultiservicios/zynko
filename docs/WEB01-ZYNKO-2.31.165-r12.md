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

1. Incluye los seis archivos `Zynko*.php` de `app/Support`. El preflight comprueba que estén presentes. En el candidato verifica PHP web y CLI, CA, cURL y ejecución de `proc_open` para el resolvedor DNS. Si se usa correo IMAP, verifica la extensión y el certificado del buzón real. Confirma el contrato de [configuración del integrador de llamadas](API_INTEGRATION.md#configuración-del-integrador-de-llamadas-de-whatsapp) y el reenvío de `Sec-WebSocket-Protocol` por el proxy sin registrar su valor.
2. Cierra el tráfico y pausa las tareas que escriben. Desde la versión activa, detén el daemon con `bash bin/manage-websocket.sh stop`. Verifica un respaldo privado y coordinado de código, base, almacenamiento y configuración externa. Aplica `database/upgrade-omnichannel.sql` sobre la base existente. Conserva `APP_KEY`, la clave de 2FA y las credenciales externas.
3. Activa el código con acceso restringido. Abre una página normal con el propietario de plataforma para ejecutar el recifrado transaccional. Confirma que `system_settings` contiene `crypto_credentials_v2=1` y que el registro de PHP no indica una migración pendiente. Desde el código nuevo, ejecuta `bash bin/manage-websocket.sh start`. Prueba el handshake interno y público, y la recuperación por HTTP. Reanuda tareas y tráfico al terminar la verificación.
4. Si falla la activación, mantén cerrado el tráfico, detén el daemon nuevo y restaura el código, la base, el almacenamiento y la configuración del mismo respaldo. El SQL transforma los tokens de visitantes y el código anterior requiere las credenciales previas al recifrado. Inicia el daemon anterior desde su propio directorio. Si ya hubo tráfico, preserva y concilia sus escrituras antes de restaurar.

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
* * * * * cd /RUTA/ZYNKO && /RUTA/PHP-CLI bin/service-monitor.php >> storage/logs/service-monitor.log 2>&1
```

Comprueba la salida, la antigüedad del heartbeat, las colas existentes y el historial del Centro de monitoreo. Revisa `timedatectl show -p NTPSynchronized --value` donde esté disponible. Si cPanel o VirtFS impiden verificar NTP, consulta al administrador del sistema. El resultado de PHP/MySQL solo mide la diferencia entre ambos relojes.

Configura monitores y agentes según la guía WIN01. Tras una migración renueva los destinos autorizados cuando cambien las IP, prueba alertas con destinatarios de prueba y confirma recepción de respaldos en un medio independiente. Mantén juntos la base, el almacenamiento, las claves y el inventario de cron del punto de recuperación.

## Diagnóstico de recepción de Meta

Para la verificación GET del callback global, ZYNKO usa META_WEBHOOK_VERIFY_TOKEN y, si falta, META_VERIFY_TOKEN. Los callbacks específicos conservan su token del canal. Para POST, la firma se valida con el secreto del canal cuando existe. Si el canal usa la app principal, aplica META_APP_SECRET. Los tokens de System User se registran como autorización del canal con el almacenamiento protegido de ZYNKO. La versión Graph usa META_GRAPH_VERSION válida. META_CONFIG_ID corresponde al flujo de Embedded Signup.

En Meta verifica que la app esté suscrita al WABA correcto y que la conexión ZYNKO conserve el Phone Number ID de la línea autorizada. Comprueba messages en el objeto WhatsApp. Para Messenger, revisa standby y messaging_handovers en la página y conserva la propiedad de la conversación según la autorización aprobada. Los eventos pasivos no deben disparar NIVO ni reclamar el hilo.

En ZYNKO consulta Canales → Recepción de WhatsApp. Se registran el último webhook autorizado, último entrante, último saliente y resultado del procesamiento sin conservar el cuerpo, el token ni la firma. Una conexión con envío exitoso todavía requiere una recepción de prueba. La Bandeja conserva su actualización por HTTP; el aviso de escritorio también consulta eventos guardados cuando no hay WebSocket. Permite los avisos en el navegador con HTTPS y comprueba la política de notificaciones del sistema operativo.

Referencias oficiales de Meta:
- https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/subscribed_apps
- https://developers.facebook.com/docs/graph-api/webhooks/getting-started/
- https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-messenger/

## Verificación externa separada

- **Autenticadores físicos.** Usa dos cuentas de prueba. En cada una, abre Centro de seguridad → Verificación en dos pasos y escanea el QR local con Google Authenticator o Microsoft Authenticator. Completa la activación, vuelve a iniciar sesión, confirma que Recordarme solicita el segundo factor y verifica un código de recuperación de un solo uso. Conserva evidencia sin incluir claves, QR o códigos.
- **Meta e IZZY.** Con una WABA y un número de prueba autorizados, confirma la app suscrita y el evento messages en Meta. Envía un mensaje desde el teléfono, revisa el diagnóstico de Canales y su persistencia en la Bandeja. Prueba la cuenta con WebSocket activo y luego con la conexión interrumpida en staging. Haz la prueba con un cliente IZZY autorizado y conserva solo los IDs de solicitud sanitizados.
- **WEB01.** En staging con EasyApache y la misma versión de PHP, ejecuta start/status/restart/stop y confirma que el PID corresponde al usuario y a la ruta esperados. Comprueba el 101 autenticado local y por WSS. Comprueba NTP mediante el mecanismo del servidor y registra la ejecución del cron y el heartbeat.
- **WIN01.** Usa DPAPI con la cuenta de la tarea programada. Valida una ventana controlada de indisponibilidad de staging desde WIN01 y luego recupera el servicio. Confirma que el relay independiente emite una caída y una recuperación, y que no las repite mientras no cambie el estado.
