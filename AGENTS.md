# ZYNKO

## Entregas consolidadas de WEB01

- Usar la primera versión de `docs/CHANGELOG.json` como fuente comercial. Sincronizar las referencias generadas con `php bin/release-version.php --sync` solo tras aprobar el cambio de versión. Verificar con `php bin/release-version.php`. No sustituir versiones históricas.
- Directriz permanente del propietario. Codex desarrolla, implementa y valida exclusivamente en local. El propietario realiza manualmente Commit, Push origin, Update from Remote en cPanel y Deploy HEAD Commit. Codex no ejecuta ni automatiza estas cuatro acciones, no se conecta a la administración productiva y no publica en WEB01. Entregar inventario, pruebas, título y descripción propuestos para el commit.
- Seguir `docs/CPANEL_GIT_DEPLOYMENT.md`. Solo Deploy HEAD Commit inicia la publicación ordinaria. Automatizar dentro del publicador de cPanel la identificación del SHA, los controles, el respaldo, el DDL aditivo autorizado, la activación, la comprobación de salud y recursos, el recibo firmado y el rescate. Un push a main no publica. Sin órdenes externas, comandos recurrentes ni SQL manual ordinario. Ante incertidumbre, consultar el intento original y preservar el rescate.
- Conservar los pasos aditivos al final del SQL oficial y sus definiciones ordenadas en el manifiesto. Mantener deshabilitada la ejecución productiva sin permiso específico, límites de tabla y respaldo verificado. Registrar la aceptación con dos entregas ordinarias reales consecutivas. Excluir pruebas, repetición de SHA y arranque excepcional del conteo.

## Credenciales

- Mantener el archivo .env y sus respaldos fuera del proyecto y del DocumentRoot. Resolverlos mediante app/Support/Environment.php en HTTP, CLI, cron, WebSocket, instalador, administración, integraciones y respaldos.
- Conservar las rutas externas de Laragon y WEB01. Usar ZYNKO_ENV_FILE únicamente como variable de entorno de despliegue confiable.
- Excluir secretos, datos de clientes y respaldos privados de Git, ZIP, diagnósticos y logs. Registrar errores técnicos con datos sanitizados.
- Conservar las claves criptográficas existentes. No sustituirlas sin autorización ni usar valores predeterminados inseguros.

## Base de datos

- Mantener database/schema.sql como esquema completo de instalación nueva, con tablas, columnas, índices, restricciones y relaciones definitivas.
- Centralizar en database/upgrade-omnichannel.sql los cambios necesarios para actualizar instalaciones existentes. Conservar las actualizaciones anteriores, la compatibilidad y la reejecución segura con datos y configuraciones existentes. Evitar duplicaciones innecesarias y migraciones independientes.
- Excluir empresas, usuarios, conversaciones, mensajes, monitores, incidencias, flujos, credenciales y cualquier dato sintético de ambos scripts SQL. Incluir únicamente los datos iniciales oficiales indispensables.
- Validar en bases aisladas la instalación nueva, la actualización de una base anterior, la reejecución del SQL oficial y la preservación de datos existentes. Documentar cualquier eliminación de archivos.
- Identificar los registros sintéticos mediante evidencia de origen. Respaldarlos de forma privada y verificar el respaldo y las dependencias antes de eliminarlos definitivamente. Preservar ES MULTISERVICIOS, su propietario, los datos reales y los registros de origen ambiguo.
- Ejecutar escrituras de prueba en una base aislada. Si Laragon real es indispensable, reutilizar una sola empresa y una sola cuenta de prueba. Registrar sus identificadores y la ruta de limpieza antes de comenzar para retirar las filas temporales y sus dependencias incluso después de errores o interrupciones.
- Verificar al finalizar que Empresas y Usuarios estén libres de registros sintéticos confirmados. Aplicar estas reglas en el proyecto local de ZYNKO. El propietario realiza el commit, el push y las acciones de cPanel. El ZIP requiere solicitud expresa.

