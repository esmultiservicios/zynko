# ZYNKO Email API v1

Email API recibe solicitudes de IZZY, CAMI, MoniSys y aplicaciones externas sin asumir reglas comerciales, clínicas ni operativas. Las aplicaciones también pueden conservar su SMTP o Microsoft Graph propio. La aplicación originadora elige el destinatario, el contenido y el momento del envío. En Microsoft Graph, el transporte usa `sendMail` y registra su HTTP 202 como aceptación. [Microsoft Graph sendMail](https://learn.microsoft.com/en-us/graph/api/user-sendmail?view=graph-rest-1.0).

## Acceso y remitentes

Use HTTPS con `Authorization: Bearer <clave>`. En APIs e Integraciones cree una clave independiente seleccionando Email API en el selector de servicio. Otorgue `email:test` o `email:production`, más `email:read` y los permisos de operación requeridos. Limite las IP/CIDR. Una clave sucesora de la misma integración conserva solicitudes, plantillas e idempotencia dentro de los ámbitos que siga autorizando.

En Comunicaciones → Correo electrónico, pruebe el remitente y autorícelo por aplicación, ambiente y propósito. El permiso depende de la verificación y de la versión del transporte. El valor `from` no se acepta. Reply-To, si se indica, debe coincidir con un remitente vigente del mismo ámbito. La ausencia de `identity_id` dirige la solicitud al remitente predeterminado del ámbito.

Todas las rutas usan `/api.php?r=v1/…&environment=test` o `environment=production`.

| Método y operación | Scope adicional | Datos |
| --- | --- | --- |
| GET `email/identities` | `email:read` | `purpose` en query. Devuelve identidad, buzón y predeterminado. |
| POST `email/send` | `email:send` | `Idempotency-Key` obligatorio. Devuelve HTTP 202 y el estado persistido. |
| GET `email/status` | `email:read` | `request_id` en query. |
| GET `requests/status` | `email:read` | `operation=v1/email/send`; acepte `request_id` o envíe la misma `Idempotency-Key`. |
| GET `email/history` | `email:read` | 50 solicitudes por página. Pase el último `cursor` en `before` para avanzar. |
| GET `email/templates` | `email:read` | Hasta 100 versiones en orden por nombre y versión descendente. |
| POST `email/templates` | `email:templates` | `template_key`, `previous_version`, `subject`, `format`, `content`. Devuelve HTTP 201. |
| POST `email/reconcile` | `email:reconcile` | `request_id` en query y JSON con `decision` y `evidence`. |

Ejemplo de admisión JSON, con direcciones ilustrativas:

```json
{
  "purpose": "billing",
  "to": ["cliente@example.invalid"],
  "cc": ["contabilidad@example.invalid"],
  "bcc": [],
  "subject": "Factura disponible",
  "format": "text",
  "content": "La factura ya está disponible.",
  "attachments": []
}
```

Propósitos disponibles: `billing`, `notifications`, `support` y `transactional`. Formatos: `text` y `html`. Para usar una plantilla, envíe `template_key`, `template_version` y `variables` en lugar de asunto y contenido directos. La primera versión requiere `previous_version: 0`. Las ediciones crean versiones nuevas y el servidor devuelve 409 si cambió la versión anterior. Use `{{variable}}`; los nombres son ASCII y la lista enviada tiene que corresponder a las variables declaradas en el cuerpo y el asunto. En HTML, coloque las variables como texto del cuerpo.

Los adjuntos se incluyen en línea como `{"name":"archivo.pdf","content_base64":"…"}`. El servidor verifica extensión y MIME real para PDF, PNG, JPG y TXT. Límite de cinco archivos y 1.5 MB binarios combinados. Se cifran en la solicitud privada y caducan a las 24 horas. El estado e identificador quedan disponibles para conciliación. No hay URLs públicas de adjuntos.

## Estados y recuperación Offline

Conserve la clave de idempotencia y la misma solicitud JSON, incluido el orden del contenido serializado. Un cambio incompatible devuelve 409. Después de perder el acuse HTTP, consulte `requests/status` con la misma clave o repita exactamente la admisión. Un reintento de admisión conserva el identificador y no crea un segundo correo.

- `queued` y `sending` representan cola y despacho.
- `accepted` indica aceptación de la solicitud por SMTP o Graph. El sistema no confirma entrega al buzón.
- `failed` señala un rechazo o agotamiento de intentos. `expired` indica vencimiento de la cola.
- `uncertain` requiere evidencia del proveedor. El consumidor no debe reenviar por su cuenta. Con evidencia, una credencial autorizada puede registrar `decision: accepted` cuando el proveedor confirma aceptación, o `decision: retry` cuando confirma que no recibió el mensaje. `evidence` es una referencia operativa de 8 a 500 caracteres, sin información clínica ni credenciales. Se cifra para auditoría. El nuevo intento usa la misma solicitud, mientras el contenido siga disponible y el contador permita reintentarlo.

Límite de 25 destinatarios por solicitud, 500 solicitudes diarias por integración y ambiente (UTC) y tres intentos de despacho. Los rechazos transitorios determinados se reintentan a partir de cinco minutos. El Service Monitor existente procesa la cola. Un despacho interrumpido con resultado desconocido pasa a incierto al recuperar el trabajador.

## Webhooks

En Integraciones, registre una suscripción con una clave Email API que tenga `webhooks:subscribe`, `email:read` y el permiso del ambiente. En el formulario seleccione únicamente **Estado de correo**. Consulte los encabezados, HMAC-SHA256, ventana temporal, deduplicación y códigos HTTP en el [contrato común de eventos](CONTRATO_INTEGRACION_APLICACIONES.md#eventos-salientes-autenticados).

El evento `email.status` incluye `operation: "v1/email/send"`, `event_id`, `observed_at`, empresa, integración, ambiente, `request_id` y `status`. Se registra cada transición persistida y no contiene cuerpo, adjuntos ni destinatarios. Deduzca duplicados por `event_id`. Si el receptor está Offline, reconcilie con GET. El mismo trabajador de webhooks conserva los reintentos y firma cada entrega. Los transportes añaden el encabezado de correo `X-Zynko-Request-Id` para relacionar la solicitud con registros del proveedor cuando estén disponibles.

## Adopción por consumidor

| Consumidor | Uso inicial y requisito |
| --- | --- |
| IZZY | Facturas, cotizaciones y estados de cuenta. Usar el ID estable de la operación local, un remitente de facturación y gestionar la conciliación antes de reenviar desde la cola Offline. |
| CAMI | Informes, resultados y citas sujetos a las reglas del centro de salud. Evitar detalles clínicos en asuntos, claves de idempotencia y referencias de conciliación. Preferir una notificación con acceso autorizado cuando el documento supere el límite. |
| MoniSys | Alertas, incidencias y recuperación. Usar un identificador por transición para distinguir apertura y recuperación. Conservar un canal alternativo de alerta para una caída de ZYNKO. |
| Terceros | Registrar una integración y un ambiente propios; solicitar únicamente los propósitos y scopes necesarios. Mantener el receptor de eventos y las reglas de su negocio en su aplicación. |

La aceptación con los proveedores reales, las señales de entrega y rebote, la configuración de cuotas por plan y la administración visual avanzada de plantillas quedan como trabajos externos o posteriores.
