# Bandeja omnicanal · v2.31.196

## Diagnóstico de ubicación · solo lectura

Con una cuenta de lectura, sustituir los dos parámetros por los identificadores **internos** autorizados. El intervalo UTC corresponde a las 18:27–18:37 del 14 de diciembre de 2026 en Honduras. Consultar por separado los lotes y las trazas. No imprimir contenidos, coordenadas, identificadores de proveedor, secretos ni cargas cifradas.

```sql
START TRANSACTION READ ONLY;
SET @empresa = NULL, @canal = NULL;
SET @desde='2026-12-15 00:27:00', @hasta='2026-12-15 00:38:00';
SELECT b.received_at,b.http_status,b.reason,
 JSON_EXTRACT(b.details_json,'$.topic') AS tema,
 JSON_EXTRACT(b.details_json,'$.total') AS total,
 JSON_EXTRACT(b.details_json,'$.accepted') AS aceptados,
 JSON_EXTRACT(b.details_json,'$.received.live_location') AS directo,
 JSON_EXTRACT(b.details_json,'$.received.location') AS fijo,
 JSON_EXTRACT(b.details_json,'$.received.location_unsupported') AS ubicacion_no_admitida,
 JSON_EXTRACT(b.details_json,'$.ignored.unsupported') AS desconocido,
 JSON_EXTRACT(b.details_json,'$.ignored.coexistence_unsupported') AS limitado,
 JSON_EXTRACT(b.details_json,'$.ignored.duplicate') AS duplicado,
 JSON_EXTRACT(b.details_json,'$.rejected_count') AS rechazados,
 q.state,q.attempts,q.event_offset
FROM channel_webhook_batches b LEFT JOIN meta_coexistence_inbox q
 ON q.tenant_id=b.tenant_id AND q.channel_id=b.channel_id
 AND q.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(b.details_json,'$.queue_id')) AS UNSIGNED)
WHERE b.tenant_id=@empresa AND b.channel_id=@canal
 AND b.received_at>=@desde AND b.received_at<@hasta ORDER BY b.id;
SELECT t.sent_utc,m.id,m.conversation_id,c.api_only,m.direction,m.type,t.origin
FROM inbox_message_trace t JOIN messages m ON m.tenant_id=t.tenant_id AND m.id=t.message_id
JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
WHERE t.tenant_id=@empresa AND c.channel_id=@canal
 AND t.sent_utc>=@desde AND t.sent_utc<@hasta ORDER BY t.sent_utc,m.id;
SELECT state,COUNT(*) AS lotes FROM meta_coexistence_inbox
WHERE tenant_id=@empresa AND channel_id=@canal AND topic='smb_message_echoes'
 AND available_at>=@desde AND available_at<@hasta GROUP BY state;
ROLLBACK;
```

- `queued` acredita recepción del lote. Buscar `echo_processed` y su clasificación. Revisar otros hilos y `api_only` si existe persistencia. La hora de disponibilidad de cola puede cambiar por reintentos.
- Un evento identificado como `live_location` muestra la limitación de seguimiento. Un evento genérico no permite deducir su contenido. No se crean posiciones ni vencimientos. La tarjeta fija conserva el enlace voluntario.
- Solo se retienen los 25 lotes recientes por canal y se elimina la carga al completar un lote. La ausencia de evidencia o un estado `done` no permite atribuir el incidente a Meta. Si falta información, correlacionar una nueva prueba consentida con los registros del proveedor y estos contadores inmediatamente, sin solicitar historial.
- Las reacciones nuevas usan `reaction.message_id` en la traza y el identificador de evento para deduplicar. La proyección conserva el último estado por dirección en chats individuales. La retirada usa emoji vacío. No reconstruir vínculos históricos perdidos por proximidad temporal.

## Publicación desde 2.31.195

