# Clientes y gestión comercial · Clients and commercial management

## Uso diario

1. Abra **Clientes → Directorio → Nuevo cliente**. Después de guardar, busque por nombre, correo o teléfono y filtre por estado o interés. Abra **Cliente 360°** desde Acciones o abra **Más opciones** en el Cliente 360° de Bandeja.
2. En **Clientes → Productos y servicios**, un propietario o administrador agrega, cambia de nombre o desactiva los productos y servicios comerciales. Los elementos existentes de NIVO se administran en su catálogo original. Desactive una opción para retirarla de nuevas selecciones y conservar el historial.
3. En Cliente 360° seleccione los intereses. Registre una oportunidad con título, producto, responsable y estado. La fecha tentativa comercial y las observaciones son opcionales. El historial conserva los cambios al archivar o restaurar.
4. Programe un seguimiento con responsable, fecha y hora de la empresa, y seleccione los medios disponibles. En **Clientes → Seguimientos** puede abrir la conversación vinculada, reprogramar, completar o consultar el historial. **Hoy** muestra lo pendiente para el resto de hoy. **Próximos** comienza mañana. **Vencidos** incluye las citas pendientes cuya hora ya pasó. **Completados** e **Historial** conservan las actividades cerradas.
5. Junto a los filtros o a las vistas de agenda, seleccione **Detalle** para filas o **Miniaturas** para tarjetas. Cada módulo recuerda su elección. Los resultados y las acciones autorizadas permanecen disponibles en ambas vistas.

## Daily workflow

1. Open **Clients → Directory → New client**. Save the record, then search by name, email or phone and filter by status or interest. Open **Client 360°** from Actions or select **More options** in the Inbox Client 360°.
2. In **Clients → Products and services**, an owner or administrator adds, renames or deactivates commercial products and services. Existing NIVO entries remain governed by their original catalog. Deactivation removes an option from new selections and preserves history.
3. Select interests in Client 360°. Create an opportunity with a title, product, owner and status. The target date and notes are optional. Archiving and restoring retain the recorded changes.
4. Schedule a follow-up for an owner using the company's date and time. Select the available reminder methods. In **Clients → Follow-ups**, open the linked conversation, reschedule, complete or review the history. **Today** shows pending work for the rest of today. **Upcoming** begins tomorrow. **Overdue** shows pending appointments past their scheduled time. **Completed** and **History** retain closed activities.
5. Next to filters or agenda controls, choose **Detail** for rows or **Thumbnails** for cards. Each module remembers your choice. The same results and authorized actions are available in both views.

## Operación y diagnóstico · Operations and troubleshooting

- El acceso requiere Bandeja en el plan y un rol operativo autorizado. Propietario, administrador y supervisor gestionan la agenda empresarial. Un agente gestiona sus propios seguimientos. Los formularios requieren CSRF y validan la empresa activa. Si la ficha cambió, recárguela antes de editar de nuevo.
- Access requires Inbox on the plan and an authorized operational role. Owners, administrators and supervisors manage the company agenda. Agents manage their own follow-ups. Forms require CSRF and validate the active company. Reload the record if it changed before trying the edit again.
- El aviso interno se entrega al responsable. Correo requiere el transporte de notificaciones vigente y un correo verificado. WhatsApp exige canal conectado, plan autorizado, número personal verificado, autorización vigente y plantilla privada aprobada. Configure los interruptores y la autorización en el archivo externo según [Seguimientos de Bandeja](BANDEJA-196.md). El consumidor comprueba nuevamente el responsable y bloquea destinos que coinciden con el contacto. Los avisos excluyen las notas comerciales.
- The in-app alert goes to the assigned owner. Email requires the existing notification transport and a verified email address. WhatsApp requires a connected channel, an eligible plan, a verified personal number, current authorization and an approved private template. Configure the flags and grant in the external environment file as documented in [Inbox follow-ups](BANDEJA-196.md). The worker checks the owner again and blocks destinations that match the contact. Reminder content excludes commercial notes.
- Un recordatorio incierto queda pendiente de revisión. Compruebe el historial antes de programar otro. Al archivar, las entregas pendientes no se despachan mientras la ficha esté archivada. Tras restaurar, revise los estados y reprograme si corresponde.
- Review uncertain reminders before rescheduling. Pending delivery is suppressed while the record is archived. After restoring it, review delivery states and reschedule when appropriate.

## Publicación · Release

Con escrituras pausadas, respalde y aplique `database/upgrade-omnichannel.sql`. El esquema nuevo está en `database/schema.sql`. Ejecute `php bin/security-preflight.php` en el candidato y compruebe Clientes, Cliente 360° y un aviso interno antes de abrir el tráfico. Mantenga el único Cron vigente de `php bin/inbox-followups.php` cada minuto. Publique las guías oficiales para cada empresa autorizada con el [publicador de conocimiento existente](CPANEL_GIT_DEPLOYMENT.md).

Pause writes, back up the database and apply `database/upgrade-omnichannel.sql`. New installations use `database/schema.sql`. Run `php bin/security-preflight.php` against the candidate and verify Clients, Client 360° and an in-app reminder before reopening traffic. Keep the existing one-minute `php bin/inbox-followups.php` schedule. Publish the official guides per authorized company using the [existing knowledge publisher](CPANEL_GIT_DEPLOYMENT.md).

Si se revierte el código a un candidato anterior, pause el consumidor de seguimientos y conserve las tablas y sus datos. La agenda anterior no puede gestionar los seguimientos sin conversación. Revise los pendientes y reactive el consumidor desde la versión compatible.

If rolling back to earlier code, pause the follow-up worker and retain the tables and their data. The previous agenda cannot manage follow-ups without a conversation. Review pending reminders and resume the worker from a compatible version.

## Opciones de Cliente 360° · Client 360° options

En Bandeja, abre **Cliente 360° → Más opciones**. La cabecera ofrece **Expandir**, **Restaurar** y **Cerrar**. Desplázate por el expediente y abre **Clasificaciones**, **Seguimiento** o **Notas internas** según lo que vayas a registrar. Busca productos y servicios de interés en el selector y usa la X de una etiqueta para quitarla. Las acciones del pie permiten guardar categorías, programar el seguimiento o agregar una nota. Los accesos a conversaciones recientes respetan la visibilidad del usuario.

In Inbox, open **Client 360° → More options**. Use **Expand**, **Restore** or **Close** in the header. Scroll through the record and open **Classifications**, **Follow-up** or **Internal notes** as needed. Search for products and services in the selector and use a chip’s X to remove it. Use the footer actions to save categories, schedule a follow-up or add a note. Recent conversation links follow the user's access permissions.

## Selección de intereses · Selecting interests

En Cliente 360° busque en Intereses, seleccione los productos activos de su empresa y pulse Guardar intereses. Si no hay coincidencias, borre la búsqueda y revise el catálogo autorizado. En Nueva oportunidad se conserva la selección al expandir y restaurar.

In Client 360°, search Interests, choose active products from your company and select Save interests. If there are no matches, clear the search and check the authorized catalog. New opportunity keeps your selection when expanding and restoring.
