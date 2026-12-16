# NIVO Web Chat Universal · v2.31.198

## Español

1. Abra **NIVO Web Chat → Instalación en sitios web** con un usuario propietario o administrador de la empresa. Guarde el widget base y habilite su canal Web Chat. El plan controla el acceso al canal y el número de instalaciones.
2. Autorice el dominio y asigne un código de aplicación estable. Use `izzy`, `izzy_pos`, `cami`, `monisys` o un código propio, según el sitio responsable. Para dos aplicaciones en un mismo dominio, cree dos instalaciones y cargue solo un código por página. Los dominios con y sin `www` cuentan como un mismo destino.
3. En **Editar sitio autorizado**, ajuste título, subtítulo, bienvenida, logotipo HTTPS del dominio, color, idioma, tema, posición, apertura, sonido, horario y encuesta. Los valores vacíos heredan la configuración habitual. El horario usa la zona de la empresa y cubre los días y la franja configurada. Fuera del horario, los nuevos mensajes quedan para el equipo. La encuesta admite las tres preguntas actuales, se puede deshabilitar por sitio y conserva la primera respuesta confirmada.
4. En **Conocimiento público del sitio**, seleccione el producto y agregue solo las fuentes aprobadas aptas para publicar. Una fuente revocada o movida de producto deja de participar. Al mantener el perfil sin producto se pueden seleccionar fuentes sin producto y consultar las guías públicas de ZYNKO aprobadas para esa empresa. Si una instalación anterior usaba fuentes internas aprobadas, revise y seleccione manualmente las que autoriza a exponer. Las fuentes de integración, las consultas operativas y las herramientas de API privada quedan fuera de este canal. Los textos y respuestas estáticas de flujos y reglas habilitados en Web Chat siguen siendo contenido que publica el administrador.
5. Copie el código exacto del sitio y péguelo una vez en la página HTTPS que mostrará el chat. Use el mismo código en las páginas del mismo sitio que deban recuperar la conversación. El navegador conserva un token propio de la instalación. La sesión privada de IZZY, CAMI, MoniSys u otro consumidor es independiente. Nunca pase identificadores de sesión, credenciales privadas ni datos sensibles al código de inserción.
6. Desde el dominio autorizado, abra el widget, escriba un mensaje sintético y verifique que aparezca en **Bandeja**. Solicite un agente, compruebe el estado real de atención y finalice el chat. Valide la encuesta y recargue para recuperar el historial de la sesión. Presione **Iniciar nuevo chat** cuando desee una conversación nueva. Un cambio de dominio genera un código nuevo y corta el acceso del dominio anterior. Deshabilitar la instalación limita el acceso sin borrar conversaciones.

La tarjeta muestra el último inicio registrado. El diagnóstico de solo lectura es `POST /webchat-api.php?key=CLAVE_DEL_SITIO` con JSON `{"action":"site_check"}` y el `Origin` real del sitio. HTTP 200 indica dominio y código autorizados y canal conectado. HTTP 403 indica código, dominio, empresa o plan no autorizado. HTTP 409 indica que falta un canal conectado. El diagnóstico no envía mensajes ni prueba el recorrido a Bandeja. El sondeo institucional autenticado de **Salud del sistema** conserva sus credenciales y contrato propios.

Si el sitio publica una política CSP, permita el origen HTTPS de ZYNKO en `script-src` y `connect-src` y el WSS autorizado cuando se use tiempo real. Compruebe la reconciliación HTTP si WSS no está disponible.

## English

1. Open **NIVO Web Chat → Website installation** as the company owner or administrator. Save the default widget and enable its Web Chat channel. Your plan controls channel access and the number of installations.
2. Authorize the host and enter a stable application code such as `izzy`, `izzy_pos`, `cami`, or `monisys`. Third parties may use their own code. When two applications share a domain, create separate installations and insert one snippet per page. The host and its `www` variant share the same authorization.
3. Edit the installation to set the heading, subtitle, welcome, HTTPS logo hosted on the site domain, color, language, theme, position, opening behavior, sound, business hours and survey. Blank settings inherit their defaults. Hours use the company's time zone. After hours, new messages are saved for the team. A survey can be disabled per site and its first confirmed answer is preserved.
4. Select the product and only approved materials that all visitors to this site may read. A revoked source or a source moved to another product is excluded. A site without a product can expose selected unassigned sources and the approved ZYNKO public guides for its company. If an older installation used internally approved material, explicitly select the sources you intend to publish. Authenticated operational tools and integration sources are outside this channel. Administrators still publish any static responses in rules and flows enabled for Web Chat.
5. Copy the installation snippet into the HTTPS page once. Use the same snippet across pages in that installation to recover the conversation. The browser holds an installation-specific token. Keep authenticated consumer sessions, credentials and sensitive data separate from the public embed.
6. Open the widget on the authorized host, send a synthetic message and check **Inbox**. Request an agent, verify the handoff state, end the chat and submit the survey. Refresh to recover the existing session and use **Start a new chat** for a fresh conversation. A domain change issues a new snippet and removes access from the previous domain. Disabling an installation preserves the stored conversation.

The card shows the last recorded bootstrap. The read-only diagnostic is `POST /webchat-api.php?key=INSTALLATION_KEY` with `{"action":"site_check"}` and the real browser `Origin`. HTTP 200 confirms authorization and the connected channel, HTTP 403 indicates an unauthorized code, host, account or plan, and HTTP 409 indicates a missing connected channel. This probe makes no delivery attempt. The authenticated institutional probe in **System health** keeps its own contract.

If the site has a CSP, allow the ZYNKO HTTPS origin in `script-src` and `connect-src`, and the authorized WSS origin for real-time updates. Verify that HTTP reconciliation works when WSS is unavailable.

## Publicación / Release

- Ensaye `database/upgrade-omnichannel.sql` y su reejecución, luego ejecute `php bin/security-preflight.php` desde el candidato. Test that the migration is repeatable before running deployment preflight. The migration keeps existing keys and data.
- Actualice código y widget juntos. Publish the code and widget together. El carril público utiliza conocimiento local autorizado y respuestas de flujos sin operaciones privadas. The public channel uses allowed local knowledge and flows without private operations.
- Sincronice las guías oficiales de una empresa autorizada con `php bin/nivo-documentation-sync.php --apply UUID_EMPRESA`. Review the bilingual help and preserve the company's publication decisions.
- El contrato de [NIVO privado / Private NIVO](CONTRATO_NIVO_CONTINUIDAD.md) aplica a los widgets autenticados que consultan datos de IZZY, POS, CAMI, MoniSys u otros consumidores.

QA dirigido / Targeted QA en una instancia desechable de loopback:

```text
python -X utf8 -B tests/inbox-http.py --webchat-universal --php RUTA_PHP --mysql RUTA_MYSQL --port PUERTO_QA --api-rotation RUTA_OPENSSL --edge RUTA_EDGE
```

`--api-rotation` proporciona OpenSSL para HTTPS local en este modo. In this mode it supplies OpenSSL for QA HTTPS. Si se usa `--evidence`, indique una carpeta de Laragon fuera del repositorio y de publicación.
