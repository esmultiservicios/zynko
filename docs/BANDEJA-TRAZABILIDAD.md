# Bandeja omnicanal en ZYNKO

## 2.31.189 · Fechas y ecos de Coexistence

La hora confirmada proviene de `inbox_message_trace.sent_utc`. La Bandeja, su última actividad y la ventana de atención usan ese instante y la zona IANA de la empresa. Las fechas civiles antiguas se muestran como estaban. Cuando falta UTC, el orden de ese mensaje es aproximado. La ventana de atención solo utiliza entrantes de WhatsApp con marca de tiempo autenticada y no histórica.

El eco móvil de la empresa institucional podía caer en un hilo independiente con el plan Solo API, aun cuando el mismo canal verificado admitía recepción en Bandeja. El lote podía quedar `done` porque el guardado en el hilo de API era válido para la regla anterior. `processed=0` en una ejecución posterior del monitor solo indica que esa ejecución no tomó eventos pendientes. La corrección aplica al eco la misma autorización institucional del canal. Conserva un único mensaje, su recibo de proveedor y sus estados de entrega. Los ecos no ejecutan NIVO ni Flows.

### Diagnóstico de solo lectura

Ejecuta sobre la base autorizada tras asignar los IDs verificados de empresa y canal. El rango es UTC. Las consultas no devuelven textos ni credenciales. Ajusta el rango a la hora real reportada por el operador.

~~~sql
SELECT m.id, c.id AS conversation_id, c.api_only, m.direction,
       m.sent_at, m.created_at, t.sent_utc, t.origin
FROM messages m
JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
LEFT JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
WHERE m.tenant_id=@empresa AND c.channel_id=@canal
  AND (m.id IN (251,253,254,255,256)
       OR (t.sent_utc>=@desde_utc AND t.sent_utc<@hasta_utc))
ORDER BY t.sent_utc,m.id;

SELECT id,topic,state,event_offset,attempts,payload_ciphertext IS NOT NULL AS has_payload
FROM meta_coexistence_inbox
WHERE tenant_id=@empresa AND channel_id=@canal AND topic='smb_message_echoes'
ORDER BY id DESC LIMIT 20;

SELECT received_at, reason, JSON_EXTRACT(details_json,'$.queue_id') AS queue_id,
       JSON_EXTRACT(details_json,'$.routing') AS routing_counts,
       JSON_EXTRACT(details_json,'$.ignored') AS ignored_counts
FROM channel_webhook_batches
WHERE tenant_id=@empresa AND channel_id=@canal AND reason IN ('queued','echo_processed')
ORDER BY id DESC LIMIT 25;
~~~

Los lotes terminados eliminan su contenido cifrado. Una fila `done` sin ese contenido no permite atribuir un eco a un mensaje concreto. Conserva los posibles mensajes de API y sus vínculos mientras verificas el identificador del proveedor. El diagnóstico no mueve mensajes de conversaciones técnicas.

### Recuperación de una fecha comprobable

Usa exclusivamente el cuerpo original de un webhook oficial de WhatsApp, junto con su firma original `X-Hub-Signature-256`, guardados en archivos privados externos al DocumentRoot. No sirve reconstruir el cuerpo a partir de una captura ni usar la diferencia entre `sent_at` y `created_at` como prueba.

~~~sh
"$PHP_ZYNKO" bin/inbox-recover-clock.php --tenant="$EMPRESA" --channel="$CANAL" --event-file="$EVENTO_PRIVADO" --signature-file="$FIRMA_PRIVADA"
~~~

Revisa la simulación antes de añadir `--apply`. El utilitario valida firma, empresa, canal, dirección e identificador. `eligible` identifica una fecha que se puede registrar. `verified` confirma que UTC ya coincide. `conflict`, `missing` y `ambiguous` requieren revisión y se conservan. Tras aplicar, repite la simulación y comprueba que el resultado sea `verified`. La operación agrega la traza faltante en la misma base, sin cambiar textos, fechas civiles ni conversaciones y sin solicitar historial a Meta.

## Operación

Abre una conversación y usa los tres puntos del mensaje. Las citas salientes están disponibles cuando el mensaje original pertenece al mismo hilo y el canal usa WhatsApp Cloud API o Coexistence. Los destacados se guardan por usuario. La descarga protegida y la consulta de información registran identificadores de la operación sin copiar contenido ni secretos a la bitácora. El reenvío conserva las validaciones del canal de destino.

El canal conserva su icono. El origen se muestra cuando existe evidencia. El nombre del agente corresponde al autor guardado. Una campaña aceptada queda visible si el contacto y canal corresponden a un hilo activo de Bandeja. La procedencia histórica se registra en nuevas importaciones.

La ventana de atención se calcula con la hora de un mensaje entrante válido y autenticado. Un hilo sin esa evidencia muestra la ventana sin confirmar. Una ventana cerrada admite plantillas aprobadas del propio canal. [Contrato de citas de WhatsApp Cloud API](https://www.postman.com/meta/whatsapp-business-platform/request/73yi2uj/send-reply-to-text-message)

## Actualización

En v2.31.188, las instalaciones que ya aplicaron el delta de v2.31.187 conservan su esquema. El cambio corrige una comparación de colaciones en la consulta de citas. Aplica el bloque manual siguiente únicamente si falta. El preflight comprueba las estructuras y ejecuta la consulta de Bandeja antes de abrir mantenimiento. La sonda autenticada de publicación repite la lectura por HTTPS.

1. Comprueba que la base corresponde a ZYNKO y que el delta anterior de Coexistence ya está aplicado. Respáldala de forma privada con el procedimiento vigente y verifica la copia. Revisa si ya existen tablas de trazabilidad.

   ~~~sql
   SELECT DATABASE(), VERSION();
   SELECT TABLE_NAME, ENGINE
   FROM information_schema.TABLES
   WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME IN ('messages','meta_coexistence_inbox','inbox_message_trace','inbox_message_stars','inbox_message_delivery');
   ~~~

2. Ejecuta solo el bloque delimitado por **Inbox message trace v1** y **End Inbox message trace v1** de [upgrade-omnichannel.sql](../database/upgrade-omnichannel.sql). Crea tres tablas InnoDB. Si ya existen, compara SHOW CREATE TABLE de cada una con el bloque antes de continuar. Conserva allow_additive=false.
3. Publica el candidato desde el repositorio independiente. El diagnóstico previo comprueba las tres tablas, sus claves y su relación con messages. Confirma HTTP, WSS, acceso autorizado y visualización de un hilo existente. Comprueba después citas, adjuntos y eventos de entrega con un contacto autorizado.
4. Si falla la publicación, aplica la recuperación de cPanel. Las tablas aditivas pueden quedar en la base con el código restaurado. Conserva cualquier escritura posterior. La restauración íntegra de una base exige conciliar sus operaciones nuevas.

El delta preserva los mensajes existentes, las colas de importación, las marcas de solicitud y las credenciales de Meta. Los mensajes históricos cuyo huso no quedó registrado conservan su hora de origen. Una conciliación posterior requiere evidencia verificable por registro, como un evento firmado con su epoch y el identificador del proveedor.
