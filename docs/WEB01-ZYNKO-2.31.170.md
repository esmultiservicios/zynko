# WEB01 · Mantenimiento y Salud del sistema 2.31.170

Desde 2.31.171, la activación ordinaria usa el [orquestador de cPanel](WEB01-ZYNKO-2.31.171.md). Las consultas de diagnóstico de esta guía siguen vigentes.

## Activación y recuperación

Usa el [procedimiento de publicación controlada](WEB01-ZYNKO-2.31.169.md) con un directorio privado nuevo y el SHA completo de 2.31.170 autorizado. `prepare` incluye la página del candidato en el inventario. `freeze` instala una copia temporal desde ese inventario antes de cerrar el sitio. `publish` mantiene la copia y el bloqueo. `resume` retira solo el estado de publicación y su copia temporal. `rollback` devuelve el código anterior manteniendo la página hasta la reapertura. El SQL oficial de 2.31.169 sigue siendo el incremental si aún no se aplicó. Si el preflight confirma el esquema de 2.31.169, esta revisión no introduce DDL nuevo.

Comprueba por HTTPS que una ruta pública y una ruta de aplicación devuelvan HTTP 503 y el texto de mantenimiento. La ruta de error apunta a un archivo HTML local y la reescritura deja pasar únicamente su petición interna. La página y el selector de idioma no necesitan PHP, MariaDB ni fuentes o recursos de terceros. Comprueba el HTTP 200 tras reabrir. Mantén separados los DocumentRoot y el directorio de almacenamiento de Staging y Producción. Para una instalación con DocumentRoot `public`, usa las reglas de `public/.htaccess`. El publicador de WEB01 espera el DocumentRoot que contiene `public` y `storage`, como está instalado en ese servidor.

Desde **Configuración → Salud del sistema → Mantenimiento del dominio**, el propietario principal puede activar el modo administrativo tras confirmar su identidad. Afecta al dominio completo, incluido el administrador. Antes de activarlo, confirma que tienes acceso a Terminal y a la ruta de la instalación. El estado administrativo y el técnico usan marcadores separados. Retirar el administrativo deja protegido un `freeze` en curso. Las operaciones de baja administrativa siguen disponibles cuando el panel ya devuelve 503:

```bash
cd /home/esmultiservicios/public_html/zynkocloud.app
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
"$PHP" bin/maintenance.php status
"$PHP" bin/maintenance.php off
```

Para simplificar futuras publicaciones cPanel puede seguir ofreciendo **Update from Remote** y el preflight como pasos seguros durante operación. El mismo plan privado se reutiliza en `freeze`, `publish`, `verify`, `resume` y `rollback`, con SHA fijo. Una futura interfaz de preparación podría mostrar ese plan y sus verificaciones sin publicar. Conserva como pasos autorizados e independientes el respaldo recuperable, la ejecución de SQL y la reapertura. No hay una migración automática en `.cpanel.yml`.

## Sondas de lectura

1. En **Canales → Integraciones**, prepara una clave vigente de la empresa principal, ligada a un canal conectado, con vencimiento, políticas normales de IP/origen y solo `health:read`.
2. En **Configuración → Salud del sistema → Sondas funcionales**, introduce la clave para guardarla y confirma tu identidad si el panel lo solicita. El servidor compara su huella con la clave registrada y verifica la llamada HTTPS antes de guardar. La configuración privada conserva el secreto y su respaldo. Después de renovar o revocar una clave, guarda la sustituta y pulsa **Probar API**.
3. Para NIVO, selecciona una instalación habilitada de la empresa principal, guarda y pulsa **Probar NIVO**. El origen HTTPS y la clave de instalación se resuelven en servidor desde Sitios autorizados. La sonda usa un secreto dedicado, independiente de la clave de la API. Una instalación deshabilitada deja de pasar la prueba.
4. Ante HTTP 401 comprueba vigencia y autenticación. Ante HTTP 403 verifica permisos, canal, plan, instalación y política de IP/origen. Ante errores de conectividad revisa DNS, certificado y `APP_URL`. Las sondas usan los endpoints de salud existentes y comprueban lectura sin crear visitantes, conversaciones ni despachar mensajes. El panel y la auditoría muestran el resultado sin registrar secretos.

## Atribuir el PID 2067417

El nuevo PID, PHP 8.5.13 y ambos HTTP 101 confirman que el servicio quedó operativo. Para atribuir el arranque anterior, compara la hora exacta con el resultado de `websocket.restart` del panel y con un evento de recuperación del monitor. Usa un intervalo acotado a la prueba, en la zona horaria que muestra la base, y consulta el resultado bajo una cuenta autorizada:

```sql
SELECT created_at, action,
       JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.state')) AS state,
       JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.pid')) AS pid,
       JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.source')) AS source,
       JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.output')) REGEXP '( |^)pid=2067417( |$)' AS coincide_pid_anterior
FROM platform_admin_audit
WHERE action IN ('websocket.restart','websocket.start')
  AND created_at BETWEEN 'INICIO_VENTANA' AND 'FIN_VENTANA'
ORDER BY created_at;

SELECT created_at, old_status, new_status
FROM service_monitor_events
WHERE service_key='websocket' AND created_at BETWEEN 'INICIO_VENTANA' AND 'FIN_VENTANA'
ORDER BY created_at;
```

En Terminal, verifica si el log del monitor menciona el PID con un resultado de autorrecuperación. Un evento `down → up` por sí solo también puede corresponder a un reinicio manual observado por el monitor:

```bash
cd /home/esmultiservicios/public_html/zynkocloud.app
grep -n -F '2067417' storage/logs/service-monitor.log storage/logs/websocket.log
```

Desde 2.31.170 el daemon registra su PID y origen (`panel`, `monitor` o `terminal`) al iniciar. El panel muestra **Reiniciando** hasta confirmar el estado y el PID. Salud del sistema compara la huella del código cargado y sus valores efectivos con el arranque. Los toques a archivos, el heartbeat, el proxy Apache y la configuración de sondas no recomiendan por sí mismos reiniciar el daemon. Valida WSS público por separado al reabrir.
