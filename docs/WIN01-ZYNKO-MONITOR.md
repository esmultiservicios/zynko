# Monitoreo de ES MULTISERVICIOS y supervisión WIN01

Configura los destinos reales en el `.env` externo. Escribe JSON de una línea sin comillas envolventes. Los valores ilustrativos deben sustituirse por los de la organización. La lista en el navegador se obtiene de esta configuración protegida.

```ini
ZYNKO_MONITOR_TARGETS={"izzy-web":{"type":"http","url":"https://DOMINIO-AUTORIZADO/health"},"zynko-ws":{"type":"websocket","url":"wss://DOMINIO-AUTORIZADO/ws","local_app":true},"win01-backups":{"type":"heartbeat","agent":"win01","max_age_seconds":180,"metric":"backup_age_seconds","maximum":90000}}
ZYNKO_MONITOR_AGENTS={"win01":{"tenant_id":ID_EMPRESA_PRINCIPAL,"key":"CLAVE_HEXADECIMAL_64"},"win01-cron-reader":{"tenant_id":ID_EMPRESA_PRINCIPAL,"key":"OTRA_CLAVE_HEXADECIMAL_64","read_cron":true}}
ZYNKO_MONITOR_RETENTION_DAYS=30
```

Genera una clave distinta de 32 bytes aleatorios por agente. Protege los archivos y las credenciales con la identidad que ejecutará las tareas. El agente publica métricas firmadas en `https://DOMINIO/monitor-agent.php`. El lector cron consulta el mismo endpoint con la credencial habilitada para esa operación. Los endpoints de aplicaciones pueden comprobarse con el método, código y texto esperado que se configuren en el monitor. Usa destinos de salud controlados que distingan disponibilidad real, por ejemplo generadores de documentos vs. portada pública. Los recursos internos y bases privadas se comprueban con un agente autorizado. Registra ZYNKO, IZZY, CAMI, WEB01 y WIN01 según el inventario de servicios y responsables.

## Agentes y supervisor

- Linux usa `php bin/monitor-agent-linux.php /RUTA/CONFIG-PRIVADA.json`. Configura las claves JSON `url`, `id`, `key`, `disk` y, si corresponde, `backup_marker`. Ejecuta bajo el usuario del servicio y protege el JSON con permisos 0600.
- Windows usa `bin/monitor-agent-win.ps1 -ConfigPath C:\RUTA\agent.json`. Genera el CLIXML con `Get-Credential | Export-Clixml -LiteralPath RUTA` desde la identidad que ejecutará la tarea programada. El archivo JSON contiene `url`, `id`, `credentialPath`, `drive` y el campo opcional `backupMarker`. DPAPI vincula las credenciales al usuario y equipo.
- Programa `bin/monitor-supervisor-win.ps1 -ConfigPath C:\RUTA\supervisor.json` en WIN01 cada minuto y evita ejecuciones solapadas. El JSON define `publicUrl`, `heartbeatUrl`, `agentId`, `agentCredentialPath`, `statePath`, `smtpHost`, `smtpPort`, `smtpCredentialPath`, `from` y `to`. Usa un relay SMTP TLS independiente de WEB01. Conserva el archivo de estado en un directorio privado y persistente.
- Antes de activar envíos reales, prueba accesibilidad, pérdida de heartbeat, escalado de estado y correo de recuperación con servicios y destinatarios controlados. Revisa la salida de cada tarea y conserva evidencia de un ciclo completo.

Al seleccionar Probar conexión desde el Centro de monitoreo se ejecuta una comprobación sin crear incidencias ni enviar correo. Habilita avisos operativos antes de confiar en el monitor. El historial mide muestras en la ventana seleccionada por la aplicación. Los porcentajes de muestras no representan un SLA certificado.

## Monitores administrables

Desde Centro de incidencias → Monitoreo se pueden crear monitores aun con una lista externa vacía. APP_URL autoriza su propio host. Agrega los demás nombres exactos a ZYNKO_MONITOR_PUBLIC_HOSTS en la configuración privada de despliegue. Los destinos internos usan agentes o una comprobación ya autorizada; las URL configuradas desde la consola no admiten usuario, contraseña, fragmento ni parámetros. Los sondeos resuelven DNS, rechazan direcciones privadas no autorizadas y conectan a la IP revisada. Solo Laragon con APP_ENV=local admite las pruebas explícitas de loopback.

Para una API HTTPS autenticada, agrega "bearer_env":"ZYNKO_MONITOR_TOKEN_API" en su destino preconfigurado y guarda el valor real en la variable privada. Selecciona ese destino desde el monitor. Los eventos llegan a la cola de correo al confirmar un cambio de estado y se procesan después de los sondeos. La interfaz indica aceptación por el proveedor y distingue entrega incierta. Un fallo de conexión SMTP anterior a la aceptación permite un reintento acotado.

Los sondeos DNS de monitores con hostname usan un proceso PHP CLI con un segundo de límite de espera. Si el contexto web no puede iniciar ese proceso, verifica el binario ZYNKO_PHP_CLI y las restricciones de la cuenta. El motor mantiene la comprobación de IP y el pin antes de conectar.

