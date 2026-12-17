# Plan Maestro de ZYNKO

## Cliente 360°, resumen de transferencia y publicación

Cliente 360° reutiliza los indicadores compartidos, secciones plegables y Select2 del sistema. El resumen mantiene su texto y su estado al plegarlo o volver al hilo durante la sesión de Bandeja. La publicación comprueba por HTTPS el contenido de los recursos estáticos modificados, incluidos los de otros módulos. La aceptación del candidato en WEB01 depende de un recibo exitoso y de verificar los recursos servidos. [Continuidad](ZYNKO-2.31.165-r12-continuidad.md) · [Publicación](CPANEL_GIT_DEPLOYMENT.md).

## Acabados Premium y vistas de registros

El editor de Bandeja monta el formato enriquecido durante el render inicial. El espacio útil de administración crece con el contenido, y KPI, tarjetas y botones consumen las reglas de espaciado compartidas. Las preferencias de Detalle y Miniaturas se guardan por usuario y módulo en Directorio, Seguimientos, Productos y servicios, Canales, Usuarios, Empresas y Planes. Las vistas especializadas de Bandeja y reportes conservan su presentación.

## Bandeja Premium · Distribución y editor

En escritorio y tablet, los paneles ocupan el espacio disponible según su visibilidad. La barra permite restaurar la distribución y el editor puede plegarse sin descartar el borrador. Teléfono conserva un panel a la vez. Los controles de voz, video y pantalla compartida muestran su indisponibilidad mediante el tooltip compartido. La implementación de las comunicaciones avanzadas sigue pendiente en Fase 6E. [Guía ES/EN](EDITOR_OMNICANAL.md).

## Fase 6B · Clasificaciones y bandejas personalizadas

Clasificaciones reutiliza las cuentas de canal, asignaciones, categorías, oportunidades y agenda comercial. Las vistas guardan filtros y visibilidad, y su aplicación conserva el hilo y borrador. Los contadores se consultan al abrir Clasificaciones, y el filtrado usa la lista paginada existente. [Guía ES/EN](CLASIFICACIONES_BANDEJA.md).

## Fase 6A · Editor y adjuntos de Bandeja

El editor recupera archivos, notas de voz y texto asociado por empresa, usuario, conversación y cuenta durante 24 horas. El envío reutiliza los archivos preparados y registra la posición de cada acuse. Los adjuntos aparecen compactos y el visor se abre a petición. En pantallas estrechas, Más herramientas agrupa formato, respuestas rápidas y opciones del canal. Instagram con Facebook Login usa la carga binaria oficial. Queda pendiente la aceptación con proveedores reales. [Guía ES/EN](EDITOR_OMNICANAL.md).

## Fase 5 · Segundo factor por WhatsApp

Seguridad comparte el motor TOTP de Google y Microsoft y los códigos de recuperación. Una empresa puede autorizar WhatsApp Cloud API para roles específicos mediante una plantilla Authentication aprobada. Cada usuario comprueba el número y elige el método preferido. Service Monitor depura los desafíos y contadores vencidos. La aceptación con Meta queda pendiente de una línea institucional y una prueba autorizada. [Operación ES/EN](SEGURIDAD_2FA.md).

## Fase 4 · Clientes y gestión comercial

El directorio independiente reúne filtros, indicadores y paginación. Cliente 360° comparte su expediente comercial con Bandeja. El catálogo de interés reutiliza los productos de NIVO, y las oportunidades y actividades quedan en el historial del cliente. La agenda y los avisos privados comparten el consumidor existente. La aceptación de los transportes externos depende de una prueba autorizada de cada identidad y canal. [Guía de operación ES/EN](CLIENTES_COMERCIAL.md).

## Fase 3 · NIVO Web Chat Universal

Una empresa administra instalaciones por aplicación y dominio en el widget existente. Cada instalación tiene código, perfil, encuesta, fuentes publicadas y sesiones independientes. El motor local, los flujos publicados, la Bandeja y el monitor institucional conservan su función. Los visitantes pueden consultar material publicado y pedir atención humana. La ejecución de herramientas privadas sigue en NIVO autenticado. [Contrato y verificación de instalación](CONTRATO_NIVO_WEB_CHAT.md).

