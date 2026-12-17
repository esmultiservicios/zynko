<?php
$whText=static fn(string $es,string $en):string=>zynkoLanguage()==='en'?$en:$es;
$whEscape=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$whRows=[];
$whLabels=[
    'incoming'=>['Mensaje entrante','Inbound message'],'status'=>['Estado de entrega','Delivery status'],
    'standby'=>['Mensaje en espera (standby)','Standby message'],'handover'=>['Control de conversación','Thread control'],
    'echo'=>['Eco saliente','Outbound echo'],'history'=>['Historial','History'],'watermark'=>['Confirmación de lectura','Read receipt'],
    'contact'=>['Contacto','Contact'],'comment'=>['Comentario','Comment'],'unsupported'=>['Evento no admitido','Unsupported event'],
    'duplicate'=>['Entrega repetida','Duplicate delivery'],'echo_already_saved'=>['Eco ya guardado','Echo already stored'],
    'invalid_sender'=>['Remitente inválido','Invalid sender'],'missing_event_id'=>['Falta identificador','Missing event ID'],
    'empty_content'=>['Sin contenido utilizable','No usable content'],'channel_plan'=>['Canal excluido por el plan','Channel denied by plan'],
    'channel_unavailable'=>['Canal inactivo','Channel unavailable'],'phone_conflict'=>['Número en conflicto','Conflicting phone number'],
    'chat_limit'=>['Límite de conversaciones','Conversation limit'],'processing_failed'=>['Error de procesamiento','Processing failed'],
    'ambiguous_asset'=>['Activo asignado a más de un canal','Asset assigned to multiple channels'],
    'inbox_existing'=>['Hilo existente de Bandeja','Existing Inbox thread'],'inbox_new'=>['Hilo nuevo de Bandeja','New Inbox thread'],
    'api_existing'=>['Hilo existente de solo API','Existing API-only thread'],'api_new'=>['Hilo nuevo de solo API','New API-only thread'],
    'echo_inbox_existing'=>['Eco en hilo existente de Bandeja','Echo in existing Inbox thread'],
    'echo_inbox_new'=>['Eco en hilo nuevo de Bandeja','Echo in new Inbox thread'],
    'echo_api_existing'=>['Eco en hilo existente de solo API','Echo in existing API-only thread'],
    'echo_api_new'=>['Eco en hilo nuevo de solo API','Echo in new API-only thread']
];
$whGroups=['received'=>['Recibidos','Received'],'processed'=>['Procesados','Processed'],
    'ignored'=>['Ignorados y motivo','Ignored and reason'],'rejected'=>['Rechazados y motivo','Rejected and reason'],
    'routing'=>['Destino de mensajes y ecos','Message and echo destination']];
