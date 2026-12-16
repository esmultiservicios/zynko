<?php
$waOwnText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<article class="wa-api-example">
 <div class="wa-api-example-head"><div>
  <b><?=$waOwnText('WhatsApp Business con número propio','WhatsApp Business with your own number')?></b>
  <small><?=$waOwnText('Cloud API · Bandeja o API según el plan','Cloud API · Inbox or API according to your plan')?></small>
 </div></div>
 <ol>
  <li><?=$waOwnText('Comprueba que tu plan incluye WhatsApp y que dispones de permisos sobre el número y la cuenta de WhatsApp Business en Meta.','Check that your plan includes WhatsApp and that you have permission to manage the number and WhatsApp Business account in Meta.')?></li>
  <li><?=$waOwnText('En Canales → Vincular canal, elige WhatsApp Business. Usa el asistente disponible para autorizar tu cuenta y verifica que el canal figure como Conectado.','In Channels → Link channel, choose WhatsApp Business. Use the available guide to authorize your account and verify that the channel is Connected.')?></li>
  <li><?=$waOwnText('Con Bandeja habilitada, abre el hilo del canal y responde allí. Ejemplo: si el cliente cita un mensaje anterior de un hilo resuelto, la cita verificada reabre ese mismo hilo. Con solo API, usa el ID del canal y una clave de tu empresa; el historial independiente se consulta en Integraciones.','With Inbox enabled, open the channel’s thread and reply there. For example, if a customer quotes a message from a resolved thread, a verified quote reopens that thread. On API-only plans, use the channel ID and a key owned by your business; independent history is available in Integrations.')?></li>
 </ol>
 <p><?=$waOwnText(
  'En Bandeja, abre el hilo de prueba, envía un mensaje a un destinatario autorizado y pídele que responda desde WhatsApp. La respuesta debe quedar en el mismo hilo. Revisa el remitente, el ícono del canal y el estado de entrega. Un PDF aparece como tarjeta en el chat, con un resumen en la lista y en el aviso. Ábrelo desde la tarjeta con tu sesión autorizada.',
  'In Inbox, open your test thread, send a message to an authorized recipient, and ask them to reply from WhatsApp. The reply should stay in the same thread. Check the sender, channel icon, and delivery status. A PDF appears as a chat card, with a summary in the list and notification. Open it from the card while signed in with authorized access.'
 )?></p>
 <p><?=$waOwnText(
  'Si el mensaje aparece al recargar pero no en tiempo real, revisa WebSocket en Administración de plataforma → Salud del sistema. Si el PDF no abre, confirma el acceso a la conversación y comprueba el archivo desde el hilo. Para una solicitud API cuyo resultado es incierto, conserva la misma clave de idempotencia y los mismos datos al conciliar el envío.',
  'If the message appears after reloading but not in real time, check WebSocket in Platform administration → System health. If the PDF does not open, confirm conversation access and check the file from the thread. When an API request has an uncertain result, keep the same idempotency key and payload while reconciling the send.'
 )?></p>
 <p><?=$waOwnText(
  'Obtén el consentimiento del destinatario y usa plantillas aprobadas cuando corresponda. Los datos de remitente y el historial pertenecen a la conexión autorizada de tu empresa.',
  'Obtain the recipient’s consent and use approved templates where required. Sender information and message history belong to your business’s authorized connection.'
 )?></p>
 <p><?=$waOwnText(
  'Si el canal queda pendiente, revisa la autorización del número y la suscripción de Meta al webhook. Si la API rechaza la solicitud, verifica el estado del canal, la clave, sus permisos, la IP y el plan. Si una respuesta no aparece en el hilo, comprueba el canal y la referencia del mensaje original.',
  'If the channel remains pending, check the number authorization and Meta webhook subscription. If the API rejects a request, check the channel status, key, permissions, IP, and plan. If a reply is missing from the thread, check its channel and original message reference.'
 )?></p>
 <?php if(!$waDocPublic):?>
 <p><?=$waOwnText(
  'En Administración de plataforma → Salud del sistema, comprueba la conexión de los servicios. Diagnostica primero la recepción del webhook, luego la persistencia en Bandeja y por último la entrega del evento WSS. Si un agente no ve el hilo, revisa su empresa, canal y permisos de Bandeja antes de modificar la asignación.',
  'In Platform administration → System health, check service connectivity. Diagnose webhook receipt first, then Inbox persistence, and finally WSS event delivery. If an agent cannot see the thread, check their company, channel and Inbox permissions before changing the assignment.'
 )?></p>
 <p><?=$waOwnText(
  'La coexistencia con la app WhatsApp Business requiere un número elegible y autorización de Meta. El acceso adicional actual está restringido al propietario principal de ES MULTISERVICIOS y a su propio número. Si Meta no ofrece coexistencia, conserva la conexión actual y revisa la elegibilidad antes de intentar una migración.',
  'Coexistence with the WhatsApp Business app requires an eligible number and Meta authorization. The current additional entry is restricted to the primary owner of ES MULTISERVICIOS and its own number. If Meta does not offer coexistence, keep the current connection and check eligibility before attempting a migration.'
 )?></p>
 <?php endif; ?>
</article>
