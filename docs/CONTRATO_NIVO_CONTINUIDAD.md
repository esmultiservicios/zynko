# Continuidad nativa de NIVO IA · Fases 2.1 y 2.2

## NIVO Universal · instalaciones privadas administradas

La configuración externa `ZYNKO_NATIVE_HELP_INSTALLATIONS` sigue registrando el principal técnico. Use una referencia nueva por aplicación, instalación y ambiente para incorporar una aplicación a NIVO privado. La entrada debe incluir `managed: true`, `continuity: true`, `secret` hexadecimal de 64 caracteres, `ip` exacta tal como llega a PHP, `application` estable de hasta 32 caracteres, `product` igual al nombre de la solución de conocimiento, `companies`, `modules` y `tools`. Ejemplo de estructura deliberadamente sin credencial:

```json
{
  "managed": true,
  "continuity": true,
  "application": "izzy_enterprise",
  "product": "IZZY",
  "companies": {"empresa-qa": 41},
  "modules": {"facturas": "Facturación", "clientes": "Clientes"},
  "tools": {"facturas": {"invoice.balance": "invoices:read"}}
}
```

1. Un propietario o administrador abre **APIs e Integraciones → Conexiones → NIVO privado**. Autoriza la instalación, los módulos y únicamente las herramientas de lectura necesarias. El registro privado define el máximo permitido. La configuración de la empresa limita ese registro y el permiso actual del usuario limita cada solicitud. Los planes deben permitir API, Integraciones y NIVO. El piloto conserva su instalación y sus rutas anteriores.
2. Desde el servidor del consumidor, llame `POST /api.php?r=v1/native/capabilities` con los mismos tres encabezados HMAC de `v1/native/turn`, usando `v1/native/capabilities` en el texto que firma. Envíe `company`, `actor`, `session`, `module`, `permission` (`<module>:read`), `tool_permissions` (lista de permisos vigentes) y `language`. Obtendrá `application`, `installation`, `module`, `module_name`, `modes`, `tools` (`{code,permission}`) y `diagnostic` (`policy_revision`, `knowledge: approved|missing`, `owner_api: not_checked`). La firma y el diagnóstico comprueban el vínculo con ZYNKO. La disponibilidad de la API propietaria se verifica en el adaptador.
3. Para datos reales, el adaptador selecciona una operación descubierta y envía `mode: operation`; solo ejecuta la API propietaria tras recibir `dispatch`. Cada código se vincula en el servidor a un endpoint de lectura preconfigurado. Revalide identidad, pertenencia al tenant, módulo y permiso justo antes de consultar y antes de devolver datos. El adaptador controla paginación y errores de su API. Notifique a ZYNKO el estado de la lectura con `mode: result`, `outcome` y, cuando corresponda, `reference` opaca o folio mínimo. El adaptador presenta los datos autorizados obtenidos de su API. No envíe historias clínicas, archivos, credenciales ni listados como contexto.
4. Use `mode: procedure` para procedimientos del módulo, o `mode: general` para saludos y conversación general sin invocar herramientas ni bases de conocimiento. En `auto`, expresiones sociales reconocidas mantienen una aclaración pendiente. Una búsqueda ambigua de intención puede pedir aclaración para que el adaptador seleccione `procedure` u `operation`. Los turnos de procedimiento y operación usan el mismo motor y entregan sus resultados por separado.
5. Al navegar, firme usando el módulo de destino y sus permisos actuales. Envíe `mode: navigate` y `context` del módulo que deja. Para volver, incluya `resume_context` previamente guardado para el destino. El token de salida verifica únicamente la identidad de la conversación. El servidor valida el token de destino con su propio módulo, idioma y permisos. La respuesta devuelve `kind: navigation`, `status: ready`, `context`, `revision` y, si corresponde, `pending`. Mantenga un token y revisión por módulo en el servidor. Si cambia el permiso del destino, descarte su token y empiece un contexto nuevo. Un cambio de política invalida los contextos emitidos con su revisión anterior. Deshabilitar o revocar impide descubrimiento, turnos y resultados posteriores.

### Contrato del widget autenticado del consumidor

