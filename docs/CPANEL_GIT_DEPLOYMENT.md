# ZYNKO 2.31.199 · Publicación manual en cPanel

## Procedimiento vigente del propietario

Codex desarrolla y valida exclusivamente en Laragon. El propietario conserva las cuatro acciones. Antes de la primera actualización de Staging, consultar una sola vez el [cierre pendiente de 8acdcde](#cierre-de-8acdcde-por-el-propietario). Los procedimientos de versiones anteriores se mantienen como referencia histórica.

1. **Commit.** El propietario revisa el inventario acumulado y confirma la entrega local, incluidas las altas previstas. Una versión comercial admite varios commits. Verificar que estén incluidos `public/assets/js/zynko-tooltip.js`, `tests/premium-controls.mjs` y las nuevas dependencias PHP del publicador. Excluir evidencias y archivos privados.
2. **Push origin.** El propietario sube los commits aprobados de main y conserva el SHA completo de la punta enviada. El push por sí solo no activa WEB01.
3. **Update from Remote.** En cPanel → Git Version Control → ZYNKO → Pull or Deploy, el propietario actualiza el checkout separado del sitio. Confirmar en la pantalla que HEAD es el SHA aprobado. Si difiere, detenerse.
4. **Deploy HEAD Commit.** Pulsar una vez y esperar el resultado de cPanel. Verificar que Last Deployed SHA coincida con el SHA aprobado. Si la tarea falla o continúa en curso, conservar la salida y el ID. No volver a pulsar para averiguar qué ocurrió.

No se requiere una autorización por consola, un token de estados, una firma SSH de entrega, un coordinador de GitHub ni tareas nuevas de Cron. El inventario opcional de `ops/release.py` solo lee el árbol local. No forma parte del procedimiento. La autorización del propietario se ejerce en cPanel con acceso restringido a su cuenta. La firma del buzón acredita la solicitud del lanzador y su resultado dentro de esa cuenta. No certifica por separado la identidad humana del operador.

## Automatización interna tras Deploy HEAD Commit

- El archivo `.cpanel.yml` llama al lanzador con `--submit`. El lanzador espera al ejecutor de systemd. El buzón genera un ID aleatorio y firma operación, SHA, ID, hora y una huella de la revisión activa, el manifiesto y la política. Conserva la ventana de admisión de 60 segundos y el bloqueo de solicitudes concurrentes. El ejecutor vuelve a comprobar el contexto. Los recibos anteriores siguen disponibles para consulta.
- Se comprueban el repositorio de ZYNKO, main sincronizada con la referencia local origin/main, limpieza, ascendencia, versión, eliminaciones, handlers, Composer, entorno, esquema, cifrado, contrato de escritores y servicios. La verificación de supervisor se realiza en el propio servicio de publicación. El propietario no tiene que presentar previamente un recibo verify. Un supervisor inválido o un WebSocket detenido impiden abrir la ventana ordinaria.
- El ejecutor prepara el candidato, bloquea escritores, comprueba el mantenimiento, identifica y detiene el proceso supervisado, drena y verifica los respaldos privados. Si hay pasos permitidos, revalida el plan antes del DDL. Comprueba el contexto antes de activar, verifica los archivos, el preflight, el nuevo proceso, el protocolo interno y WSS. Tras reabrir verifica HTTPS, el inventario de Bandeja y los bytes canónicos y versionados del delta.
- La confirmación requiere que el activo corresponda al SHA solicitado y que no haya rescate pendiente. El lanzador compara el ID de la solicitud con el del recibo, registra el resultado y propaga la salida a cPanel. La versión comercial procede de `docs/CHANGELOG.json`. El SHA candidato, el SHA anterior, el ID, los eventos, la fecha UTC y el activo final se conservan en el registro privado. La repetición del SHA activo comprueba el contenido sin volver a publicarlo.
- **Salida 0** indica confirmación del lanzador. **Salida 1** indica rechazo o fallo. **Salida 75** indica que el resultado no está confirmado, por ejemplo por una interrupción. Si falta la confirmación, el panel contradice el resultado o la recuperación sigue pendiente, conciliar el último intento con el diagnóstico de lectura. Un recibo verify no acredita un despliegue. Dejar actuar al rescate existente. Proteger los datos posteriores al respaldo, los persistentes y la configuración externa.

## Configuración inicial y excepciones

Para actualizar desde 8acdcde, se conserva la instalación actual del publicador, el checkout de cPanel, el sitio separado, la cuenta, el PHP de EasyApache, el temporizador, el Cron de rescate y la clave del buzón. No se necesita instalar un agente ni cambiar las unidades. La prueba de integración de cPanel real queda en manos del propietario. El manifiesto de esta versión no tiene pendientes y el esquema solo actualiza la versión inicial. Conservar `drain_seconds=130` y `allow_additive=false`.

**Única preparación excepcional, cuando corresponda.** Antes de actualizar el checkout, conciliar el último intento con el bloque de lectura inferior. Verificar que el origen configurado corresponda al repositorio esmultiservicios/zynko en GitHub por HTTPS o SSH. Si se instaló por otra vía la propuesta anterior, suspender la admisión externa, conciliar cualquier solicitud o rescate y conservar los registros antes de retirar su programación y su permiso de estados. Una orden privada pendiente o el modo anterior activado bloquean la nueva admisión. La implementación local anterior nunca se activó en WEB01 desde este chat.

Para futuras migraciones aditivas automáticas, el propietario puede autorizar una sola vez un ámbito reducido. Conservar una copia privada verificada de `$HOME/credentials/zynko/deploy.json` y su propietario y permisos 0600. Incorporar `cpanel_additive` booleano verdadero, `additive_tables` con la lista cerrada de tablas revisadas y `additive_max_bytes` entero positivo por tabla según el ensayo de carga. Sin estas condiciones el publicador rechaza los pendientes antes del mantenimiento. Los permisos anteriores de la propuesta externa no habilitan DDL. Para deshabilitarlo, fuera de una ventana en curso, restaurar la política anterior o poner `cpanel_additive` en falso. La entrega actual no necesita esta habilitación.

El manifiesto aprobado en el SHA concreto y los límites privados se aplican conjuntamente. Únicamente se admiten columnas anulables tipadas e índices no únicos sobre InnoDB en MariaDB 10.11 desde 10.11.20 dentro de esa serie. El tamaño estimado no garantiza la duración. La activación de cada entrega autorizada ejecuta solo los pendientes. Los cambios destructivos, las incompatibilidades, la alteración de bloques manuales, las bajas de código y los cambios operativos de riesgo requieren revisión y autorización específica. Conservar el plan privado por ambos SHA para eliminaciones. No desactivar controles para resolver un rechazo.

### Contrato de migraciones

El formato 2 mantiene todos los bloques anteriores de `database/upgrade-omnichannel.sql`. Registrar cada nueva definición en `database/deployment-migrations.json` con `id`, `version`, `operation`, `table`, `name`, `column_type` o `columns`, `depends` cuando corresponda y `digest` calculado por `ZynkoDeploymentMigrations::definition()`. Añadir al SQL consolidado exactamente el campo generado `sql` y al esquema completo el campo `ddl` seguido de punto y coma y LF. Actualizar las huellas normalizadas. El orden de dependencias y los pasos existentes son inmutables. No editar el historial para introducir una operación manual.

Sin pendientes se omite el ejecutor SQL de migraciones. Continúan la lectura de salud, la verificación de estructura y el registro de versión. Antes de DDL se vuelve a verificar el respaldo y se repite la planificación. El bloqueo de MariaDB serializa los pasos, el registro `deploy.migration.<id>` fija su huella y los eventos privados vinculan versión, SHA, fase y hora. Un paso aplicado sin asiento solo se concilia si coincide su definición completa. Un asiento divergente, una dependencia inválida, DDL destructivo, tablas fuera del ámbito o límites excedidos detienen la ejecución. La revisión excepcional no permite inyectar SQL libre.

MariaDB puede [confirmar implícitamente el DDL](https://mariadb.com/docs/server/reference/sql-statements/transactions/sql-statements-that-cause-an-implicit-commit). Ante un fallo se conserva lo aditivo compatible y se verifica el código anterior. Una restauración de datos requiere preservar y conciliar primero toda escritura posterior. La ventana debe ensayarse en la misma serie de MariaDB, con el tamaño realista y la reversión del código confirmada.

## English · Owner procedure

Codex works and validates locally only. The owner performs **Commit → Push origin → Update from Remote → Deploy HEAD Commit** manually. Review all intended new files before committing. Compare the full pushed SHA with cPanel HEAD before pressing Deploy once. A push alone does not publish. No recurring command, external release coordinator, new Cron job, GitHub status token or manual migration SQL is required for ordinary releases.

Deploy starts the existing launcher, signed mailbox and systemd worker. They bind the candidate to the active SHA, manifest and private policy, check the supervisor, run preflight, drain writers, verify backups, process approved pending migrations, activate and verify services, WSS, HTTPS and the active revision. The launcher reports the signed result to cPanel. Compare Last Deployed SHA with the approved revision. Exit 0 means confirmed, 1 means rejection or failure and 75 means unconfirmed. Preserve the original ID and let recovery finish. Never resubmit to establish the outcome.

**One-time setup.** Before replacing Staging, use the read-only block below to close the previous attempt. Keep the existing checkout, services, mailbox key, 130-second drain and `allow_additive=false`. Retire any externally installed coordinator only after reconciling outstanding work. This release declares zero steps. For future automatic additive migrations, separately approve and back up the private policy, enable `cpanel_additive`, set `additive_tables` to the reviewed list and set a tested positive `additive_max_bytes` per table. Restore the prior policy outside a deployment window to revoke this permission. Only authorized nullable columns and non-unique indexes are eligible. MariaDB DDL may commit implicitly. Preserve compatible additions and reconcile later writes before any data restoration. Destructive operations, file removals and risky infrastructure changes require specific approval.

Production acceptance still requires two consecutive legitimate releases by the owner. Local tests, an unchanged SHA and a supervisor-only receipt do not count.

## Cierre de 8acdcde por el propietario

En Terminal de cPanel, cuenta de la aplicación, antes de actualizar el checkout. Este bloque consulta el intento más reciente, el activo, la unidad y los dos extremos WebSocket. Usa el SHA ya leído en cPanel. Si el panel o Staging cambió, detenerse y conciliar el intento anterior sin desplegar. Se exige que ya existan los archivos de bloqueo y supervisión. El resultado esperado termina en `OK cierre técnico`. Solo compartir las líneas saneadas, sin archivos privados.

```bash
(
set -eu
cd "$HOME/repositories/zynko"
sha=8acdcde4d8ccdd9ae4c0b2c5e0961a61bf9e1c69
php=/opt/cpanel/ea-php85/root/usr/bin/php
live="$HOME/public_html/zynkocloud.app"
test "$(git rev-parse HEAD)" = "$sha"
printf '%s\n' "$sha" | "$php" ops/web01-verify.php --receipt
test -f "$live/storage/websocket.systemd"
test -f "$live/storage/websocket.supervised"
test -f "$live/storage/websocket.control.lock"
systemctl is-active --quiet zynko-websocket.service
if ! bash "$live/bin/manage-websocket.sh" status >/dev/null 2>&1; then echo 'Supervisor sin confirmar'; exit 1; fi
echo 'OK supervisor e identidad local'
"$php" "$live/bin/websocket-probe.php"
"$php" -d display_errors=0 -r '
require "app/Support/Environment.php";
require "app/Support/WebSocketProbe.php";
$env=parse_ini_file(zynkoEnvFile(getcwd()),false,INI_SCANNER_RAW);
if(!is_array($env)||empty($env["APP_KEY"]))exit(2);
$r=ZynkoWebSocketProbe::check("wss://zynkocloud.app/ws",$env["APP_KEY"]);
if(($r["state"]??"")!=="authenticated"){echo "WSS sin confirmar\n";exit(1);}
echo "OK WSS autenticado\n";'
echo 'OK cierre técnico'
)
```

Este bloque no solicita verify ni deploy. El éxito de deploy acredita las verificaciones realizadas por el ejecutor de aquella ventana. La identidad y WSS consultadas ahora corresponden al instante del diagnóstico. Un fallo de visibilidad desde la terminal obliga a conservar el resultado pendiente. La aceptación funcional del propietario se registra aparte.

## WEB01 · Estado al 17 de diciembre de 2026

**Publicación registrada por cPanel, recursos Premium comprobados y cierre técnico pendiente.** GitHub main, HEAD local, origin/main y los campos HEAD y Last Deployed SHA de cPanel coinciden en [8acdcde4d8ccdd9ae4c0b2c5e0961a61bf9e1c69](https://github.com/esmultiservicios/zynko/commit/8acdcde4d8ccdd9ae4c0b2c5e0961a61bf9e1c69). El panel mostró el 17 de diciembre a las 12:51:46 p. m., sin zona indicada. Las ocho rutas estáticas modificadas y los doce recursos versionados de Bandeja coincidieron por HTTPS con Git. La discrepancia anterior ya no se observa en esa muestra. Esos mismos bytes existen en b2d7c55. La comprobación privada sigue siendo necesaria.

## Referencias históricas y recuperación

Las instrucciones siguientes documentan revisiones y operaciones excepcionales. Para la publicación ordinaria se aplica exclusivamente el [procedimiento vigente](#procedimiento-vigente-del-propietario). / The following sections cover historical releases and exceptional recovery. Use the owner procedure above for routine releases.

## WEB01 · Recuperación desde 8cdf432 · Incidencia abierta

El propietario informó activo `8cdf4327972cf854457cbdd9b0e466a6f87936e9` y rechazado `b2d7c5559df89f5b5929355e26b1d4134822103a`. La lectura HTTPS del 17 de diciembre de 2026 confirmó que los ocho CSS y JS del delta coincidían con el primero. El SHA del sitio se acredita con el registro privado y el recibo firmado. Sigue pendiente obtener el resultado del supervisor real.

Para este origen, el delta acumulado conserva el SQL, el manifiesto, las dependencias, las unidades y el temporizador. No requiere plan de eliminación, reinstalar systemd, modificar Cron, renovar credenciales ni aplicar los pasos históricos de actualización desde v2.31.197. Se mantienen el mantenimiento y el ciclo de parada y arranque del WebSocket supervisado que realiza el ejecutor durante la publicación normal.

### Una sola secuencia para el propietario

1. Antes de cambiar Staging, confirmar en cPanel que terminó el intento anterior y que no hay rescate en curso. Conservar los registros. Tras aprobar, confirmar en Git y subir el **nuevo** commit, usar **Git Version Control → ZYNKO → Update from Remote**. Abrir Terminal con la cuenta de la aplicación. El script nuevo está en el checkout, fuera del sitio publicado.
2. Ejecutar este bloque una sola vez. El argumento es el **activo esperado**. El candidato se obtiene de HEAD.

```bash
cd "$HOME/repositories/zynko" &&
  /opt/cpanel/ea-php85/root/usr/bin/php ops/web01-verify.php 8cdf4327972cf854457cbdd9b0e466a6f87936e9
```

3. El asistente valida la rama, la limpieza, el origen y la ascendencia. Solicita `--check-supervisor` mediante el buzón firmado y el temporizador existentes. El servicio real comprueba el candidato, los handlers, el entorno, el contrato de escritores, el esquema, el estado del daemon, la base, HTTPS y WSS. Esta comprobación crea un registro privado de tipo `verify`. No activa el candidato ni reinicia servicios. Si falla o el HEAD mostrado difiere del aprobado, detenerse.
4. Cuando lo indique el asistente, dejar abierta la terminal y pulsar **Deploy HEAD Commit** una vez en otra pestaña. Esperar el resultado final. Pegar en la terminal el **Last Deployed SHA** completo que muestra cPanel para contrastarlo. Enter sin valor deja ese cotejo pendiente.
5. El asistente lee únicamente el nuevo registro completo de `$HOME/credentials/zynko/releases/launcher.jsonl`, exige un solo intento con el SHA esperado y extrae automáticamente `id`, `sha` y `exit`. El registro localiza el recibo. El comando existente `--status` comprueba su firma, operación, resultado, PHP activo, ausencia de rescate y coincidencia de SHA. El valor de la pantalla de cPanel es independiente del SHA obtenido del lanzador. El ID de `verify` nunca acredita una publicación.
6. Si se cerró Terminal o se pulsó Enter antes de finalizar, volver a ejecutar el mismo bloque sustituyendo el argumento hexadecimal por `--receipt`. Consulta solo el último intento registrado para cotejarlo con HEAD y exige que coincida. No vuelve a solicitar el despliegue. Corroborar hora, ID y **Last Deployed SHA** en cPanel. Si el último intento carece de ID, hay ambigüedad o cambió Staging, revisar el registro privado. No buscar un recibo exitoso anterior.

### Rechazo y rescate

| Resultado | Siguiente acción |
| --- | --- |
| `unit-query`, `unit-state` | El operador de WEB01 debe comprobar visibilidad de systemd y MainPID desde la unidad de publicación. |
| `main-pid`, `unit-cgroup`, `process-changed`, procesos múltiples | Cotejar propietario, MainPID, grupo de control y ruta del servidor con la unidad. Conservar el proceso existente. Autorizar por separado cualquier intervención sobre servicios. |
| `php-executable`, `exe-unreadable`, `refresh-unverified` | Revisar visibilidad de procfs, PHP de EasyApache y el descriptor del supervisor. Mantener el bloqueo. |
| `runtime:refresh` | El binario anterior quedó retirado de la ruta fijada. El drenaje exige identidad, descriptor de la unidad y handshake verificados. El nuevo arranque exige el ejecutable vigente. |
| Salida 1 o 75, falta de recibo o discrepancia de SHA | Conservar ID, hora y diagnóstico saneado. Un rechazo previo a mantenimiento conserva el sitio. Si existe rescate, dejar actuar al ejecutor. Tras reabrir, una verificación fallida queda pendiente y se reintenta al cabo de un minuto. No borrar marcadores ni restaurar la base por un error del supervisor. |

Si cPanel continúa ocupado o sus datos contradicen el recibo, el administrador debe correlacionar `~/.cpanel/logs/vc_TIMESTAMP_git_deploy.log`, `~/.cpanel/logs/user_task_runner.log`, el diario de `zynko-release.service` y el evento privado `websocket` de la ventana. No editar metadatos de cPanel. Consultar la [guía de diagnóstico de Git de cPanel](https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-advanced-configuration-and-troubleshooting/). El motivo histórico preciso del rechazo sigue sin confirmar.

**Cierre.** Exigir salida 0 del lanzador y del recibo firmado de tipo deploy, igualdad de HEAD, activo y Last Deployed SHA, verificación HTTPS del delta y WSS, y aceptación del propietario. Si el activo no corresponde al origen esperado, detener esta secuencia y recalcular el delta.

### Migraciones y automatización

El planificador contrasta los hashes de `database/deployment-migrations.json`, `schema.sql` y `upgrade-omnichannel.sql`, los registros de ejecución y las estructuras exigidas, incluidas las bandejas guardadas. El manifiesto actual tiene `steps: []`. El ejecutor contempla columnas anulables e índices no únicos autorizados sobre MariaDB 10.11.20 o posterior de la serie 10.11. El perfil WEB01 requiere `allow_additive=false` y 130 segundos de drenaje. Las migraciones automáticas permanecen deshabilitadas en ese perfil. Si faltan estructuras históricas, el preflight detiene el proceso. No habilitar DDL para corregir un fallo de supervisor.

**English.** After approval and push of the corrected commit, update ZYNKO staging from Remote. Run the single block above with the expected active SHA. Compare the printed HEAD with the approved revision. The signed supervisor check uses the actual service without deploying. At the prompt, use Deploy HEAD Commit once in another tab. Wait for completion and paste the full Last Deployed SHA for independent comparison. The helper automatically extracts the new request ID and SHA, then verifies the signed deployment receipt. To resume after losing the terminal, replace the hash argument with `--receipt` and cross-check the latest logged attempt. Keep the incident open until the launcher, signed result, active SHA, cPanel, HTTPS, WSS and owner acceptance agree. No schema changes or systemd reinstall are required for this delta. Automated migrations remain disabled under the current policy.

## Actualización a v2.31.198 desde v2.31.197

1. Preparar el candidato separado con las dependencias bloqueadas y verificar respaldo, configuración privada y claves. Pausar escritores mediante el procedimiento vigente.
2. Sobre la base respaldada, aplicar el bloque final desde `-- v2.31.198 followup commercial context` en `database/upgrade-omnichannel.sql`. Añade una columna JSON nullable a `conversation_followups` mediante una comprobación de `information_schema`. Verificar `SHOW COLUMNS FROM conversation_followups LIKE 'commercial_context';`. Después, aplicar el bloque desde `-- v2.31.198 Threads public interactions.` hasta `-- End Threads public interactions.`. Aplicar a continuación el bloque `-- v2.31.198 API integration identity.` hasta el bloque `Authenticated integration events`. El bloque de identidad agrega una columna nullable y un índice compuesto a `api_keys`, sin reescribir el historial de mensajes. Verificar `SHOW COLUMNS FROM api_keys LIKE 'integration_id';` y `SHOW INDEX FROM api_keys WHERE Key_name='idx_api_keys_integration';`. Aplicar también el bloque final `Authenticated integration events`. Los bloques admiten reejecución y el preflight verifica sus estructuras.
3. Ejecutar el preflight del candidato, activar y verificar el procedimiento habitual con acceso restringido. Mantener una sola tarea `bin/inbox-followups.php` por minuto. Las respuestas institucionales existentes se conservan. Al revertir código, mantener la columna aditiva y preservar las escrituras posteriores.
4. Para correo de seguimientos, usar Correo y notificaciones con un remitente SMTP o Graph configurado, notificaciones de mensaje habilitadas y correo verificado del agente. Para WhatsApp, usar un canal oficial conectado y la autorización privada vigente del responsable con número verificado y plantilla aprobada sin variables. Cliente 360° muestra y guarda el remitente permitido por esa autorización. Los permisos del servidor, el remitente y el destinatario se comprueban al despachar. Las autorizaciones privadas y las banderas del consumidor se administran como en [Bandeja v2.31.196](BANDEJA-196.md).
5. Para Threads, registrar las URLs de la guía, configurar la credencial de aplicación fuera del DocumentRoot y agregar una sola tarea de sincronización. Validar la cuenta de prueba antes de solicitar acceso avanzado. [Threads en ZYNKO](THREADS-198.md).
6. Revisar la prueba de conexión al guardar. Si falta vincular un dispositivo QR, utilizar la acción de vinculación. Si Telegram tiene otro webhook, revisar la configuración con su responsable. ZYNKO solo instala su webhook mediante confirmación explícita y evita reemplazar una URL distinta. Después de validar, comprobar entrada y salida de un mensaje autorizado.

### Rotación y sonda de integración API

Con el acceso del candidato aún restringido, verificar por HTTPS `v1/health`, `v1/channels` y el historial de un canal con una credencial vigente autorizada. Comparar el tenant, la integración y el canal esperados. Ensayar rotación y reintentos con credenciales sintéticas en QA. La corrección de API usa el Cron y los servicios existentes. Si se revierte el código a una revisión que aún usa el ID de clave para deduplicar, mantener pausados los escritores externos de las integraciones que rotaron en 2.31.198 hasta restaurar código compatible y conciliar los pendientes. Conservar la columna y los acuses. [Contrato de recuperación](CONTRATO_INTEGRACION_APLICACIONES.md).

### Eventos salientes autenticados sobre v2.31.198

Con el candidato separado, respalda la base y aplica únicamente el bloque `Authenticated integration events` si el resto del SQL de v2.31.198 ya está aplicado. El preflight valida el nuevo esquema y su índice único de eventos. La ejecución normal del Cron existente de `bin/service-monitor.php` proyecta y entrega eventos. Los modos `--functional-only` y `--coexistence-only` solo ejecutan sus comprobaciones o su cola específica.

Para revisar un webhook autorizado sin recuperar cuerpos ni credenciales, consulta sus registros de `outgoing_webhook_deliveries` a través de `outgoing_webhook_bindings` y filtra por `tenant_id` y `webhook_id`. Los campos operativos son `event_id`, `state`, `attempts`, `available_at`, `last_http`, `last_result` y `finished_at`. Para revertir código, conserva las tablas aditivas y pausa las suscripciones antes de retirar el consumidor. Mantén los pendientes identificados para reconciliarlos con el proveedor de cada aplicación. [Contrato de eventos](CONTRATO_INTEGRACION_APLICACIONES.md#eventos-salientes-autenticados).

### Cierre de Fase 1 · Email API, Ayuda y fuentes aprobadas

1. Prepare el candidato con composer.lock, mantenga el archivo de entorno y las claves privadas y respalde base y archivos persistentes. Con escritores pausados, aplique los bloques pendientes de database/upgrade-omnichannel.sql. Si el resto de v2.31.198 ya está aplicado, la sección adicional comienza en «Email API queue and immutable templates».
2. Ejecute php bin/security-preflight.php en el candidato contra la base actualizada. Debe identificar Email API con cola, plantillas y eventos disponibles. Use el CLI de PHP del servidor. Conserve el bin/service-monitor.php normal ya programado.
3. Active el candidato mediante el procedimiento vigente. Fuera de mantenimiento y con el entorno correcto, ejecute php bin/nivo-documentation-sync.php --apply UUID_EMPRESA para cada empresa expresamente autorizada. Compruebe en NIVO IA → Conocimiento las guías de la empresa. Una segunda ejecución con contenido idéntico devuelve cero altas y cero cambios. La sincronización conserva las decisiones editoriales y se ejecuta al publicar cambios de guías, sin Cron.
4. Verifique Ayuda pública y administrativa en ES/EN, Salud del sistema y la ayuda contextual de Email API. Use un vínculo controlado para consultar identidades, historial y estado sin enviar correos. La aceptación real con SMTP/Graph, Meta y cada receptor requiere autorización por separado.
5. Para revertir, mantenga el respaldo, los acuses y el historial aditivo. Pause los escritores y consumidores afectados y restaure el punto compatible siguiendo la recuperación establecida. Concilie los pendientes antes de volver a procesar.

[Contrato común](CONTRATO_INTEGRACION_APLICACIONES.md) · [Email API](CONTRATO_EMAIL_API.md).

### Instagram

La implementación existente usa Facebook Graph para Instagram Messaging y el ID del activo registrado. Los formularios identifican ese activo como Instagram Account ID y mantienen el token cifrado, el webhook y los flujos de Meta existentes. Leer la identidad del activo no acredita por sí solo permisos de mensajería ni recepción de eventos. Confirmar la suscripción y realizar una prueba de entrada y salida con la cuenta autorizada. La API con Instagram Login usa otro host y permisos distintos. [Changelog oficial de Meta](https://developers.facebook.com/docs/instagram/platform/instagram-api/changelog/).



### Continuidad de NIVO

El motor reconoce turnos sociales independientes antes de consultar conocimiento. Una confirmación breve puede quedar sin respuesta. Si acaba de intervenir una persona, la cortesía posterior puede cerrar el intercambio sin que NIVO se reincorpore al hilo. Las consultas mixtas siguen usando el contexto de conversación. Instagram aplica la pausa configurada cuando se comprueba un eco externo; los ecos de envíos registrados en ZYNKO se deduplican antes de aplicar la pausa. La verificación posterior puede realizarse con un saludo, una despedida tras intervención humana y una consulta que retome el tema previo.

### Perfiles y Threads

La actualización de perfil de Bandeja usa el token de la Página y el identificador del contacto para ese canal. Instagram admite nombre, usuario y foto cuando Meta autoriza la consulta. Messenger expone el nombre y la foto por PSID. La API de perfiles de Messenger no documenta el usuario de Instagram para ese identificador. Una consulta denegada conserva el nombre local. [Perfiles de Instagram](https://developers.facebook.com/documentation/business-messaging/instagram-messaging/features/user-profile) · [Perfiles de Messenger](https://developers.facebook.com/documentation/business-messaging/messenger-platform/identity/user-profile).

Threads administra publicaciones, respuestas y menciones públicas. La vinculación y la operación se describen en [Threads en ZYNKO](THREADS-198.md).


## Actualización a v2.31.197 desde v2.31.196

1. Preparar un candidato separado y verificar sus dependencias, la configuración externa y los respaldos. Ejecutar el preflight habitual con el PHP CLI de la cuenta.
2. Usar el procedimiento de publicación y reversión de esta guía. La actualización desde v2.31.196 no requiere delta SQL. Conservar el consumidor de seguimientos configurado en v2.31.196, con una sola entrada por minuto.
3. Verificar con una cuenta autorizada la biblioteca existente, la inserción manual mediante slash, la grabación con revisión antes del envío y la apertura de un aviso interno en su hilo. Las diez respuestas institucionales existentes se administran desde la biblioteca.


## 2.31.196 · Bandeja / Inbox

Desde 2.31.195 se requiere el bloque manual de seguimiento antes del preflight del candidato, una tarea CLI y revisión de la precarga. [Procedimiento completo](BANDEJA-196.md). From 2.31.195, apply the manual follow-up block before candidate checks. Schedule the worker once and review the institutional seed before use.

## 2.31.190 · Publicación / Release

1. Desde 2.31.189 conserva el esquema, PHP 8.5.13 con PHP-FPM, monitor, WSS, contrato de escritores, drenaje y allow_additive=false. Sin DDL ni tareas nuevas. El manifiesto debe incluir app/Support/InboxRecovery.php, bin/inbox-recover-clock.php, public/assets/js/emoji-picker.js, public/assets/css/emoji-picker.css y ambos directorios vendor de emojis con sus licencias. Valida el candidato con la regresión de Bandeja y mantenimiento indicada abajo.
2. Tras autorizar el candidato, en cPanel → Git Version Control → ZYNKO → Update from Remote, revisa HEAD y pulsa Deploy HEAD Commit. Comprueba respaldo, preflight, sonda firmada HTTPS de lectura de mensajes, WSS, resultado final y SHA. El rescate automático de código se mantiene. Si falla, comprueba su resultado antes de reintentar. No reviertas datos posteriores.
3. Comprueba la versión, el selector y un eco autorizado en la Bandeja. Correlaciona Salud del webhook y la entrega real. No cambies Meta ni inicies sincronizaciones. Solo entonces utiliza la [conciliación selectiva](BANDEJA-TRAZABILIDAD.md) si corresponde.

**English.** Publish the full reviewed candidate including both local emoji datasets, glyphs and licenses. No new migrations or services. Use the existing two cPanel actions, check signed HTTPS health, WSS and deployed SHA, then check one authorized echo. Keep code recovery separate from data reconciliation.

# ZYNKO · Git Deployment correcto en cPanel

## 2.31.189 · Publicación de Bandeja y Coexistence

Conserva PHP 8.5.13, el respaldo privado, el esquema vigente de v2.31.188 y `allow_additive=false`. El candidato no agrega DDL. Ejecuta la regresión autenticada de Bandeja y `tests/maintenance-http.py` con Apache de Laragon antes de autorizar la publicación. El ejecutor conserva el preflight y la sonda firmada de lectura de Bandeja. Usa **Update from Remote → Deploy HEAD Commit** y confirma el SHA y el resultado de la publicación.

Comprueba un entrante, una respuesta citada y un mensaje saliente desde WhatsApp Business con una cuenta de prueba autorizada. Verifica destino, origen, hora de la empresa y deduplicación. Si el eco anterior sigue sin aparecer, usa la [consulta de diagnóstico](BANDEJA-TRAZABILIDAD.md#diagnóstico-de-solo-lectura) antes de plantear cualquier recuperación de datos.

**English.** No schema delta is required from v2.31.188. Keep the current PHP runtime, verified backup and signed Inbox health check. Run the authenticated Inbox and Apache maintenance regressions before publishing. After cPanel confirms the SHA, verify an incoming WhatsApp message, a quoted reply and an outbound Business App echo with an authorized test account.

## 2.31.188 · Aceptación de Bandeja / Inbox release checks

1. Ensaya la instalación limpia y las actualizaciones desde los esquemas soportados con un servidor de base de datos aislado en loopback y PHP 8.5.13. Ejecuta `python tests/inbox-http.py --php RUTA_PHP --mysql RUTA_CLIENTE_SQL --port PUERTO_QA --edge RUTA_EDGE`. Usa Python 3.10+ y Node.js 22+ para el recorrido en Edge. Repite con MySQL y MariaDB y agrega `--baseline SHA` para cada origen de actualización. El usuario temporal de base de datos necesita permisos para crear, usar y retirar la base de prueba generada. Si hacen falta, pasa `ZYNKO_TEST_DB_USER` y `ZYNKO_TEST_DB_PASS` por el entorno del proceso. Conserva la salida. El ensayo comprueba HTML autenticado, lectura de hilos, citas, acciones, aislamiento, envío interno y recepción firmada, además de escritorio, tableta y móvil oscuro con Edge. Usa `--evidence DIRECTORIO_QA` para guardar capturas fuera del checkout.
2. En el sitio a actualizar, confirma el respaldo privado y el bloque **Inbox message trace v1** de la [guía de Bandeja](BANDEJA-TRAZABILIDAD.md). Una base con ese bloque aplicado conserva su esquema para v2.31.188. No recrees las tablas. Mantén `allow_additive=false`.
3. Usa **Update from Remote → Deploy HEAD Commit**. El ejecutor comprueba las estructuras y ejecuta la consulta del candidato antes del mantenimiento. Tras publicar, `release-health.php` repite una lectura real por HTTPS con firma del ejecutor. `message-read` confirma un mensaje persistido. `schema-only` solo admite una Bandeja vacía sin mensajes visibles. Una respuesta HTTP 200 sin el resultado de la sonda no autoriza la publicación.
4. Si falla el preflight, la versión activa sigue sirviendo. Si falla la comprobación posterior, verifica el resultado del rescate del mismo trabajo. El orquestador recupera los archivos y la versión anterior y verifica su disponibilidad. Conserva las escrituras posteriores y el delta aditivo existente. Evita restaurar la base completa para corregir un fallo de código.
5. Con una cuenta autorizada, abre un hilo con mensajes y confirma editor, Cliente 360°, Avisos, sonido, trazabilidad y el cambio a otro hilo. Registra la aceptación funcional. Si aparece una regresión que la sonda de lectura no detectó, usa el procedimiento de reversión de la [guía operativa](WEB01-ZYNKO-2.31.171.md).

**English.** Run the authenticated regression on isolated MySQL and MariaDB with PHP 8.5.13, using Edge to test desktop, tablet and dark mobile. Check the private backup and the existing Inbox trace delta before using the two cPanel actions. The publisher runs the candidate query before maintenance and performs an authenticated HTTPS read after copying the release. A failed post-publication check invokes recovery of the previous code while preserving later writes. Finish acceptance with an authorized operator and a populated Inbox.

## 2.31.176 · Clasificación y progreso / Classification and progress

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
### Clientes y NIVO Web Chat Universal

Con el candidato separado y las escrituras pausadas, aplique el SQL oficial `database/upgrade-omnichannel.sql`. Incluye los dos bloques finales **NIVO Web Chat Universal** y **Cliente 360 y agenda comercial**. Son cambios manuales verificados por el manifiesto. Conserve el Cron existente de `bin/inbox-followups.php` cada minuto. Tras el preflight del candidato, compruebe directorio, ficha, agenda y un aviso interno. La prueba de correo o WhatsApp requiere destinos autorizados separados del prospecto. [Operación de Clientes ES/EN](CLIENTES_COMERCIAL.md).

### Verificación en dos pasos por WhatsApp

Aplique el bloque **Account authentication by WhatsApp** del mismo SQL y confirme el preflight. Conserve el Cron vigente de Service Monitor. El 2FA por WhatsApp se habilita por empresa y roles desde la configuración externa. Verifique TOTP y los códigos de recuperación al activar el candidato. La aceptación de WhatsApp requiere una línea Cloud API autorizada y comprobar una entrega con su plantilla Authentication aprobada. [Configuración y operación ES/EN](SEGURIDAD_2FA.md).
# Editor de Bandeja y verificación de recursos · Inbox composer asset verification

El candidato debe incluir las vistas PHP, los scripts y ambos estilos comunes y específicos del editor. La página autenticada carga este conjunto con un solo parámetro `v` calculado sobre su contenido. Este valor cambia aunque el servidor conserve las fechas de los archivos.

1. En el candidato separado, ejecutar `php bin/security-preflight.php`. Confirmar que la revisión aprobada contiene los cambios del editor y que los siete recursos de `InboxAssets::PATHS` existen.
2. En cPanel, ejecutar **Update from Remote** y comprobar el SHA de Staging. Ejecutar **Deploy HEAD Commit** y revisar el estado final del orquestador. La sonda HTTPS firmada debe devolver el identificador del conjunto instalado y el orquestador compara por HTTPS los bytes de cada recurso con el archivo publicado. Una respuesta distinta impide que la publicación quede marcada como aprobada.
3. Si hay discrepancia, revisar el SHA desplegado, el DocumentRoot y los alias, los bytes en disco, el caché del dominio y la revalidación de OPcache del proceso PHP web. Si la configuración de WEB01 no revalida PHP, recargar el pool correspondiente con el procedimiento del operador. Una recarga del navegador por sí sola no instala archivos faltantes.
4. Con un usuario autorizado comprobar que la página de Bandeja carga las siete referencias con el mismo `v`, que muestra filas compactas y que los descartes se conservan al reabrir la conversación. Este ajuste no agrega un delta SQL. Mantener el procedimiento acumulado de la versión y el Cron de Service Monitor.

The review candidate includes the editor PHP views, scripts and styles. The authenticated page uses a single content-derived `v` value. Run preflight, confirm the approved staging SHA, then use **Update from Remote → Deploy HEAD Commit**. The signed release probe verifies the installed asset set and the deployer compares each public HTTPS response with the installed bytes. If they differ, check the deployed SHA, document root and aliases, disk contents, intermediary caches and the web PHP pool's OPcache revalidation. Finish with an authorized Inbox check of the shared version token, compact rows and draft discard. This change adds no SQL delta.
## Eliminación controlada y recuperación del publicador WEB01

Para la homologación de componentes v2.31.198, usa **Update from Remote → Deploy HEAD Commit** si el SHA activo es `d9efa7ae0ced2fa2a7a4661c83c98e5ed7562b3c` o un descendiente ya verificado con el mismo esquema y publicador. El delta frente a ese SHA conserva esquema, Composer y Cron. La sonda verifica los recursos versionados de Bandeja. Comprueba que **Last Deployed SHA** coincida con el candidato autorizado. Si el SHA activo es distinto, compara el delta antes de aplicar los pasos excepcionales descritos abajo.

**English.** If WEB01 runs `d9efa7ae0ced2fa2a7a4661c83c98e5ed7562b3c`, this component update uses **Update from Remote → Deploy HEAD Commit** with the existing schema, dependencies and scheduled jobs. Confirm the approved candidate and the HTTPS asset check. For a different active commit, review its delta first.

Para la consolidación Premium, compara primero el nuevo candidato con el último SHA activo confirmado en WEB01. La consolidación no añade DDL ni retira archivos de aplicación. Si WEB01 ya publicó el publicador corregido, aplica el procedimiento normal de **Update from Remote → Deploy HEAD Commit**. Si todavía está activo el SHA anterior al retiro de miniaturas, sigue los pasos de la ventana excepcional de abajo. El ejecutor comprueba por HTTPS cada recurso del inventario del candidato y, al recuperar, vuelve a inventariar la versión restaurada.

Si el SHA activo es `763c356267263128836fefe137437631343709f5`, el cierre de Service Monitor y Coexistencia 6844 usa el flujo normal. No añade SQL, eliminaciones, dependencias, variables, Cron ni reinicios manuales. La reautorización de 6844 es una operación posterior del propietario, independiente de publicar el código. Para aceptación operativa, comprueba con el Cron vigente y con `/opt/cpanel/ea-php85/root/usr/bin/php bin/service-monitor.php --functional-only` desde WEB01. La salida conserva la etapa, HTTP, cURL y milisegundos de la sonda. `ZYNKO_MONITOR_SKIPPED busy` indica que no se tomó una muestra adicional y `ZYNKO_MONITOR_ERROR AdministrativeAlert` distingue un fallo del aviso de un fallo de la sonda.

**English.** If the active commit is `763c356267263128836fefe137437631343709f5`, use the standard deployment flow. The monitor and Coexistence changes require no additional schema updates, removals, dependencies, settings, jobs or manual restarts. Reauthorizing 6844 is a separate owner action after deployment.

Para actualizar las fuentes oficiales de NIVO, ejecuta `/opt/cpanel/ea-php85/root/usr/bin/php bin/nivo-documentation-sync.php --apply UUID_EMPRESA` desde el sitio publicado para cada empresa autorizada. Comprueba las guías ES/EN y vuelve a ejecutar el comando si necesitas revisar su idempotencia.

La corrección final de Bandeja de v2.31.198 usa el inventario HTTPS vigente. Si **Last Deployed SHA** es `e6e1d1d802b8bcd8874371acbdbf08c64e2d0ac0` o `763c356267263128836fefe137437631343709f5`, el delta hasta esta corrección carece de SQL adicional, eliminaciones y cambios de dependencia. Tras aprobar el commit, usa **Update from Remote**, ejecuta **Deploy HEAD Commit** y confirma el nuevo SHA. En una sesión autenticada comprueba que ambas hojas de estilos, el JS de Bandeja y el tooltip correspondan al candidato. Para que NIVO responda con la guía revisada, aplica la sincronización de fuentes indicada arriba.

**English.** If **Last Deployed SHA** is `e6e1d1d802b8bcd8874371acbdbf08c64e2d0ac0` or `763c356267263128836fefe137437631343709f5`, this Inbox fix adds no SQL, file removals or dependencies. After approval, use **Update from Remote**, then **Deploy HEAD Commit**. Confirm the SHA and the candidate's Inbox styles, scripts and tooltip in an authenticated session. Refresh NIVO's approved sources using the command above.

Los acabados Premium posteriores a `8cdf432` reutilizan `user_preferences.ui_preferences_json` para Detalle y Miniaturas. Si ese SHA está activo, se mantiene el mismo flujo de cPanel. El inventario HTTPS debe servir las huellas del CSS de Bandeja y del JS compartido antes de aceptar. Comprueba una recarga completa de Bandeja y que la vista elegida se recupere al volver a un listado. Sincroniza las fuentes aprobadas de NIVO con el comando indicado arriba.

**English.** The Premium finish after `8cdf432` uses the existing `user_preferences.ui_preferences_json` field for Detail and Thumbnail preferences. If that SHA is active, follow the same cPanel flow. The HTTPS asset inventory must match the Inbox styles and shared JavaScript. Verify a full Inbox reload and that the chosen view is restored when returning to a list. Refresh approved NIVO sources as described above.

**English.** Compare the Premium consolidation candidate with the latest verified active commit on WEB01. This consolidation adds no DDL or runtime file deletions. If the corrected publisher is already active, use the normal cPanel flow. If the old thumbnail code is still installed, the exceptional approval and existing saved-classifications block below still apply.

La versión activa reportada es `21f7e3c6c5682e892667bc8d2313e5d7556baa0a`. El commit rechazado `15aff0a38e128fa3115ee2047949850c3319519a` usa la regla anterior. Publicar el sucesor revisado que incluye este publicador. La unidad existente ejecuta el código de Staging.

1. En **Git Version Control → ZYNKO → Update from Remote**, actualizar Staging. En Terminal de la cuenta cPanel, verificar que HEAD y `origin/main` coincidan con el SHA completo aprobado. El SHA activo debe coincidir con el registrado por el ejecutor. Revisar el diff de eliminaciones y registrar la aprobación para la única eliminación indicada. Ejecutar estos comandos en una sesión Bash de la cuenta cPanel.

   ```bash
   set -eu
   cd "$HOME/repositories/zynko"
   active=21f7e3c6c5682e892667bc8d2313e5d7556baa0a
   candidate=$(git rev-parse HEAD)
   test "$candidate" = "$(git rev-parse origin/main)"
   path=app/Support/InboxPdfThumbnail.php
   test "$(git diff --name-only --no-renames --diff-filter=D "$active" "$candidate")" = "$path"
   hash=$(git show "$active:$path" | sha256sum | cut -d ' ' -f 1)
   test "$hash" = "$(sha256sum "$HOME/public_html/zynkocloud.app/$path" | cut -d ' ' -f 1)"
   umask 077
   plans="$HOME/credentials/zynko/deletion-plans"
   mkdir -p -m 700 "$plans"
   test ! -L "$plans"
   test "$(stat -c '%u:%a' "$plans")" = "$(id -u):700"
   (set -C; printf '{"active":"%s","candidate":"%s","deletions":[{"path":"%s","sha256":"%s","reason":"Retiro aprobado de miniaturas automáticas del editor"}]}\n' \
     "$active" "$candidate" "$path" "$hash" > "$plans/$candidate.json")
   ```

2. Respalda y verifica el respaldo de la base. Con los escritores pausados según el procedimiento vigente, aplica en la base ZYNKO únicamente el bloque desde `-- Inbox saved classifications.` hasta el final del delta revisado de esta ventana, con phpMyAdmin de la cuenta o su cliente privado. El siguiente comando imprime el bloque para revisión y ejecución en la base seleccionada. Crea `inbox_saved_views` y agrega `contact_categories.inbox_stage`. Conserva `allow_additive=false` y la configuración privada existente.

   ```bash
   sed -n '/^-- Inbox saved classifications\.$/,$p' database/upgrade-omnichannel.sql
   bash bin/cpanel-deploy.sh --check-candidate
   ```

   Si el preflight indica que `vendor` falta o no coincide con el lock, prepara las dependencias de Staging con `/opt/cpanel/ea-php85/root/usr/bin/php "$HOME/bin/composer" install --no-dev --no-interaction --prefer-dist --no-plugins --no-scripts` y repite el diagnóstico.

3. Una vez aplicado el bloque y aprobado el diagnóstico, cierra la ventana manual siguiendo el procedimiento vigente. Sin cambiar HEAD, pulsa **Deploy HEAD Commit**. El publicador valida entorno y base, guarda los bytes anteriores en el respaldo privado, verifica su huella antes de retirar el archivo y comprueba que no quede en el sitio. Tras activar, compara por HTTPS el conjunto firmado y el contenido de cada recurso de Bandeja en el inventario del candidato, además de comprobar PHP y WSS. Confirma el mismo SHA en el resultado y **Last Deployed SHA**.
4. Si se rechaza la solicitud, revisa `ZYNKO diagnóstico` y el ID en la salida de cPanel. Ante un rescate, espera su resultado firmado antes de reintentar. El rescate recupera el archivo retirado y su modo cuando sigue siendo seguro restaurarlo. Conserva el bloque SQL aditivo, los datos posteriores y el respaldo de la ventana. Para cambiar de candidato o de SHA activo, revisa y autoriza un nuevo plan. El plan puede quedar en el directorio privado para auditoría.

**English.** Update staging, compare the new approved HEAD and active commit, and have the cPanel owner create the private SHA-specific plan above. Back up the database, pause writers, apply the official saved-classifications block and run `bash bin/cpanel-deploy.sh --check-candidate`. Close the manual window before clicking **Deploy HEAD Commit**. Check the signed receipt, deployed SHA and HTTPS asset verification. Review the signed launcher diagnostic before retrying any rejected or recovered release.

## Discrepancia de recursos v2.31.198

1. En cPanel, abre **Git Version Control → ZYNKO → Update from Remote**. Comprueba que HEAD y `origin/main` correspondan al SHA completo autorizado para esta entrega. Coteja el SHA de `$HOME/credentials/zynko/releases/active.json` con el último recibo del ejecutor antes de reintentar. El catálogo y cinco recursos HTTPS coincidían con `8cdf432` al investigar, frente al HEAD `e4a66d7` que contenía los acabados anteriores. La comparación pública identifica los bytes, mientras que el recibo permite determinar la etapa que impidió activarlos.
2. En la terminal de la cuenta cPanel, ejecuta:

   ```bash
   cd "$HOME/repositories/zynko"
   git rev-parse HEAD origin/main
   sed -n 's/^ *"sha": "\([0-9a-f]\{40\}\)".*/\1/p' "$HOME/credentials/zynko/releases/active.json"
   bash bin/cpanel-deploy.sh --check-candidate
   ```

   Si la comprobación aprueba el candidato, usa **Deploy HEAD Commit**. Las correcciones de esta entrega local carecen de delta SQL, bajas de archivos o dependencias nuevas. El preflight revisa el delta acumulado respecto al activo privado de WEB01 y aplica la política existente.
3. Confirma el recibo firmado identificado por `ZYNKO SHA=… id=… resultado=0` y el mismo SHA en el estado activo. El ejecutor compara por HTTPS recursos estáticos modificados en rutas canónicas y versionadas, además del inventario firmado de Bandeja. Abre Bandeja y Productos y servicios con la cuenta autorizada para confirmar lo servido. Si cPanel rechaza la solicitud, conserva el ID y el texto de `ZYNKO diagnóstico`. Con acceso operativo autorizado, revisa `journalctl -u zynko-release.service` para esa ventana y la ruta indicada por el ejecutor. Comparte únicamente el SHA, el ID y la causa sanitizada.

**English.** In cPanel Git Version Control, select **Update from Remote** and verify the authorized HEAD against `origin/main`, the private active state and the last release receipt. Run the candidate check above. If it passes, use **Deploy HEAD Commit** and verify the signed result, active SHA and bytes served over HTTPS. Verify Inbox and Products and services while signed in. If cPanel rejects the deployment, capture the request ID and the sanitized launcher diagnostic before retrying.

Después de la aceptación del SHA, usa el publicador de conocimiento indicado en esta guía para sincronizar las dos guías nuevas de NIVO en las empresas autorizadas. **English.** After accepting the released SHA, use the knowledge publisher documented above to synchronize the two new NIVO guides for authorized companies.

## Propuesta de operación única para WEB01

**Antecedente sustituido.** La propuesta de controlar Git y cPanel desde una consola se probó en aislamiento. El propietario la retiró y reservó para sí las cuatro operaciones. Se conservan el inventario de lectura, el versionado, la protección de migraciones y la correlación de resultados dentro del publicador. / The previous console-driven workflow was retired. The owner performs all four operations manually.
