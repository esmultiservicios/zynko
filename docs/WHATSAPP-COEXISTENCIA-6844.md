# WhatsApp Business por Coexistencia · 6844

## Recepción multicanal en WEB01

En la configuración de Webhooks de WhatsApp de la app Meta, guarda `https://zynkocloud.app/provider-webhook.php` como URL de devolución de llamada. ZYNKO v2.31.184 ya acepta esta URL. Para validarla, usa el valor de `META_WEBHOOK_VERIFY_TOKEN` de la configuración externa de WEB01, o el de `META_VERIFY_TOKEN` si el primero está vacío. El token del callback anterior sirve si coincide con ese valor. Conserva el secreto de la app y los campos suscritos.

La URL con `?channel=<uuid>` limita deliberadamente la entrega al canal indicado. Con el UUID del canal de pruebas, un evento firmado del 6844 puede recibir HTTP 200 con `unmatched_asset` y quedar sin procesar. La URL general resuelve WhatsApp por Phone Number ID y cuenta de mensajería, y Messenger por Page ID, y exige la firma de la app autorizada para el canal. Las coincidencias ambiguas quedan sin asignar.

Confirma que `GET /534942759695814/subscribed_apps` incluya la App ID de ZYNKO. La suscripción de campos en la app y la suscripción de la app a la cuenta son comprobaciones distintas. Para `messages`, verifica si la suscripción de la cuenta o `webhook_configuration` del número `524420147425744` aún envían a la URL de pruebas. Corrige solo el override que aplica al activo afectado si sigue apuntando a esa URL. El callback del número tiene prioridad sobre el de la cuenta y el de la app. Conserva el callback de Messenger y cualquier override ajeno vigente. [Configuración de callbacks de Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/override).

Tras guardar el callback, comprueba un mensaje nuevo del 6844 en la actividad de su propio canal y en Bandeja. Verifica también un mensaje nuevo del canal de pruebas. Si el webhook registra `api_new` o `api_existing` en el 6844 con plan institucional Solo API, el mensaje se guardó fuera de Bandeja. La corrección local de ese caso abre el hilo visible para entrantes nuevos del número institucional verificado y conserva las respuestas vinculadas a envíos API independientes. Los mensajes ya persistidos permanecen en sus conversaciones originales.

## Diagnóstico y recuperación selectiva en v2.31.186

El operador confirmó HTTP 200 de Graph, la suscripción de la app ZYNKO a la WABA y el callback general sin override de cuenta ni de número. La prueba de las 18:24 del 13/12/2026 en Honduras corresponde a las 00:24 UTC del 14/12/2026. Ejecuta la consulta en la base de ZYNKO para distinguir recepción y destino. Solo devuelve clasificación y recuentos.

```sql
SELECT b.received_at AS recibido_utc, b.http_status, b.reason,
       JSON_EXTRACT(b.details_json,'$.received') AS tipos,
       JSON_EXTRACT(b.details_json,'$.routing') AS destino,
       JSON_EXTRACT(b.details_json,'$.ignored') AS omitidos,
       JSON_EXTRACT(b.details_json,'$.rejected') AS rechazados
FROM channel_webhook_batches b
JOIN channels ch ON ch.id=b.channel_id AND ch.tenant_id=b.tenant_id
WHERE ch.type='whatsapp' AND ch.external_phone_id='524420147425744'
  AND b.received_at >= '2026-12-14 00:19:00'
  AND b.received_at < '2026-12-14 00:30:00'
ORDER BY b.received_at,b.id;
```

Si faltan filas, revisa el registro de acceso de Apache para el POST y el registro PHP para el texto fijo `ZYNKO Meta webhook: authorized callback without matching channel.` Correlaciona los relojes primero. Este mensaje PHP es global y por sí solo no atribuye la llamada al 6844. Los lotes por canal se limitan a los últimos 25. Con `inbox_new` o `inbox_existing`, revisa filtros, asignación y permisos desde Bandeja. Con `api_new` o `api_existing`, busca el hilo elegible antes de enviar una nueva prueba desde el mismo remitente.

