<div class="docs-code-columns docs-code-uniform">
 <div class="docs-code-column">
  <article class="docs-code-card"><div class="docs-code-head"><div><span><i class="fa-solid fa-list"></i></span><div><b><?=$docText('Consultar canales','List channels')?></b><small>GET · v1/channels</small></div></div><button type="button" class="docs-copy-btn" data-copy-target="publicChannelsCurl"><i class="fa-regular fa-copy"></i> <?=$docText('Copiar','Copy')?></button></div><pre id="publicChannelsCurl"><code>curl "<?=htmlspecialchars($apiPublicRoot,ENT_QUOTES,'UTF-8')?>v1/channels"  -H "Authorization: Bearer TU_CLAVE_API"</code></pre><div class="docs-response"><div class="docs-response-head"><b><?=$docText('Respuesta de ejemplo','Example response')?></b><button type="button" class="docs-copy-mini" data-copy-target="publicChannelsResponse"><i class="fa-regular fa-copy"></i> <?=$docText('Copiar','Copy')?></button></div><pre id="publicChannelsResponse"><code>{
  "ok": true,
  "data": {
    "channels": [
      {
        "id": 12,
        "type": "whatsapp",
        "name": "WhatsApp Business",
        "status": "connected"
      }
    ]
  }
}</code></pre></div></article>
  <article class="docs-code-card"><div class="docs-code-head"><div><span><i class="fa-solid fa-paper-plane"></i></span><div><b><?=$docText('Enviar mensaje saliente','Send an outbound message')?></b><small>POST · v1/messages/send</small></div></div><button type="button" class="docs-copy-btn" data-copy-target="publicSendCurl"><i class="fa-regular fa-copy"></i> <?=$docText('Copiar','Copy')?></button></div><pre id="publicSendCurl"><code>curl -X POST "<?=htmlspecialchars($apiPublicRoot,ENT_QUOTES,'UTF-8')?>v1/messages/send"  -H "Authorization: Bearer TU_CLAVE_API"  -H "Content-Type: application/json"  -H "Idempotency-Key: izzy-000123"  -d '{"channel_id":12,"to":"+50499999999","contact_name":"Juan Pérez","message":"Su solicitud ya fue procesada."}'</code></pre><div class="docs-note"><i class="fa-solid fa-circle-info"></i><p><b><?=$docText('Importante:','Important:')?></b><?=zynkoLanguage()==='en'?' <code>messages/send</code> validates the channel and returns HTTP 202 with the result of the attempt. Check <code>ok</code> and <code>data.status</code>. To queue WhatsApp sends, use <code>v1/whatsapp/send</code>. Final delivery through WhatsApp, Messenger, or another enabled provider depends on the official connector for that channel being authorized and operational.':' <code>messages/send</code> valida el canal y devuelve HTTP 202 con el resultado del intento. Revise <code>ok</code> y <code>data.status</code>. Para encolar envíos WhatsApp use <code>v1/whatsapp/send</code>. La entrega final por WhatsApp, Messenger u otro proveedor habilitado depende de que el conector oficial de ese canal esté autorizado y operativo.'?></p></div></article>
 </div>
 <div class="docs-code-column">
  <article class="docs-code-card"><div class="docs-code-head"><div><span><i class="fa-solid fa-arrow-right-to-bracket"></i></span><div><b><?=$docText('Ingresar mensaje recibido','Ingest an incoming message')?></b><small>POST · v1/messages/receive</small></div></div><button type="button" class="docs-copy-btn" data-copy-target="publicReceiveCurl"><i class="fa-regular fa-copy"></i> <?=$docText('Copiar','Copy')?></button></div><pre id="publicReceiveCurl"><code>curl -X POST "<?=htmlspecialchars($apiPublicRoot,ENT_QUOTES,'UTF-8')?>v1/messages/receive"  -H "Authorization: Bearer TU_CLAVE_API"  -H "Content-Type: application/json"  -H "Idempotency-Key: whatsapp-msg-987654"  -d '{"channel_id":12,"from":"+50499999999","contact_name":"Juan Pérez","message":"Hola, necesito información"}'</code></pre><div class="docs-flow"><i class="fa-solid fa-diagram-project"></i><span><?=$docText('Sistema externo','External system')?></span><i class="fa-solid fa-arrow-right"></i><span>ZYNKO</span><i class="fa-solid fa-arrow-right"></i><span><?=htmlspecialchars(zynkoUiText('Canal'),ENT_QUOTES,'UTF-8')?></span><i class="fa-solid fa-arrow-right"></i><span><?=htmlspecialchars(zynkoUiText('Conversación'),ENT_QUOTES,'UTF-8')?></span><i class="fa-solid fa-arrow-right"></i><span><?=$docText('NIVO IA','NIVO AI')?></span><i class="fa-solid fa-arrow-right"></i><span><?=$docText('Respuesta / handoff','Reply / handoff')?></span></div><div class="docs-response"><div class="docs-response-head"><b><?=$docText('NIVO devuelve su decisión','NIVO returns its decision')?></b><button type="button" class="docs-copy-mini" data-copy-target="publicReceiveResponse"><i class="fa-regular fa-copy"></i> <?=$docText('Copiar','Copy')?></button></div><pre id="publicReceiveResponse"><code>{
  "ok": true,
  "data": {
    "conversation_id": 123,
    "channel": "whatsapp",
    "nivo": {
      "reply": "¡Hola Juan! Soy NIVO...",
      "handoff": false,
      "source": "rule",
      "reason": null
    }
  }
}</code></pre></div></article>
 </div>
</div>
