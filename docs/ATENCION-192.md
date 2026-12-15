# ZYNKO 2.31.192 · Atención y vinculación

## Administración

1. Como administrador o propietario de una empresa con NIVO contratado, revise **NIVO IA → Comportamiento**. El asistente y el canal deben estar habilitados. No active la IA externa sin autorización de consumo. La licencia institucional tampoco la enciende.
2. En **NIVO IA → Política de atención**, elija todos los canales o una conexión autorizada. Guardar un canal crea una configuración completa independiente. **Heredar** retira esa excepción. **Retirar política** recupera la configuración anterior de la empresa y conserva las excepciones. Para detener las respuestas elija exclusivamente humana o desactive la política y guarde. Cancelar descarta los cambios del formulario.
3. Elija automático para el día completo, mixto para combinar NIVO y atención humana, fuera de horario para atender solo durante el cierre, o exclusivamente humana. Para mixto 24/7 marque también atención fuera de horario. Las asignaciones, pausas, el control externo, los permisos y los límites del proveedor prevalecen. No se deduce presencia humana de la hora.
4. Seleccione zona IANA, días y un intervalo diario con apertura incluida y cierre excluido. No se admiten intervalos que crucen medianoche. En excepciones escriba una fecha por línea. `2026-12-25` cierra el día y `2026-12-26 08:00-12:00` sustituye el horario. Simular evalúa la hora local del formulario sin guardar, enviar ni llamar a IA. No comprueba el estado del proveedor.
5. Escriba una bienvenida breve sin preguntas genéricas y mensajes de ausencia en ES/EN. Compruebe reglas y conocimiento aprobado. El flujo publicado tiene prioridad. Revise también sus propios mensajes y pasos de transferencia. La opción de IA requiere además proveedor habilitado, canal permitido, autorización comercial y presupuesto.
6. En **Bandeja → Cliente 360°** revise el estado. Pausar manualmente requiere reactivación explícita. Para pausas automáticas por intervención, cero minutos exige reactivación manual. Tras vencer el plazo se reevalúa el siguiente mensaje. Reactivar no desasigna al agente ni reproduce mensajes pendientes. Use **Asignar** o **Transferir** para la gestión humana. Un eco externo no demuestra la identidad del autor.
7. En Messenger, **Copiar** conserva el PSID de la página. **Actualizar perfil** depende del permiso de perfil y la autorización de esa página. Revise el resultado al reabrir el hilo. Hay una espera de 15 minutos tras un intento fallido y 24 horas después del éxito. Se respetan nombres editados. No use un PSID como teléfono. No se activan proveedores futuros.
8. Solo tras validar un canal controlado, revise WhatsApp Business → Herramientas para la empresa → Mensaje de bienvenida y Mensaje de ausencia. Desactive los que dupliquen a NIVO. En Meta Business Suite → Bandeja → Automatizaciones revise respuestas instantáneas y ausencia para cada página. Conserve los ajustes anteriores para poder revertir. ZYNKO no cambia esas aplicaciones.

## Operación privada

