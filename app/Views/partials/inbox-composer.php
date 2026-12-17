<?php
$composerText=static fn($text):string=>htmlspecialchars((string)$text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$say=static fn(string $es,string $en):string=>$composerText($tr($es,$en));
$options=$pdo->prepare("SELECT c.id,ch.name,ch.type FROM conversations c
    JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
    WHERE c.tenant_id=? AND c.contact_id=? AND c.id<>? AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL
    AND c.status IN ('open','pending') AND (ch.status='connected' OR ch.type='webchat')
    ORDER BY c.last_message_at DESC,c.id DESC LIMIT 20");
$options->execute([$tid,(int)$selected['contact_id'],(int)$selected['id']]);
$accounts=array_filter($options->fetchAll(PDO::FETCH_ASSOC),static fn(array $row):bool=>zynkoPlanAllowsChannel($inboxPlan,$row['type']));
$scm=channelMeta($selected['channel_type']);
$hasFiles=(bool)$sendMedia['formats'];
$initialComposer=!$zynkoInboxFragment;
?>
<?php if($initialComposer):?><template id="initialInboxComposer"><?php endif?>
<form class="composer pro-composer inbox-premium-compose" id="messageForm" <?=$isThreads?'data-threads-public':''?>
    <?=zynkoIsImpersonating()?'':'data-private-drafts data-draft-scope="'.hash('sha256',$tid.':'.$uid.':'.$selected['id']).'"'?>
    data-send-media="<?=$composerText(json_encode($sendMedia,JSON_THROW_ON_ERROR))?>">
    <input type="hidden" name="action" value="message_send">
    <input type="hidden" name="csrf" value="<?=$composerText($inboxCsrf)?>">
    <input type="hidden" name="conversation_id" value="<?=(int)$selected['id']?>">
    <input type="hidden" name="quick_reply_id" id="quickReplyId" value="">
    <input type="hidden" name="quote_message_id" value="">
    <div class="inbox-compose-head">
        <details class="inbox-compose-channel">
            <summary aria-label="<?=$say('Seleccionar canal y cuenta','Choose channel and account')?>">
                <span data-channel-type="<?=$composerText($selected['channel_type'])?>"><i class="<?=$composerText($scm[0])?>" aria-hidden="true"></i></span>
                <span class="inbox-compose-account"><strong><?=$composerText($scm[1])?></strong> · <?=$composerText($selected['channel_name'])?></span>
                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
            </summary>
            <div class="inbox-compose-accounts">
                <span aria-current="true"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <?=$say('Cuenta de esta conversación','Account for this conversation')?></span>
                <?php foreach($accounts as $account):[$icon,$label]=channelMeta($account['type']);?>
                <a data-compose-conversation href="?page=inbox&amp;conversation=<?=(int)$account['id']?><?=$composerText($filterQuery)?>">
                    <span data-channel-type="<?=$composerText($account['type'])?>"><i class="<?=$composerText($icon)?>" aria-hidden="true"></i></span>
                    <span><?=$composerText($label.' · '.$account['name'])?></span>
                </a>
                <?php endforeach?>
            </div>
        </details>
        <?php if($hasNivo):?>
        <button type="button" id="nivoAssist" class="soft <?=$nivoEnabled?'is-active':'is-inactive'?>"
            title="<?=$nivoEnabled?$say('Sugerir respuesta con NIVO IA','Suggest a reply with NIVO AI'):$say('NIVO IA está inactivo','NIVO AI is inactive')?>"
            aria-label="<?=$say('Asistente NIVO','NIVO Assistant')?>"
            data-nivo-enabled="<?=$nivoEnabled?'1':'0'?>"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span class="inbox-compose-label"><?=$say('Asistente NIVO','NIVO Assistant')?></span></button>
        <?php endif?>
    </div>
    <div class="inbox-compose-quote" hidden><small></small>
        <button type="button" class="soft" data-inbox-clear-quote aria-label="<?=$say('Quitar cita','Remove quote')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div data-compose-recording></div>
    <div class="attachment-preview" id="attachmentPreview"></div>
    <div class="composer-line">
        <textarea name="body" id="messageInput" data-editor-channel="<?=$composerText($selected['channel_type'])?>" placeholder="<?=$say('Escribe un mensaje… Usa / para respuestas rápidas.','Write a message… Use / for quick replies.')?>" rows="2"></textarea>
    </div>
    <div class="inbox-compose-footer">
        <div class="composer-tools">
            <button type="button" title="Emoji" aria-label="Emoji" id="emojiBtn" aria-expanded="false" aria-haspopup="dialog" data-emoji-owner="<?=$tid?>-<?=$uid?>"><i class="fa-regular fa-face-smile" aria-hidden="true"></i></button>
            <?php if(!$isThreads&&($hasFiles||$sendMedia['location'])):?>
            <button type="button" title="<?=$say('Adjuntar','Attach')?>" aria-label="<?=$say('Adjuntar','Attach')?>" id="attachBtn" aria-haspopup="dialog" aria-expanded="false"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></button>
            <?php endif?>
            <?php if(isset($sendMedia['formats']['image'])):?>
            <button type="button" title="<?=$say('Adjuntar imágenes','Attach images')?>" aria-label="<?=$say('Adjuntar imágenes','Attach images')?>" data-compose-image><i class="fa-regular fa-image" aria-hidden="true"></i></button>
            <?php endif?>
            <?php if(isset($sendMedia['formats']['document'])):?>
            <button type="button" title="<?=$say('Adjuntar documentos','Attach documents')?>" aria-label="<?=$say('Adjuntar documentos','Attach documents')?>" data-compose-document><i class="fa-regular fa-file-pdf" aria-hidden="true"></i></button>
            <?php endif?>
            <?php if(isset($sendMedia['formats']['audio'])):?>
            <button type="button" class="inbox-record-trigger" data-inbox-record hidden aria-label="<?=$say('Grabar audio','Record audio')?>" title="<?=$say('Grabar audio','Record audio')?>"><i class="fa-solid fa-microphone" aria-hidden="true"></i></button>
            <?php endif?>
            <button type="button" class="inbox-compose-more" data-compose-more aria-expanded="false" aria-controls="inboxComposeTools"
                aria-label="<?=$say('Más herramientas','More tools')?>" title="<?=$say('Más herramientas','More tools')?>"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></button>
            <div class="inbox-compose-tools-extra" id="inboxComposeTools">
            <button type="button" title="<?=$say('Formato de texto','Text formatting')?>" aria-label="<?=$say('Formato de texto','Text formatting')?>" data-compose-format aria-expanded="false"><i class="fa-solid fa-text-width" aria-hidden="true"></i><span><?=$say('Formato de texto','Text formatting')?></span></button>
            <?php if(in_array($selected['channel_type'],['whatsapp','telegram'],true)): $_SESSION['structured_message_csrf']??=bin2hex(random_bytes(32));?>
            <button type="button" title="<?=$say('Ubicación, botones o plantilla','Location, buttons or template')?>" aria-label="<?=$say('Ubicación, botones o plantilla','Location, buttons or template')?>" class="structuredMessageBtn" data-channel="<?=$composerText($selected['channel_type'])?>" data-csrf="<?=$composerText($_SESSION['structured_message_csrf'])?>"><i class="fa-solid fa-list-ul" aria-hidden="true"></i><span><?=$say('Ubicación, botones o plantilla','Location, buttons or template')?></span></button>
            <?php endif?>
            <button type="button" title="<?=$say('Respuestas rápidas','Quick replies')?>" aria-label="<?=$say('Respuestas rápidas','Quick replies')?>" id="quickReplyBtn"><i class="fa-solid fa-bolt" aria-hidden="true"></i><span><?=$say('Respuestas rápidas','Quick replies')?></span></button>
            <button type="button" class="composer-enter-mode" title="<?=$say('Configurar tecla Enter','Configure Enter key')?>" aria-label="<?=$say('Configurar tecla Enter','Configure Enter key')?>"><i class="fa-solid fa-keyboard" aria-hidden="true"></i><span><?=$say('Configurar tecla Enter','Configure Enter key')?></span></button>
            </div>
            <input type="file" id="chatFile" multiple hidden>
        </div>
        <button class="primary composer-send-btn" data-zynko-tone="success" type="submit" <?=$isThreads&&!$threadsCanPublish?'disabled':''?>
            aria-label="<?=$isThreads?$say('Responder públicamente','Reply publicly'):$say('Enviar mensaje','Send message')?>"
            title="<?=$isThreads?$say('Responder públicamente','Reply publicly'):$say('Enviar mensaje','Send message')?>">
            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span><?=$isThreads?$say('Publicar','Publish'):$say('Enviar','Send')?></span>
        </button>
        <div class="inbox-compose-metrics" data-compose-metrics>
            <span class="composer-tip" id="composerKeyHint"><?php if(($uiPreferences['inbox.enter']??'')==='send'):?><kbd>Enter</kbd> <?=$say('envía · Shift+Enter nueva línea','sends · Shift+Enter new line')?><?php else:?><kbd>Ctrl</kbd> + <kbd>Enter</kbd> <?=$say('para enviar','to send')?><?php endif?></span>
        </div>
    </div>
    <div class="inbox-compose-upload" data-compose-upload hidden>
        <progress max="1" aria-label="<?=$say('Progreso de carga','Upload progress')?>"></progress>
        <small role="status"></small>
        <button class="soft" type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=$say('Cancelar carga','Cancel upload')?></button>
    </div>
    <div class="inbox-compose-context">
        <button class="soft" type="button" data-open="client360DetailsModal" data-compose-note><i class="fa-solid fa-note-sticky" aria-hidden="true"></i> <?=$say('Nota interna','Internal note')?></button>
        <div>
            <?php if($hasNivo):?><button class="soft" type="button" data-compose-summary aria-label="<?=$say('Resumir conversación','Summarize conversation')?>" data-zynko-tooltip="<?=$say('Resumir conversación','Summarize conversation')?>"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span><?=$say('Resumir','Summarize')?></span></button><?php endif?>
            <button class="soft" type="button" data-compose-discard aria-label="<?=$say('Descartar borrador','Discard draft')?>" title="<?=$say('Descartar borrador','Discard draft')?>"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
            <button class="zynko-fold-button" type="button" data-fold-editor data-zynko-tooltip="<?=$say('Ocultar editor','Hide editor')?>" aria-label="<?=$say('Ocultar editor','Hide editor')?>" aria-controls="messageForm" aria-expanded="true"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i><span class="inbox-compose-label"><?=$say('Ocultar','Hide')?></span></button>
        </div>
    </div>
</form>
<?php if($initialComposer):?></template>
<script>
{
    const template = document.getElementById('initialInboxComposer');
    const composer = template.content.querySelector('#messageForm');
    template.replaceWith(composer);
    window.ZynkoRichText?.mount(composer.querySelector('#messageInput'));
    window.ZynkoRichText?.mountFormat(composer);
    const toolbar = composer.querySelector('.zynko-rte-toolbar');
    if (toolbar) composer.querySelector('[data-compose-format]').setAttribute('aria-expanded', String(getComputedStyle(toolbar).display !== 'none'));
}
</script>
<?php endif?>
