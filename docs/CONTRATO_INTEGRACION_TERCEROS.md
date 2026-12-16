# Perfil de comunicaciones ZYNKO para terceros

Aplicar el [contrato común](CONTRATO_INTEGRACION_APLICACIONES.md) y el [contrato de Email API](CONTRATO_EMAIL_API.md). El proveedor ofrece los endpoints y su QA. Cada consumidor requiere aceptación de su propio perfil y proveedor.

1. Defina el vínculo por empresa e integración, y seleccione un ambiente de correo o canal de WhatsApp autorizado. Almacene los Bearer y los secretos de webhook en el servidor. Restrinja IP y scopes. Compruebe siempre `tenant_id` e `integration_id` mediante `v1/health`.
2. Para WhatsApp use el catálogo aprobado del canal, idioma y parámetros de cada plantilla. Para Email API obtenga la identidad verificada del propósito, consulte la versión de plantilla y respete los límites de adjuntos.
3. Guarde operación, ámbito, contenido original, clave idempotente y acuse en la cola propia. Concilie pérdidas de respuesta mediante `v1/requests/status`. Un estado aceptado por SMTP o Graph no confirma entrega. Para estados inciertos se requiere evidencia del proveedor antes de reenviar.
4. Suscriba eventos en el servicio correspondiente. Verifique HMAC y ventana temporal, deduplique por `event_id` y confirme el vínculo. Durante una rotación recupere solicitudes con la clave sucesora de la misma integración. Concilie por REST si el receptor estuvo Offline.
5. SMTP o Microsoft Graph propios son alternativas válidas. Evite redirigir automáticamente una solicitud incierta hacia otro proveedor.

La aplicación conserva consentimiento, destinatarios, contenido y reglas del negocio. El QA propio debe probar cancelación, desactivación de credenciales, datos ajenos y acuse incierto sin envíos reales.
