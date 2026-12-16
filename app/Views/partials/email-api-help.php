<?php $emailEnglish=zynkoLanguage()==='en'; ?>
<details class="doc-faq"><summary>ZYNKO Email API</summary>
<p><?=$emailEnglish?'Use an unbound API credential with email:read, email:send and the authorized environment scope. Configure a verified sender and authorize the integration in Communications → Email.':'Use una credencial API sin canal con email:read, email:send y el scope del ambiente autorizado. Verifique el remitente y autorice la integración en Comunicaciones → Correo electrónico.'?></p>
<ul>
<li><code>GET /api.php?r=v1/email/identities&amp;environment=test&amp;purpose=billing</code></li>
<li><code>POST /api.php?r=v1/email/send&amp;environment=test</code> · <code>Idempotency-Key</code></li>
<li><code>GET /api.php?r=v1/email/status&amp;environment=test&amp;request_id=…</code></li>
<li><code>GET /api.php?r=v1/email/history&amp;environment=test</code></li>
<li><code>GET / POST /api.php?r=v1/email/templates&amp;environment=test</code></li>
</ul>
<p><?=$emailEnglish?'Accepted means the provider accepted the submission. Reconcile an uncertain acknowledgement with provider evidence before sending again.':'Accepted indica que el proveedor aceptó la solicitud. Concilie un acuse incierto con evidencia del proveedor antes de reenviar.'?></p>
<p><?=$emailEnglish?'For SMTP set the connection and authentication separately from the sender. For Microsoft Graph check the authorized mailbox. Incoming mail has its own configuration and test.':'En SMTP configure la conexión y autenticación por separado del remitente. En Microsoft Graph compruebe el buzón autorizado. El correo entrante tiene su propia configuración y prueba.'?></p>
<p><?=$emailEnglish?'Inline attachments support PDF, PNG, JPG and TXT, with a limit of five files and 1.5 MB total. Test an identity in Communications → Email → Sender identities. Check outgoing webhooks and the API email history for diagnostics.':'Los adjuntos en línea admiten PDF, PNG, JPG y TXT, con un máximo de cinco archivos y 1.5 MB en total. Pruebe la identidad en Comunicaciones → Correo electrónico → Identidades de remitentes. Para diagnóstico, consulte Webhooks salientes y el historial de Email API.'?></p>
</details>