El navegador se comunica únicamente con un endpoint del propio consumidor. El consumidor autentica su sesión y CSRF, determina empresa, usuario, módulo y permisos en el servidor, y mantiene un identificador aleatorio de conversación distinto del identificador de la cookie. La instalación privada funciona sin sitio, clave ni conversación de NIVO Web Chat público. El navegador no recibe HMAC, token de ZYNKO, credenciales de APIs ni endpoints de herramientas.

| Operación de interfaz | Solicitud del widget al backend del consumidor | Respuesta del backend al widget |
| --- | --- | --- |
| Inicializar o navegar | `action: capabilities` o `action: navigate`, con `module` solicitado para validación | `module`, `capabilities` visibles y, al retomar, pregunta pendiente saneada. El backend descubre primero el destino con los permisos de esa sesión. |
| Enviar | `action: turn`, `client_turn_id` único, `text` y `module` solicitado | `client_turn_id`, `kind` (`general`, `procedure`, `operation` o `clarification`), `status` y `reply`. Formatee los datos reales a partir de la lectura autorizada. |
| Conciliar | Repetir el mismo `client_turn_id` si se pierde el acuse | Devolver la respuesta ya guardada o el estado del turno pendiente. Serialice por conversación y descarte revisiones antiguas. |

Los nombres anteriores son el contrato de referencia del proxy del consumidor, no rutas públicas de ZYNKO. En el widget represente contenido como texto o mediante un renderizador sanitizado. Mantenga espera solo mientras haya una petición activa. Ante sesión expirada, solicite autenticación; ante permiso revocado, actualice capacidades y elimine el contexto afectado. Limpie el estado al cerrar sesión o cambiar empresa. ZYNKO no transmite una consulta del widget a un canal de mensajería.

### Adopción por aplicación

| Aplicación | Registro e integración requerida |
| --- | --- |
| IZZY Empresarial | Use `izzy_enterprise` y una referencia privada nueva. Al adaptar `ajax/nivo-billing-help.php`, conserve la aclaración en Facturación, conecte su API de consulta de folios y habilite Clientes u otros módulos por separado. Mantenga la referencia del piloto mientras se valida el nuevo recorrido. |
| IZZY Restaurante POS | Use `izzy_pos` con identidad independiente de Empresarial. Vincule pedidos o cierres a lecturas propias del POS y revalide sucursal y perfil. Si un nodo está Offline, informe el estado del origen y la última confirmación disponible. |
| CAMI | Use `cami` y separe procedimientos y datos sensibles por módulo. Autorice cada consulta de citas, expedientes o documentos en su API con auditoría y devuelva a ZYNKO solo el resultado técnico mínimo. |
| MoniSys | Use `monisys` y herramientas de lectura separadas para incidencias, alertas y servicios. Valide ámbito de empresa e instalación y preserve las referencias originales. |
| Futuros consumidores | Registre un código de aplicación estable, una referencia por instalación y herramientas de lectura. Acepte cada operación con datos sintéticos antes de habilitar activos reales. |

### QA y publicación de la Fase 2.2

Use el comando de la Fase 2.1 con `--nivo-universal` en lugar de `--nivo-native-turn`. La política utiliza `tenant_integration_connections`; no requiere delta SQL nuevo, Cron ni WebSocket. Ejecute preflight del candidato, sincronice la guía ES/EN con `php bin/nivo-documentation-sync.php --apply UUID_EMPRESA` para la empresa autorizada y habilite instalaciones por separado. La aceptación productiva requiere las APIs, credenciales y permisos de cada consumidor.

## Responsabilidad de cada sistema

NIVO conserva el estado que distingue una guía, una consulta operativa, una aclaración y un resultado. El backend de la aplicación propietaria conserva la sesión autenticada, valida permisos efectivos y ejecuta las herramientas de su dominio. ZYNKO devuelve una instrucción estructurada para la consulta. Los datos de facturas, clientes, productos, existencias, citas o incidencias permanecen en el sistema propietario.

En la revisión de IZZY Empresarial, `ajax/nivo-billing-help.php` detecta una factura inicial y consulta coincidencias mediante `billingHelpOperation()`. Si encuentra varias, responde «Indica el folio completo» y retorna antes de guardar una aclaración. En el turno siguiente `billingHelpInvoiceIntent()` no reconoce el folio aislado y el proxy lo envía a `v1/native/help`. Allí corresponde orientación sobre el módulo, no una lectura de facturas. Incorporar la continuidad requiere adaptar el proxy de IZZY. Los demás consumidores deben conectar únicamente sus herramientas reales.

