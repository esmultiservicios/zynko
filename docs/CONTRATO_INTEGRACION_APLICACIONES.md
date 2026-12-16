# Contrato común de integración con ZYNKO y NIVO

Inventario, contrato REST y aceptación integrada sobre el árbol local v2.31.198. Las rutas de esta referencia existen en el código. La habilitación de cada aplicación en un entorno exige su propia aceptación. Las correcciones de Bandeja y Threads conservan su cierre independiente.

## Contrato vigente de comunicaciones

Cada perfil conserva, por empresa e instalación, el identificador estable de integración devuelto por `GET v1/health`, los permisos y la selección de entorno. Mantenga claves separadas para WhatsApp y Email API. WhatsApp usa un canal autorizado. Email API usa una credencial sin canal de mensajería y una identidad verificada para su aplicación, ambiente y propósito. Compruebe la pertenencia de ambos identificadores antes de activar o rotar un perfil.

| Servicio | Incorporación y recuperación |
| --- | --- |
| WhatsApp | Consulte canales y plantillas aprobadas. Guarde canal, idioma, orden de variables, operación, cuerpo e `Idempotency-Key`. Ante pérdida de acuse, consulte `v1/requests/status` con operación y canal. |
| Email API | Consulte identidades y permisos en el ambiente elegido. Guarde propósito, versión de plantilla, adjuntos, cuerpo e `Idempotency-Key`. Ante pérdida de acuse consulte `v1/requests/status` con `operation=v1/email/send` y el ambiente. Si figura `uncertain`, concilie con evidencia antes de un nuevo intento. |
| Webhooks | Configure una suscripción por servicio. Valide HMAC y vigencia sobre los bytes recibidos, deduplique por `event_id` y compruebe que empresa, integración y canal o ambiente correspondan al perfil. Cuando el consumidor vuelva de Offline, reconcilie por REST. |
| Rotación | Sustituya el Bearer únicamente si el sucesor mantiene la empresa e integración esperadas. Conserve la clave idempotente, el cuerpo y el acuse. Los nuevos scopes y restricciones siguen aplicándose. |
| SMTP o Graph propios | Son alternativas del consumidor para correo. Seleccione un transportista por solicitud y concilie el resultado con ese transportista antes de cambiar de ruta o reenviar. |

`accepted` de Email API indica aceptación del proveedor y queda separado de la entrega. ZYNKO conserva el envío y el acuse. El consumidor decide consentimiento, destinatario, oportunidad y contenido. Los rechazos previos, faltas de permiso y diagnósticos son estados operativos distintos.

[Email API](CONTRATO_EMAIL_API.md) · [Perfil IZZY](CONTRATO_INTEGRACION_IZZY.md) · [Perfil CAMI](CONTRATO_INTEGRACION_CAMI.md) · [Perfil MoniSys](CONTRATO_INTEGRACION_MONISYS.md) · [Perfil de terceros](CONTRATO_INTEGRACION_TERCEROS.md).

## Matriz de compatibilidad en Laragon QA · 2026-12-15

| Comprobación | IZZY → ZYNKO | CAMI → ZYNKO |
|---|---|---|
| Autenticación, scopes y canal | El adaptador autentica, lee canales y detecta el WhatsApp fijado. Un canal fijado fuera del alcance no se detecta. La clave sin `channels:read` recibe 403. El adaptador exige la URL Cloud y rechaza la URL Local antes de hacer HTTP. | El adaptador ejecuta `v1/health` y `v1/channels`. Distingue clave revocada de permiso insuficiente. Reporta «Conectado» incluso si el Bearer válido pertenece a otra empresa. El consumidor debe comparar las identidades y comprobar el canal esperado. |
| Historial y estado | Historial paginado antes y después de rotar. Consulta del estado individual con la clave original. Con la clave nueva, IZZY bloquea esa acción en su registro local antes de hacer HTTP. | El adaptador actual solo tiene diagnóstico. Historial y estado respondieron al control HTTP independiente con la clave autorizada de CAMI. |
| Acuse incierto y `GET v1/requests/status` | Se perdieron dos acuses después de registrar en ZYNKO, uno de prueba y uno documental. IZZY conservó sus pendientes e impidió reintentar tras el cambio de clave. Su lista de consultas rechaza el endpoint de acuses. El control HTTP recuperó los dos acuses con la clave nueva y el identificador original. | El adaptador carece de consulta por solicitud. Un registro sintético creado por el control HTTP fue recuperable con la clave nueva. |
| Rotación y revocación | Se rotó desde el panel de ZYNKO. El adaptador recibió 401 con el Bearer anterior. La nueva clave recuperó el historial con la misma identidad de integración. | Se rotó desde el panel con el propietario sintético de CAMI. El diagnóstico volvió a conectar con la clave nueva y clasificó la anterior como inválida. |
| Aislamiento | El estado y el acuse ajenos devolvieron 404. Una clave independiente de la misma empresa tampoco pudo leer el envío real del adaptador. | El control HTTP rechazó la consulta a un canal ajeno con 403 y las solicitudes fuera de la integración con 404, incluso cuando CAMI marcó como conectado un perfil mal vinculado en su propia prueba. |
| Offline | Se probaron las tablas de envíos de prueba y despacho documental. La conciliación necesita un vínculo estable. En los transportes Offline revisados no se encontró un consumidor ZYNKO para la cola general. | El diagnóstico devuelve `offline` en LAN y no hace HTTP. En los módulos Offline revisados no se encontró una cola de mensajería ZYNKO. |

