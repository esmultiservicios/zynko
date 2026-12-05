<?php
$whText=static fn(string $es,string $en):string=>zynkoLanguage()==='en'?$en:$es;
$whEscape=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$whRows=[];
try{
    $whQuery=appDb()->prepare("SELECT ch.name,ch.status,h.*,
        (SELECT MAX(m.created_at) FROM conversations c JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
          WHERE c.tenant_id=ch.tenant_id AND c.channel_id=ch.id AND m.direction='in') AS inbound_at,
        (SELECT MAX(m.sent_at) FROM conversations c JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
          WHERE c.tenant_id=ch.tenant_id AND c.channel_id=ch.id AND m.direction='out' AND m.status IN ('sent','delivered','read')) AS outbound_at
        FROM channels ch LEFT JOIN channel_webhook_health h ON h.tenant_id=ch.tenant_id AND h.channel_id=ch.id
        WHERE ch.tenant_id=? AND ch.type='whatsapp' AND ch.status<>'disconnected'
          AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode')),'meta_cloud')<>'qr_bridge'
        ORDER BY ch.id DESC LIMIT 30");
    $whQuery->execute([(int)$_SESSION['user']['tenant_id']]);
    $whRows=$whQuery->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $error){error_log('ZYNKO webhook diagnostics view: '.get_class($error));}
?>
<?php if($whRows):?>
<section class="panel spaced" id="channelWebhookHealth">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></span>
        <div><b><?=$whText('Recepción de WhatsApp','WhatsApp inbound diagnostics')?></b>
            <small><?=$whText('Eventos autorizados y actividad de cada conexión.','Authorized events and activity for each connection.')?></small></div>
    </div>
    <div class="record-detail-grid">
    <?php foreach($whRows as $wh):
        $whReason=match($wh['last_reason']??''){
            'processed'=>$whText('Evento procesado.','Event processed.'),
            'empty_batch'=>$whText('El webhook llegó sin mensajes.','The webhook contained no messages.'),
            'ignored'=>$whText('El webhook traía eventos duplicados, no admitidos o fuera del alcance del canal.','The webhook had duplicate, unsupported, or out-of-scope events.'),
            'ambiguous_asset'=>$whText('Más de una conexión reclama el activo. Revisa WABA y Phone Number ID.','Multiple connections claim this asset. Review the WABA and Phone Number ID.'),
            'processing_failed'=>$whText('Falló el procesamiento. Revisa el registro PHP y la base.','Processing failed. Review the PHP log and database.'),
            default=>$whText('Envía un mensaje desde un número de prueba autorizado y confirma que llegue un evento firmado.','Send a message from an authorized test number and verify a signed event arrives.'),
        };
    ?>
      <article class="record-detail-section">
        <h3><?=$whEscape($wh['name'])?></h3><p><?=$whEscape($whReason)?></p>
        <dl>
            <dt><?=$whText('Último webhook','Last webhook')?></dt><dd><?=$whEscape($wh['last_received_at']??'—')?><?=$wh['last_received_at']?' UTC':''?></dd>
            <dt><?=$whText('Último mensaje entrante','Latest incoming message')?></dt><dd><?=$whEscape($wh['inbound_at']??'—')?></dd>
            <dt><?=$whText('Último mensaje saliente','Latest outgoing message')?></dt><dd><?=$whEscape($wh['outbound_at']??'—')?></dd>
            <dt><?=$whText('Último evento procesado','Last processed event')?></dt><dd><?=$whEscape($wh['last_processed_at']??'—')?><?=$wh['last_processed_at']?' UTC':''?></dd>
            <dt>HTTP</dt><dd><?=$whEscape($wh['last_http']??'—')?></dd>
            <dt><?=$whText('Procesados / omitidos / rechazados','Processed / skipped / rejected')?></dt>
            <dd><?=(int)$wh['accepted_count']?> / <?=(int)$wh['skipped_count']?> / <?=(int)$wh['rejected_count']?></dd>
            <dt><?=$whText('Suscripción en Meta','Meta subscription')?></dt><dd><?=$whText('Confirma en Meta el WABA suscrito y el evento messages.','Confirm the subscribed WABA and messages event in Meta.')?></dd>
        </dl>
      </article>
    <?php endforeach?>
    </div>
</section>
<?php endif?>