## Diseño

### Controles de ventana Premium obligatorios

- En toda interfaz actual o futura reutilizar `modal-size-assets.php`, `zynko-modal-size.js`, `zynko-modal-size.css` y `zynko-tooltip.js`. Expandir y Restaurar usan fondo sólido `#B77C20` y la X usa `#475569`. Controles de 36 × 36 px, radio de 8 px, separación de 8 px e iconos blancos centrados de 16 px. Compartir animación y tooltip con nombre accesible actualizado. Sin variantes por pantalla, degradados, fondo blanco ni cambios de color u opacidad al pasar el puntero.
- En modales ordinarios mantener encabezado alineado, ambos botones, cuerpo con scroll interno y pie persistente cuando corresponda. Aplicar también a visores, editores y paneles equivalentes. Expandir ocupa el 100 % útil. Restaurar conserva dimensiones, valores, foco, selección y desplazamiento. Respetar los bloqueos de operaciones críticas y las confirmaciones compactas. Verificar cada consumidor nuevo con `tests/inbox-http.py --premium-controls` en claro y oscuro a 320, 390, 820 y 1440 px.

- Usar Detalle y Miniaturas en listados compatibles. Montar una sola colección de registros, compartir filtros, selección, paginación, permisos y Acciones y guardar la vista por usuario y módulo en las preferencias existentes. Conservar las vistas especializadas de Bandeja, editores, registros técnicos y reportes. Miniaturas representa registros y usa recursos existentes o iconos semánticos. El editor mantiene las fichas de adjuntos y el visor a petición.
- Usar una separación de 12–16 px entre componentes y 8 px entre acciones. Los botones convencionales de formularios, modales y confirmaciones comparten radio de 8 px, altura y colores semánticos. Mantener la altura natural de los contenidos, la igualdad por fila en cuadrículas y el desplazamiento normal de las páginas administrativas.
- Las dimensiones y el formato inicial del editor de Bandeja deben estar listos antes del primer cuadro visible. Verificar recarga y navegación con mediciones del DOM desde el primer cuadro.

- Ningún módulo debe duplicar un componente Premium existente para resolver una necesidad equivalente. Usar el menú Acciones de Facturación y pagos, cuyo activador, apariencia y portal compartidos también sirven a Clientes, Canales y Bandeja. Conservar clases de integración, permisos, foco y acciones reales.

- Mantener la navegación administrativa en un solo menú lateral. En escritorio contraído mostrar solo iconos, con nombres accesibles. Mantener fijos el logotipo, el único control de expansión y el bloque institucional. Desplazar solo los módulos y reservar espacio para su scrollbar turquesa de 4 px.
- En Bandeja, conservar montados la conversación, sus borradores y Cliente 360° al cambiar visibilidad. El estado accesible de cada control debe coincidir con el panel que realmente se muestra. Expandir/Restaurar conserva la selección de paneles. Usar verde para Asignar, violeta para Transferir, ámbar para Expandir/Restaurar y el botón turquesa con ajustes y flecha para Acciones. Mostrar solo capacidades de comunicación implementadas y autorizadas.