PHP 8.5.13 y MySQL 8.0.30 aislado. Se ejecutaron los métodos reales de ambos consumidores a partir de sus árboles locales de trabajo, en copias desechables, con TLS validado y transporte fijado a loopback. La prueba usó dos empresas, perfiles y secretos sintéticos. Cuatro mensajes quedaron en cola local con cero intentos de despacho, tres generados por IZZY y uno por el control HTTP para el perfil CAMI. El Centro de CAMI actual no ejecutó un envío. El preflight obligatorio pasó. NTP y Cron quedaron fuera del ensayo aislado.

Las incompatibilidades reproducidas requieren cambios en los consumidores y conservan intacto el contrato de seguridad de ZYNKO. No se requiere SQL de ZYNKO para este bloque. El catálogo REST de plantillas aprobadas se describe abajo. La entrega autenticada de eventos salientes sigue pendiente. [Acciones para IZZY](CONTRATO_INTEGRACION_IZZY.md) · [Acciones para CAMI](CONTRATO_INTEGRACION_CAMI.md).

## Inventario

| Capacidad | Estado | Evidencia y límite |
|---|---|---|
| API Key por empresa, scopes, políticas IP/origen, canal, límites, vencimiento y revocación | Existente y probada parcialmente | `public/api.php`, `app/Support/AccessPolicy.php` y administración de Integraciones. Pasaron tres pruebas CLI de políticas, plan y contrato de errores. El registro de revisión incluye autenticación HTTP con datos de QA. Falta aceptación de cada nuevo vínculo. |
| Aplicación, empresa, instalación y sucursal | Identidad de integración disponible | Cada alta de clave inicia una identidad para esa aplicación y empresa. Rotar desde Integraciones conserva el vínculo. La instalación y la sucursal todavía se autorizan y registran por separado. |
| WhatsApp Cloud y Coexistence, encolado y consulta | Existente y probado parcialmente | Motor compartido, estados, recibos, webhooks entrantes y worker en `bin/service-monitor.php`. Hay antecedentes de QA aislado. Falta validar los contratos de IZZY/CAMI de punta a punta, incluidos PDF y Meta con activos de prueba. |
| Plantillas | Catálogo REST disponible | ZYNKO administra y consulta plantillas aprobadas por activo. El envío acepta `template_id` y `template_values`. Los parámetros especiales y el envío combinado de plantilla y adjunto siguen pendientes. |
| PDF y enlaces | Existente sin validar para estos consumidores | El envío valida bytes o referencias HTTPS según el canal. Falta comprobar MIME, acceso, caducidad y reglas de la ventana de WhatsApp en los adaptadores. Usar un enlace autenticado del sistema propietario para información privada. |
| Ayuda interna IZZY | Existente y probada en piloto | Facturación, con fuentes aprobadas y continuación acotada. Existe proxy autenticado local y ayuda firmada por instalación. No es una sesión conversacional universal con catálogo de herramientas. |
| NIVO Web Chat | Existente y probado en QA de ZYNKO | Widget y API por sitio, origen validado, sesiones de visitante y transferencia. Autorización, publicación y aceptación de los dominios específicos de IZZY y CAMI están pendientes. |
| Eventos autenticados hacia aplicaciones | Disponible en ZYNKO | Suscripción por integración, empresa y canal. El consumidor autentica y deduplica las entregas y usa la consulta REST para reconciliar pendientes. |
| Recuperación Offline | Conciliación disponible | Se consulta por operación, canal e identificador de solicitud. La misma integración conserva idempotencia después de rotar. La cancelación y caducidad de trabajos ya aceptados siguen pendientes. |

