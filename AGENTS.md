# ZYNKO

## Credenciales

- Mantener el archivo .env y sus respaldos fuera del proyecto y del DocumentRoot. Resolverlos mediante app/Support/Environment.php en HTTP, CLI, cron, WebSocket, instalador, administración, integraciones y respaldos.
- Conservar las rutas externas de Laragon y WEB01. Usar ZYNKO_ENV_FILE únicamente como variable de entorno de despliegue confiable.
- Excluir secretos, datos de clientes y respaldos privados de Git, ZIP, diagnósticos y logs. Registrar errores técnicos con datos sanitizados.
- Conservar las claves criptográficas existentes. No sustituirlas sin autorización ni usar valores predeterminados inseguros.

## Base de datos

- Centralizar actualizaciones en database/upgrade-omnichannel.sql. El instalador debe dejar disponible el mismo conjunto de estructuras.
- Conservar actualizaciones anteriores y asegurar reejecución segura con datos y configuraciones existentes. No borrar datos ni estructuras sin autorización.
- Probar el SQL oficial en una base aislada antes de preparar paquetes. Documentar cualquier eliminación de archivos.

## Diseño

- Reutilizar la identidad, tokens y componentes ZYNKO en claro y oscuro. Usar el mismo encabezado, cuerpo ajustable y pie compacto de los modales oficiales. Cerrar con X, Cancelar o ESC según el flujo. El clic fuera no debe cerrar modales.
- Usar Input Group con segmentos reales, campo de 42–44 px y padding de 12 px. Separar iconos de texto, mantener etiquetas visibles y marcar campos requeridos con asterisco rojo.
- Usar Select2 con búsqueda habilitada y dropdownParent del modal cuando aplique. Validar ancho, foco, scroll, teclado, búsqueda y estados.
- Usar botones sólidos con icono y texto, colores semánticos y estados de foco, carga y deshabilitado. Evitar botones blancos y acciones decorativas. Agrupar operaciones relacionadas bajo Acciones.
- Usar los componentes ZYNKO de notificación y confirmación. Preservar traducciones, accesibilidad y diseño responsive.

- Definir dimensiones iniciales por tipo de modal y adaptarlas al viewport. Mantenerlas al abrir listas, mostrar validaciones o avanzar pasos. Los formularios breves deben caber en escritorio.
- Usar un menú real para Acciones con varias operaciones. Confirmar operaciones sensibles en una capa secundaria cuando corresponda y devolver el foco al cerrar.
- Mantener buscador, paginación y acciones principales visibles cuando se desplace un listado largo. Evitar iconos nativos duplicados sin desactivar autocompletado ni gestores de contraseñas.

- Reutilizar las clases, marcado e interacción del menú Acciones de Usuarios. Las opciones deben tener título y subtítulo útiles e iconos con color y fondo suave. Reservar los botones sólidos para acciones directas o de confirmación.
- Al abrir un modal o avanzar de etapa, enfocar el primer campo visible, habilitado y editable. En un Select2 enfocar el control visible sin abrirlo. En ausencia de campos, usar un cierre o un punto de foco seguro. Mantener aislada la capa inferior y devolver el foco al cerrar la superior.
- Mantener la paginación visible fuera del área desplazable de los modales con listados paginados. Evitar añadir páginas a listados que no las requieren.
- Antes de modificar un componente compartido, identificar los módulos que lo usan y verificar en un navegador real los recorridos afectados. Conservar sus dimensiones al abrir menús o mostrar errores.

- Usar iconos semánticos en todos los submenús, la navegación lateral y el menú de usuario. Verificar contraste y nitidez en claro y oscuro, incluido el estado activo.
- Compartir el idioma efectivo entre el portal público y el administrador. Aplicar en orden la selección manual, el perfil, la preferencia del visitante, el navegador compatible y español.

- Conservar tarjetas de sesión alineadas arriba con altura natural. Mantener fija la paginación de sesiones e independientes los indicadores, buscador y pie. Preservar dimensiones, búsqueda, página válida y foco al confirmar o cancelar acciones sensibles.

- Validar casos exitosos y fallidos en el proyecto local real y revisar los registros PHP y la consola. Corregir la causa de los avisos. Usar una sola notificación oficial por resultado y conservar el foco, la etapa y las dimensiones al rechazar un formulario.

## Calidad y entregas

- Limitar el cambio al alcance aprobado, identificar causas raíz y comprobar permisos, CSRF y aislamiento multiempresa.
- Revisar el diff y las eliminaciones. Validar funcionalidad y diseño en navegador, incluyendo móvil, tableta y escritorio. Documentar evidencia, límites y pruebas pendientes.
- Conservar el punto de recuperación, la base estable y un registro de continuidad. Guardar ZIP versionados en C:/Users/CLINICARE/Documents/Codex/ZYNKO, sin carpetas por fecha, y entregar su ruta completa.

