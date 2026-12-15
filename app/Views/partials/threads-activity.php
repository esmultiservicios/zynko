<?php
$threadsId=max(0,(int)($_GET['threads_channel']??0));
$threadsTenant=(int)$_SESSION['user']['tenant_id'];
$threadsPage=max(1,min(100000,(int)($_GET['tp']??1)));
$threadsService=new ThreadsConnector(appDb(),envConfig(zynkoEnvFile($root)));
try {
    $threadsChannel=$threadsService->channel($threadsTenant,$threadsId);
    $threadsRows=$threadsService->list($threadsTenant,$threadsId,$threadsPage);
} catch (RuntimeException $error) {
    echo '<p class="panel spaced" id="threads-activity" role="status">'.htmlspecialchars($linkText('Actividad de Threads no disponible.','Threads activity unavailable.')).'</p>';
    return;
}
$threadsProfile=ChannelSecurity::settings($threadsChannel)['threads_profile']??[];
$threadsScopes=$threadsProfile['scopes']??[];
$threadsConnected=$threadsChannel['status']==='connected';
$threadsToken=htmlspecialchars($_SESSION['channel_csrf'],ENT_QUOTES,'UTF-8');
$threadsEsc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$threadsLink='?page=channels&amp;threads_channel='.$threadsId.'&amp;tp=';
?>
<section class="panel spaced" id="threads-activity" data-channel-id="<?=$threadsId?>">
    <div class="panel-head premium-card-head">
        <span class="premium-card-head-icon"><i class="fa-brands fa-threads" aria-hidden="true"></i></span>
        <div><b><?=$linkText('Actividad pública de Threads','Public Threads activity')?></b>
        <small><?=$threadsEsc($threadsProfile['name']??$threadsChannel['name'])?> <?=$threadsEsc($threadsChannel['display_address'])?></small></div>
    </div>
    <?php if(!empty($threadsProfile['photo'])):?><img width="40" height="40" alt="" loading="lazy" referrerpolicy="no-referrer" src="<?=$threadsEsc($threadsProfile['photo'])?>"><?php endif;?>
    <div class="channel-tile-actions">
        <?php if($threadsConnected):?>
        <button class="secondary-action" type="button" data-threads-action="threads_sync"><i class="fa-solid fa-rotate" aria-hidden="true"></i> <?=$linkText('Sincronizar actividad','Sync activity')?></button>
        <?php if(in_array('threads_manage_insights',$threadsScopes,true)):?>
        <button class="secondary-action" type="button" data-threads-action="threads_insights"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> <?=$linkText('Estadísticas de la cuenta','Account insights')?></button>
        <?php endif;endif;?>
    </div>
    <p><small>
        <?=$linkText('Autorización','Authorization')?> · <?=$threadsEsc(zynkoUiText($statusLabels[$threadsChannel['status']]??'Pendiente de autorización'))?>
        <?php if(!empty($threadsProfile['expires'])):?> · <?=$linkText('Vence','Expires')?> <?=$threadsEsc(gmdate('Y-m-d H:i',$threadsProfile['expires']))?> UTC<?php endif;?>
        <?php if(!empty($threadsChannel['last_event_at'])):?> · <?=$linkText('Última sincronización','Last sync')?> <?=$threadsEsc($threadsChannel['last_event_at'])?><?php endif;?>
    </small></p>
    <dl id="threadsMetrics" aria-live="polite" hidden></dl>
    <?php if($threadsConnected&&in_array('threads_content_publish',$threadsScopes,true)):?>
    <form class="field" data-threads-publish>
        <input type="hidden" name="channel_csrf" value="<?=$threadsToken?>">
        <label for="threadsNewPost"><?=$linkText('Nueva publicación pública','New public post')?></label>
        <textarea id="threadsNewPost" name="body" maxlength="500" rows="3" required></textarea>
        <button type="submit" class="primary"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <?=$linkText('Publicar en Threads','Publish on Threads')?></button>
    </form>
    <?php endif;?>
    <?php if(!$threadsRows):?><p><?=$linkText('Todavía no hay actividad pública sincronizada.','No public activity has been synced yet.')?></p><?php endif;?>
    <ul class="threads-public-items">
        <?php foreach(array_slice($threadsRows,0,15) as $item):?>
        <li>
            <b><?=match($item['kind']){'post'=>$linkText('Publicación','Post'),'mention'=>$linkText('Mención','Mention'),default=>$linkText('Respuesta pública','Public reply')}?></b>
            <small><?=$threadsEsc($item['username']!==''?'@'.$item['username']:'')?> <?php if($item['occurred_utc']):?>· <?=$threadsEsc($item['occurred_utc'])?> UTC<?php endif;?></small>
            <p><?=$threadsEsc($item['body'])?></p>
            <div class="channel-tile-actions">
                <?php if($item['permalink']):?><a class="soft" target="_blank" rel="noopener noreferrer" href="<?=$threadsEsc($item['permalink'])?>"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> <?=$linkText('Ver en Threads','View on Threads')?></a><?php endif;?>
                <?php if($item['conversation_id']):?><a class="soft" href="?page=inbox&amp;conversation=<?=(int)$item['conversation_id']?>"><i class="fa-solid fa-inbox" aria-hidden="true"></i> <?=$linkText('Abrir interacción','Open interaction')?></a><?php endif;?>
                <?php if($item['kind']==='post'&&$threadsConnected&&in_array('threads_manage_insights',$threadsScopes,true)):?>
                <button class="secondary-action" type="button" data-threads-action="threads_insights" data-provider-id="<?=$threadsEsc($item['provider_id'])?>"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i> <?=$linkText('Consultar estadísticas','View insights')?></button>
                <?php endif;?>
            </div>
        </li>
        <?php endforeach;?>
    </ul>
    <nav aria-label="<?=$linkText('Páginas de actividad','Activity pages')?>">
        <?php if($threadsPage>1):?><a class="soft" href="<?=$threadsLink.($threadsPage-1)?>#threads-activity"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> <?=$linkText('Anterior','Previous')?></a><?php endif;?>
        <?php if(count($threadsRows)>15):?><a class="soft" href="<?=$threadsLink.($threadsPage+1)?>#threads-activity"><?=$linkText('Siguiente','Next')?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif;?>
    </nav>
</section>
