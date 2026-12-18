# ZYNKO — Premium Experience v1

Implementado sobre la base funcional más reciente.

1. Centro de comandos real (Ctrl/Cmd + K): búsqueda y navegación rápida por módulos y acciones principales, teclado y estados vacíos.
2. Estado realtime visible: indicador discreto en el header para saber si WebSocket está conectado o reconectando.
3. KPI de primera respuesta real: promedio calculado desde mensajes entrantes y la siguiente respuesta saliente de los últimos 7 días.
4. Microinteracciones y accesibilidad premium: focus visible, hover consistente, reduced-motion y jerarquía visual refinada.
5. Feedback de navegación: barra superior de progreso al cambiar de módulo para una experiencia más fluida y perceptible.

La distribución ZIP se genera con los archivos del proyecto directamente en la raíz, sin carpeta contenedora adicional.

## Estándar obligatorio de ventanas compartidas · 2.31.198

Aplica a todas las interfaces actuales y futuras. El encabezado alinea el título y las acciones, el contenido se desplaza por dentro y el pie queda visible cuando hay acciones. Expandir y Restaurar comparten el naranja dorado sólido `#B77C20`. Cerrar usa el gris pizarra sólido `#475569`. Cada botón mide 36 × 36 px, con radio y separación de 8 px e icono blanco de 16 px centrado. El puntero anima el icono en 140 ms sin alterar color u opacidad. Respetar movimiento reducido, foco de teclado y tooltip Premium actualizado en ambos idiomas.

1. Cargar una vez `partials/modal-size-assets.php`. Abrir con `ZynkoModal`. Usar `.modal-head`, el cierre real `.modal-close`, `.zynko-modal-scroll-body` y los pies `.modal-actions`. El componente añade un solo botón de tamaño. Las ventanas de trabajo dinámicas usan `workspace`. Mantener compactas las confirmaciones y respetar los cierres bloqueados.
2. Los paneles con gestión propia del tamaño declaran `data-zynko-window="size"` o `"close"`. Mantener el nombre accesible y el tooltip sincronizados. Reutilizar la hoja compartida incluso en Shadow DOM. No crear estilos por pantalla. Los comandos dentro de menús conservan su semántica de opción.
3. Expandir llena el viewport útil. Restaurar mantiene el mismo formulario, selección, foco, valores y desplazamiento. Validar encabezado, pie, clic exterior, X, Escape, teclado y operaciones críticas. Incluir consumidores nuevos en `tests/premium-controls.mjs` y ejecutar `tests/inbox-http.py --premium-controls` con PHP, MySQL aislado y Edge. Comprobar 320, 390, 820 y 1440 px en ambos temas.

### Shared window requirements

Use the same controls in all current and future dialogs, viewers, editors and panels. The solid gold size button and slate close button use the colors and measurements above. Keep the header aligned, scroll the content internally and retain the action footer. Expand fills the available viewport. Restore preserves size, focus, values, selection and scroll offsets. Respect critical close restrictions, compact confirmations, keyboard focus and reduced motion. Test both themes at all four widths before acceptance.
