<?php
$flowGuide = zynkoLanguage() === 'en' ? [
    'NIVO flow editor',
    'Open NIVO AI → Conversation flows. Select New flow to start with the Start block, or View templates → Use template to open an editable copy.',
    'Name your flow and select Save draft to keep it in My flows. Browse or use a template without saving to try it first.',
    'Select Simulate to test the current draft, including unsaved edits. Simulation does not send messages to your channels.',
    'In Settings and channels, select the eligible channels. Publish saves pending changes and activates a version on those channels. Later draft edits take effect when you publish again.',
    'Work view shows the main path and the open branch. Full view shows all blocks and connections. Use Expand and Restore to resize the workspace while keeping your draft.',
] : [
    'Editor de flujos de NIVO',
    'Abre NIVO · IA → Flujos de conversación. Pulsa Nuevo flujo para comenzar con Inicio, o Ver plantillas → Usar plantilla para abrir una copia editable.',
    'Ponle un nombre al flujo y pulsa Guardar borrador para conservarlo en Mis flujos. Puedes explorar la galería o probar una copia antes de guardarla.',
    'Pulsa Simular para probar el borrador actual, incluidas las ediciones sin guardar. La simulación no envía mensajes a tus canales.',
    'En Configuración y canales, selecciona los canales habilitados. Publicar guarda los cambios pendientes y activa una versión en esos canales. Las ediciones posteriores del borrador se aplican al volver a publicar.',
    'Vista de trabajo muestra el recorrido principal y la rama abierta. Vista completa muestra todos los bloques y conexiones. Expandir y Restaurar cambian el tamaño del área de trabajo y conservan tu borrador.',
];
?>
<h3><?=htmlspecialchars(array_shift($flowGuide), ENT_QUOTES, 'UTF-8')?></h3>
<ol>
    <?php foreach ($flowGuide as $step): ?>
    <li><?=htmlspecialchars($step, ENT_QUOTES, 'UTF-8')?></li>
    <?php endforeach ?>
</ol>
