# Threads en ZYNKO v2.31.198

## Alcance

Canales → Threads admite vinculación OAuth y validación de un token manual antes de reemplazar una credencial válida. Actividad pública permite consultar publicaciones, respuestas, menciones y métricas que Meta haya autorizado. Las respuestas y menciones entrantes tienen un hilo público en Bandeja. El agente puede usar el editor, respuestas rápidas de texto, sugerencias de NIVO, asignación, categorías y seguimientos internos. Publicar un texto o responder requiere una confirmación explícita. Las interacciones se agrupan por publicación y se deduplican por activo y ID de Meta. El contenido multimedia se consulta mediante su enlace de Threads cuando la API lo devuelve.

Threads usa la API pública oficial. Los mensajes privados quedan fuera del conector. El token de la cuenta habilita únicamente sus permisos concedidos. La duplicación, publicación automática por NIVO o Flows y el reenvío a otros canales se excluyen de este conector.

[API oficial](https://www.postman.com/meta/threads/documentation/dht3nzz/threads-api) · [Referencia de publicaciones](https://developers.facebook.com/documentation/threads/reference/publishing) · [Respuestas](https://developers.facebook.com/documentation/threads/retrieve-and-manage-replies/replies-and-conversations) · [Menciones](https://developers.facebook.com/documentation/threads/threads-mentions)

## Configuración externa

| Variable | Uso |
|---|---|
| `APP_URL` | URL externa HTTPS ya configurada, `https://zynkocloud.app` en WEB01. |
| `THREADS_APP_ID` | ID del caso de uso Threads, `1789198752371715`. La App principal de ZYNKO permanece configurada para los demás canales. |
| `THREADS_APP_SECRET` | Secreto del caso de uso Threads. Se guarda en la configuración externa privada. |
| `THREADS_WEBHOOK_VERIFY_TOKEN` | Valor aleatorio dedicado para el desafío de Meta. Se requiere al registrar el webhook. |
| `THREADS_CALLBACK_SECRET` | Opcional. Secreto de firma del caso de uso en Meta, si difiere de `THREADS_APP_SECRET`. El conector valida con un solo secreto efectivo. |

Conservar las claves de cifrado existentes de ZYNKO. El token de usuario se entrega por OAuth o se introduce en el campo privado del modal. El token manual debe pertenecer a esta aplicación y a la cuenta que se pretende vincular. Meta confirma su identidad, vigencia y permisos. El servidor convierte la autorización OAuth de corta duración en un token largo. La tarea programada renueva un token largo vigente cuando le quedan menos de siete días y cumple la antigüedad oficial. Si expiró el token o el permiso de acceso a los datos, volver a autorizar. En perfiles privados la renovación del token no prolonga por sí sola el permiso. [Autorización oficial](https://developers.facebook.com/documentation/threads/get-started/get-access-tokens-and-permissions) · [Vigencia y renovación](https://developers.facebook.com/documentation/threads/get-started/long-lived-tokens) · [Inspección del token](https://developers.facebook.com/documentation/threads/troubleshooting/debug-access-token)

## URLs de producción

| Campo en Meta | URL |
|---|---|
| Redirect Callback URL | [https://zynkocloud.app/threads-oauth.php](https://zynkocloud.app/threads-oauth.php) |
| Uninstall / Deauthorize Callback URL | [https://zynkocloud.app/threads-uninstall.php](https://zynkocloud.app/threads-uninstall.php) |
| Delete / Data Deletion Requests URL | [https://zynkocloud.app/threads-delete.php](https://zynkocloud.app/threads-delete.php) |
| Webhooks de Threads | [https://zynkocloud.app/threads-webhook.php](https://zynkocloud.app/threads-webhook.php) |

OAuth comprueba un estado de un solo uso vinculado al usuario, a la empresa y a la sesión vigente. La baja elimina la credencial local y cancela la sincronización. El callback de eliminación firma la confirmación, purga datos activos de Threads asociados a esa cuenta e informa el resultado en una URL sin datos personales. Ante una restauración, respetar la retención privada y volver a aplicar las solicitudes de eliminación posteriores al respaldo antes de abrir el entorno. Usar los identificadores de Meta que puede consultar el propietario en el panel de eliminación de datos. El comprobante público no permite recuperar la identidad. La baja local no revoca permisos en Meta. La revocación en Meta se hace desde la configuración de la cuenta autorizada. [Configuración del caso de uso](https://developers.facebook.com/documentation/development/create-an-app/threads-use-case) · [Eliminación de datos](https://developers.facebook.com/documentation/development/create-an-app/app-dashboard/data-deletion-callback)

## App Review y vinculación

1. Publicar el candidato siguiendo la [guía WEB01](CPANEL_GIT_DEPLOYMENT.md). Aplicar el bloque de contexto comercial y el bloque Threads del SQL consolidado desde v2.31.197. Confirmar las tablas `threads_items`, `threads_publications` y `threads_data_requests` en el preflight.
2. Registrar las URLs exactas en el caso de uso Threads. Agregar el subcaso de webhooks. Configurar los campos `moderate.replies`, `moderate.delete`, `interaction.mentions` y `interaction.publish` con su token de verificación. La recepción verifica firma y App ID. La tarea programada consulta la API oficial para recuperar actividad pendiente y avanzar los cursores.
3. Con un propietario o administrador autorizado, abrir Canales → Vincular → Threads. Usar **Autorizar en Threads** o pegar un token de usuario emitido para esa aplicación y guardar. En la reconexión seleccionar el canal existente. Desvincular elimina el token local y conserva el historial hasta que se solicite su eliminación.
4. En Actividad pública, sincronizar y comprobar identidad, publicaciones paginadas, respuestas y menciones de cuentas de prueba. Confirmar métricas y distinguir el resultado del webhook de los datos recuperados por consulta. En Bandeja, verificar el rótulo público y confirmar una respuesta de prueba autorizada. Un resultado incierto de publicación se comprueba en Threads antes de intentar un envío nuevo.
5. Para operar con cuentas ajenas al grupo de testers, solicitar el acceso aplicable en Meta para `threads_basic`, `threads_content_publish`, `threads_read_replies`, `threads_manage_mentions` y `threads_manage_insights`, según la función demostrada. Presentar el flujo de autorización, ejemplos de cada permiso y el recorrido de eliminación de datos. La entrega en vivo de webhooks depende del nivel de acceso, modo de la aplicación, verificación del negocio y visibilidad de la cuenta según el caso. Las menciones sin acceso avanzado se limitan a testers. [Webhooks y requisitos](https://developers.facebook.com/documentation/threads/webhooks) · [Acceso avanzado](https://developers.facebook.com/documentation/development/graph-api/overview/access-levels)

## Cron

Registrar una sola tarea bajo la cuenta de la aplicación. Mantener los cron existentes.

```cron
*/5 * * * * cd /home/esmultiservicios/public_html/zynkocloud.app && /opt/cpanel/ea-php85/root/usr/bin/php bin/threads-sync.php
```

La tarea omite mantenimiento, toma un bloqueo exclusivo y muestra contadores. La primera ejecución de producción debe realizarse con la cuenta autorizada seleccionada y con los registros del proveedor disponibles para contrastar el resultado. Mantener los logs en el espacio privado. Los errores se expresan sin tokens ni cuerpos de la API.
