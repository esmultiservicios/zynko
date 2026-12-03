# ZYNKO v2.31.165-r10 en WEB01

Esta revisión complementa la guía WEB01 de seguridad r06. Conserva sus pasos de respaldo, entorno externo y validación de servicios.

1. Usar el incremental sobre r09. Para actualizar una instalación v2.31.164, usar el paquete acumulativo y seguir también la guía WEB01 r06.
2. Crear respaldo verificable de la base y de los archivos de aplicación que indica el manifiesto. Verificar el SHA-256 del ZIP.
3. Aplicar `database/upgrade-omnichannel.sql` antes de instalar los archivos PHP r10. La actualización agrega `user_sessions.last_active_epoch` si falta. El instalador nuevo ejecuta el mismo SQL. Los registros anteriores mantienen su actividad como desconocida hasta una solicitud autenticada elegible.
4. Instalar los archivos del manifiesto. En la validación posterior, abrir Dispositivos y sesiones con una y con varias sesiones. Confirmar búsqueda, página siguiente, revocación, hora y la restauración con Recordarme según la política vigente.
5. Ante una reversión de r10 a r09, restaurar los archivos de r09 desde su paquete. Conservar la columna de actividad para retener sus datos. Restaurar el respaldo de base únicamente si el incidente lo requiere y está autorizado.

Mantener los archivos de configuración y credenciales fuera del repositorio y del directorio público. Los comandos de verificación local de r10 no se ejecutan en WEB01.