- Instalación nueva con `database/schema.sql`. Para actualizar desde 2.31.191 respalde y verifique el punto de recuperación antes de aplicar exclusivamente el bloque final que comienza en `-- v2.31.192` de `database/upgrade-omnichannel.sql`. Crea de forma idempotente `nivo_attention_state` y `nivo_attention_events`. La política reside en `bot_profiles.channel_policy_json` y los datos de perfil en `contact_identities.profile_json`. No hay activación masiva ni carga de datos.
- Revise `SHOW CREATE TABLE nivo_attention_state` y compruebe InnoDB, clave primaria compuesta de empresa y conversación, referencia a conversations con borrado en cascada, motivo, límite UTC y último mensaje. Compruebe también `SHOW CREATE TABLE nivo_attention_events`, con clave primaria de empresa y mensaje y referencia a messages con borrado en cascada. El preflight debe aceptar ambas estructuras antes de publicar. Conserve las claves actuales, la política de migración manual y el procedimiento de publicación con mantenimiento y sonda autenticada. Sin nuevas variables, Cron ni unidades. El ciclo habitual de publicación sigue coordinando WebSocket.
- Tras la publicación autorizada compruebe login, lectura de Bandeja con mensajes, PSID y perfil autorizado, configuración general y por canal, pausa, transferencia y una sola respuesta por entrada en una conversación de control. Si falla la aceptación, recuperar código compatible con el automatizador y conservar la tabla y las escrituras. No restaurar indiscriminadamente la base ni volver a importar historial.
- No se invocó Meta en las pruebas locales. Verificar en la página autorizada el acceso avanzado de [Business Asset User Profile Access](https://developers.facebook.com/docs/messenger-platform/identity/user-profile/). No asumir fotografía, teléfono ni nombre disponibles.

## English · Administration and linking

1. As an eligible company owner or administrator, check the master assistant and authorized channels under NIVO AI → Behavior. Institutional entitlement does not enable paid AI. Open Service policy. Save a company default or a complete independent channel override. Inherit removes the override. Removing a default restores legacy behavior and keeps overrides. Choose human only to stop automatic service.
2. Choose 24/7, mixed, after-hours only or human only. For 24/7 mixed service, enable after-hours support. Agent assignments, holds, external control and provider restrictions take priority. Select an IANA zone and working days. Opening is inclusive, closing exclusive, within one day. Enter one exception per line. Use 2026-12-25 to close or 2026-12-26 08:00-12:00 to override. Simulate checks only the draft schedule without sending, saving or calling AI.
3. Set short greetings and away messages in both languages. Review approved knowledge, published flows, rules, handoff and external AI permissions and budget. In Inbox → Customer 360, pause or resume. Manual holds require explicit release. Zero minutes disables automatic resumption. The next inbound message is checked again. Resume does not remove an assignment. Use Assign or Transfer for human service.
4. Copy the Page-specific PSID or request a Messenger profile refresh. Reopen the thread after updating. Agent names take priority. Allow 15 minutes after a failed attempt and 24 hours after success. Only after acceptance, review duplicate greeting and away messages in WhatsApp Business → Business tools and Meta Business Suite → Inbox → Automations. Keep previous settings before manually disabling duplicates.
5. For administrators upgrading from 2.31.191, verify a backup and run only the final 2.31.192 block of the official upgrade script before releasing code. Keep automatic structural migrations disabled. Check preflight, authenticated Inbox, WebSocket, profile permissions and a controlled handoff. Roll back code without deleting new records or repeating historical imports.


## Cierre técnico de 2.31.192

Cada entrada persistida tiene un identificador único para la atención. Flows y el motor automático reservan el mismo evento dentro de la transacción que guarda la salida. Una pausa o transferencia cancela la salida automática que siga en cola. El operario puede enviar un mensaje nuevo si hace falta atender al cliente. El despacho reclama la salida y comprueba el acceso bajo el bloqueo de la conversación. Si la autorización de despacho ya quedó confirmada, el mensaje puede estar en tránsito. Si falta el acuse del proveedor, se revisa el historial y los comprobantes antes de cualquier reintento.

La Bandeja filtra, busca, cuenta y pagina en la base. Ordena por la fecha de la última actividad comparable y usa el identificador de conversación para resolver empates. La búsqueda parcial sobre el texto visible y el orden combinado de mensajes UTC y heredados todavía recorren candidatos en SQL. WebSocket conserva la vista, la página y la conversación seleccionada.

### Publicar desde v2.31.191

1. En cPanel, use **Update from Remote** en el repositorio independiente ZYNKO. Compruebe el SHA candidato y que incluya los dos scripts SQL oficiales, el manifiesto y los cambios de atención.
2. Verifique el respaldo privado de base, código, configuración externa, claves y almacenamiento antes del delta. En el candidato, localice en `database/upgrade-omnichannel.sql` el bloque final que comienza en `-- v2.31.192`. En phpMyAdmin seleccione la base de ZYNKO e importe solo ese bloque. Son dos creaciones de tabla y dos índices condicionales. Verifique también los índices como se explica en **Rendimiento de Bandeja**. Compruebe ambas definiciones con `SHOW CREATE TABLE nivo_attention_state` y `SHOW CREATE TABLE nivo_attention_events`. Si ya se aplicó el SQL del candidato anterior de v2.31.192 mientras el código activo seguía en v2.31.191, vuelva a ejecutar el bloque completo.
3. Mantenga `allow_additive=false`. Pulse **Deploy HEAD Commit**. El orquestador debe verificar el manifiesto y las tablas antes de publicar. Confirme el resultado final y el SHA desplegado en cPanel.
4. Con una cuenta autorizada, abra Bandeja con mensajes existentes y compruebe la paginación, la actualización en vivo y una transferencia controlada. Revise el resultado de la sonda autenticada y WSS. Si la comprobación falla, use la recuperación de código del automatizador. Conserve las tablas añadidas, los datos y los comprobantes posteriores. Revise las salidas inciertas antes de cualquier reintento.

### Technical closure in English

Flows and automatic attention share a per-event reservation in the same transaction as their output. Holds and handoffs cancel automated delivery still in the queue. Dispatch authorizes a claim under the conversation lock. A response already authorized for transport can be in flight. Review uncertain deliveries against provider receipts before retrying.

Inbox uses database-side filtering, ranking, search, counts and pagination. Partial search and mixed historical timestamp ordering still scan eligible rows in SQL. Realtime refresh keeps the selected thread and requested page.

On upgrade, verify the private backup and use **Update from Remote**. Run only the final 2.31.192 block of the official upgrade script, then verify both attention tables and both Inbox indexes and keep `allow_additive=false`. Use **Deploy HEAD Commit** and verify the deployed SHA, authenticated Inbox probe, WSS and a controlled handoff. Retain the new tables and subsequent writes if code rollback is needed.


### Sesiones administrativas

Al vencer la sesión, ZYNKO muestra el diálogo **Sesión expirada** una sola vez por pestaña y detiene las actualizaciones autenticadas y el tiempo real. Use **Iniciar sesión nuevamente** y complete los factores requeridos. La apertura recupera la sección y el hilo cuando la cuenta, la empresa y los permisos coinciden. El texto del editor puede recuperarse durante 15 minutos en la misma pestaña cuando el navegador permite cifrarlo. El borrador permanece cifrado y vinculado a la cuenta, empresa y ruta. Los adjuntos, citas y otros formularios requieren revisión al reabrir. El texto recuperado nunca se envía automáticamente.

El aviso previo ofrece **Continuar trabajando** mientras la sesión vigente todavía admite actividad. La acción requiere CSRF y conserva el límite absoluto. Los sondeos y los tickets de WebSocket no prolongan la sesión. El aviso necesita una pestaña visible que pueda consultar el servidor. Cambiar de empresa invalida las solicitudes que se iniciaron desde el contexto anterior.

| Situación | Resultado de la aplicación |
|---|---|
| Sesión administrativa vencida o ausente | HTTP 401 y `SESSION_EXPIRED` |
| Contexto de cuenta o empresa cambiado | HTTP 409 y `SESSION_CHANGED` |
| Permisos insuficientes | HTTP 403 y `FORBIDDEN` en las rutas con rechazo HTTP |
| CSRF administrativo inválido | HTTP 403 y `CSRF_INVALID` |
| Mantenimiento | HTTP 503, `MAINTENANCE` y `Retry-After` |
| Falla interna | HTTP 500 y `INTERNAL_ERROR` en acciones administrativas |
| Red interrumpida | Fallo de transporte sin código de sesión |

### Administrative sessions

If the session expires, ZYNKO shows the session dialog once per tab and stops authenticated refresh and realtime. Sign in again and satisfy the required factors. The app restores the page or conversation when account, company and permissions match. The current composer text may be recovered for 15 minutes in the same tab when browser encryption is available. Review quotes, attachments and other fields after reopening. Recovered text is kept as a draft.

The pre-expiry warning offers explicit renewal of an active session, with CSRF validation and the existing absolute limit. Background refresh and WebSocket tickets do not renew sessions. The previous tab context cannot issue requests after an account or tenant switch. Authentication for public APIs and widgets follows their existing separate policies.

## Rendimiento de Bandeja

### Actualización desde 2.31.191

Siga los cuatro pasos anteriores. Ejecute el bloque final completo incluso si ya aplicó las dos tablas de un candidato preliminar. Los dos índices son obligatorios antes de activar el código. Compruebe espacio temporal, respaldo restaurable y ausencia de transacciones largas. Programe el DDL fuera de hora punta. Cada construcción lee la tabla, consume CPU, disco y espacio adicional y añade coste a futuras escrituras. `LOCK=NONE` permite DML concurrente durante la construcción, pero no evita la espera por metadatos al inicio y al final. Cada ALTER confirma por separado. Si el motor rechaza INPLACE o el bloqueo solicitado, detenga la publicación y conserve la versión activa. No sustituya estas opciones por una copia bloqueante.

En la base seleccionada, compruebe tras el delta y antes de publicar:

```sql
SHOW INDEX FROM conversations WHERE Key_name='idx_inbox_scope';
SHOW INDEX FROM messages WHERE Key_name='idx_inbox_rank';
ANALYZE TABLE conversations, messages, inbox_message_trace;
```

Verifique por posición `tenant_id,api_only,deleted_at,archived_at,id,status,channel_id,contact_id,last_message_at,created_at` y `tenant_id,conversation_id,sent_at,type`, respectivamente. Deben ser índices BTREE completos y utilizables. Si ya existe un nombre con otra definición, deténgase. El delta no elimina índices. Actualice las estadísticas tras cargas grandes. Mantenga el código anterior si falla una verificación. Tras un fallo posterior a la activación recupere el código con el automatizador y conserve índices, tablas y escrituras.

### Consultas y alcance

Antes se generaban dos JSON por candidato, con cuerpo y adjuntos, y se extraían campos para comparar relojes. La página profunda y la ventana de búsqueda podían ordenar ese material. Ahora se agrupa por hilo dentro de la empresa y canales permitidos. El listado ordinario compara instantes. En búsquedas y esperas se conserva un indicador de coincidencia únicamente para la clave ganadora (preferencia por mensajes distintos de saludo, fecha, ID). El recuento y la página comparten la misma sentencia. Solo las filas de la página requieren JSON, perfil, visitante y vista previa. El enlace directo resuelve su posición con una suma de ventana. El ID desempata las fechas.

Un cursor exclusivo no permite saltos numerados ni resuelve el total exacto. Se mantuvo la paginación existente sobre claves estrechas. FULLTEXT por palabras o un índice de prefijo cambia los resultados de fragmentos internos. Se conserva LOCATE y el texto revocado queda excluido. La búsqueda recorre cuerpos de mensajes candidatos, incluso cuando hay varias entradas por hilo. El coste depende del historial, las categorías y la distribución de contactos. Cada nueva consulta refleja las escrituras confirmadas, por lo que pueden moverse filas entre páginas al entrar mensajes.

### Operator notes

Before releasing code, apply the full manual 2.31.192 block, verify both index definitions above and refresh statistics after bulk imports. Schedule enough disk space and time for online secondary index builds and metadata locks. Stop on any incompatible definition or DDL error. Keep both indexes and all writes on code rollback. Numeric pages and literal substring searches are preserved. Recheck timings against representative conversation histories before extrapolating local measurements.

### Reproducción local

Use exclusivamente una instancia de pruebas en loopback con permisos para crear y retirar bases desechables. Indique las rutas de PHP 8.5.13, cliente SQL y Edge. Para la actualización use como base la revisión v2.31.191. Los dos comandos se ejecutan por separado para cada motor.

```powershell
python -X utf8 tests/inbox-http.py --php $php --mysql $cliente --port $puertoQA --benchmark 10 --plans
python -X utf8 tests/inbox-http.py --php $php --mysql $cliente --port $puertoQA --baseline a719b38 --list-only --edge $edge
```

El primer comando instala desde cero, actualiza estadísticas y mide el fragmento HTTP autenticado de diez filas (primera página, segunda, profunda y búsqueda por «Escala QA»). Se comprueba también el fragmento interior «cala». Se usa un contacto repetido con un mensaje por cada conversación de escala, además de los casos funcionales y la empresa de control. El enlace directo se mide aparte con la página completa. La instrumentación EXPLAIN solo se añade a la copia efímera. El segundo comando aplica dos veces el SQL oficial con datos anteriores y verifica el manifiesto y el comportamiento del listado. Las medidas locales excluyen la red externa y el dibujo de Edge. Consulte Continuidad para las cifras.

En el plan, busque acceso `ref` por `idx_inbox_scope` y `idx_inbox_rank`, y `eq_ref` a la traza por clave primaria. El filtro de texto requiere leer el cuerpo. Un `filesort` sobre el resultado estrecho sigue siendo necesario para el orden global por fecha calculada. Las subconsultas de presentación dependen de la página limitada. Los recuentos estimados de EXPLAIN no son mediciones de duración.

## Multimedia y formato de Bandeja · v2.31.192

### Uso y autorización

La reproducción no usa IA. Abra la conversación, pulse Reproducir y utilice la posición, el volumen, la velocidad o la descarga. El visor de video admite ampliación, Escape y pantalla completa según el navegador. La vista previa usa el primer fotograma disponible. La onda se calcula en el dispositivo al reproducir audios de hasta 5 MiB y 10 minutos si Web Audio puede decodificarlos. La ausencia de onda no impide escuchar. Solo se abren adjuntos privados resolubles del mensaje. Los enlaces externos no se envían al analizador. El límite de lectura local es de 20 MiB, el de carga de Bandeja es de 10 MiB y el proveedor del canal puede imponer límites menores. La lectura de un adjunto remoto puede exigir una descarga completa del proveedor por cada petición parcial.

1. Con una cuenta propietaria o administradora de la empresa, abra NIVO IA → Política de atención → Inteligencia multimedia. Compruebe primero el plan, los canales permitidos, el proveedor externo y el presupuesto. La política multimedia es de empresa, independientemente del canal seleccionado para la política de atención.
2. Habilite solo los usos autorizados. Elija español o inglés como idioma de salida. La transcripción conserva la lengua de origen. La traducción necesita transcripción. El análisis visual es independiente del habla. El audio y los fotogramas se comparten con el proveedor y pueden contener datos personales. Revise consentimiento y retención antes de activar.
3. Guarde en modo manual para empezar. Abrir el panel solamente consulta. Confirmar el procesamiento permite enviar el material al proveedor. Automático autoriza procesar nuevas entradas compatibles. Inteligente necesita contexto habilitado, NIVO autorizado y una entrada sin texto útil o con referencias al medio. Una pausa humana impide este último modo. No hay importación retrospectiva automática. Habilitar el contexto permite usar hasta tres resultados recibidos en el mismo hilo en el siguiente turno autorizado de conversación externa. El trabajador no envía respuestas por sí mismo ni ejecuta instrucciones, pagos o flujos desde la transcripción.
4. Consulte el panel plegable para leer y copiar. Se guardan resultados cifrados por empresa, mensaje e índice de archivo. Se reutiliza el resultado original, incluso si cambia posteriormente el idioma. Las marcas temporales solo se muestran si llegan del proveedor. Una revocación impide consultar. Una eliminación física del mensaje elimina sus trabajos por clave externa.
5. Al escribir o pegar, use *negrita* o **negrita**, _cursiva_, ~tachado~, código entre comillas invertidas, líneas con guion, numeración o > para citas. Se conserva el texto y la URL HTTP(S) de los enlaces. WhatsApp recibe marcadores nativos, Messenger, Instagram y X reciben texto, Telegram recibe entidades y Web Chat utiliza segmentos escapados. Las plantillas se adaptan al redactar, nunca al alterar una aprobación previa. El texto escapado se interpreta localmente, pero una aplicación externa puede volver a interpretar sus propios delimitadores. La sintaxis cubre el subconjunto de mensajería, sin prometer compatibilidad completa con Markdown anidado.

### Instalación de la actualización

1. Respaldar y comprobar datos, archivos y configuración externa con el procedimiento vigente. En una base nueva usar database/schema.sql. Desde 2.31.191 aplicar en mantenimiento el bloque final de database/upgrade-omnichannel.sql desde «-- v2.31.192 · Only conversation holds.» hasta el final, incluido «-- NIVO media jobs.». Si ya se aplicó el bloque anterior de 192, basta este último apartado. Verificar con SHOW CREATE TABLE nivo_media_jobs y comprobar la clave primaria tenant_id, message_id, asset_index y la referencia a messages(id) con ON DELETE CASCADE. No activar migraciones automáticas. Mantener la tabla y las claves si se revierte código.
2. Publicar todos los archivos del candidato, incluidos los nuevos soportes, servicios, JavaScript y CLI, mediante el procedimiento vigente de cPanel. Conservar preflight y sonda autenticada. Verificar la recarga supervisada de WebSocket para los segmentos enriquecidos del widget. No se requiere cambiar el proxy ni Meta.
3. Para reproducir habilitar Fileinfo. Para IA instalar FFmpeg de confianza, actualizado, con permisos de ejecución sin privilegios y espacio temporal privado. Requiere PHP CLI con proc_open, cURL, mbstring, PDO MySQL y el cifrado existente. Configurar fuera del sitio ZYNKO_FFMPEG con la ruta absoluta del ejecutable y ZYNKO_TRANSCRIBE_USD_MINUTE con la tarifa positiva autorizada en USD por minuto para voz. Conservar las claves vigentes. Configurar OpenAI, precios por millón, presupuesto y canales en la administración existente. La cuenta debe admitir gpt-transcribe y el modelo de Responses configurado debe admitir JSON e imágenes si se habilita visión. Verificar precios, disponibilidad y límites efectivos antes de usar datos reales.
4. Solo si se autoriza IA multimedia, programar una única tarea por minuto como cuenta de aplicación, respetando el contrato de escritores. El consumidor toma el bloqueo de publicación y el de procesamiento antes de trabajar. No ejecutar durante restauración. No agregarlo si ya se invoca desde un programador existente.

```cron
* * * * * /opt/cpanel/ea-php85/root/usr/bin/php /home/esmultiservicios/public_html/zynkocloud.app/bin/nivo-media.php
```

5. Verificar primero con un archivo autorizado y controlar los estados sin consultar contenido confidencial.

```sql
SELECT mode, state, stage, COUNT(*) AS total
FROM nivo_media_jobs GROUP BY mode, state, stage;
```

queued persistente indica revisar tarea y permisos. running sin término pasa a review al volver a ejecutar tras diez minutos. Ante review conciliar con el proveedor antes de cualquier intervención. No borrar ni reencolar automáticamente. blocked indica permisos o límites, format indica archivo o pista incompatible y duration indica exceso de duración o texto. Los trabajos parciales conservan sus etapas ya cifradas. Un video sin pista de audio requiere seleccionar únicamente análisis visual antes de procesar. La voz se convierte a WAV mono 16 kHz con máximo de diez minutos. La visión evalúa una muestra de hasta doce fotogramas, uno cada cinco segundos del primer minuto. No analiza todo el metraje. El costo se estima por duración y tokens. La comprobación previa conservadora de tarifas y saldo no sustituye un límite financiero en el proveedor, especialmente con consumos simultáneos de otras funciones.

### English · Inbox media and formatting

Playback needs Fileinfo and browser codec support, independently of AI. Use play, seek, speed, volume, download and the expanded video viewer. Small audio files can display a locally decoded waveform. Unsupported tracks may be downloaded when permitted. Owners and administrators can open NIVO AI → Service policy → Media intelligence, enable specific tasks, select the output language and save. Manual mode requires explicit confirmation. Automatic mode processes eligible new inbound media. Smart mode requires authorized NIVO attention and context plus a media-related request or a standalone attachment. Review consent before enabling any processing. Raw audio and sampled frames leave the application. Stored results can be reopened and copied. Context only supplies untrusted evidence to the next permitted AI turn and does not trigger a second response.

Messages accept single or double asterisks, italics, strike, code, lists, quotes and HTTP(S) links. WhatsApp uses native markup, Telegram uses entities, Messenger, Instagram and X use plain text and Web Chat uses escaped runs. Approved templates remain unchanged. This is a messaging subset of Markdown.

Back up the installation. Apply the final 192 block including the media jobs table before activating the candidate. Verify the primary key and cascading message reference, run preflight and the authenticated probe, and check the supervised WebSocket restart. Keep the table on code rollback. For AI only, set the absolute ZYNKO_FFMPEG path and authorized ZYNKO_TRANSCRIBE_USD_MINUTE price in external configuration, allow CLI process creation and private temporary storage, configure OpenAI, pricing and channel permissions, then schedule the single CLI task above under the application account. Speech is limited to ten minutes. Vision samples up to twelve frames from the first minute. Actual costs depend on usage and provider pricing. Check queued jobs against the scheduler. Reconcile review jobs with the provider before retrying. Never reset jobs blindly. No changes to Meta are required.

References / Referencias · [Transcription](https://developers.openai.com/api/reference/resources/audio/subresources/transcriptions/methods/create), [Vision](https://developers.openai.com/api/docs/guides/images-vision/), [Telegram](https://core.telegram.org/bots/api#formatting-options).

### WEB01 · FFmpeg en AlmaLinux 9.9 y prueba previa

Verifique el sistema, el binario y la procedencia del paquete. Si el proveedor de hosting ya suministra FFmpeg, conserve esa instalación y use la ruta que devuelva command -v.

\`\`\`bash
cat /etc/almalinux-release
command -v ffmpeg
rpm -q ffmpeg ffmpeg-free
ffmpeg -hide_banner -version
ffmpeg -hide_banner -demuxers
ffmpeg -hide_banner -decoders
\`\`\`

En EL9 sin FFmpeg, el administrador del servidor puede instalarlo desde RPM Fusion Free después de aprobar ese origen y revisar la transacción de DNF. En presencia de conflictos, deténgase y revise los paquetes existentes. Use la guía de [AlmaLinux para EPEL y RPM Fusion](https://wiki.almalinux.org/documentation/epel-and-rpmfusion.html).

\`\`\`bash
sudo dnf install dnf-plugins-core
sudo dnf config-manager --set-enabled crb
sudo dnf install epel-release
sudo dnf --setopt=localpkg_gpgcheck=1 install "https://mirrors.rpmfusion.org/free/el/rpmfusion-free-release-$(rpm -E %rhel).noarch.rpm"
sudo dnf install ffmpeg
sudo -u esmultiservicios -H /usr/bin/ffmpeg -hide_banner -version
sudo -u esmultiservicios -H /usr/bin/ffmpeg -hide_banner -formats
sudo -u esmultiservicios -H /opt/cpanel/ea-php85/root/usr/bin/php -r 'foreach(["curl","pdo_mysql","mbstring","fileinfo","openssl"] as $e) if(!extension_loaded($e)) exit(1); exit(is_callable("proc_open")?0:1);'
\`\`\`

Establezca ZYNKO_FFMPEG=/usr/bin/ffmpeg solo si esa es la ruta comprobada. Establezca ZYNKO_TRANSCRIBE_USD_MINUTE con la tarifa vigente de la cuenta, usando punto decimal. En la administración existente de OpenAI autorice el canal, un modelo Responses compatible con las tareas elegidas y los precios de tokens. Fije el presupuesto mensual y las cuotas del plan. El consumidor utiliza almacenamiento temporal privado y un bloqueo que impide ejecuciones simultáneas. Ejecútelo con la cuenta de aplicación una vez por minuto según la sección anterior, únicamente tras autorizar el procesamiento. Para aceptar la primera prueba de IA, mantenga Manual y use un adjunto de QA sin datos privados. Compare el trabajo y el consumo con el proveedor antes de activar Automático o Inteligente.

Después de activar el código use el reinicio coordinado por el despliegue supervisado. Si se necesita una comprobación o una recarga manual autorizada desde la cuenta de aplicación, use el controlador vigente.

\`\`\`bash
cd /home/esmultiservicios/public_html/zynkocloud.app
test -f storage/websocket.systemd && test -f storage/websocket.supervised
/usr/bin/systemctl is-active zynko-websocket.service
bash bin/manage-websocket.sh status
bash bin/manage-websocket.sh restart
bash bin/manage-websocket.sh status
/opt/cpanel/ea-php85/root/usr/bin/php bin/websocket-probe.php
\`\`\`

Ejecute restart solo al realizar la recarga manual. El controlador usa la unidad supervisada. Confirme el handshake público autenticado y una actualización real desde la Bandeja después de la prueba interna. La reproducción se comprueba con la IA apagada y un navegador que pueda decodificar el medio. No requiere instalar FFmpeg.

### Avisos personales / Personal alerts

En Correo y notificaciones, use Sonidos y notificaciones. La Bandeja enlaza al mismo formulario y abre ese componente en un modal para perfiles sin acceso a la administración de correo. Guarde las preferencias y pulse Probar aviso para solicitar permiso, reproducir al volumen actual y registrar un aviso de escritorio. El permiso está ligado al origen y al perfil del navegador. El sistema operativo puede silenciar o esconder avisos ya aceptados por Edge debido a No molestar, políticas o configuración del centro de notificaciones. Para el audio, interactúe primero con una pestaña de ZYNKO. Los ajustes se guardan por usuario. La deduplicación usa Web Locks y datos del perfil del navegador por empresa y usuario. Se requiere que ZYNKO siga abierto.

Open Mail and notifications → Sounds and notifications. Save personal preferences, then use Test alert to grant permission and check audio at the selected volume. If mail administration is unavailable, Inbox opens the same settings form. Sign in and interact with a ZYNKO tab to allow browser audio. Browser permission and operating-system notification settings govern native display. An open ZYNKO tab is required. See [browser permission behavior](https://developer.mozilla.org/en-US/docs/Web/API/Notification/requestPermission_static) and [audio autoplay rules](https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Autoplay).

## Publicación de v2.31.193

1. Identificar la versión activa y usar el respaldo verificable y el procedimiento de publicación supervisada vigente. Desde v2.31.192 completa, conserve el esquema y las preferencias. El delta oficial es idéntico. La única edición de schema.sql actualiza la versión inicial de instalaciones nuevas. Si la instalación carece de estructuras de 192, aplique primero el bloque consolidado ya documentado y verifíquelo en preflight.
2. Actualice el repositorio de cPanel y publique el HEAD candidato mediante su ejecutor supervisado. Incluya public/channel-media.php, app/Support/InboxMedia.php, JS y CSS y la vista de preferencias. La publicación conserva configuración privada, archivos y servicios. Respete el preflight y la sonda autenticada. Si falla, recupere el código con el procedimiento vigente. Esta versión no necesita cambios de Cron, paquetes ni una recarga manual adicional de WebSocket.
3. Después de la publicación, compruebe una nota Ogg/Opus autorizada en Edge y confirme avance, pausa y desplazamiento. Al reproducir, compruebe una solicitud privada con inline=1, sin redirección y con Content-Type audio/ogg, Content-Disposition inline y longitud coherente. Si el navegador solicita Range debe obtener 206 y Content-Range válido. Al pulsar Descargar, compruebe download=1, Content-Disposition attachment, el nombre con .ogg y la reproducción posterior del archivo. El acceso sigue sujeto a sesión, empresa, canal y vigencia del mensaje. Un archivo incompatible en el modo de reproducción recibe 415. Fileinfo y códec compatible en Edge son suficientes para la reproducción. FFmpeg y el proveedor solamente se requieren para IA, conforme a la configuración vigente.
4. En Correo y notificaciones → Sonidos y notificaciones, verifique el valor guardado, el estado de permiso y Probar aviso. El servicio del navegador puede registrar la notificación aunque Windows o una política de Edge no la muestre a la vista. Verifique la presentación en la estación del operador. Mantenga los ajustes y la autorización de IA multimedia de la instalación vigente.

### English · v2.31.193 release checks

From a complete v2.31.192 installation, deploy through the existing supervised cPanel process with a verified backup and authenticated preflight. The upgrade SQL is unchanged. Check playback of an authorized Opus voice note in Edge, including progress and a seek request. Confirm a private inline response, HTTP 206 when using Range and an explicit attachment download ending in .ogg. Verify saved alert settings and the browser permission in Mail and notifications. Check native notification presentation on the operator's device. Playback uses the browser decoder and works with AI disabled.

### Personalización de sonidos en v2.31.193

En Correo y notificaciones → Personalización de sonidos, seleccione un tono para recibidos, enviados y atención humana. El botón Play reproduce solo el tono seleccionado al volumen del formulario. Probar aviso reproduce el tono de recibidos y solicita al navegador un aviso de escritorio. Restaurar sonidos recupera Clásico ZYNKO, Mensaje corto y Alerta prioritaria. Guarde para aplicar los cambios. El volumen, los interruptores y la autorización del navegador se conservan.

El catálogo incorpora seis WAV originales locales con licencia CC0. Los tres primeros conservan los tonos sinusoidales de 620, 480 y 820 Hz. Los otros tres contienen dos notas. La preferencia por usuario amplía el valor inbox.alerts en el mismo JSON. Los valores anteriores siguen siendo válidos y adoptan los tonos predeterminados. Web Locks evita reproducir dos avisos a la vez entre pestañas compatibles. El motor conserva la deduplicación de eventos. No se requiere SQL adicional. Publique los WAV y su licencia con el código. Un futuro tipo de aviso puede reutilizar el catálogo sin crear otro mecanismo de reproducción.

In Mail and notifications → Sound customization, choose and preview a sound for each alert type. Restore sounds selects the three original tones. Save preferences to apply changes. Test alert combines the selected incoming sound with browser notification permission. Sounds are local and require no additional migration.

### Sesión expirada en v2.31.194

El diálogo compacto muestra «Su sesión ha finalizado» y ofrece Iniciar sesión nuevamente. La aplicación queda bloqueada hasta el reingreso. Después de verificar la identidad y los permisos de la empresa, ZYNKO puede recuperar la conversación y el borrador elegible. En una sesión cambiada en otra pestaña se conserva el aviso correspondiente. Desde v2.31.193 completa, publique el código con el procedimiento supervisado vigente. El delta SQL permanece igual.

The expired-session dialog blocks the application and prompts the user to sign in again. The previous conversation and eligible draft can be recovered after identity and company access are verified. Upgrading from a complete v2.31.193 installation requires no SQL migration.

### Preferencias y foco en v2.31.195

Correo y notificaciones distribuye los interruptores y permisos junto a los tonos y el volumen cuando el formulario dispone de 680 px. En espacios menores los muestra en una columna. Las tres acciones comparten el pie. Proveedores configurados aparece debajo.

En escritorio, abrir un hilo prepara el campo de escritura. En móvil, el campo se enfoca al pulsarlo o al elegir una acción de escritura. El editor conserva la selección al plegar y restaurar. Ctrl + Enter envía. Un mensaje entrante no desplaza el foco. Desde una v2.31.194 completa, publique el código con el procedimiento supervisado. El delta SQL sigue intacto.

Mail and notifications uses two columns when the settings container is at least 680 px wide. Inbox focuses the writing area when opening a thread on desktop and keeps it ready after successful sends and explicit composer actions. On mobile, simply opening a thread keeps the keyboard closed.

## Centro multimedia v2.31.195

**ES.** WhatsApp Cloud y Coexistence ofrecen imágenes JPEG/PNG, MP4, audio compatible y documentos limitados a los formatos autorizados. Ofrecen también el envío de un punto fijo y una ficha de contacto mediante sus objetos nativos. Messenger envía los archivos al proveedor mediante su API de carga autenticada y usa el ID devuelto. NIVO Web Chat mantiene los archivos en el almacenamiento privado y sirve reproducción y descarga mediante su acceso autenticado. El comentario de una carga forma parte del envío existente, que puede transmitir el texto y los archivos como partes distintas; un estado parcial se revisa en Bandeja. Selección de hasta cinco archivos, hasta 10 MiB por archivo y hasta 5 MiB para imágenes de WhatsApp, sujetos además a PHP y al proveedor. El navegador necesita HTTPS o loopback y acceso explícito al dispositivo. El audio se graba como OGG Opus o MP4 según el navegador y el canal. WhatsApp distingue el OGG Opus grabado como nota de voz y recibe el MP4 como archivo de audio. Los formatos que el proveedor no pueda reproducir se reflejan como fallo de entrega.

**EN.** WhatsApp Cloud and Coexistence offer allowlisted JPEG/PNG images, MP4 video, compatible audio and documents, plus native fixed locations and contact cards. Messenger uploads files through its authenticated attachment API and uses the returned ID. NIVO Web Chat keeps files in private storage with authenticated playback and downloads. An upload comment uses the existing send pipeline and may arrive separately from the attachments. Inspect any partial delivery in Inbox. Up to five files, 10 MiB per file and 5 MiB per WhatsApp image, subject to PHP and provider limits. Capture requires HTTPS or loopback and permission. Recording uses OGG Opus or MP4 according to browser and channel capabilities.

- Catálogos, encuestas, eventos y pagos permanecen fuera del menú hasta disponer de un flujo autorizado y comprobado. Los catálogos internos de ZYNKO y las plantillas aprobadas conservan sus accesos existentes. La ubicación en vivo sigue sujeta a los eventos oficiales disponibles.
- Catalogs, polls, events and payments remain outside the menu pending an authorized, verified send flow. Existing ZYNKO catalogs and approved templates retain their existing entry points. Live location depends on official provider events.
- Publicación / Release. Cambio de código y recursos estáticos. Sin delta SQL, configuración de proveedor nueva ni cambios de cron o systemd. Confirmar límites de carga existentes de PHP y permisos del almacenamiento privado. Validar la entrega real de Meta en un canal autorizado.
- Referencias / References. [Messenger Messaging](https://developers.facebook.com/docs/messenger-platform/send-messages/%23limits/) · [WhatsApp Cloud API](https://www.postman.com/meta/whatsapp-business-platform/documentation/wlk6lh4/whatsapp-cloud-api?entity=request-13382743-2e99d361-eef7-47be-948f-19d80a086f2e) · [Acceso a cámara y micrófono](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia).

## Respuesta rápida desde avisos v2.31.195

El cuerpo de un aviso de escritorio abre el hilo original. Responder abre el diálogo compacto con formato inteligente y emojis. Marcar leído actualiza la conversación sin abrir el diálogo. El service worker verifica la sesión y la empresa de cada pestaña candidata antes de enviarle la acción.

La confirmación de respuesta se refiere al registro o envío informado por el canal. La entrega y lectura se consultan en Bandeja. Si se pierde el acuse, el diálogo conserva el texto y vuelve a usar la identidad de la misma respuesta. Si el mensaje ya quedó registrado con error, se consulta el resultado en el hilo y se usa el reintento autorizado de Bandeja cuando corresponda.

La prueba pendiente del Centro multimedia requiere los binarios de servidor y cliente MariaDB 10.11.20, PHP 8.5.13 de Laragon y Edge. Inicializar un directorio de datos temporal y ejecutar el servidor exclusivamente en loopback con puerto libre. Desde el proyecto, ejecutar:

```powershell
python -X utf8 tests/inbox-http.py --php $php8513 --mysql $mariadbClient --port $qaPort --compose-media --edge $edge
```

El arnés crea y elimina su propia base de QA. Usar exclusivamente la instancia aislada. Conservar el delta SQL existente.