La aceptación productiva de IZZY, Restaurante POS, CAMI, MoniSys y terceros requiere autorizar sus dominios, comprobar sus códigos desde las páginas reales y revisar la publicación de las fuentes de cada empresa y producto.

## Fase 2.2 · NIVO IA Universal

NIVO privado registra aplicaciones e instalaciones confiables en la configuración externa y reutiliza las conexiones empresariales para autorizar módulos y herramientas de lectura. El descubrimiento firmado y la navegación de `v1/native/turn` vuelven a validar empresa, usuario, módulo y permisos. Las consultas se ejecutan con las APIs propietarias desde el adaptador autenticado y las guías provienen del conocimiento aprobado. [Contrato y adopción por aplicación](CONTRATO_NIVO_CONTINUIDAD.md).

La aceptación de IZZY, Restaurante POS, CAMI y MoniSys depende de que sus adaptadores conecten las operaciones y permisos propios. El piloto de Facturación conserva su recorrido.

## Fase 2.1 · Continuidad conversacional de NIVO IA

El diálogo nativo puede conservar referencias, aclaraciones y preguntas de procedimiento por sesión y ámbito autorizado. El widget compartido actualiza la espera según las respuestas recibidas. Las aplicaciones conservan la ejecución de las consultas de datos y la autorización de sus usuarios. [Contrato y adopción](CONTRATO_NIVO_CONTINUIDAD.md).

El QA local cubre el protocolo HTTPS con datos sintéticos y las guías aprobadas en ES/EN. La aceptación del folio en IZZY Empresarial queda pendiente del cambio en su adaptador. Restaurante POS, CAMI y MoniSys requieren habilitación explícita y validación de sus propias herramientas antes de aceptar el recorrido.

## Estado de cierre de Fase 1

| Estado | Alcance |
| --- | --- |
| Implementado | Navegación Premium, Ayuda pública y administrativa ES/EN, catálogo compartido de guías aprobadas, WhatsApp API, Email API, Threads y eventos autenticados. |
| Probado | Email API, preflight y delta oficial reejecutable en MariaDB 10.11.20 con PHP 8.5.13, en base aislada. |
| Pendiente de aceptación | Cuentas y suscripciones reales de Meta, transportes SMTP/Graph autorizados, receptores de eventos y colas Offline de los consumidores. Publicar las guías aprobadas en cada empresa autorizada forma parte de la activación. |
| Bloqueado por autorización externa | Validación productiva con proveedores y activos reales hasta que sus responsables habiliten las pruebas. Los pendientes históricos conservan sus condiciones. |

[Guía de publicación](CPANEL_GIT_DEPLOYMENT.md) · [Contrato común](CONTRATO_INTEGRACION_APLICACIONES.md) · [Email API](CONTRATO_EMAIL_API.md).

## Fase 1.1 · Reestructuración funcional de la navegación

Los menús y el buscador comparten los destinos visibles según permisos y planes. El controlador de cada ruta sigue aplicando los permisos del servidor.

| Responsabilidad | Destinos de la fase 1.1 |
| --- | --- |
| Inicio y Bandeja | Resumen, inicio guiado, conversaciones y sin asignar. |
| Clientes | Búsqueda por cliente en Bandeja, Cliente 360°, conversaciones con seguimiento y actividad del cliente. |
| Comunicaciones | Canales, conexión, salud del webhook, proveedor y recepción de correo, plantillas por canal y campañas. |
| NIVO IA y NIVO Web Chat | Política, conocimiento, aprendizaje, herramientas, proveedor de IA, transferencia, configuración del widget y sitios autorizados. |
| Automatización | Editor, plantillas, simulador, constructor de automatizaciones y reglas. |
| APIs e Integraciones | Catálogo, conexiones, credenciales, permisos, webhooks, historial y guía REST. |
| Reportes y Facturación y pagos | Indicadores, encuestas, historial de correo y suscripción. |
| Organización | Identidad, marca, usuarios, roles, equipos y departamentos. |
| Administración de plataforma y Ayuda | Empresas, planes, incidencias, salud, monitor, logs, Meta, portal, entorno y documentación, según permisos. |
| Mi cuenta | Perfil, Seguridad, Preferencias y Notificaciones. |