El agente Linux puede informar CPU, inodos y la identidad de un servicio usando service_pid_file y service_executable. Para restauraciones define restore_marker. En Windows puedes configurar serviceName, taskName, taskPath y restoreMarker en el JSON privado. Las métricas ausentes indican que la cuenta no pudo comprobar esa fuente. Los destinos heartbeat pueden seleccionar una métrica y un umbral.

## Protocolos de destinos protegidos

Registra los protocolos de esta tabla como destinos en `ZYNKO_MONITOR_TARGETS`, con un alias, `type`, `host` y un `port` opcional. Puedes añadir `label` para que el operador identifique el servicio. El selector agrupa únicamente destinos registrados. Conserva el motor de agentes para equipos y servicios de red privada.

| Servicio | Tipo y puerto predeterminado | Comprobación |
| --- | --- | --- |
| SSH | `ssh` 22 | Identificación SSH-2.0 |
| FTP y FTPS | `ftp` 21, `ftps` 990, `ftps_explicit` 21 | Respuesta FTP con validación del certificado en las variantes TLS |
| SFTP | `sftp` 22 | Identidad del servidor y lectura de un directorio |
| Correo saliente | `smtp` 25, `smtp_starttls` 587, `smtps` 465 | Respuesta EHLO y verificación TLS donde corresponda |
| Correo entrante | `imap` 143, `imaps` 993, `pop3` 110, `pop3s` 995 | Capacidades del protocolo y TLS donde corresponda |
| MySQL y MariaDB | `mysql` 3306 | Saludo del protocolo |
| SQL Server | `sqlserver` 1433 | PRELOGIN de TDS 7.x |
| Redis | `redis` 6379 | Respuesta PONG. Una exigencia de autenticación se registra como estado desconocido |

Para SFTP define `known_hosts` con la ruta absoluta de un archivo protegido, `username` para una cuenta de solo lectura, `path` para su directorio de comprobación y `credential_env` con una referencia como `ZYNKO_MONITOR_SFTP_BACKUP`. La credencial va en esa variable del archivo de configuración externo. Confirma la huella de la clave por un canal independiente antes de registrar el host. Para un puerto distinto de 22 usa el formato `[host]:puerto` en `known_hosts`. Un cambio de clave genera un fallo hasta que se compruebe la nueva identidad.

Las comprobaciones de bases de datos miden el protocolo de disponibilidad. Para verificar una operación de negocio configura un endpoint de salud autorizado o una métrica firmada. SQL Server con perfiles que exigen TDS 8 antes de PRELOGIN requiere ese endpoint de salud. [Microsoft MS-TDS PRELOGIN](https://learn.microsoft.com/en-us/openspecs/windows_protocols/ms-tds/60f56408-0188-4cd5-8b90-25c6f2423868)

Para respaldo y restauración, configura `backup_age_seconds` o `restore_age_seconds` en un destino `heartbeat` con el máximo aceptable. Actualiza el marcador solo cuando termine la operación correspondiente.

## Recordatorios y escalamiento

En Alertas activa el correo y la generación automática de incidencias. Configura recordatorios periódicos y, si corresponde, un intervalo y grupo de escalamiento. Usa cero para desactivar cada opción. Una incidencia activa del monitor debe seguir en estado degradado o fuera de servicio para que se generen estos avisos. El escalamiento se registra una vez por incidencia y los recordatorios paran al recuperarse. Verifica en Notificaciones el resultado real del envío y confirma previamente el relay con un correo de prueba.

## Monitor ICMP mediante agente

Para ICMP, configura una sola IP autorizada en el JSON privado del agente. Usa `ping_address` en Linux o `pingAddress` en Windows. Registra el destino como `{"type":"heartbeat","agent":"ALIAS_DEL_AGENTE","metric":"icmp_reachable","max_age_seconds":180}`. En Linux se utiliza ping de iputils y en Windows la API ICMP de .NET. Un agente con permisos insuficientes omite la métrica y ZYNKO muestra que falta la medición. Verifica la comprobación bajo la misma cuenta que ejecutará la tarea.
## Catálogos de monitoreo

En el Centro de incidencias, abre Configuración para administrar Productos, Categorías y Grupos de notificación. Los tres catálogos tienen búsqueda y paginación independientes. Cada registro permite consultar sus monitores asociados.

Desactivar impide asignar el registro a monitores nuevos y conserva las asignaciones existentes. Desactivar un grupo también lo excluye de los envíos nuevos. El archivo conserva el registro para trazabilidad cuando sus monitores asociados ya están retirados. La eliminación definitiva solo procede cuando no existen vínculos con monitores activos o históricos.

Al editar un grupo puedes combinar hasta cinco destinatarios distintos entre usuarios activos de la empresa y correos externos válidos. En Acciones, el correo de prueba utiliza un único destinatario guardado del grupo y el proveedor de notificaciones ya configurado para la empresa. La aceptación del proveedor aparece en el historial de notificaciones.