- Reutilizar la identidad, tokens y componentes ZYNKO en claro y oscuro. Usar el mismo encabezado, cuerpo ajustable y pie compacto de los modales oficiales. Cerrar con X, Cancelar o ESC según el flujo. El clic fuera no debe cerrar modales.
- Usar Input Group con segmentos reales, campo de 42–44 px y padding de 12 px. Separar iconos de texto, mantener etiquetas visibles y marcar campos requeridos con asterisco rojo.
- Aplicar 8 px entre acciones independientes, 12–16 px entre campos y 16–24 px entre secciones. Reutilizar las clases de espaciado de ZYNKO y mantener unidos los segmentos intencionales de Input Group.
- Usar Select2 con búsqueda habilitada y dropdownParent del modal cuando aplique. Validar ancho, foco, scroll, teclado, búsqueda y estados.
- Usar botones sólidos con icono y texto, colores semánticos y estados de foco, carga y deshabilitado. Evitar botones blancos y acciones decorativas. Agrupar operaciones relacionadas bajo Acciones.
- Reutilizar el switch corporativo para activar y desactivar configuraciones. Mantener el texto junto al control y comprobar su foco, estado persistido y comportamiento responsive.
- Ajustar las acciones administrativas al ancho de su contenido. Reservar el ancho completo para diseños aprobados o necesidades específicas en móvil. Mantener fondos sólidos e iconografía semántica. Probar el ancho calculado de las acciones y evitar que clases de formulario o de cuadrícula estiren sus botones.
- Usar los componentes ZYNKO de notificación y confirmación. Preservar traducciones, accesibilidad y diseño responsive.
- Usar la paleta compartida para botones convencionales. Turquesa para crear, guardar y confirmar, azul para consultar y probar, violeta para historial y avanzado, ámbar para alertas, rojo para acciones destructivas y PDF, verde para Excel, gris oscuro para cancelar y azul institucional para Acciones. Alinear el icono semántico a la izquierda del texto.
- Conservar como excepción las tarjetas Premium de exportación Excel/PDF con su fondo neutro, icono semántico de color, título, subtítulo y flecha. Mantener Detalle/Miniatura con su diseño aprobado. En Dropdown Acciones usar el menú existente de Usuarios con fondo neutro, iconos en sus contenedores suaves, título, subtítulo y hover suave. Los estilos de botón sólido no se aplican a sus opciones.
- Antes de ajustar un componente Premium aprobado, identificar su implementación y reutilizar su marcado, estilos y comportamiento. Limitar las variantes al alcance aprobado. Si se modifica un mecanismo compartido, verificar sus consumidores afectados y conservar las excepciones de exportación, Detalle/Miniatura y Acciones.
- Mantener las confirmaciones SweetAlert compactas y excluirlas del control Expandir/Restaurar. Usar títulos de operación y marcar las confirmaciones destructivas con el tono de peligro. Conservar la expansión en los modales normales. En las pestañas sólidas, distinguir la selección por el fondo y peso de texto. Reservar un único contorno visible para el foco de teclado.

- Definir dimensiones iniciales por tipo de modal y adaptarlas al viewport. Mantenerlas al abrir listas, mostrar validaciones o avanzar pasos. Los formularios breves deben caber en escritorio.
- Usar un menú real para Acciones con varias operaciones. Confirmar operaciones sensibles en una capa secundaria cuando corresponda y devolver el foco al cerrar.
- Mantener buscador, paginación y acciones principales visibles cuando se desplace un listado largo. Evitar iconos nativos duplicados sin desactivar autocompletado ni gestores de contraseñas.

- Reutilizar las clases, marcado e interacción del menú Acciones de Usuarios. Las opciones deben tener título y subtítulo útiles e iconos con color y fondo suave. Reservar los botones sólidos para acciones directas o de confirmación.
- En formularios con backdrop de aplicación, usar el modo de viewport de `ZynkoModal` para montar la capa junto a la aplicación y bloquear el fondo. No anidar el backdrop en tarjetas ni usar un z-index extra para compensar un contexto de apilamiento. Conservar el foco, la posición de scroll y los controles flotantes del componente compartido.
- Al abrir un modal o avanzar de etapa, enfocar el primer campo visible, habilitado y editable. En un Select2 enfocar el control visible sin abrirlo. En ausencia de campos, usar un cierre o un punto de foco seguro. Mantener aislada la capa inferior y devolver el foco al cerrar la superior. Usar el controlador central de foco, sin desplazar la página ni abrir desplegables. Ante una validación fallida, enfocar el primer campo inválido, incluido el control visible de Select2.
- Mantener el desplazamiento natural de la página en todas las pestañas de Incidencias y monitoreo. Paginar listados extensos y conservar el scroll interno de los modales. Mantener el layout operativo propio de la Bandeja.
- Mantener la paginación visible fuera del área desplazable de los modales con listados paginados. Evitar añadir páginas a listados que no las requieren.
- Antes de modificar un componente compartido, identificar los módulos que lo usan y verificar en un navegador real los recorridos afectados. Conservar sus dimensiones al abrir menús o mostrar errores.