Si Apache registró HTTP 403, revisa la autenticación de la firma y la app autorizada del canal. HTTP 503 requiere revisar el error PHP del intento y el motivo del lote si existe. Si no hubo POST durante la ventana y el registro de acceso cubre ese período, busca el intento en los registros de entrega disponibles en Meta. En todos los casos conserva la URL general y evita reenviar manualmente cuerpos de webhook que contengan datos de clientes.

Tras publicar el candidato y confirmar un respaldo verificable, ejecuta como `esmultiservicios` la vista previa de recuperación. El intervalo corresponde al `created_at` de la base. Las horas del ejemplo son válidas si MariaDB almacena esos campos en UTC. Verifica `SELECT NOW(), UTC_TIMESTAMP(), @@session.time_zone;` y adapta el intervalo si corresponde.

```bash
cd /home/esmultiservicios/public_html/zynkocloud.app
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
"$PHP" -d display_errors=0 bin/recover-coexistence-inbox.php \
  --from='2026-12-14 00:19:00' --until='2026-12-14 00:30:00'
```

Después de verificar cuál ID corresponde al incidente, repite la misma invocación agregando `--conversation=ID --apply`. Se actualiza solo la visibilidad del hilo, conservando los IDs, mensajes, adjuntos y deduplicación. El modo de aplicación exige una conversación abierta sin mensajes salientes, trabajos de envío, vínculos de API ni un hilo activo paralelo. Un caso excluido requiere revisión individual. Una segunda aplicación al mismo ID devuelve `not_eligible_or_already_visible`. Recarga Bandeja para comprobarlo.

**Sincronización de Meta.** Mantén apagado `META_COEXISTENCE_INITIAL_SYNC` hasta confirmar recepción y consumo, la fecha real del onboarding y que Meta acepta las dos solicitudes únicas. Si la fecha vigente es el 13/12/2026 a las 16:23 de Honduras, el límite estimado es el 14/12 a las 16:23 de Honduras. Nunca deduzcas disponibilidad solo de la hora del mensaje de prueba ni de un estado vacío. Sigue la sección **Verificar y activar una sola vez** para leer las marcas privadas y ejecutar el disparador existente si aplica. Los estados `requested`, `accepted` o `unconfirmed` requieren conciliación antes de cualquier reintento. Si la ventana venció, mantén el canal conectado y escala a Meta.

Con esos requisitos confirmados, verifica que solo haya una fila del activo esperado. La consulta devuelve la presencia de marcas y no imprime credenciales ni identificadores de solicitud.

```sql
SELECT
  JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.coexistence_sync.smb_app_state_sync.state')) AS contactos,
  JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.coexistence_sync.history.state')) AS historial,
  JSON_CONTAINS_PATH(COALESCE(settings_json,JSON_OBJECT()),'one',
    '$.coexistence_sync.smb_app_state_sync','$.coexistence_sync.history') AS tiene_marca
FROM channels
WHERE type='whatsapp' AND status='connected' AND external_account_id='534942759695814'
  AND external_phone_id='524420147425744';
```

Si Meta y la evidencia local confirman disponibilidad, habilita temporalmente el interruptor externo y ejecuta una sola vez el CLI de la sección de activación con el timestamp real. Si se confirma el onboarding original, el valor de `--onboarded-at` es `2026-12-13T16:23:00-06:00` solo si esa es la hora efectiva y no una aproximación. Conserva los `request_id`, comprueba ambas aceptaciones y revisa la cola del monitor. Vuelve a dejar el interruptor apagado después de la operación.

## v2.31.184 · Procedimiento operativo en WEB01

WEB01 reportó v2.31.180, cero canales para el activo real, cero marcadores de intercambio en cinco sesiones legibles de PHP-FPM y cero coincidencias en los registros revisados. Meta confirmó Coexistence en el 6844. Esta evidencia no permite demostrar que ZYNKO recibió el código ni que Meta lo intercambió. No hay credencial candidata identificada.

### 1. Autorizar el candidato y respaldar

Actualiza **ZYNKO → Update from Remote** en cPanel y comprueba que HEAD corresponde al commit revisado de v2.31.184. Espera para pulsar **Deploy HEAD Commit**. El preflight exige que el delta manual ya esté aplicado. Mantén `allow_additive=false`, el programador y systemd. El siguiente bloque se ejecuta como root con el acceso local habitual a MariaDB de WEB01. Mantén privados el respaldo y la salida de cualquier comprobación que contenga información de clientes.

