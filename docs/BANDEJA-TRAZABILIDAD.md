# Bandeja omnicanal en ZYNKO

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