- Usar iconos semánticos en todos los submenús, la navegación lateral y el menú de usuario. Verificar contraste y nitidez en claro y oscuro, incluido el estado activo.
- Abrir los submenús laterales desde el primer movimiento del cursor sobre la opción, con la barra expandida o colapsada. Conservar el recorrido hacia el submenú, el cierre al salir, la apertura por pulsación táctil y la navegación por teclado con Escape. Aplicar el mismo componente a los módulos nuevos.
- Compartir el idioma efectivo entre el portal público y el administrador. Aplicar en orden la selección manual, el perfil, la preferencia del visitante, el navegador compatible y español.

- Conservar tarjetas de sesión alineadas arriba con altura natural. Mantener fija la paginación de sesiones e independientes los indicadores, buscador y pie. Preservar dimensiones, búsqueda, página válida y foco al confirmar o cancelar acciones sensibles.

- Validar casos exitosos y fallidos en el proyecto local real y revisar los registros PHP y la consola. Corregir la causa de los avisos. Usar una sola notificación oficial por resultado y conservar el foco, la etapa y las dimensiones al rechazar un formulario.

## Calidad y entregas

- Limitar el cambio al alcance aprobado, identificar causas raíz y comprobar permisos, CSRF y aislamiento multiempresa.
- Revisar el diff y las eliminaciones. Validar funcionalidad y diseño en navegador, incluyendo móvil, tableta y escritorio. Documentar evidencia, límites y pruebas pendientes.
- Conservar el punto de recuperación, la base estable y el registro de continuidad existente. Trabajar y entregar directamente sobre el proyecto. No generar ZIP, archivos para descargar, paquetes de evidencias ni copias redundantes. Entregar un informe breve de cambios, pruebas y resultados comprobados.
- Ejecutar las pruebas de escritura en una base aislada y reutilizar una única empresa de prueba con el mínimo de cuentas. Para validar Laragon, registrar los IDs de los datos de prueba, verificar dependencias y respaldo privado antes de eliminarlos y mantener una ruta de limpieza tras interrupciones. Conservar los registros ambiguos y las restricciones de integridad.


### Correcciones de nitidez

- En una corrección visual sin rediseño, conservar posición, anchura, altura, espaciado, bordes, radios, paleta, iconos, botones, estructura, responsive y comportamiento de los componentes aprobados. Capturar antes y después en navegador y comprobar geometría, duplicaciones e interacción.
- Corregir sombras de texto, pesos heredados, contraste y estilos en conflicto únicamente en los componentes afectados. Comprobar si existe una inicialización duplicada antes de modificar Select2. Conservar el peso y tratamiento de los componentes sanos.

## Instalación y operación