El directorio abre el buscador de clientes de Bandeja. Cliente 360° y Actividades reutilizan la ficha y el modal existentes. Las plantillas de comunicación se seleccionan en su canal. Perfil consulta la identidad de sesión y las acciones de seguridad siguen en su pantalla original. [Inventario de partida](INVENTARIO_REESTRUCTURACION_ZYNKO.md) · [Continuidad](ZYNKO-2.31.165-r12-continuidad.md).

## Fases 1.2 y 1.3 · Administración interna

APIs e Integraciones reúne accesos a catálogo, credenciales, webhooks, historial y diagnóstico en la ruta existente. NIVO IA y NIVO Web Chat conservan sus controles visibles y limitan el ancho de los campos auxiliares invisibles.

Comunicaciones → Correo electrónico centraliza resumen operativo, transportes, remitentes, autorizaciones, plantillas institucionales, historial y diagnóstico. Los transportes adicionales usan credenciales cifradas en el almacén de correo existente. El proveedor principal sigue administrando notificaciones internas y recepción. La autorización de remitentes usa la identidad persistente de la integración y distingue ambiente y propósito. Una prueba aceptada por el proveedor habilita al remitente para autorizarlo. Cambiar sus credenciales exige verificarlo nuevamente.

## Fase 1.5 · Email API oficial

La API expone identidades verificadas, plantillas versionadas, correo HTML o texto, adjuntos privados y consulta de solicitudes. El ámbito combina empresa, integración persistente, ambiente y propósito. La cola y el historial distinguen aceptación, rechazo y acuse incierto. El trabajador de eventos firma los cambios de estado mediante el mecanismo compartido. [Contrato y adopción por aplicación](CONTRATO_EMAIL_API.md).

## Correo centralizado para aplicaciones externas · diseño y ampliaciones

1. **Empresa, aplicación e identidad.** Reutilizar identidad persistente de integración y permisos por empresa. Autorizar uno o varios remitentes verificados por aplicación, ambiente y propósito en SMTP o Microsoft Graph. Mantener secretos cifrados y fuera de la publicación. Distinguir autorización de envío y recepción.
2. **Email API, plantillas y adjuntos.** Diseñar admisión y consulta de solicitudes y scopes de envío, estado y plantillas. Seleccionar una identidad autorizada por ID. Versionar plantillas y variables. Validar pertenencia de adjuntos, formato, tamaño, almacenamiento privado y caducidad. Mantener secretos y contenido fuera de diagnósticos.
3. **Cola e idempotencia.** Reutilizar el transporte y los trabajadores programados cuando corresponda. Registrar solicitud y cola en una transacción. Separar el estado aceptado local, aceptado por el transportista, transitorio, definitivo e incierto. Acotar reintentos, impedir duplicados por integración y preservar el ID en la rotación. Un resultado incierto exige conciliación antes de reenviar.
4. **Estados, historial y eventos.** Reutilizar el contrato de webhooks autenticados, las suscripciones, comprobación temporal, protección de destinos y deduplicación del receptor. Acordar consulta de acuses e historial por vínculo. Registrar entrega y rebotes solo con evidencia verificable. Mantener auditoría con metadatos mínimos.
5. **Adopción opcional.** IZZY, CAMI y MoniSys podrán usar ZYNKO Email API o conservar SMTP y Microsoft Graph propios. Configurar por aplicación y ambiente. Las reglas comerciales, clínicas, operativas y de consentimiento permanecen en el sistema originador. Aceptar con QA aislado por transporte, identidad y aplicación, incluyendo permisos, rotación, adjuntos, caída, reintentos y conciliación.

