<?php
$integrationHelp=static fn(string $es,string $en): string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<b><?=$integrationHelp('Catálogo y conexiones','Catalog and connections')?></b>
<p><?=$integrationHelp(
    'En Canales → Integraciones, revisa la disponibilidad por producto. En Conexiones, registra la instalación para tu empresa y selecciona una clave existente para API externa. Guarda y usa Acciones → Probar conexión para verificar HTTPS, autorización y una lectura funcional antes de habilitarla.',
    'In Channels → Integrations, check product availability. In Connections, register the installation for your company and select an existing External API key. Save and use Actions → Test connection to check HTTPS, authorization and a functional read before enabling it.'
)?></p>
<p><?=$integrationHelp(
    'En Actividad puedes revisar quién hizo cada cambio y el resultado de las pruebas de tu empresa. En Configuración → Salud del sistema, selecciona una conexión para consultar el último sondeo y distinguir HTTPS, autenticación, permisos y lectura funcional. Usa Integraciones para volver a probarla.',
    'In Activity, review who made each change and the results of your company’s checks. In Settings → System Health, select a connection to inspect its last check across HTTPS, authentication, permissions and functional read. Use Integrations to repeat the check.'
)?></p>
<p><?=$integrationHelp(
    'La API externa requiere plan API y una clave vigente con health:read y canal habilitado. Para IZZY Empresarial, vincula la instalación nativa y prueba la conexión. El sondeo HTTPS comprueba la firma, el sitio autorizado, la empresa y la disponibilidad de una guía aprobada de Facturación. IZZY POS, CAMI y CAMI Laboratorio figuran como futuros.',
    'External API requires an API plan and a valid key with health:read and an enabled channel. For IZZY Empresarial, link the native installation and test the connection. The HTTPS probe checks the signature, authorized site, company and availability of an approved Billing guide. IZZY POS, CAMI and CAMI Laboratorio are listed as planned.'
)?></p>
<p><?=$integrationHelp(
    'En el editor de NIVO, agrega un bloque Integración y selecciona una conexión habilitada de IZZY Empresarial y su operación de lectura. Simula con una sesión administrativa autorizada. Se vuelve a comprobar el acceso en cada ejecución. Si deshabilitas o revocas la conexión, deja de estar disponible. Los bloques con esta operación se pueden guardar como borrador y probar en el simulador.',
    'In the NIVO editor, add an Integration block and select an enabled IZZY Empresarial connection and its read operation. Simulate with an authorized administrator session. Access is checked again on every run. Disabling or revoking the connection makes it unavailable. Blocks using this operation can be saved as drafts and tested in the simulator.'
)?></p>