- Actualizar WEB01 desde un candidato separado con dependencias de `composer.lock` y preflight. Conservar `APP_KEY`, `ZYNKO_TOTP_KEY`, cualquier clave TOTP anterior configurada y las credenciales existentes. Dejar omitidas o vacías `ZYNKO_CREDENTIALS_KEY` y `ZYNKO_REALTIME_KEY` si todavía no se usan. Configurar `ZYNKO_TRUSTED_HTTPS_PROXIES` solo si PHP requiere el encabezado de un proxy TLS confiable con IP exacta.
- En mantenimiento, pausar escrituras, detener WebSocket antiguo, respaldar, aplicar `database/upgrade-omnichannel.sql` y activar el código con acceso restringido. Abrir con el propietario de plataforma, verificar `crypto_credentials_v2`, arrancar el daemon nuevo y verificar el preflight, WSS y HTTP. Para revertir, conservar los cambios posteriores y recuperar código, base, almacenamiento y configuración del mismo punto. Seguir la guía de WEB01.
- Para los sondeos de Service Monitor, usar una clave API vigente vinculada a un canal y limitada a `health:read`. Para NIVO Web Chat, usar el secreto exclusivo, la clave de una instalación existente y su origen HTTPS autorizado. Guardar estos valores en la configuración externa y ejecutar `php bin/service-monitor.php --functional-only` para verificar sin alertas, despachos ni datos de prueba. Los HTTP 401 y 403 indican autenticación o autorización pendiente.

- Mantener los diagnósticos y la guía de instalación dentro de Salud del sistema. Usar comprobaciones reales para la web, CLI, Composer, esquema, dependencias, reloj y servicios. Distinguir requisitos obligatorios, opcionales y externos. Informar causa, efecto y resolución sin revelar credenciales.
- Proteger diagnósticos y operaciones técnicas con autorización de plataforma, CSRF y auditoría. No aceptar comandos arbitrarios o destinos de monitoreo libres desde el navegador.
- Usar PHP CLI para WebSocket. Verificar PID, propietario y ruta del servicio antes de finalizar procesos. Confirmar la identidad de ZYNKO mediante el handshake del protocolo y distinguir el estado interno de la salud del proxy público.
- Ejecutar el preflight obligatorio en un candidato separado antes de activar una versión. Preservar los manejadores PHP de cPanel, VirtualHosts, configuración privada y claves. Mantener respaldo verificable y ruta de reversión. No automatizar cambios globales del servidor.
- Autorizar eliminaciones de código en WEB01 mediante un plan privado por SHA, revisado por el propietario de cPanel. El plan debe coincidir con el SHA activo, el diff y la huella de cada archivo. Verificar referencias de ejecución, respaldo, ausencia en el sitio y restauración. Preservar archivos persistentes y secretos y comprobar previamente los bloques SQL manuales sin modificar `allow_additive`.
- Mantener la recepción, persistencia e idempotencia de webhooks independientes de WebSocket. Validar el refresco alternativo de la Bandeja.
- Acotar los monitoreos a destinos autorizados, métricas tipadas y tiempos definidos. Validar firmas, vigencia y aislamiento de agentes. Deduplicar incidencias y alertas por transición. Mantener un supervisor y un canal de alerta independientes para detectar la caída total de WEB01.

- Integrar la administración de monitoreo en la navegación de Incidencias. Una lista externa vacía debe permitir abrir el formulario y configurar hosts autorizados. Conservar el registro manual en su pestaña y comprobar acceso con el administrador de plataforma sin plan comercial.
- Separar autorización de destinos, sondeo y entrega de alertas. Volver a validar el host antes de conectar, fijar la IP aprobada, conservar TLS y evitar redirecciones. Registrar entrega aceptada, rechazada o incierta según el resultado real.
- Comprobar persistencia de mensajes y avisos en funcionamiento degradado. Los navegadores reconocidos se vinculan mediante un secreto aleatorio separado de Recordarme. El reconocimiento no altera la exigencia del 2FA.

## Criterios del cierre r12 y del diseñador NIVO

