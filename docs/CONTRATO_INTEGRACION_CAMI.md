# Contrato ZYNKO y NIVO para CAMI

## Rotación y recuperación de solicitudes

Registrar por perfil el `tenant_id` y el `integration_id` de `GET v1/health` y el canal autorizado. Rotar desde la clave registrada de CAMI en ZYNKO. Verificar ambos identificadores al sustituir el secreto. Guardar por solicitud el canal, la operación, `Idempotency-Key` y el cuerpo original en almacenamiento privado. Ante un acuse incierto, usar `GET v1/requests/status` con la credencial vigente de la misma integración y conservar el resultado para conciliación. El vínculo de instalación o sede se valida en el perfil de CAMI. La conciliación de mensajes dentro de CAMI requiere ampliar el adaptador actual. [Contrato común](CONTRATO_INTEGRACION_APLICACIONES.md).

Aplicar primero el [contrato común](CONTRATO_INTEGRACION_APLICACIONES.md). El proyecto revisado es `C:/laragon/www/cami-core`. Esta referencia corresponde al Centro de Integraciones CAMI y a su futura aceptación junto con ZYNKO.

## Catálogo REST disponible

Consultar `GET v1/whatsapp/templates` con el Bearer del vínculo y el scope `whatsapp:templates:read`. Elegir un canal autorizado y paginar con `channel_id` y `after`. Guardar el ID como cadena y conservar idioma, canal e integración. Habilitar el envío solo si `send_supported=true` y usar el orden de `template_values`. La adaptación de este consumidor y su aceptación con Meta quedan pendientes. [Contrato del catálogo](CONTRATO_INTEGRACION_APLICACIONES.md#catálogo-de-plantillas-aprobadas).

## Eventos firmados y recuperación Offline

Registrar un receptor HTTPS del entorno y guardar el secreto fuera del proyecto. Implementar el [contrato de eventos autenticados](CONTRATO_INTEGRACION_APLICACIONES.md#eventos-salientes-autenticados) con verificación temporal, deduplicación persistente y comparación del vínculo antes de aplicar cambios. En `php/integraciones.php` y `php/integracion_perfil.php` verificar empresa, integración y canal antes de declarar conectado el perfil. El diagnóstico actual aceptó el Bearer legítimo de otra empresa. Agregar conciliación e historial a la cola por empresa e instalación. Conservar como Offline durante LAN y reconciliar al recuperar conectividad. Mantener los datos clínicos en CAMI.

## Integración vigente

- **Centro y credenciales.** CAMI registra perfiles por instalación, empresa y servicio en su migración 020. Su QA documenta alta, edición, desactivación, cifrado, validación CSRF y restricción de destino. `php/integraciones.php` ya consulta `GET v1/health` y `GET v1/channels`. Aplica una lista fija de hosts Local/Cloud y conserva el perfil privado heredado `CAMI_ZYNKO_ACCOUNTS` cuando no existe una ficha. Los dos diagnósticos HTTPS del adaptador pasaron en Laragon QA.
- **NIVO privado y Web Chat.** Los perfiles existen y permanecen deshabilitados. El borrador `CONTRATO_HERRAMIENTAS_CAMI_NIVO.md` de CAMI documenta propuestas propias. Los nombres allí descritos no son rutas ni scopes de ZYNKO.
- **Facturación.** El contrato fiscal CAMI–IZZY se conserva separado. Una clave de mensajería ZYNKO no concede acceso fiscal ni clínico.

## Evidencia del adaptador en QA

El diagnóstico devolvió `conectado` con los perfiles legítimos antes y después de la rotación, `credencial_invalida` con la clave revocada y `permiso_insuficiente` sin el scope de canales. En modo LAN devolvió `offline` sin consultar el servidor. También devolvió `conectado` al guardar una clave de otra empresa en el perfil sintético. Los datos retornados por ZYNKO seguían perteneciendo al tenant del Bearer, que CAMI omitió comparar.

La lectura de historial, estado y acuses para la empresa sintética de CAMI se comprobó mediante un control HTTP independiente. Son capacidades de ZYNKO pendientes de consumir desde CAMI. [Matriz y condiciones del ensayo](CONTRATO_INTEGRACION_APLICACIONES.md#matriz-de-compatibilidad-en-laragon-qa--2026-12-15).

## Trabajo en CAMI cuando se abra la fase correspondiente

1. En `php/integraciones.php` y `php/integracion_perfil.php`, guardar por instalación y empresa el tenant, la integración y el ID del canal esperados. Comparar `data.tenant_id` e `integration_id` de `v1/health`, además del ID, tipo y estado del canal en `v1/channels`, antes de declarar conectado el perfil. Rechazar una credencial válida de otra empresa; conservar el diagnóstico y la selección fija Local/Cloud.
2. Agregar al adaptador las consultas permitidas de historial, estado por UUID y `v1/requests/status`. Conservar el Bearer en servidor, cabeceras y TLS verificados, permisos en ZYNKO, datos mínimos en pantalla y cifrado de perfiles. Vincular todos los procesos de consulta y envío al perfil vigente de esa instalación.
3. Solicitar el scope `whatsapp:templates:read` y vincular por canal las plantillas aprobadas del catálogo REST. CAMI determina consentimiento, destinatario, vigencia y momento para citas, recordatorios, reprogramaciones, admisiones, resultados disponibles, facturas, cotizaciones, proformas, pagos y comunicaciones manuales.
4. Crear un registro persistente por evento con canal, plantilla, destinatario autorizado, expiración y solicitud idempotente. Probar pérdida del acuse, duplicación, vencimiento y reconciliación. Para resultados, usar un aviso genérico como «Tiene una actualización disponible en su portal» con enlace autenticado. Evitar nombre de la prueba, diagnósticos, valores o archivos clínicos en el texto, adjuntos y registros de soporte.
5. Empezar NIVO privado con ayuda de uso y sugerencias de navegación. Cualquier lectura de un registro requiere permiso efectivo, pertenencia y un servicio de CAMI autorizado. No habilitar diagnósticos, prescripciones, modificaciones clínicas ni operaciones autónomas sensibles. Validar denegación por sesión vencida, usuario, empresa, instalación o referencia de registro ajena.
6. Registrar dominio y widget propios para el futuro portal y sitio público. El visitante puede recibir orientación general y solicitar atención humana. El portal verifica la identidad y autorización del paciente antes de revelar datos privados.

**Aceptación pendiente.** No hay contrato conversacional universal disponible para CAMI ni entrega autenticada probada desde su Centro. Usar datos sintéticos en todos los ensayos y someter cualquier fase clínica a autorización por separado.

## Email API

Consulte los scopes, remitentes, adjuntos, estados y recuperación Offline en el [contrato de Email API](CONTRATO_EMAIL_API.md). Su aplicación puede conservar SMTP o Microsoft Graph propios.

Para citas, avisos y comunicaciones autorizadas, verifique primero la pertenencia del perfil por empresa e instalación. Elija la identidad de correo y el propósito según las reglas de CAMI. Conserve fuera de asuntos, claves de idempotencia y referencias de conciliación los datos clínicos. La aceptación de Email API dentro de CAMI todavía requiere QA del adaptador.