## Catálogo de plantillas aprobadas

- `GET /api.php?r=v1/whatsapp/templates` lista `data.channels` con los canales oficiales conectados y configurados para el catálogo dentro de la empresa y la restricción de la clave. Requiere el nuevo scope `whatsapp:templates:read`, también para claves existentes.
- Añadir `channel_id` para recibir `data.channel`, `data.templates` y `data.after`. Usar `after` con el mismo canal hasta recibir una cadena vacía. Una página vacía puede traer otro cursor porque el filtro de aprobación se aplica después de consultar la página de Meta.
- Cada plantilla contiene `id` como cadena, `name`, `language`, `category`, `status`, `components`, `send_supported` y `template_values`. Se omiten los ejemplos de Meta. El catálogo contiene únicamente estado `APPROVED`. Una plantilla especial puede aparecer para consulta con `send_supported: false`.
- Vincular por empresa, integración, canal e ID de plantilla. Para enviar, pasar `template_id` y una lista de los valores de texto en las posiciones indicadas por el catálogo. Para una plantilla sin parámetros, usar una lista vacía. El envío conserva sus scopes y valida nuevamente pertenencia y aprobación al despachar. HTTP 502 indica que el proveedor no pudo devolver el catálogo.

## Eventos salientes autenticados

En **Canales → Integraciones → Nuevo webhook**, seleccionar la clave vigente de la aplicación fijada al canal, indicar el receptor HTTPS público en el puerto 443 y elegir eventos. La clave requiere `webhooks:subscribe` y el permiso de lectura correspondiente en la tabla de operaciones de este contrato. El propietario confirma su identidad. Guardar el secreto de firma en el almacén privado del consumidor cuando ZYNKO lo muestra. La suscripción se asocia a la identidad persistente y conserva el secreto cuando se rota el Bearer. Los registros anteriores sin vínculo se conservan y requieren crear una suscripción vinculada. Cada integración y canal admite una suscripción.

El Service Monitor monitorea las solicitudes REST registradas después de la suscripción. `request.recorded` indica que ZYNKO persistió una solicitud con clave de idempotencia. `request.acknowledged` indica que terminó el acuse de esa solicitud en ZYNKO. `message.status` incluye el UUID y el estado de mensaje observado, como `queued`, `sent`, `delivered`, `read` o `failed`. Los hitos persistidos de entrega y el estado vigente son fuentes de los eventos. El consumidor recibe cada valor de estado observado una vez por mensaje y suscripción, con posibles reentregas del mismo ID. Un cambio transitorio entre ejecuciones del monitor puede no aparecer. `observed_at` es UTC y representa la observación de ZYNKO o el hito persistido. Una solicitud sin idempotencia puede emitir `message.status` con `request_id: null`. Un lote tiene un ID de solicitud común y UUID distintos por mensaje.