- Mantener un solo catálogo ES/EN para los textos compartidos. Traducir etiquetas, acciones y mensajes técnicos en su punto de uso. Conservar valores de filtros, códigos de opciones, nombres de clientes y contenido generado por empresas.
- Una acción pausada por reautenticación debe permanecer en memoria, presentar el diálogo oficial y reanudarse una sola vez si el servidor confirma la identidad. Validar protección CSRF, rol y empresa antes de cambiar datos. Los supervisores conservan la gestión de sus departamentos sin asumir administración de cuentas.
- Acotar la resolución DNS del Centro de monitoreo igual que las conexiones. Validar las direcciones antes de iniciar la conexión y preservar el pin de IP. Los agentes deben omitir o identificar las métricas a las que su cuenta no tiene acceso.
- Conservar r12 y el punto de recuperación antes de incorporar r13. El Flow Builder debe usar el motor NIVO y las integraciones autorizadas existentes. Mantener borradores separados de versiones publicadas, ejecución persistente por conversación, deduplicación de eventos y simulaciones aisladas de los canales y sistemas externos.
- En el simulador, reutilizar el turquesa, azul, violeta y gris de las acciones NIVO. Separar las acciones 8 px y mantener siempre visible el compositor, con desplazamiento independiente en historial y seguimiento. Verificar mensajes extensos y continuidad en los tres tamaños de pantalla.
- Las plantillas NIVO se cargan como borradores editables. Consultar fuentes aprobadas de la empresa, respetar el producto seleccionado y conservar contexto entre turnos. Usar tratamiento formal. Para derivar desde una plantilla, verificar la solicitud o motivo, el horario y la presencia del equipo. Si no hay atención disponible, ofrecer una alternativa y conservar la conversación. La simulación usa el motor real con fuentes de lectura y sin enviar a proveedores ni crear transferencias.
- Mantener separados los cambios del grafo y la vista del lienzo. Expandir, restaurar, ajustar, centrar, navegar y plegar paneles conservan el borrador y las conexiones. La organización automática modifica solo posiciones y admite Deshacer.
- Compartir la recuperación local de NIVO entre el asistente, los flujos publicados y la simulación. Identificar fuentes aprobadas, identidad y fichas activas de la empresa por separado. Mostrar el estado de recuperación en Seguimiento sin referencias privadas ni credenciales. Validar con el catálogo real en solo lectura y declarar el alcance de los proveedores externos.

## Referencias temporales
- Mantener .codex-attachments/ fuera de Git y del producto. Retirar las copias temporales identificadas al terminar de consultarlas. Guardar las evidencias de QA relevantes en `C:/laragon/www/zynko/storage/qa-evidence`, excluido de Git y de publicación. Comprobar los archivos rastreados y el estado de Git antes de entregar. No incorporar capturas temporales, audios de clientes, respaldos ni datos privados.


## Configuración de canales y teclado

- Reutilizar las secciones de información, credenciales, ajustes avanzados y conectividad. En estos formularios, usar altura común de 40 px para campos, Select2 y controles integrados. Conservar una sola región desplazable y las acciones persistentes. Las pantallas de NIVO Web Chat y correo reutilizan la altura de los controles propios de configuración.
- Validar las configuraciones nuevas o con credenciales modificadas mediante el servicio existente. Separar autorización e identidad verificadas de una prueba real de mensajería. Conservar la configuración ante fallos. Cualquier alta o cambio de webhook requiere una acción explícita cuando altera la configuración del proveedor.
- En Coexistencia, usar la misma versión Graph que Embedded Signup para comprobar WABA, número, permisos y suscripción por lectura. Un rechazo del diagnóstico no cambia el estado local. Mostrar la etapa y el error saneado únicamente al rol autorizado. Comparar la actividad firmada por separado de la ventana de atención.
- Una reautorización de Coexistencia iniciada en un canal existente debe quedar ligada a su empresa, WABA, Phone Number ID y aplicación durante todo el flujo. Verificar el acceso a la cuenta de mensajería por separado del acceso a la cuenta de WhatsApp y de la suscripción al webhook. Añadir un socio solo con evidencia de que un portafolio distinto requiere ese acceso.
- Reutilizar el diálogo de identidad con foco en la contraseña, Enter en entradas de credenciales, Tab y Shift + Tab, Escape cuando se admite y un solo envío durante la validación. Excluir textarea, editores enriquecidos, Select2 abiertos y confirmaciones destructivas sin entrada de credenciales. Mantener Enter y Ctrl + Enter en el editor de Bandeja según sus preferencias.

