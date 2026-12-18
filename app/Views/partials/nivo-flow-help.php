<?php
$flowGuide = zynkoLanguage() === 'en' ? [
    'NIVO flow editor',
    'Open NIVO AI → Conversation flows. Select New flow to start with the Start block, or View templates → Use template to open an editable copy.',
    'Name your flow and select Save draft to keep it in My flows. Browse or use a template without saving to try it first.',
    'Select Simulate to test the current draft, including unsaved edits. Simulation does not send messages to your channels.',
    'In a Menu block, choose Selection required, Selection or free text, or Selection by matching text. Connect the free-text destination when using that mode. The General support template starts with a required menu. Existing published versions keep their settings until you publish a new version.',
    'In Settings and channels, select the eligible channels. Publish saves pending changes and activates a version on those channels. Later draft edits take effect when you publish again.',
    'Work view shows the main path and the open branch. Full view shows all blocks and connections. Use Expand and Restore to resize the workspace while keeping your draft. Restore returns to the previous zoom and canvas position in the same view.',
    'In NIVO AI, review your company’s knowledge sources and approve only verified content for the relevant product. In the simulator, ask a direct question, then a follow-up, and review the source in Tracking. If no eligible source answers the question, add or approve a verified source before publishing.',
    'In NIVO Web Chat → Authorized sites → Edit, review the satisfaction survey settings for that site. To check the questions, open a new test conversation and choose End chat. Minimizing keeps the conversation open. Simulation does not save a real evaluation.',
] : [
    'Editor de flujos de NIVO',
    'Abre Automatización → Editor de flujos. Pulsa Nuevo flujo para comenzar con Inicio, o Ver plantillas → Usar plantilla para abrir una copia editable.',
    'Ponle un nombre al flujo y pulsa Guardar borrador para conservarlo en Mis flujos. Puedes explorar la galería o probar una copia antes de guardarla.',
    'Pulsa Simular para probar el borrador actual, incluidas las ediciones sin guardar. La simulación no envía mensajes a tus canales.',
    'En un bloque Menú, elige Selección obligatoria, Selección o pregunta libre, o Selección mediante texto equivalente. Conecta el destino de texto libre cuando uses esa modalidad. Atención general comienza con selección obligatoria. Las versiones publicadas conservan su configuración hasta que publiques una nueva versión.',
    'En Configuración y canales, selecciona los canales habilitados. Publicar guarda los cambios pendientes y activa una versión en esos canales. Las ediciones posteriores del borrador se aplican al volver a publicar.',
    'Vista de trabajo muestra el recorrido principal y la rama abierta. Vista completa muestra todos los bloques y conexiones. Expandir y Restaurar cambian el tamaño del área de trabajo y conservan tu borrador. Al restaurar en la misma vista recuperas el zoom y la posición anterior del lienzo.',
    'En NIVO · IA, revisa las fuentes de tu empresa y aprueba solo contenido verificado del producto correspondiente. En el simulador, haz una pregunta directa y otra de seguimiento y revisa la fuente en Seguimiento. Si ninguna fuente elegible responde, incorpora o aprueba una fuente verificada antes de publicar.',
    'En NIVO Web Chat → Sitios autorizados → Editar, revisa la configuración de la encuesta de ese sitio. Para comprobar las preguntas, abre una conversación nueva de prueba y pulsa Finalizar chat. Minimizar mantiene abierta la conversación. La simulación no guarda una evaluación real.',
];
?>
<h3><?=htmlspecialchars(array_shift($flowGuide), ENT_QUOTES, 'UTF-8')?></h3>
<ol>
    <?php foreach ($flowGuide as $step): ?>
    <li><?=htmlspecialchars($step, ENT_QUOTES, 'UTF-8')?></li>
    <?php endforeach ?>
</ol>
