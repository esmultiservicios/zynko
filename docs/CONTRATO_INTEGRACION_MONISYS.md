# Perfil de comunicaciones ZYNKO para MoniSys

Aplicar el [contrato común](CONTRATO_INTEGRACION_APLICACIONES.md) y el [contrato de Email API](CONTRATO_EMAIL_API.md). Este perfil define la incorporación. La validación del adaptador en MoniSys queda pendiente.

1. Registre empresa, integración y ambiente por perfil de monitoreo. Cree credenciales independientes para WhatsApp y Email API. En Email API, autorice un remitente verificado con el propósito elegido. En WhatsApp, compruebe canal, plantilla e idioma aprobados.
2. Use una operación diferente por transición de incidencia. La apertura, escalamiento y recuperación conservan identificadores distintos. La cola de MoniSys mantiene el cuerpo, la clave idempotente y el acuse original durante reintentos.
3. Al volver de Offline, consulte `v1/requests/status`. Verifique el ámbito antes de recuperar. Trate `accepted` como aceptación y concilie `uncertain` con evidencia del proveedor antes de un nuevo intento.
4. En el receptor HTTPS verifique HMAC, vigencia y pertenencia antes de registrar `event_id` o cambiar un estado. Tras una rotación confirme la empresa e integración originales con `v1/health`.
5. Mantenga un medio de alerta independiente para la caída total de ZYNKO. SMTP o Microsoft Graph propios siguen disponibles como transportes alternativos. El cambio de transportista exige resolver el acuse de la solicitud anterior.

Ensaye alertas, recuperación, pérdida del acuse, credencial sucesora, firma inválida y recuperación Offline con datos sintéticos del consumidor antes de autorizar envíos.