```bash
set -euo pipefail
set +x
umask 077
stage=/home/esmultiservicios/repositories/zynko
live=/home/esmultiservicios/public_html/zynkocloud.app
php=/opt/cpanel/ea-php85/root/usr/bin/php
backup=$(mktemp -d /root/zynko-231184.XXXXXXXX)
commit=$(sudo -u esmultiservicios -H git -C "$stage" rev-parse --verify HEAD)
sudo -u esmultiservicios -H git -C "$stage" show "$commit:public/index.php" | awk '/^\$releaseVersion=/{if($0 !~ /2\.31\.184/)exit 2; found=1} END{if(!found)exit 1}'
db=$("$php" -r '$v=parse_ini_file("/home/esmultiservicios/credentials/zynko/.env",false,INI_SCANNER_RAW); $d=$v["DB_DATABASE"]??""; if(!preg_match("/^[A-Za-z0-9_]+$/D",$d))exit(1); echo $d;')
printf 'SHA candidato %s\n' "$commit"
mariadb --protocol=socket --batch --skip-column-names -e 'SELECT VERSION()'
mariadb-dump --protocol=socket --single-transaction --quick --routines --events --triggers --databases "$db" | gzip -c > "$backup/database.sql.gz"
gzip -t "$backup/database.sql.gz"
tar -C "$live" -czf "$backup/site.tar.gz" .
tar -tzf "$backup/site.tar.gz" >/dev/null
tar -C /home/esmultiservicios/credentials/zynko -czf "$backup/external-config.tar.gz" .env
tar -tzf "$backup/external-config.tar.gz" >/dev/null
sha256sum "$backup/database.sql.gz" "$backup/site.tar.gz" "$backup/external-config.tar.gz" > "$backup/SHA256SUMS"
sha256sum -c "$backup/SHA256SUMS"
printf 'Respaldo privado verificado en %s\n' "$backup"
```

### 2. Aplicar y verificar el delta antes de publicar

En la misma terminal, extrae únicamente la sección oficial del SHA revisado. Si MariaDB detecta un conflicto o falta un índice, detén la publicación. El SQL histórico completo queda fuera de este paso. Las columnas son aditivas y anteriores al código que las lee.

```bash
sudo -u esmultiservicios -H git -C "$stage" show "$commit:database/upgrade-omnichannel.sql" |
  awk '/^-- WhatsApp Coexistence import queue\./{start=1} start{print} /^-- End WhatsApp Coexistence import queue\.$/{end=1;exit} END{if(!start||!end)exit 2}' > "$backup/coexistence.sql"
{ printf 'SET SESSION lock_wait_timeout=10;\n'; cat "$backup/coexistence.sql"; } |
  mariadb --protocol=socket --database="$db"
sudo -u esmultiservicios -H "$php" -r '
  require $argv[1]."/app/Support/Environment.php";
  require $argv[1]."/app/Support/DeploymentHealth.php";
  require $argv[1]."/app/Support/DeploymentMigrations.php";
  $cfg=parse_ini_file(zynkoEnvFile($argv[1]),false,INI_SCANNER_RAW);
  ZynkoDeploymentMigrations::verifyManualCoexistence(ZynkoDeploymentHealth::database($cfg));
  echo "Delta Coexistence verificado\n";
' "$stage"
```

Pulsa **Deploy HEAD Commit** y confirma que cPanel registró ese SHA como publicado. Verifica la salud HTTPS, WebSocket y el monitor. Si el despliegue falla, deja la estructura aditiva y usa la recuperación del automatizador. Restaurar la base completa sobrescribiría escrituras posteriores al respaldo.

### 3. Recuperar la autorización

Mantén `META_COEXISTENCE_INITIAL_SYNC=0` durante la recuperación o reautorización.