## Directorios de trabajo y entrega

- Trabajar directamente en C:/laragon/www/zynko.
- Guardar documentación, entregables y evidencias únicamente dentro de Laragon. Usar subcarpetas excluidas de publicación cuando corresponda.
- Mantener las entregas fuera de Documents/Codex/ZYNKO.
- Generar ZIP únicamente por solicitud expresa. Evitar paquetes incrementales, acumulativos y copias redundantes.
- Usar Git para revisar el inventario y el diff locales. Reservar al propietario la preparación del índice, el commit, el push y las dos operaciones de cPanel.
- Limpiar temporales de QA al terminar.

## Documentación y conocimiento de NIVO

- Usar el KPI compartido en pantallas, reportes y modales compatibles. Aplicar padding de 16 px, separación de 12 px entre tarjetas y entre icono y texto, e iconos semánticos de 44 × 44 px. Centrar verticalmente, alinear arriba y mantener igual altura por fila. Distribuir según el ancho del contenedor y permitir que las descripciones se ajusten completas.
- Mantener una sola inicialización de Select2 con búsqueda y anclaje al modal cuando corresponda. Verificar selección simple y múltiple, edición por teclado, anchura de etiquetas y conservación de valores al Expandir/Restaurar.
- Reutilizar el botón Premium con radio de 8 px, separación de 8 px y colores sólidos. En Cliente 360° aplicar gris a Cerrar, turquesa a Guardar, azul a Programar seguimiento y violeta a Agregar nota.
- Para validar publicaciones, comparar los bytes servidos por HTTPS de los recursos públicos del delta además de la sonda de Bandeja. Comprobar el SHA del recibo autorizado y el estado activo antes de declarar una publicación efectiva.

- En Bandeja, repartir el espacio entre los paneles visibles y ofrecer recuperación cuando se oculten todos. Mantener montados el historial, el editor y los adjuntos al cambiar la distribución. Usar el tooltip Premium global también para etiquetas que cambian durante la interacción y para explicar las capacidades no disponibles.

- En cada mejora que cambie una función, ruta, permiso, integración, estado o diagnóstico, actualiza en la misma entrega el centro público de documentación, la guía administrativa, las ayudas contextuales y los contratos afectados, en español e inglés. Documenta las rutas reales, requisitos, pasos, estados observables, recuperación y límites. Conserva el historial y diferencia disponibilidad técnica de aceptación productiva.
- Actualiza las fuentes aprobadas de NIVO que expliquen la mejora y verifica el recorrido con el motor local, incluyendo una pregunta de seguimiento, idioma, permisos, plan y aislamiento empresarial. Usa el catálogo compartido para las guías públicas. Mantén las instrucciones privadas, credenciales y datos de clientes fuera de las fuentes. Conserva las decisiones editoriales y registra cualquier aprobación o actualización pendiente.

## Retención y limpieza automática

- Definir la vigencia y retención de cada desafío, solicitud temporal, caché y registro operativo antes de incorporarlo. Borrar secretos y cargas prescindibles tras uso, invalidación o vencimiento y conservar los contadores hasta cerrar sus ventanas de protección. Preservar la auditoría necesaria, respaldos autorizados y migraciones oficiales.
- Reutilizar los procesos programados existentes. Hacer limpiezas acotadas e indexadas en lotes, con comprobaciones de ruta y permisos. Verificar que un fallo de limpieza no altere la autenticación ni provoque reenvíos.
- Retirar de forma segura las bases aisladas y los temporales propios de QA al finalizar. Conservar únicamente evidencias relevantes y sanitizadas en `storage/qa-evidence`, excluidas de Git y de publicación. Generar ZIP solo por solicitud expresa.
