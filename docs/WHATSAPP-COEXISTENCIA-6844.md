# WhatsApp Business por Coexistencia · 6844

El acceso adicional está en **Canales → Vincular canal → Conectar mi WhatsApp Business existente**. Lo ve únicamente la cuenta propietaria principal de ES MULTISERVICIOS en su propia sesión. Usa un cupo de WhatsApp y requiere acceso a Bandeja. El canal empieza en modo **Solo atención humana** para que el propietario pueda responder desde Bandeja o desde el celular. Las campañas siguen usando su canal de envío habitual.

## Preparación en Meta y WEB01

1. En **Meta for Developers → aplicación de ZYNKO → WhatsApp → Embedded Signup Builder**, usa una configuración de Facebook Login for Business de Embedded Signup v4 con el producto WhatsApp. La aplicación debe estar autorizada por Meta para Coexistencia y el dominio HTTPS de ZYNKO debe estar permitido para el SDK. La cuenta que complete el asistente debe tener acceso a los activos del portafolio. Confirma que se concedan `whatsapp_business_management` y `whatsapp_business_messaging`.
2. En la configuración externa de WEB01, pon ese identificador en `META_COEXISTENCE_CONFIG_ID`. Conserva `META_APP_ID`, `META_APP_SECRET`, `META_WEBHOOK_VERIFY_TOKEN` o el `META_VERIFY_TOKEN` vigente, y las claves locales de cifrado. Dejar vacía la variable nueva pausa esta opción. Los interruptores anteriores se conservan para sus flujos actuales.
3. En **Meta → WhatsApp → Configuración → Webhook**, verifica que la app use el endpoint HTTPS vigente de ZYNKO (`/provider-webhook.php`) y que tenga `messages` y `smb_message_echoes` habilitados para WhatsApp Business Account. Conserva todas las suscripciones y callbacks existentes. Si la WABA usa una anulación de callback, verifica que entregue al mismo endpoint. El asistente comprueba la suscripción de esta app a la WABA y la agrega solo si falta. No requiere cambios SQL.

## Autorización y comprobación

1. Ingresa como propietario. Abre el acceso nuevo, elige en Meta **conectar una app de WhatsApp Business existente** y selecciona el número terminado en **6844**. Si aparece un flujo de alta de número nuevo, eliminación o migración, cancélalo.
2. En el celular con WhatsApp Business actualizado, abre el mensaje de la cuenta oficial de Facebook Business. Toca **Conectar → Conectar con la plataforma empresarial → Confirmar** y completa el código o la confirmación que muestre Meta. Termina el asistente en el navegador. Este recorrido no solicita a Meta la importación de contactos o historial.
3. Comprueba que aparezca **WhatsApp Business · 6844** por separado. El estado **Conectado** exige que Meta confirme el número dentro de la WABA, el permiso de mensajería, el uso simultáneo de la app y Cloud API y la suscripción de ZYNKO al webhook. Si ZYNKO ya conoce el número o el activo, detiene el alta para preservar el canal y el historial existentes.
4. Desde otro teléfono, envía un mensaje nuevo al **6844**. Comprueba que aparezca una sola vez en Bandeja bajo el canal nuevo. Responde desde esa misma conversación y confirma que el teléfono remitente lo reciba. Envía también una respuesta desde la app WhatsApp Business y comprueba que siga operativa. Comprueba que el WhatsApp previamente vinculado y Messenger conservan sus estados y que los tres accesos anteriores siguen disponibles.

Si Meta no ofrece Coexistencia, revisa la elegibilidad del número en el asistente y la configuración, permisos y estado de la aplicación en Meta. Si falla la suscripción, conserva el webhook vigente y comprueba su configuración y la WABA antes de reintentar. Si falla un alta local después de que Meta aceptó la suscripción, reabrir el asistente consulta la suscripción existente antes de crearla. Desactivar la configuración local pausa nuevos intentos sin desconectar la app móvil ni la WABA.

## Validación local

En PHP y MySQL aislados, con Graph simulado, se verificaron los permisos del propietario, el rechazo de otro administrador y otra empresa, CSRF, la creación independiente con credencial cifrada y vigencia, los canales existentes sin cambios, el webhook firmado con deduplicación y la respuesta saliente en el mismo hilo de Bandeja. Sin confirmación de la app móvil o de la suscripción, el alta queda rechazada. La prueba reproducible `php tests/meta-coexistence-smoke.php` cubre el contrato de Graph sin usar credenciales reales.

La autorización del número, la entrega real bidireccional en WEB01 y la comprobación del teléfono siguen pendientes.

[Guía oficial de Coexistencia de Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/onboarding-business-app-users) · [Versiones de Embedded Signup](https://developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/versions)