- **Activo propio con acceso confirmado.** Si Meta permite operar ambos activos como desarrollador directo, usa **Configuración del negocio → Usuarios del sistema**. Asigna a un usuario del sistema dedicado la app ZYNKO y el acceso necesario tanto a la cuenta de mensajería como al WAAC asociado. Genera una credencial para esa app y confirma con Graph el App ID, los permisos de WhatsApp, el número y su pertenencia a la cuenta. Un token cualquiera del otro portafolio no garantiza acceso.
- **Relación de proveedor y cliente.** Meta requiere el token de integración obtenido mediante el intercambio de un código de Embedded Signup. Si no hay una credencial válida, solicita a Meta confirmar si el mismo cliente puede reautorizar su conexión vigente. En ZYNKO abre **Canales → Vincular canal → Conectar mi WhatsApp Business existente** con el propietario institucional. Usa la configuración v4 o v5 y selecciona la misma cuenta y número. Completa solamente el recorrido de la app existente. Si Meta pide desvincular, migrar o registrar, detente. El hecho de que el canal no exista en ZYNKO no demuestra que la desconexión sea necesaria. Si Meta confirma que la ventana venció o exige offboarding para una nueva sincronización, evalúa primero la interrupción de Cloud API, la posible revinculación de dispositivos y el consentimiento para compartir historial.

Con credencial candidata válida, usa la importación únicamente si ZYNKO todavía no tiene el canal. Ejecuta como `esmultiservicios`. El comando verifica permisos y activos, confirma la suscripción de la app cuando corresponda, crea el canal independiente y cifra el token. Rechaza una vinculación ya existente. La recuperación deja la sincronización intacta.

```bash
cd /home/esmultiservicios/public_html/zynkocloud.app
set +x
IFS= read -rs -p 'Credencial de Meta autorizada: ' zynko_coex_token </dev/tty
printf '\n'
if /opt/cpanel/ea-php85/root/usr/bin/php -d display_errors=0 bin/meta-coexistence-sync.php \
    --recover --account=534942759695814 --phone=524420147425744 <<<"$zynko_coex_token"; then
  unset zynko_coex_token
else
  unset zynko_coex_token
  printf 'Recuperación no confirmada. Revisar la etapa indicada.\n' >&2
fi
```

### 4. Verificar y activar una sola vez

Confirma el canal independiente 6844, el canal de pruebas previo y la suscripción de la app para `messages`, `account_update`, `history`, `smb_app_state_sync` y `smb_message_echoes`. Comprueba la recepción firmada y el consumo de un evento controlado sin solicitar historial. Contrasta los registros privados, la sesión de onboarding y el soporte de Meta. La falta de registros en ZYNKO no demuestra que una solicitud única esté disponible.

Solo con la ventana vigente y evidencia de que ambas solicitudes siguen disponibles aplica el paso de sincronización de la sección siguiente. Guarda ambos `request_id` de la configuración cifrada o del diagnóstico privado, el resultado de las solicitudes y la hora. El porcentaje informado por Meta y los lotes locales deben verificarse por separado. Si se interrumpe un lote, conserva su registro y retoma desde su checkpoint. Si una solicitud queda `unconfirmed`, concilia con Meta antes de operar. Nunca elimines la marca de intento para provocar otro POST.

Para verificar el consumo local sin ejecutar las otras tareas del monitor, usa `/opt/cpanel/ea-php85/root/usr/bin/php bin/service-monitor.php --coexistence-only` desde producción como `esmultiservicios`. Tras corregir la causa de un lote `blocked`, añade `--resume-batch=ID` con el identificador de ese lote. El monitor conserva su checkpoint y las marcas de solicitud de Meta. Si indica `busy`, deja finalizar al monitor en curso y comprueba el estado nuevamente.

Desde la terminal privada de root donde se definió `$db`, consulta solo los campos necesarios:

