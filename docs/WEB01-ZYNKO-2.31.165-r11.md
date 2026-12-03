# ZYNKO v2.31.165-r11 en WEB01

Para actualizar desde r10, usar el ZIP incremental. Para partir de v2.31.164, usar el acumulativo y seguir las guías WEB01 r06 y r10, que incluyen la migración oficial. r11 no añade cambios SQL.

Comprobar el SHA-256, respaldar los archivos enumerados en el manifiesto y aplicar la revisión primero en staging. Confirmar que una contraseña incorrecta del asistente 2FA conserve Identidad y muestre un solo aviso, que una contraseña válida pueda abrir Autenticador y que Dispositivos y sesiones mantenga el paginador visible.

En producción mantener el registro de errores PHP habilitado y su visualización desactivada en la configuración del servidor. La entrada principal también desactiva display_errors cuando APP_ENV es production. Consultar el log PHP para diagnosticar errores de arranque.

Revisar la recarga habitual de PHP si OPcache no comprueba cambios de archivos en ese ambiente. Los recursos CSS y JavaScript conservan su versión según la modificación del archivo.