\`\`\`json
{
  "version": 1,
  "event_id": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
  "type": "message.status",
  "observed_at": "2026-12-15T14:30:00Z",
  "tenant_id": 10,
  "integration_id": 35,
  "channel_id": 12,
  "operation": "v1/whatsapp/send",
  "request_id": "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb",
  "status": "delivered",
  "message_uuid": "84aad528-df4b-44fc-83f5-4b0989eb9528"
}
\`\`\`

Los eventos de solicitud omiten `message_uuid` y usan `status: "recorded"` o `status: "acknowledged"`. `request_id` coincide con el ID del acuse REST. Los eventos se entregan mediante POST con `Content-Type: application/json`, `X-Zynko-Event-Id`, `X-Zynko-Timestamp` en segundos Unix y `X-Zynko-Signature: v1=<hex>`. Firmar la concatenación `timestamp.event_id.cuerpo_original` mediante HMAC-SHA256 usando el secreto completo `whsec_…`. El reintento conserva el cuerpo y el ID y firma con un timestamp nuevo.

\`\`\`php
<?php
function zynkoWebhookValid(string $secret, string $timestamp, string $id, string $signature, string $raw): bool
{
    return preg_match('/^[0-9]{10}$/D', $timestamp)
        && abs(time() - (int)$timestamp) <= 300
        && preg_match('/^[a-f0-9]{64}$/D', $id)
        && hash_equals('v1='.hash_hmac('sha256', $timestamp.'.'.$id.'.'.$raw, $secret), $signature);
}
// Vector reproducible. El cuerpo utilizado es literalmente "{}".
$timestamp = (string) time();
$id = str_repeat('a', 64);
$secret = 'whsec_solo_ejemplo_local';
$signature = 'v1='.hash_hmac('sha256', $timestamp.'.'.$id.'.{}', $secret);
assert(zynkoWebhookValid($secret, $timestamp, $id, $signature, '{}'));
\`\`\`

Limitar el tamaño de entrada. Tras verificar la firma en los bytes originales, comprobar formato, versión, evento, igualdad del ID de cabecera y cuerpo, y el vínculo configurado de empresa, integración y canal. Rechazar firma inválida o vencida con 401. Persistir el ID del evento con restricción única y aplicar los efectos dentro de la misma transacción, o guardar una tarea duradera identificada por ese ID. Responder 204 solo después de confirmar la persistencia. Un duplicado legítimo ya persistido también recibe 204. El receptor debe tolerar entregas fuera de orden.

ZYNKO acepta cualquier 2xx. Reintenta errores de transporte, 408, 425, 429 y 5xx hasta 12 intentos, con espera inicial de 60 segundos que se duplica hasta 6 horas, sujeta al Cron. Otros 3xx/4xx quedan como fallos para revisión. El monitor vuelve a validar DNS y fija la IP pública antes de conectar. No sigue redirecciones. Los intentos y el último resultado quedan registrados en ZYNKO. El propietario puede pausar, reanudar y reintentar fallos desde Integraciones. Después de una interrupción, recorrer los pendientes propios con `GET v1/requests/status` usando la operación, canal e idempotencia originales y el Bearer vigente. Nunca interpretar un acuse como entrega al destinatario.

## Consulta por identificador de solicitud

Enviar `GET /api.php?r=v1/requests/status&operation=v1%2Fwhatsapp%2Fsend&channel_id=ID` con el Bearer vigente y `Idempotency-Key` en la cabecera.

| `operation` | Permiso actual |
|---|---|
| `v1/whatsapp/send` | `whatsapp:status` |
| `v1/messages/bulk` | `messages:bulk` |
| `v1/messages/send` | `messages:send` |
| `v1/messages/receive` | `messages:receive` o `messages:send`, con clave habilitada para Bandeja |

`acknowledged` señala un acuse persistido. `pending_or_uncertain` señala una reserva sin acuse concluyente. Consultar `messages[].status` y `queue_state` para reconciliar los mensajes identificados. Un 404 requiere validar la identidad, el canal y la antigüedad del registro antes de tomar una decisión de envío. Los recibos que almacenaban la clave en bruto solo admiten reconciliación por reintento con cuerpo idéntico cuando el registro técnico acredita la propiedad, la operación y el canal.

## Base y autenticación

| Entorno | Base REST | Evidencia |
|---|---|---|
| Local | `https://zynko.test/api.php?r=` | Laragon resuelve el host a loopback desde el equipo. La suite usa ese nombre con TLS de QA y un puerto privado, contra una base sintética separada. |
| Cloud | `https://zynkocloud.app/api.php?r=` | URL canónica documentada por ZYNKO y registrada en el adaptador de CAMI. La prueba integrada se ejecutó contra Laragon QA. La aceptación Cloud queda pendiente. |

Consumir desde el backend con `Authorization: Bearer`, `Accept: application/json`, TLS validado y redirecciones deshabilitadas. Para POST, usar `Content-Type: application/json`. En **Canales → Integraciones**, preparar una clave de vencimiento finito por empresa, aplicación y ambiente, con IP/CIDR de salida y canal explícito. Guardar el Bearer en el almacén privado del consumidor. El servidor obtiene el tenant desde la clave. Comparar `data.tenant_id` con el vínculo esperado del consumidor y validar el canal por separado. El nombre de la empresa y la sucursal no se deducen de esa respuesta.

## Rutas vigentes para consumidores

