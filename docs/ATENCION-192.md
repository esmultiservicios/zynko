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