```bash
mariadb --protocol=socket --database="$db" <<'SQL'
SELECT c.id, c.status,
  JSON_UNQUOTE(JSON_EXTRACT(c.settings_json,'$.coexistence_sync.smb_app_state_sync.state')) AS contactos,
  JSON_UNQUOTE(JSON_EXTRACT(c.settings_json,'$.coexistence_sync.smb_app_state_sync.request_id')) AS contactos_id,
  JSON_UNQUOTE(JSON_EXTRACT(c.settings_json,'$.coexistence_sync.history.state')) AS historial,
  JSON_UNQUOTE(JSON_EXTRACT(c.settings_json,'$.coexistence_sync.history.request_id')) AS historial_id,
  JSON_UNQUOTE(JSON_EXTRACT(c.settings_json,'$.coexistence_history_progress')) AS progreso_meta
FROM channels c JOIN channel_verified_phones v ON v.channel_id=c.id AND v.tenant_id=c.tenant_id
WHERE c.external_account_id='534942759695814' AND c.external_phone_id='524420147425744' AND v.phone='50489136844';
SELECT q.topic,q.state,COUNT(*) AS lotes,SUM(q.event_offset) AS eventos_checkpoint
FROM meta_coexistence_inbox q JOIN channels c ON c.id=q.channel_id AND c.tenant_id=q.tenant_id
WHERE c.external_account_id='534942759695814' AND c.external_phone_id='524420147425744'
GROUP BY q.topic,q.state;
SQL
```

Con un teléfono de prueba autorizado, envía un mensaje entrante, responde en el mismo hilo desde ZYNKO y envía una respuesta desde WhatsApp Business móvil. Comprueba una sola entrada por evento, entrega y eco, y ausencia de datos del 6844 en otra empresa. Prueba por separado el canal de pruebas, Messenger y NIVO. El número compartido entre empresas sigue suspendido.

## v2.31.183 · Activación y comprobación

1. Conserva la pestaña del onboarding original. La respuesta `ok:true` a `meta_signup_exchange` demuestra que hubo intercambio. El código se usa en memoria y el estado de verificación dura cinco minutos. Si la sesión desapareció, comprueba si el canal llegó a guardar una credencial cifrada. Confirma en Graph que el token sirve para el mismo número, cuenta de mensajería y aplicación antes de reutilizarlo. Una fila válida en la base por sí sola no prueba acceso a Meta.
2. Respalda y ejecuta la sección **WhatsApp Coexistence import queue** de `database/upgrade-omnichannel.sql` con autorización expresa. Es aditiva y conserva el historial. Verifica la tabla `meta_coexistence_inbox` y las columnas `messages.meta_coexistence_changed_at` y `messages.meta_coexistence_revoked` antes de habilitar el disparador. El esquema para nuevas instalaciones ya incluye estos cambios.
3. Con el candidato activo comprueba el webhook firmado y el monitor que consume la cola. Verifica que un lote pasa de `queued` a `done`, que se elimina su payload cifrado al completarlo y que la reentrega no duplica los datos. `blocked` requiere revisión. El porcentaje que informa Meta y los lotes locales se muestran por separado.
4. Solo cuando la autorización, el webhook, el monitor y la ventana estén confirmados, configura `META_COEXISTENCE_INITIAL_SYNC=1` en la configuración externa. Para el canal corporativo **ya guardado y verificado**, si los registros y Meta confirman que **ninguna** solicitud inicial fue realizada, se puede ejecutar como `esmultiservicios` desde producción:

   ```bash
   cd /home/esmultiservicios/public_html/zynkocloud.app
   /opt/cpanel/ea-php85/root/usr/bin/php bin/meta-coexistence-sync.php \
     --account=534942759695814 --phone=524420147425744 \
     --onboarded-at=2026-12-13T16:23:00-06:00 --confirm-unrequested
   ```

   Confirma primero la hora exacta de Meta. Con la hora aproximada informada, la ventana vence el **14 de diciembre de 2026 a las 4:23 p. m. de Honduras**. Un resultado distinto de dos `accepted` requiere conciliación. No repitas el alta ni las solicitudes al recibir `unconfirmed`. El comando no puede recuperar una credencial ausente ni extender el plazo.

Los eventos de desconexión preservan las conversaciones y credenciales. `ACCOUNT_RECONNECTED` cambia el canal a revisión hasta revalidar su autorización. Si Meta informa `PRIMARY_INACTIVITY`, revisa la app en el teléfono principal. Para `COMPANION_INACTIVITY`, revisa los dispositivos vinculados. Si Meta informa un cambio de número, reinstalación o restricción, confirma primero el motivo y los activos con Meta. Los envíos de ZYNKO comparten un límite por Phone Number ID. El tráfico desde el celular u otros sistemas queda fuera de ese control local.