| Método y valor de `r` | Permiso | Contrato |
|---|---|---|
| GET `v1/health` | Bearer vigente y política válida | `data.version`, `data.tenant_id` e `integration_id`. Comprueba autenticación y permite verificar la identidad persistente. |
| GET `v1/channels` | `channels:read` | `data.channels`, con `id`, `uuid`, `type` y `status`. Verificar el canal WhatsApp configurado. |
| GET `v1/health/functional` | `health:read`, clave con canal y vencimiento | Sondeo funcional de lectura bajo su política. No comprueba entrega de un mensaje. |
| POST `v1/whatsapp/send` | `whatsapp:send` para un destinatario o `whatsapp:bulk` para lote | `channel_id` numérico, `to` internacional y `message`, `template_id` con `template_values` o adjuntos compatibles. Lote hasta 100 destinatarios con `consent_confirmed: true`. Devuelve HTTP 202 y `data.messages[].message_uuid`. |
| GET `v1/whatsapp/status` | `whatsapp:status` | `message_uuid` de la misma integración en un canal autorizado. Devuelve `status`, `queue_state` y `last_error` cuando corresponda. |
| GET `v1/whatsapp/history` | `whatsapp:status` | Historial de la misma integración y canal. `page`, `per_page` de 1 a 100 y búsqueda `q`. |
| GET `v1/requests/status` | Según operación | Consulta el acuse y estado local mediante `operation`, `channel_id` e `Idempotency-Key`. |
| POST `v1/nivo/context` | `nivo:context` y plan con NIVO | `query` de hasta 2048 caracteres. Recupera fuentes aprobadas. La sesión interna y la generación de respuestas siguen otro contrato. |

### Ejemplos sintéticos para un entorno de QA autorizado

```bash
: "${ZYNKO_QA_BASE:?Defina la URL HTTPS del laboratorio aislado}"
: "${ZYNKO_QA_TOKEN:?Cargue la credencial de QA desde el almacén privado}"
curl --silent --show-error --fail-with-body \
  -H "Authorization: Bearer ${ZYNKO_QA_TOKEN}" -H 'Accept: application/json' \
  "${ZYNKO_QA_BASE}/api.php?r=v1/channels"
```

Ejemplo de cuerpo para POST, reservado para un transporte simulado. Sustituir canal y destinatario por datos sintéticos autorizados.

```json
{"channel_id":1,"to":"+12025550123","message":"Aviso sintético de control"}
```

Enviar `Idempotency-Key` estable, de hasta 150 caracteres, y guardar el cuerpo exacto, la credencial lógica usada, el canal y el UUID devuelto. Un acuse típico tiene `ok: true` con `data.messages[].status: "queued"`. Consultar `v1/whatsapp/status&message_uuid=UUID_DE_QA` para obtener el estado actualizado.

- Plantilla y texto adicional o adjuntos externos son mutuamente excluyentes en esta ruta. Usar una plantilla existente, con su identificador real y sus valores en orden autorizado. El consumidor no crea ni modifica plantillas.
- Para un adjunto, usar `attachments` con `name` y `data_base64`, o `name`, `mime` y `url`; son representaciones excluyentes. El código admite hasta cinco adjuntos, cada binario de hasta 10 MiB, total binario de 20 MiB y límite de cuerpo de 30 MiB. Las restricciones del proveedor y la ventana de atención siguen vigentes. No utilizar PDF públicos para expedientes ni resultados clínicos.
- Separar estado de API, autorización, canal, encolado, aceptación por el proveedor, entrega y lectura. Ante timeout del cliente, consultar primero el acuse. Para reintentar, conservar el cuerpo, operación, canal y la misma clave de idempotencia. Usar la credencial vigente de esa integración. Un 409 de contenido distinto se investiga. Un estado `uncertain` del proveedor requiere conciliación y revisión antes de emitir otro mensaje.
- Usar **Rotar** sobre la clave de esa aplicación y entorno. Guardar el nuevo secreto en el almacén privado, comprobar que `tenant_id` e `integration_id` coincidan y verificar el canal. La rotación revoca inmediatamente la credencial anterior. **Nueva clave** crea una integración independiente, incluso si se reutiliza el nombre.
- La conciliación requiere un identificador persistido. Para las rutas donde el encabezado era opcional, las operaciones sin `Idempotency-Key` se buscan mediante el UUID conocido cuando la ruta de estado lo admite.
- Las solicitudes emitidas con la credencial raíz antes de la migración se conservan. Una rotación hecha con una versión anterior pudo crear otra raíz sin vínculo verificable. Conciliar esas operaciones con evidencia del consumidor y conservar las filas históricas en su grupo original.
- 401 indica credencial inválida, vencida o revocada. 403 distingue política, plan y scopes. 404 puede indicar que el registro está fuera del alcance de la integración. 422 requiere corregir los datos. 429 requiere espera y control de frecuencia. 5xx o desconexión exigen consultar el resultado o repetir únicamente por idempotencia verificada. Para los códigos reales, consultar la [guía REST](API_INTEGRATION.md).

