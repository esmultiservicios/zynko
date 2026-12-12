# NIVO · Menús, actualización y cobertura

## Actualización en un entorno de prueba

Los modos del menú se guardan en `graph_json` con la versión del flujo. La encuesta pública reutiliza `conversation_surveys` y la configuración existente del widget. Esta corrección no agrega DDL. El SQL incremental oficial acumulado es [database/upgrade-omnichannel.sql](../database/upgrade-omnichannel.sql). Para una instalación nueva se conserva [database/schema.sql](../database/schema.sql).

El registro local documenta Flow Builder, encuestas por instalación e Integraciones. El historial y las capturas del reporte no certifican el estado actual del esquema desplegado. Para separar lo pendiente de lo aplicado, partir de una copia privada y verificable del esquema desplegado. Comparar, como mínimo, las tablas `nivo_flow_%`, `conversation_surveys`, `integration_catalog_availability` y `tenant_integration_connections`, y la columna `webchat_installations.survey_questions`, con las definiciones oficiales. Confirmar también índices y columnas con `SHOW CREATE TABLE`.

1. Respaldar base, almacenamiento y configuración privada del mismo punto. Restaurar y verificar el respaldo en una instancia aislada.
2. Confirmar el origen de la conexión y la base aislada con `SELECT @@hostname, @@port, DATABASE();`. Ejecutar el archivo oficial completo mediante el cliente MySQL, con la base de QA seleccionada. Usar `SOURCE database/upgrade-omnichannel.sql` desde la raíz del proyecto y revisar todas las salidas.
3. Reejecutar el mismo archivo sobre la copia. Comparar el esquema y los conteos de empresas, usuarios, conversaciones y versiones publicadas. Probar el candidato en QA antes de considerar su instalación.
4. Si una actualización falla, conservar el registro del error y recuperar el esquema y aplicación desde el punto verificado. Las operaciones DDL pueden confirmar individualmente. Revisar cualquier cambio posterior al respaldo antes de una recuperación.

## Alcance de conocimiento y datos

Este inventario de módulos se basa en las rutas y vistas locales. Su existencia indica una tarea para documentar. Una guía será fuente de NIVO cuando tenga procedimiento verificado, producto y módulo correctos y aprobación de la empresa.

- **IZZY Empresarial:** Dashboard, clientes, proveedores, productos, cotizaciones, facturación, compras, cobros y pagos, inventario y transferencias, cajas, reportes, contabilidad, colaboradores, asistencia, nómina, configuración y administración. Existe evidencia de guías de Facturación y de consultas privadas del piloto. Falta un inventario de fuentes aprobadas por módulo y contrastar cada operación con el menú y el permiso efectivos del usuario.
- **IZZY POS y Restaurantes:** Dashboard POS, Punto de venta, caja, productos, inventario, gestión POS, salón, cocina y facturas de restaurante. Separar venta, comanda, recuperación y cobro. Confirmar en pantalla qué funciones están disponibles en cada plan y permiso antes de preparar guías para cada variante.
- **ZYNKO:** Bandeja, canales, integraciones, empresas, usuarios, planes, API, correo, notificaciones, Incidencias y Salud del sistema. Reutilizar la ayuda pública y administrativa para procedimientos comunes. Validar por separado las operaciones privadas y los permisos de propietario, administrador y agente.
- **NIVO:** configuración de Web Chat, sitios, Base de Conocimiento, flujos, plantillas, simulador, publicación, encuestas y operaciones de solo lectura. El editor documenta los modos del menú. La prueba autenticada de la actividad 18 usó una fuente ficticia y una empresa de QA. Queda por cotejar el catálogo de fuentes comerciales aprobadas.

Las consultas públicas deben usar únicamente fuentes aprobadas para ese contexto. Facturas, saldos y otros registros requieren una sesión privada, autorización del módulo y un servicio de lectura de la empresa activa. IZZY Mobile queda fuera del alcance.

### Borradores para revisión