Queda por comprobar en Meta la entrega de lotes reales, el acceso a multimedia histórica, el alcance de BSUID en los destinos habilitados y la reactivación del 6844. No activar el disparador solo para comprobar la conectividad.

## Estado de activación · 13 de diciembre de 2026

Meta completó el asistente según la evidencia del operador. Aún falta verificar el canal real en ZYNKO y comprobar la hora de autorización, el Phone Number ID actual y si la app conserva un token válido para el Messaging Account. El código anterior solo leía `waba_id`. ZYNKO ahora acepta también un único `messaging_account_ids` de v5 y rechaza cuentas ambiguas. Esa incompatibilidad explica un fallo posible después del asistente. Sin el evento y el resultado del intercambio originales, la causa del intento productivo sigue sin confirmar.

1. Revisar primero la autorización existente en Meta y el registro de ZYNKO. Contrastar la cuenta de mensajería con sus números y comprobar la app propietaria del token, los dos permisos de WhatsApp, `is_on_biz_app`, `platform_type` y la suscripción de la app. Usar los IDs que devuelva Meta. No copiar el token ni el authorization code a diagnósticos.
2. Comprobar si la autorización sigue dentro de las 24 horas desde el onboarding y si Meta ya aceptó alguna solicitud. Si faltan el código original y un token utilizable, el identificador de la cuenta por sí solo no permite recuperar la credencial. Si la ventana cerró, confirmar con Meta el procedimiento y el impacto antes de desvincular o repetir el alta.
3. La opción dedicada usa v4 de forma predeterminada. Para v5, utilizar su configuración de Facebook Login for Business y seleccionar `META_COEXISTENCE_SIGNUP_VERSION=v5` en el entorno privado. La cuenta de mensajería se valida con Graph en servidor. WAAC y el portafolio son activos distintos.
4. Mantener `META_COEXISTENCE_INITIAL_SYNC=0` hasta validar la importación de ambos tipos de datos. Antes de autorizar un onboarding nuevo para sincronizar, comprobar el webhook firmado de Mensajes y los campos `account_update`, `history`, `smb_app_state_sync` y `smb_message_echoes`. Tras un alta nueva, el mecanismo preparado solicita contactos e historial en ese orden y guarda ambos `request_id` cuando Meta los entrega. Una solicitud incierta requiere conciliación. Un `request_id` confirma aceptación de la solicitud, no la importación.

Meta admite hasta seis meses de chats individuales, sin grupos. Para adjuntos históricos, la disponibilidad de medios es más limitada que la del texto. Mantener abierta la app móvil durante la sincronización y usarla al menos una vez cada 14 días. Meta indica que WhatsApp para Windows y Wear OS no son dispositivos complementarios compatibles. Los envíos desde la app móvil siguen siendo gratuitos según Meta. Los envíos desde Cloud API se rigen por su tarifa vigente y el número en coexistencia tiene un rendimiento fijo de 20 mensajes por segundo.

El código `2593109` indica que el negocio no compartió el historial. El código `131060` indica un mensaje no disponible para el webhook, por ejemplo desde un dispositivo complementario no compatible. En ese caso revisar la app móvil. Para desconectar se sigue el flujo de Meta en la app móvil. No se debe usar Deregister API.

Queda pendiente la aceptación de extremo a extremo con los eventos reales de Meta y la validación del canal corporativo. El alcance local de las pruebas está registrado en Continuidad. El canal de pruebas se conserva.

El acceso adicional está en **Canales → Vincular canal → Conectar mi WhatsApp Business existente**. Lo ve únicamente la cuenta propietaria principal de ES MULTISERVICIOS en su propia sesión. Usa un cupo de WhatsApp y requiere acceso a Bandeja. El canal empieza en modo **Solo atención humana** para que el propietario pueda responder desde Bandeja o desde el celular. Las campañas siguen usando su canal de envío habitual.

## Preparación en Meta y WEB01