## Pendientes históricos

Conservar el alcance y las condiciones ya registrados para NIVO IA, NIVO Web Chat, seguimiento comercial, recordatorios al responsable, 2FA WhatsApp, pagos y los demás bloques históricos. Mantener los avances del catálogo REST de plantillas y de webhooks salientes y sus validaciones externas pendientes. [Continuidad](ZYNKO-2.31.165-r12-continuidad.md) · [Plan NIVO](NIVO-MENUS-Y-CONOCIMIENTO.md) · [Plan condicional de WhatsApp](WHATSAPP-COMPARTIDO-MULTIEMPRESA.md) · [Contratos de integración](CONTRATO_INTEGRACION_APLICACIONES.md).
## Consolidación Premium de v2.31.198

- Homologación de Acciones, paneles de Bandeja y vistas comerciales. El portal de Facturación y pagos gobierna apertura, navegación y cierre en todos sus consumidores. La ficha comercial y el catálogo de soluciones siguen siendo las fuentes vigentes. Los perfiles de llamadas configurables no equivalen a sesiones de llamadas, video o pantalla compartida desde Bandeja.
- Consolidar el diagnóstico de Canales con la autorización que devuelve Meta, el estado registrado y los eventos históricos independientes. Mantener la conexión 6844 y sus datos asociados.

- Navegación compartida con preferencia previa al render, barra compacta y desplazamiento interno de los módulos.
- Bandeja con paneles recuperables, Cliente 360° con accesos a las mismas fichas y formularios comerciales, y editor con accesos de archivo compatibles con el canal.
- Directorio, Seguimientos, Productos y servicios y Canales reutilizan controles Premium y estados comprobables. La validación de Coexistencia distingue el resultado de Graph, el estado local y la actividad de mensajería.
- Pendientes externos de esta entrega. Contrastar la próxima validación del 6844 con la traza de Meta y la recepción registrada. Completar el preflight y la sonda HTTPS del SHA que se autorice en WEB01. Las capacidades de llamadas, videollamadas y compartir pantalla mantienen su planificación previa.

### GitHub → WEB01 · Propuesta pendiente de aprobación

Conservar el flujo actual de [validación y publicación en cPanel](CPANEL_GIT_DEPLOYMENT.md). La propuesta futura tiene cuatro etapas.

1. **Preparar.** GitHub valida en la rama protegida el SHA completo, las dependencias bloqueadas, el delta desde el activo, el manifiesto y las pruebas dirigidas. Registrar evidencias por SHA. Un push solo genera un candidato.
2. **Autorizar.** El propietario aprueba el SHA exacto y la ventana. WEB01 consulta el candidato autorizado por una conexión saliente con permisos mínimos. Comparar la revisión, su ascendencia y el checkout limpio. Caducar la autorización si cambia el activo o HEAD. Mantener secretos de producción en WEB01.
3. **Ejecutar.** Validar primero en staging la interfaz de cPanel disponible para actualizar el repositorio y solicitar Deploy HEAD Commit. Si no se acredita esa interfaz, mantener ambos botones manuales. Reutilizar el único buzón firmado, temporizador, bloqueo, respaldo y rescate actuales. Tratar un mismo intento una sola vez. Requerir aprobación separada para eliminaciones, DDL y cambios de infraestructura.
4. **Conciliar.** Asociar SHA, ID, recibo, estado real de cPanel, activo y pruebas HTTPS/WSS. Bloquear nuevas publicaciones ante resultados inciertos. Emitir una alerta por transición, consultar el intento previo antes de reintentar y registrar la recuperación. Devolver a GitHub solo el estado y referencias saneadas.

Para aprobar la automatización, demostrar primero en un entorno aislado la publicación normal, el rechazo, la interrupción y el rescate. La primera validación real en WEB01 se realiza con intervención del propietario. Esta propuesta no instala workflows ni modifica servicios, credenciales o políticas.
