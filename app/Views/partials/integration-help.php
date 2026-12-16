<?php
$integrationHelp=static fn(string $es,string $en): string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$integrationHelp('Catálogo y conexiones','Catalog and connections')?></b>
<p><?=$integrationHelp(
    'En APIs e Integraciones → Catálogo de aplicaciones, busca un producto y abre Ver detalles. General muestra el estado y las conexiones que puedes administrar en tu empresa. Capacidades separa las operaciones existentes de las planificadas. Requisitos y Documentación indican los permisos, rutas y pasos aplicables. Configurar abre el formulario en la misma pantalla, también desde Detalles, cuando tu cuenta, el plan y la disponibilidad lo permiten.',
    'In APIs and Integrations → Application catalog, search for a product and select View details. Overview shows the status and connections you can manage for your company. Capabilities lists existing and planned operations. Requirements and Documentation show relevant scopes, routes and steps. Configure opens the form in place, including from Details, when your account, plan and catalog availability allow it.'
)?></p>
<p><?=$integrationHelp(
    'Registra la instalación de tu empresa y selecciona una clave existente para API externa. Si hay una conexión editable del producto, Configurar abre esa conexión. Si hay varias, elige la instalación en el formulario. Al guardar o cancelar, conservas tu pantalla y, si estabas en Detalles, su pestaña. En Conexiones, usa Acciones → Probar conexión y habilítala después de verificar HTTPS, autorización y lectura funcional. El propietario institucional administra la disponibilidad global desde Acciones en el catálogo.',
    'Register your company’s installation and select an existing External API key. If the product has one editable connection, Configure opens it. If it has several, choose the installation in the form. Saving or cancelling keeps your page and the selected Details tab. In Connections, use Actions → Test connection, and enable the connection after verifying HTTPS, authorization and a functional read. The platform owner manages global availability from Actions in the catalog.'
)?></p>
<p><?=$integrationHelp(
    'En Actividad puedes revisar quién hizo cada cambio y el resultado de las pruebas de tu empresa. En Administración de plataforma → Salud del sistema, selecciona una conexión para consultar el último sondeo y distinguir HTTPS, autenticación, permisos y lectura funcional. Usa Integraciones para volver a probarla.',
    'In Activity, review who made each change and the results of your company’s checks. In Platform administration → System health, select a connection to inspect its last check across HTTPS, authentication, permissions and functional read. Use Integrations to repeat the check.'
)?></p>
<p><?=$integrationHelp(
    'La API externa requiere plan API y una clave vigente con health:read y canal habilitado para el sondeo. Para IZZY Empresarial, vincula la instalación nativa y prueba la conexión. El sondeo HTTPS comprueba la firma, el sitio autorizado, la empresa y una guía aprobada de Facturación. IZZY POS, CAMI Clínico, CAMI Laboratorio y la compatibilidad con NIVO Universal Data Engine siguen planificados.',
    'External API needs an API plan and a valid key with health:read and an enabled channel for the check. For IZZY Empresarial, link the native installation and test the connection. The HTTPS probe checks the signature, authorized site, company and an approved Billing guide. IZZY POS, CAMI Clinical, CAMI Laboratory and NIVO Universal Data Engine compatibility remain planned.'
)?></p>
<p><?=$integrationHelp(
    'En el editor de NIVO, agrega un bloque Integración y selecciona una conexión habilitada de IZZY Empresarial y su operación de lectura. Simula con una sesión administrativa autorizada. Se vuelve a comprobar el acceso en cada ejecución. Si deshabilitas o revocas la conexión, deja de estar disponible. Los bloques con esta operación se pueden guardar como borrador y probar en el simulador.',
    'In the NIVO editor, add an Integration block and select an enabled IZZY Empresarial connection and its read operation. Simulate with an authorized administrator session. Access is checked again on every run. Disabling or revoking the connection makes it unavailable. Blocks using this operation can be saved as drafts and tested in the simulator.'
)?></p>
