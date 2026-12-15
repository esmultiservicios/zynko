# Contrato ZYNKO y NIVO para IZZY

## Rotación y recuperación de solicitudes

Registrar por perfil el `tenant_id` y el `integration_id` de `GET v1/health` y el canal autorizado. Rotar desde la clave registrada de IZZY en ZYNKO. Verificar ambos identificadores al sustituir el secreto. Guardar por solicitud el canal, la operación, `Idempotency-Key` y el cuerpo original en almacenamiento privado. Ante un acuse incierto, usar `GET v1/requests/status` con la credencial vigente de la misma integración y conservar el resultado para conciliación. El vínculo de instalación o sede se valida en el perfil de IZZY. La aceptación de la conciliación dentro del adaptador requiere los ajustes descritos abajo. [Contrato común](CONTRATO_INTEGRACION_APLICACIONES.md).

Aplicar primero el [contrato común](CONTRATO_INTEGRACION_APLICACIONES.md). El proyecto revisado es `C:/laragon/www/newizzy`. La facturación y los datos de IZZY corresponden a esa aplicación.

## Catálogo REST disponible

Consultar `GET v1/whatsapp/templates` con el Bearer del vínculo y el scope `whatsapp:templates:read`. Elegir un canal autorizado y paginar con `channel_id` y `after`. Guardar el ID como cadena y conservar idioma, canal e integración. Habilitar el envío solo si `send_supported=true` y usar el orden de `template_values`. La adaptación de este consumidor y su aceptación con Meta quedan pendientes. [Contrato del catálogo](CONTRATO_INTEGRACION_APLICACIONES.md#catálogo-de-plantillas-aprobadas).

## Integración vigente

- **ZYNKO.** `core/api/ExternalProviderService.php` y la administración de APIs externas ya gestionan la conexión y el diagnóstico de canales. El envío de soporte, cuando se habilita, tiene autorización y finalidad propias. La credencial comercial de comunicaciones debe ser independiente de la de soporte y de las credenciales fiscales.
- **NIVO.** `ajax/nivo-billing-help.php` usa desde el servidor `POST v1/izzy/billing-help` con Bearer de alcance `izzy:billing-help:read` y vencimiento. El piloto alternativo usa `POST v1/native/help`, con instalación registrada, IP autorizada, firma, marca de tiempo y mapeo de empresa. Esta variante deriva actor, módulo `facturas` y permiso `facturas:read` de la sesión del servidor; el registro privado de ZYNKO determina la empresa autorizada. La coexistencia de ambas variantes es histórica. La elección se hace por instalación en el adaptador, sin mezclar sus credenciales.
- **Ejemplo de ayuda.** El proxy autorizado envía `{"question":"¿Cómo guardo una factura?"}`. Una solicitud posterior puede incluir `previous_question` para las continuaciones acotadas admitidas. `data.reply`, `data.sources` y `data.continuation` describen el resultado. La búsqueda de documentos reales por el operador pertenece a IZZY y conserva sus propias guardas.
- **Web Chat.** Portal y sitio institucional requieren instalaciones de ZYNKO con su dominio autorizado y contenido público de IZZY. Facturas, saldos y pedidos privados se consultan dentro del portal autenticado.

## Evidencia del adaptador en QA

Pasaron la consulta de canales y el historial, incluido el historial después de rotar, y el estado individual con la primera clave. Al cambiar la credencial cifrada, el reintento de prueba, el estado por UUID y el despacho documental sin acuse se detienen antes de hacer HTTP. La causa es el uso de `SHA-256(token_cifrado)` como referencia obligatoria de continuidad. La solicitud persistida conserva su identificador y cuerpo cifrado. Son recuperables en ZYNKO mediante el Bearer nuevo y el identificador original. La recuperación integrada sigue pendiente en IZZY.

PHP 8.5.13 marcó `curl_close()` como obsoleto en `zynkoTransport()`. Retirar esa llamada en IZZY y conservar la liberación o salida de alcance de la variable del manejador. Las pruebas de este bloque usaron la lógica de transporte y almacenamiento existente. La URL Cloud solo pudo probarse contra el servidor QA al fijar la conexión a loopback en la copia desechable. [Matriz y condiciones del ensayo](CONTRATO_INTEGRACION_APLICACIONES.md#matriz-de-compatibilidad-en-laragon-qa--2026-12-15).

## Trabajo en IZZY cuando se abra la fase correspondiente

1. En `core/api/ExternalProviderService.php`, permitir un entorno Local/Cloud explícito mediante una lista fija de URLs oficiales. El conector vigente exige Cloud en `zynkoConnection()` y `documentConnection()` y lo fija en `zynkoTransport()`. Validar `tenant_id` e `integration_id` con `v1/health` y comprobar el canal autorizado antes de activar o cambiar la credencial. Conservar TLS, la verificación del host y la prohibición de redirecciones.
2. En `sendWhatsappTest()`, `whatsappTestStatus()` y `dispatchDocument()`, conservar la referencia de la credencial para auditoría y autorizar la continuidad por empresa, integración y canal. Una sustitución de Bearer solo puede recuperar operaciones si se verifica el vínculo original. Los registros previos sin ese vínculo requieren conciliación individual.
3. Añadir la consulta `v1/requests/status` al transporte HTTP. Enviar la cabecera `Idempotency-Key` también en GET, sin cuerpo. Reusar `izzy-test-<operation_id>` e `izzy-doc-<dispatch_key>`. Si hay un acuse, conservar el UUID y seguir el estado sin reenviar. Si el resultado es incierto, mantener el trabajo pendiente de conciliación. Ante un reintento elegible, conservar el cuerpo original cifrado y el mismo identificador.
4. Reutilizar la cola local de la aplicación para eventos de facturas, cotizaciones, proformas, recibos, pagos, vencimientos, mora, estados de cuenta, pedidos, preventas, entregas y comunicaciones manuales. IZZY decide destinatario, consentimiento, vigencia y momento de encolado. Incorporar el identificador persistente de solicitud y el acuse de ZYNKO. Mantener los pendientes separados de las confirmaciones de entrega.
5. Solicitar el scope `whatsapp:templates:read` y vincular las plantillas del catálogo REST por canal. Preparar una prueba de PDF sintético y una notificación con enlace al portal. Un documento o referencia de IZZY requiere permiso vigente.
6. Para NIVO, conservar el proxy y su frontera de sesión. Acordar herramientas autorizadas de solo lectura y claves de conversación por aplicación, usuario, empresa e instalación. Validar continuación, cambio de módulo, fallo de proveedor y cambio de empresa. Mantener los perfiles de POS y Empresarial diferenciados.
7. Publicar el widget oficial por dominio solo tras comprobar sitio autorizado y transferencia a Bandeja con datos sintéticos.

**Aceptación pendiente.** Faltan la conciliación dentro de IZZY, el aislamiento por sucursal, la conexión Local nativa, la aceptación del catálogo desde el adaptador y la continuidad general de NIVO. El piloto de ayuda y la facturación entre aplicaciones se mantienen como recorridos independientes. [Evidencia del piloto](ZYNKO-2.31.165-r12-continuidad.md)