- **IZZY Empresarial · Facturas · Guardar sin emitir.** En Facturas, usar **[F2] Guardar** para guardar el borrador y buscarlo en **Pendientes → Continuar**. Al recuperarlo, verificar cliente y productos antes de continuar. Los nombres se contrastaron con el formulario y el material local. Incorporar el mensaje de confirmación de la instalación antes de aprobar la ficha.
- **IZZY POS · Dashboard · Consultar fechas propias.** Abrir el Dashboard POS, elegir **Personalizado**, completar **Desde** y **Hasta** y pulsar **Actualizar**. Comprobar el rango mostrado y consultar las métricas del período. Los estados operativos actuales se explican por separado. Falta adjuntar el recorrido autenticado de esta instalación antes de aprobar la ficha.
- **ZYNKO · Canales e Integraciones · Interpretar una prueba.** En **Canales → Integraciones → Conexiones**, usar **Acciones → Probar conexión**. Consultar **Diagnóstico por conexión** para distinguir HTTPS, autenticación, permisos y lectura funcional. Si la autorización falla, revisar la empresa, instalación y permiso sin solicitar credenciales por chat. El recorrido previo de QA figura en Continuidad.
- **NIVO · Flujos · Probar un menú.** Añadir o seleccionar un bloque menú. Elegir su comportamiento y conectar cada opción al paso correspondiente. Si admite una pregunta libre, conectar también su destino. Abrir el simulador, probar cada salida y guardar el borrador antes de preparar la publicación. Los flujos activos conservan su versión vigente. Se comprobó el menú en el widget real y el simulador a 1440 y 390 px con una empresa temporal.

### Inventario por módulo

**Verificado** identifica una capacidad respaldada por documentación local o evidencia de QA. **Borrador** requiere revisión antes de incorporarlo a NIVO. **Sin cobertura** indica que no hay una guía comercial comprobada en el material revisado. El inventario clasifica documentación y evidencia del proyecto. La aprobación efectiva de las fuentes de cada empresa debe comprobarse en su catálogo autorizado.

#### IZZY Empresarial

- **Facturas y Detalles de Facturación** · Verificado: lectura privada por folio, cliente y saldo con empresa y sesión de QA. Borrador: guardar y reabrir con F2 y Pendientes, arriba. Sin cobertura: emitir, editar, corregir montos, anular y notas de crédito.
- **Clientes, proveedores, productos, cotizaciones y compras** · Sin cobertura comercial verificada por módulo. Preparar guías de búsqueda, alta y edición por separado. En productos, documentar código, precios y dependencia de bodega. Para cotizaciones y compras, verificar guardado, consulta y cambios de estado.
- **Cobrar clientes, pagar proveedores, cajas, configuración de bancos y tipos de pago** · Sin cobertura de procedimientos. Separar consulta de saldo, registro, reversión, apertura y cierre. Verificar los permisos y los estados de conciliación aplicables.
- **Inventario, almacenes, transferencias, categorías, medidas, impuestos y ubicación** · Sin cobertura. Levantar las rutas de consulta y distinguir existencias, movimientos y configuración maestra. La lectura autenticada de stock requiere validar bodega y permiso.
- **Dashboard y reportes de ventas, compras y cotización** · Sin cobertura de guías aprobadas. Verificar rangos, filtros, agregaciones y acceso a exportaciones.
- **Contabilidad** · Cuentas, configuración contable, movimientos, ingresos, gastos y cheques sin cobertura comprobada. Levantar el recorrido autorizado y separar consulta, registro y reversión.
- **Personal** · Colaboradores, puestos, contratos, asistencia y nómina sin cobertura comprobada. Inventariar roles y clasificar los datos sensibles antes de redactar.
- **Administración y configuración** · Empresa, usuarios, privilegios, tipos de usuario, bitácora, historial de accesos, secuencias, impresora, correo, host, API, menús, productos comerciales, planes y asignación de planes sin guías verificadas para NIVO.

#### IZZY POS y Restaurantes