## NIVO interno y Web Chat público

Mantener ambos recorridos separados. El asistente interno necesita identidad delegada por el backend del consumidor, alcance efectivo por usuario, empresa e instalación, y una conversación que sobreviva al cambio de pantalla dentro de ese contexto. El propietario de los datos valida cada herramienta y registro. El catálogo inicial debe ser de solo lectura, con esquemas cerrados, límites, auditoría y rechazo de instrucciones provenientes del texto o de resultados de herramientas. No reinterpretar `v1/nivo/context`, `v1/messages/receive` o el widget público como una API privada de conversaciones.

Para Web Chat, crear una instalación en **NIVO Web Chat → Sitios autorizados**, verificar empresa, dominio y clave del sitio, aplicar la identidad oficial de NIVO y el horario/transferencia previstos. Instalar el fragmento documentado con `nivo-widget.js` y `data-zynko-key`. Verificar inicio en el origen autorizado, rechazo en otro origen, conversación y transferencia a Bandeja desde un entorno aislado. Para facturas, pedidos, citas y resultados, dirigir al portal autenticado del propietario. [Guía NIVO Web Chat](NIVO_WEB_CHAT.md)

## Plan priorizado y pruebas de aceptación

1. **P0 · Vínculo y recuperación en los consumidores.** La lectura autenticada y el aislamiento pasaron en el proveedor QA. Corregir el vínculo de empresa, integración y canal en cada consumidor y repetir la aceptación con su conexión Local y perfiles autorizados antes de habilitar envíos.
2. **P1 · Mensajería y Offline.** Consumir la identidad y consulta ya disponibles, vincular el catálogo de plantillas disponible y definir vigencia y cancelación antes del despacho. Ensayar canal, plantilla, PDF sintético, desconexión, concurrencia, rotación y pérdida de acuse. Integrar el receptor firmado y la reconciliación definidos en este contrato.
3. **P2 · NIVO privado.** Extraer la pieza reutilizable del piloto IZZY y acordar identidad, continuidad, límites y catálogo firmado o autenticado por aplicación. Probar referencias a turnos anteriores, cambio de módulo, cambio de identidad, falla de proveedor y entradas hostiles. Iniciar CAMI con ayuda operativa y navegación autorizada.
4. **P3 · Web Chat y aceptación conjunta.** Configurar sitios de QA por marca y empresa. Probar separación entre visitante y sesión privada, transferencia, indisponibilidad y permisos. El propietario autoriza cualquier prueba posterior contra Meta y los consumidores.
5. **Cierre de cada fase.** Preflight con candidato y base aislada, evidencia sanitizada, actualización del contrato y regresiones aplicables. Mantener sin cambios las bases habituales y WEB01 durante esta etapa.

La revisión inicial ejecutó `tests/api-policy-inputs-smoke.php`, `tests/api-policy-errors-smoke.php` y `tests/api-plan-smoke.php`. La matriz documenta la prueba HTTP integrada posterior. Quedan pendientes la conciliación desde los consumidores, el vínculo con sus colas Offline, la continuidad privada de NIVO y la entrega real del proveedor. [Evidencia histórica de revisión](INBOX_SECURITY_REVIEW.md) · [Continuidad](ZYNKO-2.31.165-r12-continuidad.md)

[Perfil IZZY](CONTRATO_INTEGRACION_IZZY.md) · [Perfil CAMI](CONTRATO_INTEGRACION_CAMI.md)

## Email API

Consulte los scopes, remitentes, adjuntos, estados y recuperación Offline en el [contrato de Email API](CONTRATO_EMAIL_API.md). Su aplicación puede conservar SMTP o Microsoft Graph propios.
