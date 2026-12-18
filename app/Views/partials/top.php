<?php

require_once __DIR__ . '/../../Support/Environment.php';
require_once __DIR__.'/../../Support/Language.php';

$lang=zynkoLanguage(); $appVersion=$releaseVersion; try{$vq=appDb()->prepare("SELECT setting_value FROM system_settings WHERE setting_key='app_version' LIMIT 1");$vq->execute();$vv=$vq->fetchColumn();if(is_string($vv)&&trim($vv)!==''&&version_compare(trim($vv),$appVersion,'>'))$appVersion=trim($vv);}catch(Throwable $e){} $brand='ZYNKO'; $bot='NIVO'; $company=$_SESSION['user']['company']??'Empresa'; $displayName=$_SESSION['user']['name']??'Usuario'; $role=$_SESSION['user']['role']??'agent'; $branding=[];$sidebarSubscription=null;$userTheme='system';$contextHelp=1;$uiPreferences=[]; try{$q=appDb()->prepare('SELECT * FROM branding_settings WHERE tenant_id=?');$q->execute([$_SESSION['user']['tenant_id']]);$branding=$q->fetch()?:[];$brand=($branding['app_title']??'')?:'ZYNKO';$q=appDb()->prepare('SELECT sp.name,ts.status FROM tenant_subscriptions ts JOIN subscription_plans sp ON sp.id=ts.plan_id WHERE ts.tenant_id=?');$q->execute([$_SESSION['user']['tenant_id']]);$sidebarSubscription=$q->fetch();$q=appDb()->prepare('SELECT theme,context_help,ui_preferences_json FROM user_preferences WHERE user_id=?');$q->execute([$_SESSION['user']['id']]);if($pref=$q->fetch()){$userTheme=$pref['theme']?:'system';$contextHelp=(int)$pref['context_help'];$decoded=json_decode((string)($pref['ui_preferences_json']??''),true);if(is_array($decoded))$uiPreferences=$decoded;}}catch(Throwable $e){}
$initials=''; foreach(preg_split('/\s+/',trim($displayName)) as $part){if($part!=='')$initials.=mb_strtoupper(mb_substr($part,0,1)); if(mb_strlen($initials)>=2)break;} if($initials==='')$initials='U';
$rtEnv=envConfig(zynkoEnvFile($root)); $rtToken=zynkoAdminRealtimeTicket(); $rtUrl=ZynkoTransport::realtimeUrl($_SERVER,$rtEnv);
$platformOwner=isPlatformOwner();$zynkoPlanContext=zynkoPlanContext(appDb(),(int)($_SESSION['user']['tenant_id']??0),$platformOwner);$impersonating=zynkoIsImpersonating();$platformContext=$_SESSION['zynko_platform_context']??null;
$channelHealth=['total'=>0,'connected'=>0,'warning'=>0,'webhook_channels'=>0];
try{
    $q=appDb()->prepare("SELECT type,status,COUNT(*) AS qty,
        SUM(type IN ('whatsapp','messenger') AND status<>'disconnected' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.provider_mode')),'meta_cloud')<>'qr_bridge') webhook_channels
        FROM channels WHERE tenant_id=? GROUP BY type,status");
    $q->execute([$_SESSION['user']['tenant_id']]);
    foreach($q as $counts){
        if(!zynkoPlanAllowsChannel($zynkoPlanContext,$counts['type']))continue;
        $channelHealth['total']+=(int)$counts['qty'];
        $channelHealth['webhook_channels']+=(int)$counts['webhook_channels'];
        if(in_array($counts['status'],['connected','warning'],true))$channelHealth[$counts['status']]+=(int)$counts['qty'];
    }
}catch(Throwable $e){error_log('ZYNKO channel totals: '.get_class($e));}
$canViewWebhookHealth = in_array($role,['owner','admin'],true) && !$impersonating
    && ($platformOwner || zynkoPlanAllowsPage($zynkoPlanContext,'channels'))
    && (int)($channelHealth['webhook_channels']??0)>0;
require __DIR__.'/navigation.php';
$roleLabel=zynkoUiText(['owner'=>'Propietario','admin'=>'Administrador','supervisor'=>'Supervisor','agent'=>'Agente'][$role]??ucfirst($role));
$languageLink=static function(string $locale) use($page):string{
    $params=['action'=>'lang','lang'=>$locale,'page'=>$page??'dashboard'];
    foreach(['id','conversation','assignment','security_panel','q','kind','outcome','from','until','advanced','size','p','history_page','history_size','history_q','mail_page','mail_size','mail_q','flow_view','attention'] as $key){
        if(is_string($_GET[$key]??null))$params[$key]=$_GET[$key];
    }
    return htmlspecialchars('?'.http_build_query($params),ENT_QUOTES,'UTF-8');
};
$accountRow=static function(?string $href,string $id,string $icon,string $tone,string $title,string $description):void {
    $tag=$href===null?'button':'a';
    $attrs=$href===null?'type="button"':'href="'.htmlspecialchars($href,ENT_QUOTES,'UTF-8').'"';
    if($id!=='')$attrs.=' id="'.$id.'"';
    echo '<'.$tag.' '.$attrs.' class="zynko-account-option">';
    echo '<i class="fa-solid '.$icon.' zynko-semantic-icon" data-tone="'.$tone.'" aria-hidden="true"></i>';
    echo '<span><b>'.htmlspecialchars(zynkoUiText($title)).'</b><small>'.htmlspecialchars(zynkoUiText($description)).'</small></span>';
    echo '<i class="fa-solid fa-chevron-right zynko-account-chevron" aria-hidden="true"></i></'.$tag.'>';
};
$title=zynkoUiText($title);
?>
<?php if(($_GET['page']??'')==='inbox'){require_once __DIR__.'/../../Support/InboxAssets.php';$inboxAssetVersion=InboxAssets::version(dirname(__DIR__,3));} ?>
<?php $renderUiRuntime=static function()use(&$inboxAssetVersion):void{?><script src="assets/vendor/jquery/jquery-3.7.1.min.js?v=<?=filemtime(__DIR__.'/../../../public/assets/vendor/jquery/jquery-3.7.1.min.js')?>"></script><script src="assets/vendor/select2/select2.min.js?v=<?=filemtime(__DIR__.'/../../../public/assets/vendor/select2/select2.min.js')?>"></script><script src="assets/js/zynko-ui.js?v=<?=$inboxAssetVersion??filemtime(__DIR__.'/../../../public/assets/js/zynko-ui.js')?>"></script><?php };?><!doctype html><html lang="<?=$lang?>" class="select2-preload"><head>
<?php if(!zynkoIsImpersonating()):?><meta name="zynko-inbox-scope" content="<?=(int)($_SESSION['user']['tenant_id']??0)?>:<?=(int)($_SESSION['user']['id']??0)?>"><?php endif?><meta name="zynko-identity-csrf" content="<?=htmlspecialchars(authCsrfToken(),ENT_QUOTES,'UTF-8')?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content"><meta name="theme-color" content="#0f172a"><meta name="robots" content="noindex,nofollow,noarchive"><title><?=htmlspecialchars($title)?> · <?=$brand?></title><link rel="icon" href="<?=htmlspecialchars($branding['favicon_path']??'assets/img/favicon.svg')?>"><link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css"><link rel="stylesheet" href="assets/css/app.css?v=<?=$inboxAssetVersion??filemtime(__DIR__.'/../../../public/assets/css/app.css')?>"><link rel="stylesheet" href="assets/vendor/select2/select2.min.css?v=<?=filemtime(__DIR__.'/../../../public/assets/vendor/select2/select2.min.css')?>"><link rel="stylesheet" href="assets/css/zynko-ui.css?v=<?=$inboxAssetVersion??filemtime(__DIR__.'/../../../public/assets/css/zynko-ui.css')?>"><script>window.ZYNKO_THEME=<?=json_encode($userTheme)?>;window.ZYNKO_CONTEXT_HELP=<?=json_encode((bool)$contextHelp)?>;window.ZYNKO_UI_PREFS=<?=json_encode($uiPreferences,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG)?>;(function(){var t=window.ZYNKO_THEME||localStorage.getItem('zynko.theme')||'system';localStorage.setItem('zynko.theme',t);var dark=t==='dark'||(t==='system'&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches);if(dark)document.documentElement.classList.add('theme-dark');})();window.ZYNKO_REALTIME={url:<?=json_encode($rtUrl,JSON_UNESCAPED_SLASHES|JSON_HEX_TAG)?>,token:<?=json_encode($rtToken)?>};window.ZYNKO_SESSION=<?=json_encode(zynkoSessionPresentation(),JSON_HEX_TAG|JSON_THROW_ON_ERROR)?>;window.ZYNKO_DEBUG=false;window.ZYNKO_COMPANY=<?=json_encode($company,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG)?>;</script><?php require_once __DIR__.'/modal-size-assets.php'; ?><?php require_once __DIR__.'/notification-assets.php'; ?><?php if(isset($inboxAssetVersion)):?><link rel="stylesheet" href="assets/css/inbox-composer.css?v=<?=$inboxAssetVersion?>"><link rel="stylesheet" href="assets/css/client-directory.css?v=<?=$inboxAssetVersion?>"><?php endif?></head>
<body class="<?=in_array($page,['inbox','incidents'],true)?'page-'.$page:''?>"><script>
(function(){
  const server=window.ZYNKO_UI_PREFS||{};
  for(const [name,cls] of [['hidden','sidebar-hidden'],['collapsed','sidebar-collapsed']]){
    const pref='sidebar.'+name;let value='0';
    if(Object.prototype.hasOwnProperty.call(server,pref))value=String(server[pref]);
    else try{value=localStorage.getItem('zynko.'+pref)||'0';}catch(_){}
    document.body.classList.toggle(cls,value==='1');
  }
})();
</script>
<?php if($page==='inbox'):?>
<script>
/* Apply saved Inbox geometry before the first visible elements are parsed. */
(function(){
  const key='zynko.inbox.layout.<?= (int)($_SESSION['user']['tenant_id']??0) ?>-<?= (int)($_SESSION['user']['id']??0) ?>';
  let prefs={},expanded=false;
  try{const saved=JSON.parse(localStorage.getItem(key)||'{}');if(saved&&typeof saved==='object'&&!Array.isArray(saved))prefs=saved;}catch(_){}
  try{expanded=(localStorage.getItem(key+'.expanded')??localStorage.getItem('zynko.inbox.chatExpanded'))==='1';}catch(_){}
  prefs.filters??=true;
  const phoneQuery='(max-width:760px), (max-height:500px) and (max-width:950px) and (pointer:coarse)';
  const phone=!!window.matchMedia&&window.matchMedia(phoneQuery).matches;
  document.body.classList.toggle('zynko-phone',phone);
  const initial={key,prefs,expanded,phone};
  initial.prepareToolbar=function(el){
    el.classList.toggle('inbox-filters-hidden',!!prefs.filters);
    el.classList.toggle('phone-filters-open',phone);
  };
  initial.prepareLayout=function(el,hasConversation){
    el.classList.toggle('chat-expanded',expanded);
    for (const panel of ['list','chat','client']) {
      const hidden=expanded?panel!=='chat':!!prefs[panel];
      el.classList.toggle('inbox-'+panel+'-hidden',hidden&&!phone);
    }
    if(phone){
      const view=hasConversation&&new URLSearchParams(location.search).has('conversation')?'chat':'list';
      el.dataset.phoneView=view;
      document.body.classList.toggle('phone-chat-active',view!=='list');
    }
  };
  initial.prepareControls=function(root){
    const tr=(es,en)=>document.documentElement.lang==='en'?en:es;
    const b=root.querySelector('#chatExpandBtn');if(b&&expanded){
      b.innerHTML='<i class="fa-solid fa-compress"></i> '+tr('Restaurar','Restore');
      b.setAttribute('aria-expanded','true');b.dataset.zynkoTooltip=tr('Restaurar vista completa','Restore full view');b.removeAttribute('title');
    }
  };
  window.ZynkoInboxInitial=initial;
})();
</script>
<?php endif?><?php if(isset($inboxAssetVersion))$renderUiRuntime();?><div class="app"><aside id="sidebar"><div class="brand"><?php if(!empty($branding['logo_path'])):?><img src="<?=htmlspecialchars($branding['logo_path'])?>" class="brand-logo" alt=""><?php else:?><span class="brandmark">ZY</span><?php endif?><div><b><?=$brand?></b><small>Omnichannel SaaS</small></div><button class="side-collapse" id="sideCollapse" type="button" aria-controls="sidebarNavigation" aria-expanded="true" title="<?=zynkoUiText('Contraer menú')?>"><i class="fa-solid fa-angles-left"></i></button></div><nav id="sidebarNavigation" aria-label="<?=zynkoUiText('Navegación principal')?>"><?php foreach($menus as $p=>$n): $planLocked=!$n[2]; ?><a class="<?=$sidebarActiveMenu===$p?'active ':''?><?=$planLocked?'plan-locked':''?>" href="<?=htmlspecialchars($menuHrefs[$p],ENT_QUOTES)?>" data-menu="<?=$p?>" aria-label="<?=htmlspecialchars($n[1],ENT_QUOTES)?>" data-tone="<?=$menuTones[$p]??'blue'?>" <?=$planLocked?'data-plan-locked="1"':''?>><span><i class="<?=$n[0]?>"></i></span><b><?=$n[1]?></b><?php if($planLocked):?><i class="fa-solid fa-lock plan-menu-lock" title="<?=zynkoUiText('Requiere otro plan')?>"></i><?php elseif($n[2]):?><i class="fa-solid fa-chevron-right"></i><?php else:?><i></i><?php endif?></a><?php endforeach;?></nav><?php require __DIR__.'/sidebar-company.php'; ?></aside>
<div class="flyout" id="flyout" data-section-label="<?=htmlspecialchars(zynkoUiText('Accesos'),ENT_QUOTES,'UTF-8')?>"></div><div class="main"><header><div class="top-left"><button id="menu" aria-label="<?=zynkoUiText('Menú')?>"><i class="fa-solid fa-bars"></i></button><?php if(($zynkoPlanContext['plan_code']??'')!=='api_only'||$canViewWebhookHealth):?><button class="global-search" id="globalSearch"><i class="fa-solid fa-magnifying-glass"></i><span><?=zynkoUiText('Buscar conversaciones, contactos, usuarios, ajustes…')?></span><kbd>Ctrl K</kbd></button><?php endif?></div><div class="header-actions"><a class="header-public-site" href="?page=home" target="_blank" rel="noopener" title="<?=zynkoUiText('Visitar sitio público')?>"><i class="fa-solid fa-arrow-up-right-from-square"></i><span><?=zynkoUiText('Visitar sitio')?></span></a><a class="realtime-pill realtime-pill-link" id="realtimePill" href="?page=channels" data-total="<?= (int)$channelHealth['total'] ?>" data-connected="<?= (int)$channelHealth['connected'] ?>" data-warning="<?= (int)$channelHealth['warning'] ?>" title="<?=zynkoUiText('Ver y administrar canales')?>" aria-label="<?=htmlspecialchars(sprintf(zynkoUiText('Ver canales: %d conectados de %d configurados'),(int)$channelHealth['connected'],(int)$channelHealth['total']))?>"><i class="fa-solid fa-circle"></i><span>Canales <?= (int)$channelHealth['connected'] ?>/<?= (int)$channelHealth['total'] ?> · Auto</span></a><button data-zynko-window="size" id="fullscreenBtn" title="<?=zynkoUiText('Pantalla completa · oculta la barra de tareas')?>" aria-pressed="false"><i class="fa-solid fa-expand"></i></button><button id="theme" title="<?=zynkoUiText('Tema')?>"><i class="fa-solid fa-circle-half-stroke"></i></button><details class="header-language lang-menu"><summary aria-label="Idioma / Language"><i class="fa-solid fa-globe" aria-hidden="true"></i><span><?=strtoupper($lang)?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="lang-options"><a href="<?=$languageLink('es')?>" lang="es" aria-current="<?=$lang==='es'?'true':'false'?>">Español <?php if($lang==='es'):?><i class="fa-solid fa-check"></i><?php endif?></a><a href="<?=$languageLink('en')?>" lang="en" aria-current="<?=$lang==='en'?'true':'false'?>">English <?php if($lang==='en'):?><i class="fa-solid fa-check"></i><?php endif?></a></div></details><button class="help" id="helpBtn" title="<?=zynkoUiText('Ayuda')?>"><i class="fa-solid fa-circle-question"></i></button><div class="user-menu-wrap"><button class="user-chip" id="userMenuBtn" aria-controls="userDropdown" aria-expanded="false"><?php if(!empty($_SESSION['user']['avatar_path'])):?><img class="avatar-img top-avatar" src="<?=htmlspecialchars($_SESSION['user']['avatar_path'])?>" alt=""><?php else:?><span class="avatar"><?=htmlspecialchars($initials)?></span><?php endif?><span class="user-copy"><b><?=htmlspecialchars($displayName)?></b><small><?=htmlspecialchars($roleLabel)?></small></span><i class="fa-solid fa-chevron-down"></i></button><div class="user-dropdown" id="userDropdown"><div class="user-dropdown-head"><span class="avatar big"><?=htmlspecialchars($initials)?></span><div><b><?=htmlspecialchars($displayName)?></b><small><?=htmlspecialchars($_SESSION['user']['email']??'')?></small></div></div><?php
$accountRow('?page=security#account-profile','','fa-user','blue','Perfil','Información personal e idioma');
$accountRow('?page=security','','fa-shield-halved','teal','Seguridad de la cuenta','Contraseña, 2FA y sesiones');
if($canAccessNavigationRoute('settings'))$accountRow('?page=settings#experience','','fa-sliders','blue','Preferencias','Tema y experiencia');
if($canAccessNavigationRoute('email'))$accountRow('?page=email#browserAlertSettings','','fa-bell','amber','Notificaciones','Sonidos y avisos');
if($impersonating)$accountRow('?action=return_platform','','fa-arrow-left','amber','Volver a administración','Regresa a tu cuenta de administración');
$accountRow(null,'logoutBtn','fa-right-from-bracket','red','Cerrar sesión','Finaliza tu sesión de forma segura');
?></div></div></div></header><?php if($impersonating):?><div class="platform-assist-banner"><span><i class="fa-solid fa-user-secret"></i></span><div><b>Modo asistencia</b><small>Estás viendo ZYNKO como <?=htmlspecialchars($displayName)?> · <?=htmlspecialchars($company)?>. Tus acciones se ejecutan dentro de esta empresa.</small></div><a href="?action=return_platform"><i class="fa-solid fa-arrow-left"></i> Volver a mi administración</a></div><?php endif?><main>
<script>window.ZYNKO_NAVIGATION=<?=json_encode([$sidebarActiveMenu,$navigationMatches],JSON_HEX_TAG|JSON_THROW_ON_ERROR)?>;window.ZYNKO_MENU_LABELS=<?=json_encode(array_map(fn($x)=>$x[1],$menus),JSON_HEX_TAG|JSON_THROW_ON_ERROR)?>;window.ZYNKO_MENUS=<?=json_encode(array_map(fn($x)=>$x[2],$menus),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG)?>;</script>