- **Dashboard POS** · Borrador: rango personalizado, arriba. Pendiente de validación autenticada.
- **Punto de venta, facturas de restaurante, mesas, comandas y cocina** · Sin cobertura comprobada. Preparar guías separadas para preparar venta o comanda, recuperar una pendiente si existe, y verificar estado previo al cobro.
- **Producción y recetas, inventario POS e inventario general, movimientos, combos y promociones** · Sin cobertura comprobada. Verificar pasos y restricciones de disponibilidad.
- **Gestión de clientes, productos, caja, compras y reportes compartidos** · Sin cobertura específica de POS. Confirmar qué rutas y operaciones comparten comportamiento con Empresarial.
- **Gestión y administración POS, configuración del módulo, categorías, usuarios y permisos por tipo de usuario** · Sin cobertura comprobada. Documentar habilitación por plan y alcance de cada rol.

#### ZYNKO

- **Canales e Integraciones** · Verificado: prueba HTTPS, autorización y diagnóstico del piloto en Laragon. Borrador: interpretar resultados, arriba. Pendientes: alta, credenciales y escalamiento por proveedor.
- **API** · Fuente técnica local: [Integración API](API_INTEGRATION.md). Cotejar endpoints y errores con la versión instalada antes de aprobar textos para clientes.
- **Bandeja, empresas, usuarios, seguridad, planes y facturación, correo, automatizaciones, encuestas, ajustes, incidencias, auditoría, monitoreo, portada y alta guiada** · Ayuda local disponible en el administrador. Sin inventario de guías comerciales verificadas y aprobadas por módulo. Separar lo consultable por propietario, administrador, agente y visitante.

#### NIVO

- **Flujos, nodos y plantillas** · Verificado en QA: modalidades, guardado y reapertura. Borrador: probar un menú, arriba. Pendientes: guías por nodo y compatibilidad por proveedor.
- **Simulador, publicación y canales** · Verificado en QA: la encuesta simulada queda en memoria y guardar un borrador conserva la versión publicada. Borrador: simular, revisar resultados, guardar y verificar que la versión vigente permanece hasta una publicación explícita.
- **Web Chat, sitios, instalación, historial, cierre y encuestas** · Fuente técnica local: [NIVO Web Chat](NIVO_WEB_CHAT.md). Verificados en QA el cierre, el control de origen y el rechazo de historial ajeno. Borrador: finalizar, verificar preguntas del sitio cuando estén habilitadas y enviar una vez.
- **NIVO IA, Base de Conocimiento, perfiles, fuentes web, aprendizaje y escalamiento** · Fuente técnica local: [NIVO IA](NIVO_IA.md). Pendientes de cotejar el catálogo autorizado y validar preguntas, seguimientos y cambios de producto con fuentes reales de cada módulo.
- **Consultas privadas y operaciones autorizadas** · Verificada la lectura de Facturación del piloto. Las demás operaciones requieren evidencia por módulo y cuenta. Las fichas ficticias de QA quedan excluidas del catálogo de entrega.

### Exportación exacta requerida para calcular el delta

Entregar un archivo `.sql` **solo con la estructura completa de la base ZYNKO desplegada**. Debe contener tablas, columnas, valores por defecto, índices, claves y relaciones, vistas, triggers, rutinas y eventos. Incluir la salida de `SELECT VERSION(), @@version_comment, @@sql_mode, @@lower_case_table_names, @@character_set_database, @@collation_database;` y la revisión de ZYNKO desplegada, si está disponible. Conservar el DDL al ocultar identidades de `DEFINER`. Excluir filas, credenciales, usuarios del servidor, permisos y archivos de configuración.

Con cliente MySQL 8 compatible, el operador autorizado puede generar la exportación con una cuenta de solo lectura y contraseña solicitada por el cliente:

```sh
mysqldump --host HOST --user USUARIO --password --no-data --routines --events --triggers --skip-lock-tables --no-tablespaces --set-gtid-purged=OFF --column-statistics=0 BASE_ZYNKO > zynko-produccion-estructura.sql
```

Para MariaDB, usar el cliente correspondiente y omitir los dos parámetros específicos de MySQL 8. Si existe un registro de actualizaciones aplicadas, adjuntar exclusivamente identificadores y fechas de migración. La comparación inicial se hará contra [el esquema oficial](../database/schema.sql) y [el incremental oficial](../database/upgrade-omnichannel.sql) en una base aislada.

## Orden de cierre