El indicador de espera pertenece al widget servido por ZYNKO. Ahora comprueba si llegó una respuesta posterior al turno, tanto en la respuesta HTTP como en el historial reconciliado o en tiempo real. Una respuesta anterior no valida un turno nuevo. Si termina la reconciliación breve sin respuesta, queda «Mensaje enviado».

## Solicitud y permisos

`POST /api.php?r=v1/native/turn` usa HTTPS y los encabezados `X-Zynko-Native-Installation`, `X-Zynko-Native-Time` y `X-Zynko-Native-Signature`. La firma HMAC-SHA256 usa el mismo secreto hexadecimal de la instalación y el texto `POST\nv1/native/turn\n<instalación>\n<epoch>\n<cuerpo JSON original>`. Se aplica la misma vigencia de 45 segundos y la IP del registro privado. El cuerpo admite hasta 8192 bytes. Requiere una instalación habilitada, un sitio autorizado inequívoco y plan con API y NIVO habilitados.

En la entrada de `ZYNKO_NATIVE_HELP_INSTALLATIONS`, conservar `secret`, `ip`, `domain`, `companies`, `modules` y `product`. Para adoptar el contrato, agregar `continuity: true`, `application` estable y el mapa `tools` por módulo, por ejemplo `{"facturas":{"invoice.balance":"facturas:read"}}`. No registrar herramientas de escritura. Los identificadores y permisos son del backend consumidor y se configuran explícitamente, no se deducen de texto enviado por usuarios.

Cuerpo ilustrativo, generado por el backend autenticado:

```json
{
  "company": "perfil-qa",
  "actor": 41,
  "session": "7dd370c14cd141918695740da36774bf",
  "module": "facturas",
  "permission": "facturas:read",
  "tool_permissions": ["facturas:read"],
  "language": "es",
  "mode": "operation",
  "tool": "invoice.balance",
  "question": "Saldo de la factura 123"
}
```

Use un identificador aleatorio hexadecimal de 32 a 64 caracteres, exclusivo de la conversación del usuario, en `session`. Derive usuario, compañía, módulo y permisos de la sesión del servidor. No vincule el contrato a un ID de sesión entregado por el navegador ni exponga el secreto al widget. Envíe la lista vigente de permisos en cada turno.

## Secuencia exacta

1. **Consulta operativa.** Envíe `mode: operation` con `tool` autorizada y, si se conoce, `reference`. ZYNKO devuelve `kind: operation`, `status: dispatch`, herramienta y referencia. Si la referencia está vacía, el consumidor ejecuta su búsqueda autorizada con la pregunta original. Para «¿y su saldo?» el consumidor puede pedir `use_last_reference: true` dentro de la misma herramienta.
2. **Coincidencias.** Tras ejecutar una lectura, envíe `mode: result` con el `context` del despacho y `outcome`. Los valores son `ok`, `ambiguous`, `not_found`, `unavailable` y `denied`. Si hay coincidencias, use `ambiguous`; el resultado incluye `status: waiting_input` y `pending: reference`. El consumidor muestra su lista autorizada y pregunta por el folio completo.
3. **Aclaración.** Envíe el folio exacto en `question`, con `mode: auto` y el contexto devuelto. ZYNKO devuelve `dispatch` para la misma herramienta. La referencia debe ser un identificador de hasta 80 caracteres que incluya un dígito. Revalide el permiso y consulte por el folio exacto en origen. Informe `ok` con la referencia confirmada cuando proceda. Si la entrada no identifica un documento, mantenga la aclaración. Una entrada ambigua de tipo no establecido devuelve `pending: intent`.
4. **Procedimiento.** Envíe `mode: procedure` para preguntas operativas de uso como «¿Cómo creo una factura?». Solo se consultan fuentes aprobadas del producto y módulo configurados. La respuesta devuelve `answer.reply`, `sources`, `topic` y `knowledge_status`. Para «¿Qué sigue?», reenvíe el contexto recibido. La guía debe incluir el marcador `Siguiente paso:` o `Next step:`. Un folio o una consulta con número de documento se devuelve como `consumer_action_required` y no se deriva a conocimiento.
5. **Cambio de ámbito.** Use un contexto por empresa, usuario, sesión, aplicación, instalación, producto, módulo, idioma y conjunto de permisos vigentes. Al navegar a otro módulo, inicie o recupere el contexto de ese ámbito exacto. Para iniciar conversación limpia use `mode: reset` o un nuevo identificador de sesión.
6. **Recuperación.** Guarde la última pareja `context` y `revision` en el backend de la aplicación, junto al identificador idempotente de su turno. El token dura 20 minutos, está cifrado y no contiene datos completos del documento. Serialice los turnos de una misma conversación y descarte respuestas que correspondan a una revisión anterior. Ante red o HTTP 503, conserve el último estado confirmado. Ante 403, vuelva a autorizar o abra otro contexto. Un 409 indica que la fase indicada no corresponde al contexto; concilie en el consumidor antes de ejecutar de nuevo. El servidor no consume tokens de un solo uso: el control contra reintentos duplicados sigue en la cola del consumidor. El contrato solo autoriza lecturas.