1. Revisar el candidato separado, dependencias de composer.lock y la guía [cPanel](CPANEL_GIT_DEPLOYMENT.md). Respaldar y verificar base, almacenamiento y configuración externa. Conservar claves y contrato de escritores. Usar PHP CLI 8.5.13 de la cuenta y la raíz real de cada instalación. No publicar las evidencias.
2. Con escrituras pausadas aplicar únicamente el bloque final desde `-- v2.31.196 followup delivery` de `database/upgrade-omnichannel.sql` sobre la base correcta antes del preflight del candidato. Crea `conversation_followup_delivery` con clave primaria por seguimiento y medio, índice de vencimientos e índice de destinatario. Verificar con `SHOW CREATE TABLE conversation_followup_delivery`. No reprograma recordatorios antiguos. Para instalaciones nuevas usar schema.sql. El manifiesto exige el bloque manual y conserva los hashes históricos.
3. Ejecutar `php bin/security-preflight.php --runtime-only` y `php bin/security-preflight.php` en el candidato con la configuración del entorno autorizado. Publicar solo tras la aceptación por el operador mediante el procedimiento vigente con respaldo, sonda HTTP firmada, recarga supervisada de WebSocket y validación WSS. No cambiar Meta. Verificar el historial real, reacción, ventana de atención, editor, menú y cierre sin recarga.
4. Tras salir de mantenimiento, desde la raíz activa y con el usuario del servicio, ejecutar una vez `php bin/inbox-followups.php --seed-replies`. Usa el ID y UUID institucionales protegidos en la configuración externa. La precarga se hace en PHP porque SQL no conoce esa vinculación. Conserva atajos existentes, incluidos los desactivados. Los diez cuerpos corresponden a los textos definitivos aprobados.
```sh
cd /home/esmultiservicios/public_html/zynkocloud.app
/opt/cpanel/ea-php85/root/usr/bin/php bin/inbox-followups.php --seed-replies
```

El comando informa cuántos atajos faltantes insertó. En una segunda ejecución debe informar `inserted=0`. Los atajos presentes conservan su contenido.

5. Registrar una sola tarea de cuenta por minuto, con las rutas de WEB01 indicadas abajo, previa comprobación de PHP CLI y de la raíz activa. Mantener logs técnicos fuera del sitio y comprobar la política de escritores de cPanel antes de habilitarla.

```cron
* * * * * cd /home/esmultiservicios/public_html/zynkocloud.app && /opt/cpanel/ea-php85/root/usr/bin/php bin/inbox-followups.php
```

6. El operador programa en Cliente 360° en la zona empresarial. La fila de entrega guarda el instante UTC, el responsable y el medio. La ejecución sin navegador prepara el aviso interno para la siguiente sesión del responsable. Abrir chat confirma el aviso y recupera el hilo. La categoría, notas y fecha comercial son independientes. Historial de oportunidades, productos de interés, fecha tentativa, voz, videollamadas y pantalla compartida siguen pendientes.
7. Ante fallo, detener la tarea nueva, preservar las escrituras posteriores y aplicar el rescate de código oficial. Mantener la tabla aditiva. No reenviar estados inciertos ni borrar mensajes. Verificar versión, PHP, lectura de Bandeja y WSS tras la recuperación.

## Autorizaciones externas

Los canales externos están apagados por defecto. No se cambia SMTP, Graph ni el proveedor de WhatsApp. Para habilitarlos, exigir autorización expresa y revisar los destinatarios en QA.

- Correo requiere `ZYNKO_FOLLOWUP_EMAIL=1`, correo verificado del responsable, proveedor de notificaciones configurado y preferencia de mensajes activa. El enlace autenticado contiene el ID del hilo.
- WhatsApp requiere `ZYNKO_FOLLOWUP_WHATSAPP=1` y una entrada privada `ZYNKO_FOLLOWUP_GRANT_<tenant_id>_<user_id>` en el archivo externo. Valor JSON en una sola línea con `company` y `agent` (UUID respectivos), `authorized` y `verified` booleanos verdaderos respaldados por verificación previa, `until` (época UTC de expiración), `phone` (cadena internacional de dígitos), `channel` (ID interno de WhatsApp conectado de esa empresa) y `template` (ID de plantilla de recordatorio privado aprobada sin variables). Retirar la autorización al revocarse el consentimiento. No usar el número del contacto ni enviar contenido de las notas.
- Revisar `conversation_audit_logs` y `conversation_followup_delivery` por empresa. Estados internos pending, processing, ready, seen, cancelled. En externos, accepted indica aceptación del proveedor, blocked indica bloqueo o rechazo y uncertain requiere revisión. No implica lectura ni entrega final. Una ejecución interrumpida en processing por más de 15 minutos pasa a uncertain sin reenvío automático.

## English summary

Apply the final 2.31.196 manual follow-up block before candidate checks. Run the protected institutional seed with the approved copy. Schedule one CLI worker per minute. External delivery requires explicit authorization and verified employee destinations. Provider acceptance does not prove delivery. Review uncertain attempts before taking action. Missing webhook evidence is inconclusive. Never reconstruct coordinates or replay history.