1. Obtener un inventario verificable del esquema desplegado y ensayar la actualización en una copia privada.
2. Conservar el resultado de cierres y evaluaciones simultáneas en QA. Ampliar el alcance a cuentas restringidas adicionales y proveedores externos si corresponde a una fase posterior.
3. Levantar las fuentes comerciales aprobadas y completar guías verificadas por producto y módulo. Revisar preguntas directas, cambios de tema, seguimientos y despedidas con esas fuentes.
4. Extender la revisión de contraste, foco y recursos locales a las demás pantallas administrativas. La encuesta configurable del simulador se comprobó en escritorio y móvil sin persistir evaluaciones.

### Cierre comprobado en Laragon

Un borrador existente de QA guardó y recuperó las tres modalidades. Su versión publicada conservó el mismo JSON. En pruebas HTTPS, cuatro cierres simultáneos conservaron un solo mensaje y cuatro envíos de encuesta compartieron la misma evaluación. El cierre manual y el cierre por inactividad compitieron por la misma transición. Las calificaciones válidas distintas no sobrescribieron a la ganadora. Se rechazó una calificación de 0 antes de cualquier escritura. El editor conservó Select2 y los botones revisados mantuvieron contraste en reposo y al pasar el puntero.


### Seguridad de Web Chat en el plan de validación

En cada cambio de flujos con adjuntos, comprobar la vista del agente y del visitante con archivos nuevos e históricos. Verificar que el acceso termine al cambiar de conversación y que una sesión vigente pueda continuar cuando se alcanza el límite de visitantes nuevos. Mantener la cobertura de fuentes por empresa y producto en el simulador y en la conversación publicada.

For flow changes involving attachments, verify agent and visitor access to both current and historical files. Check that access ends when the conversation changes and that an existing session can continue when new visitor registrations reach the limit. Verify tenant and product knowledge boundaries in both the simulator and published conversations.


### Cobertura de seguridad y puesta en servicio

Las regresiones de publicación y simulación deben conservar el ámbito de empresa, la aprobación explícita de las fuentes y la recuperación con memoria acotada. En Web Chat se comprobaron el presupuesto de altas detrás de proxies y la omisión de eventos exclusivos de API. Para despliegue, revisar primero la migración de instalaciones y el supervisor WebSocket. La [matriz de cobertura](INBOX_SECURITY_REVIEW.md) conserva evidencias, límites y estado de la verificación independiente.

Flow and knowledge regression tests cover tenant boundaries, explicit source approval, and memory-bounded retrieval. Web Chat proxy quotas and real-time visibility were verified locally. External model behavior and provider delivery still require validation in an authorized environment.


### Puesta en servicio de los controles locales

La preparación del candidato incluye comprobar roles contra vistas, fragmentos y exportaciones, repetir el preflight sobre MariaDB y validar la confianza TLS de IMAP si se habilita correo entrante. Usar IP de cliente verificada cuando el frontal la conozca y conservar los límites de alta para NAT opaca. Una entrega de estado incierto se concilia con evidencia del canal antes de cualquier reenvío. Consultar la [matriz de cobertura y recuperación](INBOX_SECURITY_REVIEW.md).


### Validación por rol de directorio, Bandeja y diseñador

La regresión local comprueba acceso directo al directorio, exportaciones, conversaciones y borradores de NIVO con los cuatro roles. Conserva comprobaciones de objetos visibles, ajenos y exclusivos de API, y exige la protección de formulario para los borradores. El cierre IMAP requiere un buzón de QA con una cadena confiable para Windows. [Matriz, pruebas y checklist](INBOX_SECURITY_REVIEW.md).


### Cierre de seguridad local

El conjunto revisado conserva el diseñador, los menús, la recuperación por producto y la simulación. La preparación del candidato debe incluir los dos soportes PHP nuevos, el lock del puente QR, el upgrade oficial y las reglas de adjuntos históricos. La revisión de entrega cotejó el árbol y el índice y consolidó las pruebas existentes. Se mantienen pendientes el reescaneo Daybreak, la recepción IMAP autenticada y las verificaciones con proveedores. [Informe y requisitos de actualización y recuperación](INBOX_SECURITY_REVIEW.md).