try{
    $whQuery=appDb()->prepare("SELECT ch.id AS bound_channel_id,ch.name,ch.type AS bound_type,ch.token_expires_at,ch.status,h.*,
        (SELECT MAX(m.created_at) FROM conversations c JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
          WHERE c.tenant_id=ch.tenant_id AND c.channel_id=ch.id AND m.direction='in') AS inbound_at,
        (SELECT MAX(m.sent_at) FROM conversations c JOIN messages m ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
          WHERE c.tenant_id=ch.tenant_id AND c.channel_id=ch.id AND m.direction='out' AND m.status IN ('sent','delivered','read')) AS outbound_at
        FROM channels ch LEFT JOIN channel_webhook_health h ON h.tenant_id=ch.tenant_id AND h.channel_id=ch.id
        WHERE ch.tenant_id=? AND ch.type IN ('whatsapp','messenger')
          AND (ch.status<>'disconnected' OR JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode'))='meta_coexistence')
          AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode')),'meta_cloud')<>'qr_bridge'
        ORDER BY ch.id DESC LIMIT 30");
    $whQuery->execute([(int)$_SESSION['user']['tenant_id']]);
    $whRows=array_filter($whQuery->fetchAll(PDO::FETCH_ASSOC),fn($wh)=>zynkoPlanAllowsChannel($zynkoPlanContext,$wh['bound_type']));
    $batches=appDb()->prepare('SELECT received_at,http_status,reason,details_json FROM channel_webhook_batches
        WHERE tenant_id=? AND channel_id=? ORDER BY id DESC LIMIT 10');
    foreach($whRows as &$channel){
        $batches->execute([(int)$_SESSION['user']['tenant_id'],(int)$channel['bound_channel_id']]);
        $channel['batches']=$batches->fetchAll(PDO::FETCH_ASSOC);
    }
    unset($channel);
}catch(Throwable $error){error_log('ZYNKO webhook diagnostics view: '.get_class($error));}
?>
<?php if($whRows):?>
<section class="panel spaced" id="channelWebhookHealth">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></span>
        <div><b><?=$whText('Recepción de WhatsApp y Messenger','WhatsApp and Messenger inbound diagnostics')?></b>
            <small><?=$whText('Eventos autorizados y actividad de cada conexión.','Authorized events and activity for each connection.')?></small></div>
    </div>
    <div class="record-detail-grid">
    <?php foreach($whRows as $wh):
        $whReason=match($wh['last_reason']??''){
            'queued'=>$whText('Recepción registrada. Comprueba el lote y su procesamiento.','Receipt recorded. Check the batch and its processing.'),
            'processed'=>$whText('Evento procesado.','Event processed.'),
            'echo_processed'=>$whText('Lote de ecos revisado. Consulta el destino y los eventos omitidos.','Echo batch checked. Review routing and skipped events.'),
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
            <dt><?=$whText('Acceso comercial','Commercial access')?></dt><dd><?=zynkoPlanAllowsChannel($zynkoPlanContext,$wh['bound_type'])?$whText('Autorizado','Authorized'):$whText('Excluido · channel_plan','Excluded · channel_plan')?></dd>
            <dt><?=$whText('Estado local','Local status')?></dt><dd><?=$whEscape(zynkoUiText($statusLabels[$wh['status']]??'Estado no disponible'))?></dd>
            <dt><?=$whText('Vigencia de la credencial guardada','Stored credential validity')?></dt>
            <dd><?=$wh['token_expires_at']?$whEscape($wh['token_expires_at']):$whText('Sin vencimiento informado','No expiry reported')?></dd>
            <dt><?=$whText('Extremo a extremo','End to end')?></dt><dd><?=$whText('Confirme entrada y respuesta entregada en Bandeja. Si hay rechazo, revise permisos y suscripción de la página.','Confirm inbound and delivered reply in Inbox. Check permissions and Page subscription if rejected.')?></dd>
            <dt><?=$whText('Conectividad entrante','Inbound connectivity')?></dt>
            <dd><?=$wh['last_received_at']?$whText('Se recibió un evento firmado.','Signed event received.'):$whText('Sin evidencia de recepción','No receipt evidence')?></dd>
            <dt><?=$whText('Último webhook','Last webhook')?></dt><dd><?=$whEscape($wh['last_received_at']??'—')?><?=!empty($wh['last_received_at'])?' UTC':''?></dd>
            <dt><?=$whText('Último mensaje entrante','Latest incoming message')?></dt><dd><?=$whEscape($wh['inbound_at']??'—')?></dd>
            <dt><?=$whText('Último saliente registrado','Latest recorded outbound')?></dt><dd><?=$whEscape($wh['outbound_at']??'—')?></dd>
            <dt><?=$whText('Último evento procesado','Last processed event')?></dt><dd><?=$whEscape($wh['last_processed_at']??'—')?><?=!empty($wh['last_processed_at'])?' UTC':''?></dd>
            <dt>HTTP</dt><dd><?=$whEscape($wh['last_http']??'—')?></dd>
            <dt><?=$whText('Procesados / omitidos / rechazados','Processed / skipped / rejected')?></dt>
            <dd><?=(int)$wh['accepted_count']?> / <?=(int)$wh['skipped_count']?> / <?=(int)$wh['rejected_count']?></dd>
            <dt><?=$whText('Suscripción en Meta','Meta subscription')?></dt><dd><?=$wh['bound_type']==='messenger'?$whText('Compruebe la página y los eventos de mensajes, ecos, botones, entrega y lectura.','Check the Page and its message, echo, postback, delivery and read events.'):$whText('Confirma en Meta el WABA suscrito y el evento messages.','Confirm the subscribed WABA and messages event in Meta.')?></dd>
        </dl>
        <?php if(!empty($wh['batches'])):?>
        <details class="channel-webhook-batches">
          <summary><?= $whText('Últimas entregas autenticadas','Recent authenticated deliveries') ?></summary>
          <?php foreach($wh['batches'] as $batch):
              $detail=json_decode((string)$batch['details_json'],true)?:[];
              if(!empty($detail['rejected_count'])&&empty($detail['rejected'])){
                  $detail['rejected']=[(string)$batch['reason']=>(int)$detail['rejected_count']];
              }
          ?>
          <article class="channel-webhook-batch">
            <strong><?= $whEscape($batch['received_at']) ?> · HTTP <?= (int)$batch['http_status'] ?></strong>
            <?php if(isset($detail['receipt_ms'])): ?>
              <p><?=$whText('Recepción hasta persistencia','Ingress to persistence')?> · <?=(float)$detail['receipt_ms']?> ms</p>
            <?php elseif(isset($detail['processing_ms'])): ?>
              <p>#<?=(int)$detail['queue_id']?> · <?=$whEscape($detail['worker'])?> ·
                <?php if(isset($detail['queue_ms'])): ?>
                  <?=$whText('Cola','Queue')?> <?=(float)$detail['queue_ms']?> ms ·
                <?php else: ?>
                  <?=$whText('Cola desde disponibilidad','Queue since ready')?> ≈ <?=(int)$detail['ready_ms_approx']?> ms (±1 s) ·
                <?php endif?>
                <?=$whText('Procesamiento','Processing')?> <?=(float)$detail['processing_ms']?> ms
                <?php if(isset($detail['timing']['publish_us'])): ?>
                  · <?=$whText('Incluye publicación local','Includes local publication')?> <?=round($detail['timing']['publish_us']/1000,2)?> ms
                <?php endif?>
              </p>
            <?php endif?>
            <p>
              <?= $whText('Recibidos','Received') ?> <?= (int)($detail['total']??0) ?> ·
              <?= $whText('Procesados','Processed') ?> <?= (int)($detail['accepted']??0) ?> ·
              <?= $whText('Ignorados','Ignored') ?> <?= (int)($detail['skipped']??0) ?> ·
              <?= $whText('Rechazados','Rejected') ?> <?= (int)($detail['rejected_count']??0) ?>
            </p>
            <dl>
              <?php foreach($whGroups as $group=>$title):
                $items=[];foreach(($detail[$group]??[]) as $reason=>$count){
                    $items[]=$whText(...($whLabels[$reason]??['Otro evento','Other event'])).' · '.(int)$count;
                }
                if(!$items)continue;
              ?>
              <dt><?=$whText(...$title)?></dt><dd><?=$whEscape(implode(', ',$items))?></dd>
              <?php endforeach?>
            </dl>
          </article>
          <?php endforeach?>
        </details>
        <?php endif?>
      </article>
    <?php endforeach?>
    </div>
</section>
<?php endif?>