La ruta anterior `v1/native/help` se conserva para ayuda documental y su sondeo. Si recibe un folio aislado, devuelve un resultado operativo que corresponde atender al consumidor. El cambio del widget puede resolver el estado visual sin actualizar el proxy; el flujo del folio en IZZY requiere adoptar el contrato.

## Incorporación por consumidor

| Consumidor | Trabajo en su backend |
| --- | --- |
| IZZY Empresarial | En `ajax/nivo-billing-help.php`, guardar la aclaración desde la rama de coincidencias y enviar el folio al catálogo operativo por coincidencia exacta. Conservar faceta, referencia y revisión. Comprobar la sesión y el permiso en cada lectura. Mantener las preguntas de procedimiento en el recorrido de ayuda. |
| Restaurante POS | Declarar producto, módulo e instalación propios. Las referencias de pedidos, mesas y cierres solo se resuelven con herramientas aprobadas del POS. |
| CAMI | Separar guía operativa de consultas clínicas. Resolver citas o documentos en CAMI con autorización específica de su sesión; devolver a NIVO solo el estado y la referencia mínima. |
| MoniSys | Resolver incidencias, alertas y registros de monitoreo dentro de su ámbito autorizado. Conservar la continuidad del incidente al pedir un identificador más preciso. |
| Futuras aplicaciones | Registrar la instalación, el mapa de módulos y las herramientas de lectura, y validar primero con datos sintéticos. |

## Publicación y aceptación

1. Verificar el candidato v2.31.198 con `php bin/security-preflight.php` y el procedimiento de publicación de ZYNKO. Este cambio no agrega estructuras SQL, tareas de Cron ni procesos. Publicar el JavaScript junto al código y comprobar que Edge obtiene el archivo actualizado en el origen de cada instalación.
2. Revisar las guías pública y administrativa en ambos idiomas. Para incorporar el tema a una empresa autorizada, usar `php bin/nivo-documentation-sync.php --apply UUID_EMPRESA` y revisar el resultado en **NIVO IA → Conocimiento**. El sincronizador conserva la decisión editorial de cada empresa.
3. Habilitar la continuidad para cada consumidor autorizado en la configuración privada de la instalación y validar los planes, los módulos y sus herramientas. Mantener `v1/native/help` para consumidores que todavía no hayan adoptado el contrato.
4. Aceptar en QA por consumidor: buscar un documento sintético con varias coincidencias, enviar el identificador completo, pedir otra consulta sobre el mismo documento, cambiar de tema o módulo y repetir con una sesión o permiso distinto. Verificar un fallo transitorio sin perder la última revisión confirmada. Comprobar en Edge que una respuesta inmediata o diferida retira el estado de espera.

La regresión dirigida se ejecuta con `python -X utf8 -B tests/inbox-http.py --nivo-native-turn --php RUTA_PHP --mysql RUTA_MYSQL --port PUERTO_QA --api-rotation RUTA_OPENSSL --edge RUTA_EDGE`. Use una instancia desechable en loopback. `--api-rotation` aporta el ejecutable para levantar HTTPS local; este modo no ejecuta el QA de rotación. La prueba crea un esquema sintético y lo limpia tras la ejecución.