1. En **Meta for Developers → aplicación de ZYNKO → WhatsApp → Embedded Signup Builder**, usa una configuración de Facebook Login for Business de Embedded Signup v4 con el producto WhatsApp. La aplicación debe estar autorizada por Meta para Coexistencia y el dominio HTTPS de ZYNKO debe estar permitido para el SDK. La cuenta que complete el asistente debe tener acceso a los activos del portafolio. Confirma que se concedan `whatsapp_business_management` y `whatsapp_business_messaging`.
2. En la configuración externa de WEB01, pon ese identificador en `META_COEXISTENCE_CONFIG_ID`. Conserva `META_APP_ID`, `META_APP_SECRET`, `META_WEBHOOK_VERIFY_TOKEN` o el `META_VERIFY_TOKEN` vigente, y las claves locales de cifrado. Dejar vacía la variable nueva pausa esta opción. Los interruptores anteriores se conservan para sus flujos actuales.
3. En **Meta → WhatsApp → Configuración → Webhook**, verifica que la app use el endpoint HTTPS vigente de ZYNKO (`/provider-webhook.php`) y que tenga `messages`, `account_update`, `history`, `smb_app_state_sync` y `smb_message_echoes` habilitados para WhatsApp Business Account. Conserva todas las suscripciones y callbacks existentes. Si la WABA usa una anulación de callback, verifica que entregue al mismo endpoint. El asistente comprueba la suscripción de esta app a la WABA y la agrega solo si falta. No requiere cambios SQL.

## Autorización y comprobación

1. Ingresa como propietario. Abre el acceso nuevo, elige en Meta **conectar una app de WhatsApp Business existente** y selecciona el número terminado en **6844**. Si aparece un flujo de alta de número nuevo, eliminación o migración, cancélalo.
2. En el celular con WhatsApp Business actualizado, abre el mensaje de la cuenta oficial de Facebook Business. Toca **Conectar → Conectar con la plataforma empresarial → Confirmar** y completa el código o la confirmación que muestre Meta. Termina el asistente en el navegador. La solicitud automática de contactos e historial depende de la habilitación y las comprobaciones indicadas arriba.
3. Comprueba que aparezca **WhatsApp Business · 6844** por separado. El estado **Conectado** exige que Meta confirme el número dentro de la WABA, el permiso de mensajería, el uso simultáneo de la app y Cloud API y la suscripción de ZYNKO al webhook. Si existe un canal con la misma empresa, cuenta de mensajería, Phone Number ID y número verificado, la reautorización actualiza ese canal. Cualquier discrepancia bloquea el cambio. No se solicita otra sincronización inicial al reconectar.
4. Desde otro teléfono, envía un mensaje nuevo al **6844**. Comprueba que aparezca una sola vez en Bandeja bajo el canal nuevo. Responde desde esa misma conversación y confirma que el teléfono remitente lo reciba. Envía también una respuesta desde la app WhatsApp Business y comprueba que siga operativa. Comprueba que el WhatsApp previamente vinculado y Messenger conservan sus estados y que los tres accesos anteriores siguen disponibles.

Si Meta no ofrece Coexistencia, revisa la elegibilidad del número en el asistente y la configuración, permisos y estado de la aplicación en Meta. Si falla la suscripción, conserva el webhook vigente y comprueba su configuración y la WABA antes de reintentar. Si falla un alta local después de que Meta aceptó la suscripción, reabrir el asistente consulta la suscripción existente antes de crearla. Desactivar la configuración local pausa nuevos intentos sin desconectar la app móvil ni la WABA.

## Validación local

En PHP y MySQL aislados, con Graph simulado, se verificaron los permisos del propietario, el rechazo de otro administrador y otra empresa, CSRF, la creación independiente con credencial cifrada y vigencia, los canales existentes sin cambios, el webhook firmado con deduplicación y la respuesta saliente en el mismo hilo de Bandeja. Sin confirmación de la app móvil o de la suscripción, el alta queda rechazada. La prueba reproducible `php tests/meta-coexistence-smoke.php` cubre el contrato de Graph sin usar credenciales reales.

La autorización del número, la entrega real bidireccional en WEB01 y la comprobación del teléfono siguen pendientes.

[Guía oficial de Coexistencia de Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-business-app-users) · [Versiones de Embedded Signup](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/versions)
