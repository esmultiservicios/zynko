<?php
$title='Bandeja de entrada';
$zynkoInboxList=($_SERVER['HTTP_X_ZYNKO_INBOX_LIST']??'')==='1';
$zynkoInboxFragment=($_SERVER['HTTP_X_ZYNKO_INBOX_NAV']??'')==='1' && (int)($_GET['conversation']??0)>0;
if(!$zynkoInboxList){
 if($zynkoInboxFragment)ob_start();
 require __DIR__.'/partials/top.php';
 if($zynkoInboxFragment){ob_end_clean();header('Cache-Control: no-store');}
}else header('Cache-Control: no-store, private');
require_once dirname(__DIR__).'/Support/InboxContact.php';
require_once dirname(__DIR__).'/Support/InboxViews.php';
$pdo=appDb(); $tid=(int)$_SESSION['user']['tenant_id']; $uid=(int)$_SESSION['user']['id'];
$tr=static fn($es,$eng)=>zynkoUiText('Cerrar')==='Close'?$eng:$es;
$convs=[];$agents=[];$channels=[];$categories=[];$selected=null;$messages=[];$selectedCategories=[];$followup=null;$notes=[];$survey=null;$quickReplies=[];$nivoEnabled=false;$nivoMemory=[];$nivoProspect=[];$nivoFollowupSuggestion=[];
$listTotal=0;$listPage=1;$listSize=10;
$zynkoDepartments=[];
if(!$zynkoInboxList)try {$dz=appDb()->prepare('SELECT id,name FROM teams WHERE tenant_id=? AND active=1 ORDER BY name');$dz->execute([$tid]);$zynkoDepartments=$dz->fetchAll(PDO::FETCH_ASSOC);}catch(Throwable $ignoreDepartments){}
$channelFilter=$_GET['channel']??'';$assignmentFilter=$_GET['assignment']??'';$priorityFilter=$_GET['priority']??'';$categoryFilter=(int)($_GET['category']??0);$stateFilter=$_GET['state']??'';$attentionFilter=$_GET['attention']??'';
if($assignmentFilter===''&&($_GET['filter']??'')==='unassigned')$assignmentFilter='unassigned';
$canDelete=in_array((string)($_SESSION['user']['role']??''),['owner','admin'],true);
 if(!$zynkoInboxFragment&&!$zynkoInboxList)try{
  $pdo->exec("CREATE TABLE IF NOT EXISTS webchat_security_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,widget_id BIGINT UNSIGNED NOT NULL,installation_id BIGINT UNSIGNED NULL,visitor_id BIGINT UNSIGNED NULL,conversation_id BIGINT UNSIGNED NULL,origin_domain VARCHAR(255) NULL,ip_hash CHAR(64) NULL,user_agent VARCHAR(500) NULL,body_hash CHAR(64) NULL,score SMALLINT UNSIGNED NOT NULL DEFAULT 0,verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',reasons_json JSON NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_wc_security_tenant_created(tenant_id,created_at),INDEX idx_wc_security_verdict(tenant_id,verdict,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS webchat_conversation_security (tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NOT NULL,origin_domain VARCHAR(255) NULL,ip_hash CHAR(64) NULL,user_agent VARCHAR(500) NULL,risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',blocked_events INT UNSIGNED NOT NULL DEFAULT 0,last_reason VARCHAR(500) NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,conversation_id),INDEX idx_wc_conversation_security_verdict(tenant_id,verdict,risk_score)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }catch(Throwable $ignoreSecurity){}
 if($channelFilter===''&&$assignmentFilter===''&&$priorityFilter===''&&!$categoryFilter&&$stateFilter===''&&$attentionFilter===''
    &&!array_intersect(array_keys($_GET),[...InboxViews::EXTRA,'board'])){
  try{$q=$pdo->prepare('SELECT channel_type,assignment_filter,priority_filter,category_id,state_filter,attention_filter FROM inbox_preferences WHERE user_id=?');$q->execute([$uid]);if($pr=$q->fetch()){$channelFilter=$pr['channel_type'];$assignmentFilter=$pr['assignment_filter'];$priorityFilter=$pr['priority_filter'];$categoryFilter=(int)($pr['category_id']??0);$stateFilter=$pr['state_filter']??'active';$attentionFilter=$pr['attention_filter']??'all';}}catch(Throwable $e){}
 }
 $channelFilter=$channelFilter?:'all';$assignmentFilter=$assignmentFilter?:'all';$priorityFilter=$priorityFilter?:'all';$stateFilter=$stateFilter?:'active';$attentionFilter=$attentionFilter?:'all';
 if(!in_array($stateFilter,['active','resolved','archived'],true))$stateFilter='active';
 if(!in_array($attentionFilter,InboxViews::CHOICES['attention'],true))$attentionFilter='all';
 $q=$pdo->prepare("SELECT id,name,type,status FROM channels WHERE tenant_id=? ORDER BY type,name");$q->execute([$tid]);$inboxPlan=zynkoPlanContext($pdo,$tid);$hasNivo=zynkoPlanAllowsModule($inboxPlan,'chatbot');$channels=array_values(array_filter($q->fetchAll(),fn($r)=>zynkoPlanAllowsChannel($inboxPlan,$r['type'])));
 if(!$zynkoInboxList){
 $q=$pdo->prepare("SELECT u.id,u.name,tu.role_code,tu.is_owner FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND u.status='active' ORDER BY u.name");$q->execute([$tid]);$agents=$q->fetchAll();
 $q=$pdo->prepare('SELECT id,name,color,inbox_stage FROM contact_categories WHERE tenant_id=? AND active=1 ORDER BY name');$q->execute([$tid]);$categories=$q->fetchAll();
 try{
  if(!$zynkoInboxFragment){$pdo->exec("CREATE TABLE IF NOT EXISTS quick_replies (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,shortcut VARCHAR(80) NOT NULL,title VARCHAR(120) NOT NULL,body TEXT NOT NULL,media_json JSON NULL,team_id BIGINT UNSIGNED NULL,active TINYINT(1) DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_qr(tenant_id,shortcut),INDEX idx_qr_tenant(tenant_id,active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  try{if(!$pdo->query("SHOW COLUMNS FROM quick_replies LIKE 'media_json'")->fetch())$pdo->exec("ALTER TABLE quick_replies ADD media_json JSON NULL AFTER body");}catch(Throwable $ignore){}
  try{if(!$pdo->query("SHOW COLUMNS FROM quick_replies LIKE 'created_at'")->fetch())$pdo->exec("ALTER TABLE quick_replies ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER active, ADD updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");}catch(Throwable $ignore){}
  } $quickReplies=zynkoInboxQuickReplies($pdo,$tid);
 }catch(Throwable $ignore){}
 try{$bp=$pdo->prepare('SELECT enabled FROM bot_profiles WHERE tenant_id=? LIMIT 1');$bp->execute([$tid]);$nivoEnabled=(int)($bp->fetchColumn()?:0)===1;}catch(Throwable $ignore){}

 }
 $from=" FROM conversations c FORCE INDEX(idx_inbox_scope) STRAIGHT_JOIN contacts ct FORCE INDEX(PRIMARY) ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id";
 $scope=" WHERE c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL";
 $params=[$tid];
 $categoriesSql="(SELECT GROUP_CONCAT(cc.name ORDER BY cc.name SEPARATOR ' · ')
 FROM conversation_category_map ccm JOIN contact_categories cc ON cc.id=ccm.category_id AND cc.tenant_id=c.tenant_id
 WHERE ccm.conversation_id=c.id AND cc.active=1)";
 $extraFilters=InboxViews::normalize($_GET);
 $board=(int)($_GET['board']??0);
 $viewStore=(!$zynkoInboxList&&!$zynkoInboxFragment)||$board?new InboxViews($pdo,$tid,$uid):null;
 $savedViews=$viewStore?->visible()??[];
 $selectedBoard=$board?(array_column($savedViews,null,'id')[$board]??null):null;
 $selectedFilters=$extraFilters;
 foreach(['channel'=>$channelFilter,'assignment'=>$assignmentFilter,'priority'=>$priorityFilter,'category'=>$categoryFilter,'state'=>$stateFilter,'attention'=>$attentionFilter] as $key=>$value)$selectedFilters[$key]=$value;
 if($board)$selectedFilters=$selectedBoard?$selectedBoard['filters']:['channel'=>'unavailable'];
 if($selectedBoard){
  ['channel'=>$channelFilter,'assignment'=>$assignmentFilter,'priority'=>$priorityFilter,'category'=>$categoryFilter,'state'=>$stateFilter,'attention'=>$attentionFilter]=InboxViews::normalize($selectedFilters);
 }
 $zone=InboxMessageTrace::zone($pdo,$tid);
 $scope.=' AND '.InboxViews::predicate($selectedFilters,$channels,$uid,$zone);
 if(!$zynkoInboxFragment){
    $pref=$tid.':'.$uid;
    $listSize=(int)($_SERVER['HTTP_X_ZYNKO_SIZE']??$_SESSION['inbox_size'][$pref]??10);
    if(!in_array($listSize,[10,20,50,100],true))$listSize=10;
    $_SESSION['inbox_size'][$pref]=$listSize;
    // A slow list refresh must not hold the operator's session lock while they send or transfer.
    if($zynkoInboxList&&session_status()===PHP_SESSION_ACTIVE)session_write_close();
    $term=mb_substr(trim(rawurldecode($_SERVER['HTTP_X_ZYNKO_SEARCH']??'')),0,120);
    // Rank compact keys without sorting the message payload.
    $instant="COALESCE(tr.sent_utc,".InboxViews::civilUtc($zone,'m.sent_at').")";
    $fallback=InboxViews::civilUtc($zone,'COALESCE(c.last_message_at,c.created_at)');
    $needsMessage=$term!=='';
    $joins=" LEFT JOIN messages m FORCE INDEX(idx_inbox_rank) ON m.tenant_id=c.tenant_id AND m.conversation_id=c.id
        LEFT JOIN inbox_message_trace tr FORCE INDEX(PRIMARY) ON tr.tenant_id=c.tenant_id AND tr.message_id=m.id";
    $filtered=$params;
    $sort="COALESCE(MAX(IF(m.type<>'greeting',$instant,NULL)),MAX(IF(m.type='greeting',$instant,NULL)),MAX(IF(m.id IS NULL,$fallback,NULL)))";
    if($needsMessage){
        $match="1";
        if($term!==''){
            $from.=" STRAIGHT_JOIN channels ch FORCE INDEX(PRIMARY) ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id";
            $joins.=" LEFT JOIN (SELECT cm.conversation_id,GROUP_CONCAT(cc.name ORDER BY cc.name SEPARATOR ' · ') names_list
                  FROM conversation_category_map cm JOIN contact_categories cc ON cc.id=cm.category_id
                  WHERE cc.tenant_id=$tid AND cc.active=1 GROUP BY cm.conversation_id) cat ON cat.conversation_id=c.id";
            $match="LOCATE(LOWER(?),LOWER(CONCAT_WS(' ',ct.name,ct.phone,ct.email,ch.name,ch.type,cat.names_list,
                 IF(m.meta_coexistence_revoked=1,NULL,m.body))))>0";
            // This placeholder is in SELECT, before the tenant and filter bindings.
            array_unshift($filtered,$term);
        }
        // One flag on the winning key, so earlier matching messages cannot qualify a thread.
        $sort="MAX(CAST(CONCAT(IF(m.type<>'greeting',1,0),COALESCE($instant,$fallback),
            LPAD(COALESCE(m.id,0),20,'0'),IF($match,1,0)) AS BINARY))";
    }
    // MySQL otherwise may hash the entire category list into the grouping step.
    $hint=$term!==''?'/*+ NO_BNL(cat) */':'';
    $rank="SELECT $hint c.id,$sort sort_utc $from $joins $scope GROUP BY c.id";
    if($needsMessage){
        $rank="SELECT id,CAST(SUBSTR(sort_utc,2,19) AS DATETIME) sort_utc FROM ($rank) winners WHERE RIGHT(sort_utc,1)='1'";
    }
    $select="SELECT id,sort_utc,COUNT(*) OVER() total FROM ($rank) ranked";
    $query=static function(string $sql,array $bindings)use($pdo):PDOStatement{
        $stmt=$pdo->prepare($sql);$stmt->execute($bindings);return $stmt;
    };
    $page=(int)($_SERVER['HTTP_X_ZYNKO_PAGE']??0);
    $requested=(int)($_GET['conversation']??0);
    $listPage=max(1,min(2147483647,$page));
    $pageAt=static function(int $number)use($select,$listSize):string{
        $offset=($number-1)*$listSize;
        return "$select ORDER BY sort_utc DESC,id DESC LIMIT $listSize OFFSET $offset";
    };
    if(!$page&&$requested>0){
        // SUM has an incremental window implementation on both engines. MAX over the
        // complete partition repeatedly scans it on MariaDB 10.11.
        $numbered="SELECT id,sort_utc,COUNT(*) OVER() total,
            ROW_NUMBER() OVER(ORDER BY sort_utc DESC,id DESC) rn FROM ($rank) ranked";
        $bounded="SELECT id,sort_utc,total,rn,
            COALESCE(CEIL(SUM(IF(id=$requested,rn,NULL)) OVER()/$listSize),1) current_page FROM ($numbered) numbered";
        $pageSql="SELECT id,sort_utc,total,current_page FROM ($bounded) bounds
            WHERE rn>(current_page-1)*$listSize AND rn<=current_page*$listSize LIMIT $listSize";
    }else{
        $pageSql=$pageAt($listPage);
    }
    $readPage=static function($pageSql)use($query,$instant,$categoriesSql,$tid,$filtered){
      return $query("SELECT c.*,p.*,
        (SELECT JSON_OBJECT('id',m.id,'body',IF(m.meta_coexistence_revoked=1,NULL,m.body),'type',m.type,
         'media_json',IF(m.meta_coexistence_revoked=1 OR m.type='location',NULL,m.media_json),'revoked',m.meta_coexistence_revoked,
         'direction',m.direction,'utc',tr.sent_utc,'civil',m.sent_at)
         FROM messages m LEFT JOIN inbox_message_trace tr ON tr.message_id=m.id AND tr.tenant_id=m.tenant_id
         WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id
         ORDER BY (m.type<>'greeting') DESC,$instant DESC,m.id DESC LIMIT 1) last_message,
        ct.name contact_name,ct.phone,ct.email,ct.avatar_url,ct.custom_fields,ch.type channel_type,ch.name channel_name,u.name agent_name,
        $categoriesSql category_names,wcs.risk_score,wcs.verdict security_verdict,COALESCE(wcs.origin_domain,wv.origin_domain) webchat_origin
      FROM ($pageSql) p STRAIGHT_JOIN conversations c ON c.id=p.id AND c.tenant_id=$tid
      JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id
      JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
      LEFT JOIN users u ON u.id=c.assigned_user_id
      LEFT JOIN webchat_conversation_security wcs ON wcs.tenant_id=c.tenant_id AND wcs.conversation_id=c.id
      LEFT JOIN webchat_visitors wv ON wv.id=(SELECT MAX(v.id) FROM webchat_visitors v WHERE v.tenant_id=c.tenant_id AND v.conversation_id=c.id)
      ORDER BY p.sort_utc DESC,p.id DESC",$filtered)->fetchAll();
    };
    $convs=$readPage($pageSql);
    if(!$convs&&$listPage>1){
        $listPage=max(1,(int)ceil((int)$query("SELECT total FROM ($select) counted LIMIT 1",$filtered)->fetchColumn()/$listSize));
        $convs=$readPage($pageAt($listPage));
    }
    $listTotal=(int)($convs[0]['total']??0);
    $listPage=(int)($convs[0]['current_page']??$listPage);
    foreach($convs as &$conversation){
        $conversation['contact_name']=OmniIdentity::label($conversation['channel_type'],(string)$conversation['contact_name']);
        $latest=json_decode($conversation['last_message']??'{}',true);
        $conversation['last_direction']=$latest['direction']??null;
        $utc=$latest['utc']??null;
        $legacy=$latest['civil']??$conversation['last_message_at']??$conversation['created_at'];
        $conversation['list_epoch']=InboxMessageTrace::orderEpoch($utc,$legacy,$zone);
        $conversation['last_message_at']=InboxMessageTrace::format($utc,$zone)??$legacy;
        $conversation['wait_seconds']=$conversation['last_direction']==='in'?max(0,time()-$conversation['list_epoch']):0;
    }
    unset($conversation);
 }
 if(!$zynkoInboxList){
 $cid=(int)($_GET['conversation']??($convs[0]['id']??0));foreach($convs as $c)if((int)$c['id']===$cid)$selected=$c;
 if(!$selected&&$cid&&zynkoInboxConversation($pdo,$tid,$cid)){$q=$pdo->prepare("SELECT c.id,c.uuid,c.contact_id,c.assigned_user_id,c.status,c.unread_count,c.last_message_at,c.archived_at,c.priority,c.created_at,ct.name contact_name,ct.phone,ct.email,ct.avatar_url,ct.custom_fields,ch.type channel_type,ch.name channel_name,u.name agent_name,wcs.risk_score,wcs.verdict security_verdict,COALESCE(wcs.origin_domain,wv.origin_domain) webchat_origin FROM conversations c JOIN contacts ct ON ct.id=c.contact_id JOIN channels ch ON ch.id=c.channel_id LEFT JOIN users u ON u.id=c.assigned_user_id LEFT JOIN webchat_conversation_security wcs ON wcs.tenant_id=c.tenant_id AND wcs.conversation_id=c.id LEFT JOIN webchat_visitors wv ON wv.id=(SELECT MAX(latest.id) FROM webchat_visitors latest WHERE latest.tenant_id=c.tenant_id AND latest.conversation_id=c.id) WHERE c.id=? AND c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL LIMIT 1");$q->execute([$cid,$tid]);$selected=$q->fetch()?:null;}
 if($selected){
  $selected['contact_name']=OmniIdentity::label($selected['channel_type'],(string)$selected['contact_name']);
  $identity=OmniIdentity::find($pdo,$tid,$cid);
  $profile=json_decode($identity['profile_json']??'{}',true);
  // V2.31.94 · La Bandeja nunca modifica el historial al leerlo.
  // El saludo se crea exclusivamente al iniciar la conversación desde NIVO Web Chat.
  $incomingSenderName=zynkoInboxIncomingSenderName($pdo,$tid,(int)$selected['id']);
  $incomingSenderName=OmniIdentity::label($selected['channel_type'],(string)$incomingSenderName);
  $messages=zynkoInboxMessages($pdo,$tid,(int)$selected['id'],(int)$_SESSION['user']['id']);
  $inboxNow=new DateTimeImmutable('now',InboxMessageTrace::zone($pdo,$tid));
  $inboxChannel=zynkoInboxConversation($pdo,$tid,(int)$selected['id']);
  $channelMode=$inboxChannel['channel_mode']??'';
  $careWindow=in_array($channelMode,['meta_cloud','meta_coexistence'],true)
    ?InboxMessageTrace::window($pdo,$tid,(int)$selected['id']):null;
  $q=$pdo->prepare('SELECT category_id FROM conversation_category_map WHERE conversation_id=?');$q->execute([$selected['id']]);$selectedCategories=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
  $q=$pdo->prepare("SELECT f.follow_up_at,f.note,f.commercial_context,d.user_id,(SELECT GROUP_CONCAT(x.medium) FROM conversation_followup_delivery x WHERE x.tenant_id=f.tenant_id AND x.followup_id=f.id) AS media FROM conversation_followups f LEFT JOIN conversation_followup_delivery d ON d.tenant_id=f.tenant_id AND d.followup_id=f.id AND d.medium='internal' WHERE f.tenant_id=? AND f.conversation_id=? AND f.status='pending' ORDER BY f.id DESC LIMIT 1");$q->execute([$tid,$selected['id']]);$followup=$q->fetch()?:null;
  $q=$pdo->prepare('SELECT cn.body,cn.created_at,u.name FROM conversation_notes cn JOIN users u ON u.id=cn.user_id WHERE cn.tenant_id=? AND cn.conversation_id=? ORDER BY cn.id DESC LIMIT 5');$q->execute([$tid,$selected['id']]);$notes=$q->fetchAll();
  if(isset($_GET['conversation'])&&(int)$selected['unread_count']>0){$pdo->prepare('UPDATE conversations SET unread_count=0 WHERE id=? AND tenant_id=?')->execute([$selected['id'],$tid]);$selected['unread_count']=0;}
  try{$q=$pdo->prepare('SELECT rating,resolved,nivo_helpful,comment,requested_at,responded_at FROM conversation_surveys WHERE tenant_id=? AND conversation_id=? LIMIT 1');$q->execute([$tid,$selected['id']]);$survey=$q->fetch()?:null;}catch(Throwable $ignoreSurvey){$survey=null;}
  if($hasNivo)try{require_once dirname(__DIR__).'/Services/NivoConversationIntelligence.php';if(!$zynkoInboxFragment)NivoConversationIntelligence::ensureSchema($pdo);$q=$pdo->prepare('SELECT summary,current_intent,entities_json,requirements_json,commercial_state_json,updated_at FROM nivo_conversation_memory WHERE tenant_id=? AND conversation_id=? LIMIT 1');$q->execute([$tid,$selected['id']]);$nivoMemory=$q->fetch()?:[];if($nivoMemory){$nivoMemory['entities']=json_decode((string)($nivoMemory['entities_json']??'[]'),true)?:[];$nivoMemory['requirements']=json_decode((string)($nivoMemory['requirements_json']??'[]'),true)?:[];$nivoMemory['commercial_state']=json_decode((string)($nivoMemory['commercial_state_json']??'[]'),true)?:[];}$q=$pdo->prepare('SELECT product_interest,business_type,city,user_count,branch_count,needs_json,evaluated_plan,demo_url,demo_sent,status,next_follow_up_at,updated_at FROM nivo_prospects WHERE tenant_id=? AND conversation_id=? LIMIT 1');$q->execute([$tid,$selected['id']]);$nivoProspect=$q->fetch()?:[];if($nivoProspect)$nivoProspect['needs']=json_decode((string)($nivoProspect['needs_json']??'[]'),true)?:[];$q=$pdo->prepare("SELECT reason,suggested_days FROM nivo_followup_suggestions WHERE tenant_id=? AND conversation_id=? AND status='pending' ORDER BY id DESC LIMIT 1");$q->execute([$tid,$selected['id']]);$nivoFollowupSuggestion=$q->fetch()?:[];}catch(Throwable $ignoreNivoContext){$nivoMemory=[];$nivoProspect=[];$nivoFollowupSuggestion=[];}
 }
 }
$sendChannels=[];$knownRecipients=[];
if(!$zynkoInboxList)try{
 $ctx=zynkoPlanContext($pdo,$tid,isPlatformOwner());foreach($channels as $channel){if($channel['status']==='connected'&&in_array($channel['type'],['whatsapp','messenger','instagram','telegram','x'],true)&&zynkoPlanAllowsChannel($ctx,$channel['type'])&&zynkoChannelCatalogAvailable($pdo,$channel['type']))$sendChannels[]=$channel;}
 $q=$pdo->prepare('SELECT ci.channel_id,ci.external_id,ct.name,ct.custom_fields FROM contact_identities ci JOIN contacts ct ON ct.id=ci.contact_id AND ct.tenant_id=ci.tenant_id WHERE ci.tenant_id=? ORDER BY ct.name LIMIT 2000');$q->execute([$tid]);$knownRecipients=array_map(function($r){$saved=InboxContact::isSaved($r);unset($r['custom_fields']);$r['saved']=$saved;[$country,$local]=InboxContact::split((string)$r['external_id']);$r['country']=$country;$r['local']=$local;return $r;},$q->fetchAll());
}catch(Throwable $e){}
$inboxCsrf=$zynkoInboxList?'':authCsrfToken();
function inboxDocument(array $message, array $assets): ?array {
    foreach ($assets as $asset) {
        $pdf=strtolower((string)($asset['mime']??''))==='application/pdf';
        if (!$pdf && ($asset['provider_type']??'')!=='document' && ($message['type']??'')!=='document') continue;
        $name=trim((string)($asset['name']??''));
        return ['pdf'=>$pdf,'name'=>strcasecmp($name,'document')===0?'':$name];
    }
    return null;
}

require_once dirname(__DIR__).'/Support/ChannelIcons.php';
$queryFilters=$board?['board'=>$board]:array_filter($selectedFilters,static fn($value)=>$value!==''&&$value!==0&&$value!==[]);
if(isset($queryFilters['accounts']))$queryFilters['accounts']=implode(',',$queryFilters['accounts']);
$filterQuery='&'.http_build_query($queryFilters);
?>
<?php if(!$zynkoInboxList):?>
<div class="inbox-premium-toolbar">
<?php if(!$zynkoInboxFragment):?><script>window.ZynkoInboxInitial?.prepareToolbar(document.currentScript.parentElement);if(window.ZynkoInboxInitial?.phone&&<?= $selected&&isset($_GET['conversation'])?'true':'false' ?>)document.body.classList.add('phone-chat-active');</script><?php endif?>
 <div class="inbox-view-title"><div><b><?=zynkoUiText('Bandeja omnicanal')?></b><small><?=zynkoUiText('Todos tus canales, categorías, seguimiento y prioridades en una sola vista.')?></small></div><div class="inbox-panel-controls" aria-label="<?=$tr('Paneles de Bandeja','Inbox panels')?>">
 <?php foreach(['list'=>['Conversaciones','Conversations','fa-inbox','inboxListPanel'],'chat'=>['Conversación','Conversation','fa-message','inboxChatPanel'],'client'=>['Cliente 360°','Client 360°','fa-address-card','inboxClientPanel']] as $panel=>[$es,$en,$icon,$target]):?>
 <button type="button" class="inbox-panel-control" data-inbox-toggle="<?=$panel?>" aria-controls="<?=$target?>"
     data-panel-icon="<?=$icon?>" data-panel-label="<?=htmlspecialchars($tr($es,$en),ENT_QUOTES)?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i><span><?=$tr($es,$en)?></span></button>
 <?php endforeach?>
 <button type="button" class="zynko-fold-button inbox-distribution-reset" data-inbox-restore hidden aria-label="<?=$tr('Restaurar distribución','Restore layout')?>" data-zynko-tooltip="<?=$tr('Restaurar distribución','Restore layout')?>"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
 </div><div class="inbox-view-actions"><span class="view-count"><?=$listTotal?> <?=zynkoUiText($listTotal===1?"conversación":"conversaciones")?></span><button type="button" class="soft inbox-section-toggle" data-inbox-toggle="filters" aria-expanded="true" aria-label="<?=htmlspecialchars(zynkoUiText('Ocultar filtros'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-chevron-up"></i></button></div></div>
 <?php if(!$zynkoInboxFragment):?><script>window.ZynkoInboxInitial?.prepareControls(document.currentScript.parentElement);</script><?php endif?>
 <form class="inbox-filters inbox-filters-advanced" id="inboxFilters" data-preference-user="<?=$tid?>-<?=$uid?>" method="get"><input type="hidden" name="page" value="inbox">
  <label><span><?=zynkoUiText('Canal')?></span><select name="channel" data-icon="fa-comments" data-tone="blue" class="select2 inbox-filter"><option value="all"><?=zynkoUiText('Todos los canales')?></option><?php $filterTypes=array_values(array_unique(array_column($channels,'type'))); foreach($filterTypes as $type):$cm=channelMeta($type);?><option value="<?=htmlspecialchars($type)?>" <?=$channelFilter===$type?'selected':''?>><?=htmlspecialchars($cm[1])?></option><?php endforeach?></select></label>
  <label><span><?=zynkoUiText('Asignación')?></span><select name="assignment" data-icon="fa-user-check" data-tone="purple" class="select2 inbox-filter"><option value="all" <?=$assignmentFilter==='all'?'selected':''?>><?=zynkoUiText('Todos')?></option><option value="mine" <?=$assignmentFilter==='mine'?'selected':''?>><?=zynkoUiText('Mis conversaciones')?></option><option value="unassigned" <?=$assignmentFilter==='unassigned'?'selected':''?>><?=zynkoUiText('Sin asignar')?></option></select></label>
  <label><span><?=zynkoUiText('Prioridad')?></span><select name="priority" data-icon="fa-flag" data-tone="red" class="select2 inbox-filter"><option value="all" <?=$priorityFilter==='all'?'selected':''?>><?=zynkoUiText('Todas')?></option><option value="low" <?=$priorityFilter==='low'?'selected':''?>><?=zynkoUiText('Baja')?></option><option value="normal" <?=$priorityFilter==='normal'?'selected':''?>>Normal</option><option value="high" <?=$priorityFilter==='high'?'selected':''?>><?=zynkoUiText('Alta')?></option><option value="urgent" <?=$priorityFilter==='urgent'?'selected':''?>><?=zynkoUiText('Urgente')?></option></select></label>
  <label><span><?=zynkoUiText('Categoría')?></span><select name="category" data-icon="fa-tag" data-tone="teal" class="select2 inbox-filter category-filter"><option value="0"><?=zynkoUiText('Todas las categorías')?></option><?php foreach($categories as $cat):?><option value="<?=$cat['id']?>" <?=$categoryFilter===(int)$cat['id']?'selected':''?>><?=htmlspecialchars($cat['name'])?></option><?php endforeach?></select></label>
  <label><span><?=zynkoUiText('Vista')?></span><select name="state" data-icon="fa-wave-square" data-tone="teal" class="select2 inbox-filter"><option value="active" <?=$stateFilter==='active'?'selected':''?>><?=zynkoUiText('Activas')?></option><option value="resolved" <?=$stateFilter==='resolved'?'selected':''?>><?=zynkoUiText('Resueltas')?></option><option value="archived" <?=$stateFilter==='archived'?'selected':''?>><?=zynkoUiText('Archivadas')?></option></select></label>
  <label><span><?=zynkoUiText('Atención')?></span><select name="attention" data-icon="fa-clock" data-tone="amber" class="select2 inbox-filter"><option value="all" <?=$attentionFilter==='all'?'selected':''?>><?=zynkoUiText('Todas')?></option><option value="unread" <?=$attentionFilter==='unread'?'selected':''?>><?=zynkoUiText('Sin leer')?></option><option value="unanswered" <?=$attentionFilter==='unanswered'?'selected':''?>><?=$tr('Sin responder','Unanswered')?></option><option value="followup" <?=$attentionFilter==='followup'?'selected':''?>><?=zynkoUiText('Con seguimiento')?></option><option value="waiting" <?=$attentionFilter==='waiting'?'selected':''?>><?=zynkoUiText('Esperando +15 min')?></option></select></label>
  <div class="inbox-reset-field"><span class="inbox-filter-label-spacer" aria-hidden="true">&nbsp;</span><button class="soft clear-inbox-filters" type="button" title="<?=htmlspecialchars(zynkoUiText('Limpiar filtros'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-rotate-left"></i><span><?=zynkoUiText('Restablecer')?></span></button></div>
 </form>
</div>
<div class="inbox-layout">
<?php if(!$zynkoInboxFragment):?><script>window.ZynkoInboxInitial?.prepareLayout(document.currentScript.parentElement,<?= $selected?'true':'false' ?>);</script><?php endif?>
<section class="panel conv-list" id="inboxListPanel">
 <div class="panel-head inbox-list-head">
  <b><?=zynkoUiText('Conversaciones')?></b>
  <div class="head-actions">
   <button class="soft" type="button" data-open="newConversationModal" title="<?=$tr('Nueva conversación','New conversation')?>" aria-label="<?=$tr('Nueva conversación','New conversation')?>"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
   <button class="soft" type="button" id="bulkToggle" title="<?=$tr('Seleccionar conversaciones','Select conversations')?>" aria-label="<?=$tr('Seleccionar conversaciones','Select conversations')?>"><i class="fa-solid fa-list-check" aria-hidden="true"></i></button>
   <button class="soft inbox-local-panel-toggle" type="button" data-inbox-toggle="list" data-panel-glyph="eye" data-panel-label="<?=$tr('Conversaciones','Conversations')?>" aria-controls="inboxListPanel"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
  </div>
 </div>
 <div class="inbox-list-search-row">
  <div class="search-wrap inbox-search">
   <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
   <input id="contact-directory" class="list-search" placeholder="<?=$tr('Buscar conversaciones…','Search conversations…')?>" aria-label="<?=$tr('Buscar conversaciones','Search conversations')?>">
   <button class="clear-search" type="button" aria-label="<?=$tr('Limpiar búsqueda','Clear search')?>" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
  <button class="soft inbox-classification-toggle" type="button" data-open="inboxViewsModal" aria-label="<?=$tr('Clasificaciones','Classifications')?>" title="<?=$tr('Clasificaciones','Classifications')?>"><i class="fa-solid fa-filter" aria-hidden="true"></i></button>
 </div>
 <div class="inbox-view-shortcuts" aria-label="<?=$tr('Vistas de la Bandeja','Inbox views')?>">
  <button type="button" data-inbox-quick-view="all" aria-pressed="<?=(!$board&&array_filter($selectedFilters,static fn($v)=>$v!==''&&$v!==0&&$v!==[])===[])?'true':'false'?>"><?=$tr('Todas','All')?> <small hidden></small></button>
  <button type="button" data-inbox-quick-view="unassigned" aria-pressed="<?=$assignmentFilter==='unassigned'&&!$board?'true':'false'?>"><?=$tr('Sin asignar','Unassigned')?> <small hidden></small></button>
  <button type="button" data-open="inboxViewsModal" title="<?=$tr('Más vistas','More views')?>"><?=$tr('Más','More')?> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
 </div>
<?php require __DIR__.'/partials/inbox-views.php'; ?>
<div class="bulk-bar" id="bulkBar" hidden><b><span id="bulkCount">0</span> seleccionadas</b><div class="bulk-actions"><button class="soft" id="bulkAssign" type="button"><i class="fa-solid fa-user-check"></i> <?=zynkoUiText('Asignarme')?></button><button class="soft" id="bulkResolve" type="button"><i class="fa-solid fa-check"></i> <?=zynkoUiText('Resolver')?></button><button class="soft" id="bulkArchive" type="button"><i class="fa-solid fa-box-archive"></i> <?=zynkoUiText('Archivar')?></button></div></div>
<?php else:?><span class="view-count"><?=$listTotal?> <?=zynkoUiText($listTotal===1?"conversación":"conversaciones")?></span><?php endif?>
 <div class="conversation-scroll" data-total="<?=$listTotal?>" data-page="<?=$listPage?>" data-size="<?=$listSize?>">
 <?php if(!$convs):?>
  <div class="inbox-empty-state inbox-empty-list"><div class="empty-orbit" aria-hidden="true"><span class="orbit-ring"></span><span class="orbit-core"><i class="fa-regular fa-comments"></i></span><span class="orbit-channel wa"><i class="fa-brands fa-whatsapp"></i></span><span class="orbit-channel msg"><i class="fa-brands fa-facebook-messenger"></i></span><span class="orbit-channel ig"><i class="fa-brands fa-instagram"></i></span></div><div class="empty-copy"><span class="empty-eyebrow"><i class="fa-solid fa-sparkles"></i> <?=zynkoUiText('Bandeja preparada')?></span><b><?=zynkoUiText('No hay conversaciones en esta vista')?></b><span><?=zynkoUiText('Prueba otro filtro o espera nuevos mensajes de tus canales conectados.')?></span></div></div>
 <?php else:foreach($convs as $c):
     $last=json_decode((string)($c['last_message']??''),true)?:[];
     $assets=$last['media_json']??[];
     $document=inboxDocument($last,is_array($assets)?$assets:(json_decode((string)$assets,true)?:[]));
     $c['last_body']=(string)($last['body']??'');
     if(($last['type']??'')==='reaction'){
        $icon=trim(preg_replace('/^\[Reacción\]\s*/iu','',$c['last_body']));
        $c['last_body']=$icon===''?$tr('Reacción retirada','Reaction removed'):$tr('Reacción','Reaction').' · '.$icon;
     }
     if($document) $c['last_body']=$document['pdf']&&$document['name']!==''?'📎 PDF · '.$document['name']:(zynkoUiText('Cerrar')==='Close'?'📎 Attached document':'📎 Documento adjunto');
     $when=isset($last['id'])&&$c['list_epoch']>0?(new DateTimeImmutable('@'.$c['list_epoch']))->setTimezone($zone):null;
     $today=new DateTimeImmutable('today',$zone);
     $shortWhen=$when?($when>=$today?$when->format('H:i'):($when>=$today->modify('-1 day')?$tr('Ayer','Yesterday'):$when->format('d/m'))):'';
     $cm=channelMeta($c['channel_type']);$wait=$c['wait_seconds']??0;$sla=$c['last_direction']==='in'&&$wait>900;?>
  <a data-channel-type="<?=htmlspecialchars($c['channel_type'],ENT_QUOTES)?>" class="conversation searchable <?=($selected&&$selected['id']===$c['id'])?'active':''?>" href="?page=inbox&conversation=<?=$c['id']?><?=$filterQuery?>" data-conversation-id="<?=$c['id']?>" data-contact-id="<?=(int)$c['contact_id']?>" data-contact-name="<?=htmlspecialchars($c['contact_name']??'',ENT_QUOTES)?>" data-conversation-status="<?=htmlspecialchars($c['status'])?>" data-conversation-archived="<?=!empty($c['archived_at'])?'1':'0'?>" data-search="<?=htmlspecialchars(mb_strtolower(($c['contact_name']??'').' '.($c['phone']??'').' '.($c['last_body']??'').' '.($c['category_names']??'')))?>">
   <span class="bulk-check"><input type="checkbox" tabindex="-1"></span><span class="avatar channel-avatar"><?=htmlspecialchars(mb_strtoupper(mb_substr($c['contact_name']?:'C',0,1)))?><i class="<?=$cm[0]?> channel-badge <?=htmlspecialchars($c['channel_type'])?>"></i></span>
   <div class="conversation-copy"><div class="conversation-line"><b><?=htmlspecialchars($c['contact_name']?:'Contacto')?></b><?php if($when):?><time datetime="<?=$when->format(DATE_ATOM)?>" title="<?=$when->format('d/m/Y H:i')?>"><?=$shortWhen?></time><?php endif?><?php if((int)$c['unread_count']>0):?><span class="unread-badge"><?=(int)$c['unread_count']?></span><?php endif?></div><p><?=htmlspecialchars($c['last_body']?:'Sin mensajes todavía')?></p>
    <div class="conversation-meta"><span class="conversation-channel"><i class="<?=$cm[0]?>"></i><?=htmlspecialchars($cm[1])?></span><?php if($c['agent_name']):?><span><i class="fa-solid fa-user"></i><?=htmlspecialchars($c['agent_name'])?></span><?php else:?><span class="unassigned"><i class="fa-regular fa-circle"></i><?=zynkoUiText('Sin asignar')?></span><?php endif?><?php if(($c['security_verdict']??'')==='suspicious'):?><span class="spam-risk"><i class="fa-solid fa-shield-halved"></i><?=htmlspecialchars(zynkoUiText('Posible spam'),ENT_QUOTES,'UTF-8')?></span><?php endif?><?php if(!empty($c['webchat_origin'])):?><span class="origin-badge" title="<?=htmlspecialchars($c['webchat_origin'])?>"><i class="fa-solid fa-globe"></i><?=htmlspecialchars(preg_replace('/^www\./','',(string)$c['webchat_origin']))?></span><?php endif?><?php if($sla):?><span class="sla-risk"><i class="fa-solid fa-clock"></i>Esperando <?=floor($wait/60)?> min</span><?php endif?></div>
    <?php if(!empty($c['category_names'])):?><div class="conversation-category"><i class="fa-solid fa-tags"></i><?=htmlspecialchars($c['category_names'])?></div><?php endif?>
   </div><span class="priority-dot <?=htmlspecialchars($c['priority'])?>" title="<?=htmlspecialchars(zynkoUiText('Prioridad').': '.zynkoUiText(['low'=>'Baja','normal'=>'Normal','high'=>'Alta','urgent'=>'Urgente'][$c['priority']]??'Normal'))?>" aria-label="<?=htmlspecialchars(zynkoUiText('Prioridad').': '.zynkoUiText(['low'=>'Baja','normal'=>'Normal','high'=>'Alta','urgent'=>'Urgente'][$c['priority']]??'Normal'))?>"></span>
  </a>
 <?php endforeach;endif?>
 </div>
<?php if($zynkoInboxList)return;?>
 <div class="inbox-conversation-pagination" id="inboxConversationPagination" aria-label="<?=htmlspecialchars(zynkoUiText('Paginación de conversaciones'),ENT_QUOTES,'UTF-8')?>">
  <select class="select2" id="inboxPageSize" aria-label="<?=zynkoUiText('Conversaciones')?>"><?php foreach([10,20,50,100] as $limit):?><option value="<?=$limit?>" <?=$limit===$listSize?'selected':''?>><?=$limit?> <?=zynkoLanguage()==='en'?'per page':'por página'?></option><?php endforeach?></select>
  <div class="inbox-conversation-page-summary"  id="inboxConversationPageSummary" aria-live="polite"></div>
  <nav class="company-pagination inbox-conversation-page-nav" id="inboxConversationPageNav" aria-label="<?=htmlspecialchars(zynkoUiText('Páginas de conversaciones'),ENT_QUOTES,'UTF-8')?>"></nav>
 </div>
</section>
<section class="panel chat" id="inboxChatPanel"<?=$selected?' data-current-conversation="'.(int)$selected['id'].'" data-contact-id="'.(int)$selected['contact_id'].'" data-contact-name="'.htmlspecialchars($selected['contact_name']??'',ENT_QUOTES).'" data-current-status="'.htmlspecialchars($selected['status']).'" data-current-archived="'.(!empty($selected['archived_at'])?'1':'0').'"':''?>>
<?php if(!$selected):?>
 <div class="inbox-empty-state inbox-empty-chat"><div class="empty-hero-icon" aria-hidden="true"><i class="fa-solid fa-inbox"></i><span><i class="fa-solid fa-bolt"></i></span></div><div class="empty-copy"><span class="empty-eyebrow"><i class="fa-solid fa-circle-check"></i> <?=htmlspecialchars(zynkoUiText('Centro omnicanal listo'),ENT_QUOTES,'UTF-8')?></span><h2><?=htmlspecialchars(zynkoUiText('Las conversaciones llegarán aquí'),ENT_QUOTES,'UTF-8')?></h2><p><?=htmlspecialchars(zynkoUiText('Selecciona una conversación para responder, asignar, resumir, archivar o gestionar el seguimiento.'),ENT_QUOTES,'UTF-8')?></p><div class="empty-steps"><span><i>1</i><b><?=htmlspecialchars(zynkoUiText('Recibe'),ENT_QUOTES,'UTF-8')?></b><small><?=htmlspecialchars(zynkoUiText('Todos tus canales en una bandeja.'),ENT_QUOTES,'UTF-8')?></small></span><span><i>2</i><b><?=htmlspecialchars(zynkoUiText('Organiza'),ENT_QUOTES,'UTF-8')?></b><small><?=htmlspecialchars(zynkoUiText('Categorías, prioridad y responsable.'),ENT_QUOTES,'UTF-8')?></small></span><span><i>3</i><b><?=htmlspecialchars(zynkoUiText('Atiende'),ENT_QUOTES,'UTF-8')?></b><small>Equipo y NIVO en el mismo flujo.</small></span></div></div></div>
<?php else:$scm=channelMeta($selected['channel_type']);?>
 <div class="chat-head" id="inboxConversationHeader"><div class="chat-identity"><span class="chat-head-avatar" aria-hidden="true"><?=htmlspecialchars(mb_strtoupper(mb_substr($selected['contact_name']?:'C',0,1)))?></span><div class="chat-identity-copy"><b title="<?=htmlspecialchars($selected['contact_name']?:'Contacto',ENT_QUOTES)?>"><?=htmlspecialchars($selected['contact_name']?:'Contacto')?></b><small><i class="<?=$scm[0]?>"></i> <?=htmlspecialchars($scm[1].' · '.($selected['phone']?:$selected['channel_name']))?></small></div></div><div class="head-actions chat-actions"><button class="soft" type="button" data-inbox-header-action data-zynko-tone="success" data-open="assignModal" aria-label="<?=$tr('Asignar','Assign')?>" data-zynko-tooltip="<?=$tr('Asignar','Assign')?>"><i class="fa-solid fa-user-check" aria-hidden="true"></i> <span><?=$tr('Asignar','Assign')?></span></button><button class="soft" type="button" data-inbox-header-action data-zynko-tone="advanced" data-open="departmentTransferModal" aria-label="<?=$tr('Transferir','Transfer')?>" data-zynko-tooltip="<?=$tr('Transferir','Transfer')?>"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> <span><?=$tr('Transferir','Transfer')?></span></button><button class="soft" data-inbox-header-action data-zynko-tone="warning" data-zynko-window="size" id="chatExpandBtn" type="button" title="<?=htmlspecialchars(zynkoUiText('Expandir conversación'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-expand"></i> <?=zynkoUiText('Expandir')?></button><?php
 ?>
 <div class="chat-communications" role="group" aria-label="<?=$tr('Comunicaciones avanzadas','Advanced communications')?>">
 <?php
 foreach([
  ['fa-phone','success',$tr('Llamada de voz','Voice call')],
  ['fa-video','advanced',$tr('Videollamada','Video call')],
  ['fa-desktop','info',$tr('Compartir pantalla','Share screen')]
 ] as [$icon,$tone,$label]):
 $reason=$label.' · '.$tr('Aún no disponible para este canal','Not available for this channel yet');
 ?>
 <button type="button" class="chat-communication" data-zynko-tone="<?=$tone?>" aria-disabled="true" aria-label="<?=htmlspecialchars($reason,ENT_QUOTES)?>" data-zynko-tooltip="<?=htmlspecialchars($reason,ENT_QUOTES)?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i></button>
 <?php endforeach?>
 </div>
 <div class="user-action-wrap inbox-conversation-actions" data-inbox-header-action>
  <?php require __DIR__.'/partials/premium-actions-toggle.php';?>
  <div class="user-action-menu" role="menu">
   <button type="button" role="menuitem" data-open="client360DetailsModal"><i class="fa-solid fa-address-card" data-tone="blue" aria-hidden="true"></i><span><b>Cliente 360°</b><small><?=$tr('Consultar el expediente y las notas','Review the client record and notes')?></small></span></button>
   <a role="menuitem" href="?page=clients&amp;view=agenda&amp;contact=<?=(int)$selected['contact_id']?>"><i class="fa-solid fa-calendar-days" data-tone="blue" aria-hidden="true"></i><span><b><?=$tr('Ver agenda','View agenda')?></b><small><?=$tr('Consultar seguimientos del contacto','Review follow-ups for this client')?></small></span></a>
   <button type="button" role="menuitem" data-open="client360DetailsModal" data-followup-focus><i class="fa-solid fa-calendar-plus" data-tone="teal" aria-hidden="true"></i><span><b><?=$tr('Programar seguimiento','Schedule follow-up')?></b><small><?=$tr('Seleccionar responsable y fecha','Choose owner and date')?></small></span></button>
   <button type="button" role="menuitem" data-open="conversationActionsModal"><i class="fa-solid fa-sliders" data-tone="amber" aria-hidden="true"></i><span><b><?=$tr('Gestionar conversación','Manage conversation')?></b><small><?=$tr('Consultar las acciones autorizadas','Review authorized actions')?></small></span></button>
  </div>
 </div>
 <button class="zynko-fold-button inbox-local-panel-toggle" type="button" data-inbox-toggle="chat" data-panel-glyph="eye" data-panel-label="<?=$tr('Conversación','Conversation')?>" aria-controls="inboxChatPanel"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
 <details class="inbox-more-menu"><summary class="soft" aria-label="<?=$tr('Más acciones','More actions')?>" title="<?=$tr('Más acciones','More actions')?>"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></summary>
 <div class="inbox-more-options">
 <small class="chat-menu-heading"><?=$tr('Gestionar conversación','Manage conversation')?></small>
 <button class="inbox-menu-option" type="button" data-open="assignModal" data-menu-tone="blue"><i class="fa-solid fa-user-check"></i> <?=$tr('Asignar conversación','Assign conversation')?></button>
 <button class="inbox-menu-option" type="button" data-open="departmentTransferModal" data-menu-tone="violet"><i class="fa-solid fa-arrow-right-arrow-left"></i> <?=$tr('Transferir conversación','Transfer conversation')?></button>
 <button class="inbox-menu-option" type="button" data-chat-expand data-menu-tone="teal"><i class="fa-solid fa-expand"></i> <?=$tr('Expandir conversación','Expand conversation')?></button>
 <button class="inbox-menu-option" type="button" data-open="client360DetailsModal" data-followup-focus data-menu-tone="amber"><i class="fa-solid fa-bell"></i> <?=$tr('Programar seguimiento','Schedule follow-up')?></button>
 <hr class="chat-menu-divider">
 <button class="inbox-menu-option conversation-state-action" type="button" data-menu-tone="green" data-action="<?=empty($selected['unread_count'])?'unread':'read'?>" data-conversation="<?=(int)$selected['id']?>"><i class="fa-solid fa-circle-check"></i> <?=empty($selected['unread_count'])?$tr('Marcar como no leída','Mark unread'):$tr('Marcar como leída','Mark read')?></button>
 <button class="inbox-menu-option conversation-state-action" type="button" data-menu-tone="slate" data-action="<?=empty($selected['archived_at'])?'archive':'restore'?>" data-conversation="<?=(int)$selected['id']?>"><i class="fa-solid fa-box-archive"></i> <?=empty($selected['archived_at'])?$tr('Archivar conversación','Archive conversation'):$tr('Restaurar conversación','Restore conversation')?></button>
 <div class="inbox-more-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" class="inbox-more-search-input" placeholder="<?=htmlspecialchars(zynkoUiText('Buscar acción…'),ENT_QUOTES,'UTF-8')?>" aria-label="<?=htmlspecialchars(zynkoUiText('Buscar en las acciones del menú Más'),ENT_QUOTES,'UTF-8')?>" autocomplete="off"><button type="button" class="inbox-more-search-clear" aria-label="<?=htmlspecialchars(zynkoUiText('Limpiar búsqueda'),ENT_QUOTES,'UTF-8')?>" hidden><i class="fa-solid fa-xmark"></i></button></div><p class="inbox-more-empty" hidden><?=htmlspecialchars(zynkoUiText('No se encontraron acciones.'),ENT_QUOTES,'UTF-8')?></p><button class="inbox-menu-option soft history-jump" type="button" data-chat-scroll="start" title="<?=htmlspecialchars(zynkoUiText('Ir al inicio del chat'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-arrow-up"></i> <?=zynkoUiText('Inicio')?></button><button class="inbox-menu-option soft history-jump" type="button" data-chat-scroll="end" title="<?=htmlspecialchars(zynkoUiText('Ir al último mensaje'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-arrow-down"></i> <?=zynkoUiText('Último')?></button><button class="inbox-menu-option soft" id="autoAssignBtn" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-shuffle"></i> <?=zynkoUiText('Autoasignar')?></button><?php if($hasNivo):?><button class="inbox-menu-option soft" id="nivoSummaryBtn" type="button"><i class="fa-solid fa-wand-magic-sparkles"></i> <?=zynkoUiText('Resumir')?></button><?php endif?><button class="inbox-menu-option soft" type="button" data-open="client360DetailsModal" title="<?=htmlspecialchars(zynkoUiText('Categorizar y dar seguimiento'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-tags"></i> <?=zynkoUiText('Categorizar')?></button><button type="button" class="inbox-menu-option" data-inbox-search-toggle><i class="fa-solid fa-magnifying-glass"></i> <?=htmlspecialchars(zynkoUiText('Buscar en chat'),ENT_QUOTES,'UTF-8')?></button><button type="button" class="inbox-menu-option" data-inbox-media-toggle><i class="fa-solid fa-folder-open"></i> <?=htmlspecialchars(zynkoUiText('Archivos'),ENT_QUOTES,'UTF-8')?></button><button type="button" class="inbox-menu-option" data-inbox-contact-action="rename"><i class="fa-solid fa-pen"></i> <?=htmlspecialchars(zynkoUiText('Renombrar contacto'),ENT_QUOTES,'UTF-8')?></button><button type="button" class="inbox-menu-option" data-inbox-contact-action="save"><i class="fa-solid fa-address-card"></i> <?=htmlspecialchars(zynkoUiText('Guardar contacto'),ENT_QUOTES,'UTF-8')?></button><button class="inbox-menu-option" type="button" data-open="conversationActionsModal"><i class="fa-solid fa-sliders"></i> <?=htmlspecialchars(zynkoUiText('Gestionar conversación'),ENT_QUOTES,'UTF-8')?></button></div></details></div></div>
 <?php if($hasNivo):?>
 <section class="nivo-summary zynko-fold-shell" id="nivoSummary" aria-labelledby="inboxSummaryTitle" hidden>
  <div class="zynko-fold-head">
   <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
   <b id="inboxSummaryTitle"><?=$tr('Resumen rápido para transferencia','Quick handoff summary')?></b>
  </div>
  <div class="zynko-fold-content" id="inboxSummaryContent">
   <p></p><small><?=$tr('Resumen local de los últimos mensajes de la conversación.','Local summary of the latest messages in this conversation.')?></small>
  </div>
 </section>
 <?php endif?>
 <div class="inbox-chat-search" hidden><div class="inbox-search-input"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" placeholder="<?=htmlspecialchars(zynkoUiText('Buscar mensaje…'),ENT_QUOTES,'UTF-8')?>" aria-label="<?=htmlspecialchars(zynkoUiText('Buscar mensaje'),ENT_QUOTES,'UTF-8')?>"></div><small role="status"></small><button type="button" class="soft" data-inbox-search-toggle aria-label="<?=htmlspecialchars(zynkoUiText('Cerrar búsqueda'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-xmark"></i></button></div><?php if($careWindow!==null):?><div class="inbox-care-window" data-inbox-window="<?=htmlspecialchars($careWindow['state'])?>" data-expires="<?= (int)($careWindow['expires_at']??0) ?>" data-server-epoch="<?= (int)$careWindow['server_epoch'] ?>" role="status"><i class="fa-regular fa-clock" aria-hidden="true"></i> <span></span><button type="button" class="soft" data-inbox-approved hidden><i class="fa-solid fa-file-lines" aria-hidden="true"></i> <?=zynkoLanguage()==='en'?'Approved templates':'Plantillas aprobadas'?></button></div><?php endif?>
 <div class="messages" id="messages" data-media-ai="<?=$hasNivo?1:0?>" data-channel-mode="<?=htmlspecialchars($channelMode)?>" data-channel-type="<?=htmlspecialchars($selected['channel_type'])?>" data-channel-icon="<?=htmlspecialchars(channelMeta($selected['channel_type'])[0],ENT_QUOTES)?>" data-channel-label="<?=htmlspecialchars(zynkoUiText(channelMeta($selected['channel_type'])[1]),ENT_QUOTES)?>" data-today="<?=$inboxNow->format('Y-m-d')?>" data-yesterday="<?=$inboxNow->modify('-1 day')->format('Y-m-d')?>">
<?php $lastDay=null; foreach($messages as $m):
    $out=$m['direction']==='out'; $bot=($m['sender_type']??'')==='bot';
    $messageBody=$m["display_body"];
    $msgMedia=json_decode((string)($m['media_json']??''),true)?:[];
    if (trim($messageBody)==='[document]' && inboxDocument($m,$msgMedia)) $messageBody='';
    $at=(string)($m['sent_at']??'');$day=substr($at,0,10);$stamp=$day!==''?strtotime($day.' 12:00'):false;
    $state=$out&&!in_array($selected['channel_type'],['webchat','email'],true)?(string)($m['status']??''):'';
    $states=['queued'=>['Pendiente','Pending','fa-clock'],'retrying'=>['Reintentando','Retrying','fa-rotate'],'sending'=>['Enviando','Sending','fa-clock'],'sent'=>['Enviado','Sent','fa-check'],'delivered'=>['Entregado','Delivered','fa-check-double'],'read'=>['Leído','Read','fa-check-double'],'failed'=>['Fallido','Failed','fa-circle-exclamation'],'uncertain'=>['Revisar envío','Check delivery','fa-circle-question'],'partial'=>['Envío parcial','Partial delivery','fa-triangle-exclamation']];
    // The existing language dictionary is also used by the rest of Inbox.
    $en=zynkoUiText('Cerrar')==='Close';

    $label=isset($states[$state])?$states[$state][$en?1:0]:'';
    $source=$m['source'];
    $sender=$source['title']?:($out?$tr('Origen sin verificar','Unverified origin'):'');
    if(!$out) $sender=($m['inbound_name']?:$incomingSenderName)?:($selected['channel_type']==='webchat'?$tr('Visitante web','Web visitor'):$tr('Contacto','Contact'));
    $quote=$m['quote'];
    if($day!==''&&$day!==$lastDay):$lastDay=$day; ?>
    <div class="inbox-date-separator" data-message-day="<?=htmlspecialchars($day)?>"><span><?=htmlspecialchars($day===$inboxNow->format('Y-m-d')?$tr('Hoy','Today'):($day===$inboxNow->modify('-1 day')->format('Y-m-d')?$tr('Ayer','Yesterday'):date($en?'M j, Y':'d/m/Y',$stamp)))?></span></div>
    <?php endif; ?>
    <div class="message-wrap <?=$out?'out':'in'?> <?=$bot?'is-bot':''?>" data-message-id="<?=(int)$m['id']?>" data-starred="<?= (int)$m['starred'] ?>" data-revoked="<?= (int)$m['revoked'] ?>" data-replyable="<?= (int)$m['provider_replyable'] ?>" data-message-at="<?=htmlspecialchars($at,ENT_QUOTES)?>" data-message-status="<?=htmlspecialchars((string)($m['status']??''),ENT_QUOTES)?>" data-message-outbox="<?=htmlspecialchars((string)($m['outbox_state']??''),ENT_QUOTES)?>" data-message-error="<?=htmlspecialchars((string)($m['delivery_error']??''),ENT_QUOTES)?>" data-sender-type="<?=htmlspecialchars((string)($m['sender_type']??''),ENT_QUOTES)?>">
      <div class="message-bubble" data-bubble-state="<?=htmlspecialchars($state,ENT_QUOTES)?>">
        <?php if($sender!==''):?><b class="message-sender <?=$out&&$bot?'sender-nivo':'sender-agent'?>"><i class="fa-solid <?=$out?$source['icon']:'fa-user'?>" aria-hidden="true"></i> <?=htmlspecialchars($sender)?></b><?php endif?>
        <?php if($quote&&!$m['revoked']):?><button type="button" class="inbox-quoted-message" data-quote-jump="<?=(int)$m['quote_id']?>"><b><?=htmlspecialchars($quote['name']?:$tr('Mensaje citado','Quoted message'))?></b><span><?=htmlspecialchars($quote['revoked']?$tr('Mensaje eliminado','Message deleted'):($quote['body']?:$tr('Adjunto','Attachment')))?></span></button><?php endif?>
        <?php if($m['revoked']):?><p class="inbox-message-muted"><i class="fa-solid fa-ban" aria-hidden="true"></i> <?=$tr('Este mensaje fue eliminado.','This message was deleted.')?></p>
        <?php elseif(!empty($m['reaction_html'])):?><?=$m['reaction_html']?><?php elseif(!empty($m['location_html'])):?><?=$m['location_html']?>
        <?php elseif(trim($messageBody)!==''):?><p class="message-text <?=$out?'me':'them'?>"><?=in_array($selected['channel_type'],['whatsapp','webchat'],true)?$m['whatsapp_html']:htmlspecialchars($m['plain_body']??$messageBody,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></p><?php endif?>
        <?php if($m['edited_at']&&!$m['revoked']):?><small class="inbox-message-muted"><?=$tr('Editado','Edited')?> · <?=htmlspecialchars(substr($m['edited_at'],11,5))?></small><?php endif?>
        <?php if($msgMedia):?><div class="message-media"><?php foreach($msgMedia as $assetIndex=>$asset):$mime=(string)($asset['mime']??'');$url=InboxContact::mediaUrl($asset,(int)$m['id'],(int)$assetIndex);$name=(string)($asset['name']??'Adjunto');if($url==='')continue;if(in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)):?><button type="button" class="message-image-preview" data-media-preview-url="<?=htmlspecialchars($url)?>" data-media-preview-name="<?=htmlspecialchars($name)?>" data-media-preview-kind="image"><img loading="lazy" referrerpolicy="no-referrer" src="<?=htmlspecialchars($url)?>" alt="<?=htmlspecialchars($name)?>"></button><?php elseif($mime==='application/pdf'):?><button type="button" class="soft message-pdf-preview" data-media-preview-url="<?=htmlspecialchars($url)?>" data-media-preview-name="<?=htmlspecialchars($name)?>" data-media-preview-kind="pdf"><i class="fa-solid fa-file-pdf"></i><span><?=htmlspecialchars($name)?></span></button><?php else:?><a class="message-file" data-mime="<?=htmlspecialchars($mime,ENT_QUOTES)?>" data-provider-type="<?=htmlspecialchars((string)($asset['provider_type']??''),ENT_QUOTES)?>" href="<?=htmlspecialchars($url)?>" target="_blank" rel="noopener"><i class="fa-solid fa-paperclip"></i><span><?=htmlspecialchars($name)?></span></a><?php endif;endforeach?></div><?php endif?>
        <?php if($state==='failed'):?><div class="message-failure"><span title="<?=htmlspecialchars((string)($m['delivery_error']??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> <?=$tr('No entregado','Not delivered')?></span><?php if(!empty($m['delivery_error'])):?><button type="button" class="message-retry" data-message-action="info" title="<?=$tr('Ver motivo del error','View failure reason')?>"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?=$tr('Motivo','Reason')?></button><?php endif?><?php if(($m['outbox_state']??'')!=='superseded'):?><button type="button" class="message-retry" data-message-action="retry"><i class="fa-solid fa-rotate-right"></i> <?=$tr('Reintentar','Retry')?></button><?php endif?></div><?php endif?>
        <div class="inbox-message-meta"><span class="inbox-message-channel" role="img" aria-label="<?=htmlspecialchars(zynkoUiText(channelMeta($selected['channel_type'])[1]),ENT_QUOTES)?>" title="<?=htmlspecialchars(zynkoUiText(channelMeta($selected['channel_type'])[1]),ENT_QUOTES)?>"><i class="<?=htmlspecialchars(channelMeta($selected['channel_type'])[0],ENT_QUOTES)?>" aria-hidden="true"></i></span><?php if($source['detail']):?><small class="inbox-message-source"><i class="fa-solid <?=$source['icon']?>" aria-hidden="true"></i> <?=htmlspecialchars($source['detail'])?></small><?php endif?><?php if($m['starred']):?><i class="fa-solid fa-star inbox-message-star" aria-label="<?=$tr('Destacado','Starred')?>"></i><?php endif?><time datetime="<?=htmlspecialchars(($m['sent_utc']?str_replace(' ','T',$m['sent_utc']).'Z':str_replace(' ','T',$at)),ENT_QUOTES)?>" title="<?=htmlspecialchars($at,ENT_QUOTES)?>"><?=$stamp===false?'':htmlspecialchars(date('H:i',$stamp))?></time><?php if($label!==''):?><span class="message-receipt" data-delivery="<?=htmlspecialchars($state,ENT_QUOTES)?>" title="<?=htmlspecialchars($label,ENT_QUOTES)?>" aria-label="<?=htmlspecialchars($label,ENT_QUOTES)?>"><i class="fa-solid <?=$states[$state][2]?>" aria-hidden="true"></i></span><?php endif?><button type="button" class="message-options-trigger" data-message-action="menu" aria-label="<?=$tr('Opciones del mensaje','Message options')?>" title="<?=$tr('Opciones del mensaje','Message options')?>"><i class="fa-solid fa-ellipsis"></i></button></div>
        <?=$m['reaction_badges']??''?>
      </div>
    </div>
<?php endforeach?></div>
 <button type="button" class="soft inbox-jump-latest" data-inbox-latest hidden><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> <span></span></button>
 <div id="composerClosed" hidden><span><i class="fa-solid fa-pen"></i> <?=($lang??'es')==='en'?'Message editor hidden':'Editor de mensajes oculto'?></span><button class="zynko-fold-button" type="button" aria-controls="messageForm" aria-expanded="false" data-fold-editor><i class="fa-solid fa-chevron-up"></i> <?=($lang??'es')==='en'?'Show editor':'Mostrar editor'?></button></div>
 <?php
 require_once __DIR__.'/../Support/InboxSendMedia.php';
 $composerChannel=['type'=>$selected['channel_type'],'status'=>$inboxChannel['channel_status']??'disconnected',
     'settings_json'=>json_encode(['provider_mode'=>$channelMode])];
 $sendMedia=InboxSendMedia::capabilities($composerChannel);
 ?>
 <?php
 $isThreads=$selected['channel_type']==='threads';
 $threadsTarget=$isThreads?(new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root))))->publicTarget($tid,$cid):null;
 $threadsScopes=ChannelSecurity::settings($threadsTarget??[])['threads_profile']['scopes']??[];
 $threadsCanPublish=$threadsTarget&&$threadsTarget['status']==='connected'&&!$threadsTarget['deleted']
    &&in_array('threads_content_publish',$threadsScopes,true)&&in_array($selected['status'],['open','pending'],true)&&!zynkoIsImpersonating();
 if($isThreads):?>
 <p class="threads-public-context"><i class="fa-brands fa-threads" aria-hidden="true"></i>
 <?=$tr('Interacción pública de Threads','Public Threads interaction')?>
 <?php if(!empty($threadsTarget['permalink'])):?><a href="<?=htmlspecialchars($threadsTarget['permalink'],ENT_QUOTES,'UTF-8')?>" target="_blank" rel="noopener noreferrer"><?=$tr('Ver publicación','View post')?></a><?php endif;?>
 </p>
 <?php endif;?>
 <?php require __DIR__.'/partials/inbox-composer.php'; ?>
<?php endif?>
</section>
<section class="panel info" id="inboxClientPanel">
<?php if($selected):?>
 <div class="info-title"><b><?=zynkoUiText('Cliente 360°')?></b><span class="channel-health-mini inbox-channel-type" data-channel-type="<?=htmlspecialchars($selected['channel_type'],ENT_QUOTES)?>"><i class="<?=$scm[0]?>"></i><?=htmlspecialchars($scm[1])?></span><button type="button" class="zynko-fold-button inbox-client-hide" data-inbox-toggle="client" data-panel-glyph="client" aria-controls="inboxClientPanel"><i class="fa-solid fa-chevron-right"></i></button></div><div class="profile"><span class="avatar big"><?=htmlspecialchars(mb_strtoupper(mb_substr($selected['contact_name']?:'C',0,1)))?></span><h3><?=htmlspecialchars($selected['contact_name']?:'Contacto')?></h3><small><?=htmlspecialchars($selected['phone']?:($selected['email']?:($selected['channel_type']==='messenger'?'Facebook Messenger':zynkoUiText('Sin datos de contacto'))))?></small></div>
 <details class="premium-disclosure inbox-client-section">
  <summary data-tone="teal"><i class="fa-solid fa-user" aria-hidden="true"></i><span><b><?=$tr('Información','Information')?></b><small><?=$tr('Datos del contacto y canales','Contact and channel details')?></small></span></summary>
 <?php $en=zynkoLanguage()==='en';$canControl=!zynkoIsImpersonating()&&in_array($_SESSION['user']['role']??'',['admin','owner','supervisor','agent'],true);
 if($identity&&in_array($selected['channel_type'],['messenger','instagram','telegram','threads'],true)):?>
 <div class="fact-card identity-fact">
 <small><?=$en?'Provider ID':'Identificador del proveedor'?><?=$identity['type']==='messenger'?' · PSID':''?></small>
 <?php if(!empty($profile['photo'])&&($profile['photo_until']??0)>time()&&ChannelSecurity::metaMediaUrl($profile['photo'])):?><img loading="lazy" referrerpolicy="no-referrer" width="36" height="36" alt="" src="<?=htmlspecialchars($profile['photo'],ENT_QUOTES)?>"><?php endif?>
 <b><?=htmlspecialchars($identity['external_id'],ENT_QUOTES)?></b>
 <?php if(!empty($profile['username'])):?><small>@<?=htmlspecialchars($profile['username'])?></small><?php endif?>
 <button type="button" class="soft" data-copy-value="<?=htmlspecialchars($identity['external_id'],ENT_QUOTES)?>"><i class="fa-solid fa-copy"></i> <?=$en?'Copy':'Copiar'?></button>
 <?php if($canControl&&in_array($identity['type'],['messenger','instagram'],true)):?><button class="soft" type="button" data-attention-op="profile"><i class="fa-solid fa-rotate"></i> <?=$en?'Refresh profile':'Actualizar perfil'?></button><?php endif?>
 </div><?php endif?>
 <?php if(zynkoPlanAllowsModule($inboxPlan,'chatbot')):$attention=NivoAttention::state($pdo,$tid,$cid);if($attention['configured']):?>
 <div class="fact-card identity-fact"><b>NIVO IA · <span data-attention-status><?=$attention['paused']?($en?'Paused':'En pausa'):($attention['allowed']?($en?'Active':'Activo'):($en?'Inactive':'Inactivo'))?></span></b>
 <?php if($canControl):?><button type="button" class="soft" data-attention-op="<?=$attention['paused']?'resume':'manual'?>"><i class="fa-solid <?=$attention['paused']?'fa-play':'fa-pause'?>"></i> <span><?=$attention['paused']?($en?'Resume':'Reactivar'):($en?'Pause':'Pausar')?></span></button><?php endif?>
 </div><?php endif;endif?>
 <div class="customer-facts"><span class="fact-card"><small><i class="fa-solid fa-user-check"></i> <?=zynkoUiText('Asignado')?></small><b data-inbox-live-agent><?=htmlspecialchars($selected['agent_name']?:zynkoUiText('Sin asignar'))?></b></span><span class="fact-card"><small><i class="fa-solid fa-flag"></i> <?=zynkoUiText('Prioridad')?></small><b data-inbox-live-priority><?=htmlspecialchars(ucfirst($selected['priority']))?></b></span><span class="fact-card"><small><i class="fa-solid fa-circle-info"></i> <?=zynkoUiText('Estado')?></small><b data-inbox-live-state><?=!empty($selected['archived_at'])?'Archivada':htmlspecialchars(ucfirst($selected['status']))?></b></span></div><?php if(($selected['channel_type']??'')==='webchat' && (!empty($selected['webchat_origin']) || !empty($selected['security_verdict']))):?><div class="customer-security-status <?=($selected['security_verdict']??'clean')==='suspicious'?'is-warning':'is-clean'?>"><span><i class="fa-solid fa-shield-halved"></i></span><div><small><?=htmlspecialchars(zynkoUiText('Seguridad Web Chat'),ENT_QUOTES,'UTF-8')?></small><b><?=($selected['security_verdict']??'clean')==='suspicious'?'Posible spam':'Tráfico validado'?></b><?php if(!empty($selected['webchat_origin'])):?><em><?=htmlspecialchars((string)$selected['webchat_origin'])?></em><?php endif?></div></div><?php endif?><?php if($survey):?><div class="customer-survey-status"><span><i class="fa-solid fa-star"></i></span><div><small><?=htmlspecialchars(zynkoUiText('Encuesta de satisfacción'),ENT_QUOTES,'UTF-8')?></small><b><?=!empty($survey['responded_at'])?((int)$survey['rating'].' / 5'):'Encuesta enviada'?></b><?php if(!empty($survey['responded_at'])):?><em>Resuelta: <?=($survey['resolved']??null)===null?'Sin dato':((int)$survey['resolved']===1?'Sí':'No')?> · NIVO útil: <?=($survey['nivo_helpful']??null)===null?'Sin dato':((int)$survey['nivo_helpful']===1?'Sí':'No')?></em><?php endif?><?php if(!empty($survey['comment'])):?><em><?=htmlspecialchars($survey['comment'])?></em><?php endif?></div></div><?php endif?>
 <?php if($nivoMemory||$nivoProspect):?><div class="nivo-context-card"><div class="nivo-context-head"><span><i class="fa-solid fa-brain"></i></span><div><small><?=htmlspecialchars(zynkoUiText('Contexto NIVO'),ENT_QUOTES,'UTF-8')?></small><b><?=htmlspecialchars((string)($nivoMemory['current_intent']??'Conversación activa'))?></b></div></div><?php if(!empty($nivoMemory['summary'])):?><p><?=htmlspecialchars((string)$nivoMemory['summary'])?></p><?php endif?><div class="nivo-context-tags"><?php foreach([['Producto',$nivoProspect['product_interest']??''],['Ciudad',$nivoProspect['city']??''],['Negocio',$nivoProspect['business_type']??''],['Usuarios',$nivoProspect['user_count']??''],['Sucursales',$nivoProspect['branch_count']??''],['Plan',$nivoProspect['evaluated_plan']??''],['Estado',$nivoProspect['status']??'']] as $fact):if(trim((string)$fact[1])==='')continue;?><span><small><?=htmlspecialchars($fact[0])?></small><b><?=htmlspecialchars((string)$fact[1])?></b></span><?php endforeach?></div><?php if(!empty($nivoProspect['demo_sent'])):?><div class="nivo-context-demo"><i class="fa-solid fa-circle-check"></i> Demo registrado<?php if(!empty($nivoProspect['demo_url'])):?> · <?=htmlspecialchars((string)$nivoProspect['demo_url'])?><?php endif?></div><?php endif?><?php if($nivoFollowupSuggestion):?><div class="nivo-context-followup"><i class="fa-regular fa-bell"></i><span><b><?=htmlspecialchars(zynkoUiText('Seguimiento sugerido'),ENT_QUOTES,'UTF-8')?></b><small><?=htmlspecialchars((string)($nivoFollowupSuggestion['reason']??'Retomar la conversación'))?> · <?=max(1,(int)($nivoFollowupSuggestion['suggested_days']??3))?> día(s)</small></span></div><?php endif?></div><?php endif?>
 <?php [$profileCountry,$profileLocal]=InboxContact::split((string)($selected['phone']??''));$profileMeta=json_decode((string)($selected['custom_fields']??''),true)?:[];if(!empty($profileMeta['inbox_country'])&&isset(InboxContact::countries()[$profileMeta['inbox_country']])){$profileCountry=$profileMeta['inbox_country'];$prefix=InboxContact::countries()[$profileCountry]['dial'];$digits=preg_replace('/\D/','',(string)$selected['phone']);if(str_starts_with($digits,$prefix))$profileLocal=substr($digits,strlen($prefix));} $profileCopy="";if($profileLocal!==''){try{$profileCopy='+'.InboxContact::phone($profileLocal,$profileCountry);}catch(Throwable $ignored){$storedDigits=preg_replace('/\D/','',(string)($selected['phone']??''));if(strlen($storedDigits)>=8&&strlen($storedDigits)<=15)$profileCopy='+'.$storedDigits;}} ?>
 <form id="contactProfileForm" class="info-form"><input type="hidden" name="csrf" value="<?=htmlspecialchars($inboxCsrf)?>"><small class="inbox-contact-status"><?=InboxContact::isSaved($selected)?'Contacto guardado':'Contacto aún no guardado en la agenda de Inbox'?></small><input type="hidden" name="action" value="contact_update"><input type="hidden" name="contact_id" value="<?=$selected['contact_id']?>"><input type="hidden" name="conversation_id" value="<?=$selected['id']?>"><div class="field"><label><?=zynkoUiText('Nombre')?></label><input name="name" value="<?=htmlspecialchars($selected['contact_name']??'')?>" required></div><div class="field"><label><?=zynkoUiText('WhatsApp / teléfono')?></label><div class="inbox-phone-fields"><select name="country" aria-label="País del contacto" class="select2 inbox-country-select" disabled><?=InboxContact::options($profileCountry,$lang??'es')?></select><div class="inbox-phone-input-group"><input name="phone" type="tel" inputmode="tel" value="<?=htmlspecialchars($profileLocal,ENT_QUOTES)?>" placeholder="Número local" readonly><button type="button" class="soft inbox-copy-number" data-copy-value="<?=htmlspecialchars($profileCopy,ENT_QUOTES)?>" <?=$profileCopy===''?'disabled':''?> title="Copiar teléfono" aria-label="Copiar teléfono"><i class="fa-solid fa-copy"></i></button></div></div></div><div class="field"><label>Correo electrónico (opcional)</label><input name="email" type="email" maxlength="190" value="<?=htmlspecialchars((string)($selected['email']??''),ENT_QUOTES)?>"></div><div class="field"><label><?=zynkoUiText('Prioridad')?></label><select name="priority" class="select2"><option value="low" <?=$selected['priority']==='low'?'selected':''?>><?=zynkoUiText('Baja')?></option><option value="normal" <?=$selected['priority']==='normal'?'selected':''?>>Normal</option><option value="high" <?=$selected['priority']==='high'?'selected':''?>><?=zynkoUiText('Alta')?></option><option value="urgent" <?=$selected['priority']==='urgent'?'selected':''?>><?=zynkoUiText('Urgente')?></option></select></div><button class="soft wide"><i class="fa-solid fa-floppy-disk"></i> <?=zynkoUiText('Guardar contacto')?></button></form>
 </details>
 <?php
 $clientSections=[
   ['Clasificaciones','Classifications','Categorías y prioridad','Categories and priority','gold','fa-tags','contactCategoriesForm'],
   ['Asignación','Assignment','Equipo y responsable','Team and agent','purple','fa-users','assignModal'],
   ['Oportunidades','Opportunities','Gestión comercial','Sales opportunities','red','fa-bullseye','client-opportunities'],
   ['Seguimientos','Follow-ups','Próxima actividad','Next activity','blue','fa-calendar-days','followupForm'],
   ['Historial','History','Actividad del cliente','Client activity','teal','fa-clock-rotate-left','client-activities'],
 ];
 foreach($clientSections as [$es,$english,$subEs,$subEn,$tone,$icon,$target]):
   $modal=$target==='assignModal'?'assignModal':'client360DetailsModal';
 ?>
 <details class="premium-disclosure inbox-client-section">
  <summary data-tone="<?=$tone?>"><i class="fa-solid <?=$icon?>" aria-hidden="true"></i><span><b><?=$tr($es,$english)?></b><small><?=$tr($subEs,$subEn)?></small></span></summary>
  <?php if($target==='followupForm'&&!empty($followup['follow_up_at'])):?>
   <p><?=htmlspecialchars($followup['follow_up_at'])?> · <?=htmlspecialchars($inboxNow->getTimezone()->getName())?></p>
  <?php elseif($target==='contactCategoriesForm'):?>
   <div class="inbox-client-category-summary"><?php foreach($categories as $category):if(in_array((int)$category['id'],$selectedCategories,true)):?>
    <span class="ui-badge info"><?=htmlspecialchars($category['name'])?></span>
   <?php endif;endforeach;?></div>
  <?php endif?>
  <button type="button" class="soft" data-zynko-tone="info" data-open="<?=$modal?>"
    <?=$target!==$modal?'data-client-section="'.$target.'"':''?>><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> <?=$tr('Abrir '.$es,'Open '.$english)?></button>
 </details>
 <?php endforeach;?>
 <div class="client360-more-wrap">
  <button type="button" class="client360-more-launch" data-open="client360DetailsModal">
   <span class="client360-more-launch-icon"><i class="fa-solid fa-sliders" aria-hidden="true"></i></span>
   <span class="client360-more-launch-copy"><b><?=$tr('Más opciones','More options')?></b><small><?=$tr('Expediente y notas internas','Client record and internal notes')?></small></span>
   <span class="client360-more-launch-arrow"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></span>
  </button>
 </div>
<?php else:?><div class="info-title"><b>Cliente 360°</b><button type="button" class="zynko-fold-button inbox-client-hide" data-inbox-toggle="client" data-panel-glyph="client" aria-controls="inboxClientPanel"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></div><div class="empty-compact"><i class="fa-solid fa-circle-info"></i><span><?=zynkoUiText('Información del contacto')?></span></div><?php endif?>
</section>
<div class="panel inbox-panel-recovery" hidden>
 <?php $emptyTitle=$tr('Paneles ocultos','Panels hidden');$emptyIcon='fa-table-columns';
 $emptyAction=static function()use($tr):void{?>
 <button type="button" class="zynko-fold-button" data-inbox-restore><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <?=$tr('Restaurar paneles','Restore panels')?></button>
 <?php };$emptyDescription='';require __DIR__.'/partials/premium-empty.php';unset($emptyAction);?>
</div>
</div>
<div class="zynko-context-menu" id="conversationContextMenu" role="menu" aria-hidden="true">
 <div class="context-menu-head"><span class="context-menu-icon"><i class="fa-solid fa-comments"></i></span><div><b><?=zynkoUiText('Conversación')?></b><small><?=zynkoUiText('Acciones rápidas')?></small></div></div>
 <button type="button" data-context-action="open"><i class="fa-solid fa-arrow-up-right-from-square"></i><span><b><?=zynkoUiText('Abrir conversación')?></b><small>Ver el historial completo</small></span></button>
 <button type="button" data-context-action="rename"><i class="fa-solid fa-pen"></i><span><b><?=htmlspecialchars(zynkoUiText('Renombrar contacto'),ENT_QUOTES,'UTF-8')?></b><small>Cambiar el nombre visible</small></span></button>
 <button type="button" data-context-action="save"><i class="fa-solid fa-address-card"></i><span><b><?=htmlspecialchars(zynkoUiText('Guardar contacto'),ENT_QUOTES,'UTF-8')?></b><small>Agregar a la agenda de Inbox</small></span></button>
 <button type="button" data-context-action="unread"><i class="fa-regular fa-envelope"></i><span><b><?=zynkoUiText('Marcar como no leída')?></b><small>Destacarla nuevamente</small></span></button>
 <button type="button" data-context-action="resolve"><i class="fa-solid fa-circle-check"></i><span><b><?=zynkoUiText('Finalizar chat')?></b><small>Cierra la atención y conserva todo el historial</small></span></button>
 <button type="button" data-context-action="archive"><i class="fa-solid fa-box-archive"></i><span><b><?=zynkoUiText('Archivar')?></b><small>Ocultar de la vista activa</small></span></button>
 <?php if($canDelete):?><div class="context-menu-separator"></div><button type="button" class="danger" data-context-action="delete"><i class="fa-solid fa-trash-can"></i><span><b><?=zynkoUiText('Eliminar con autorización')?></b><small>Solicita contraseña y audita</small></span></button><?php endif?>
</div>
<div class="modal-shell" id="inboxContactNameModal" aria-hidden="true"><div class="modal-card small-modal inbox-contact-name-card"><div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-address-card"></i></span><span class="modal-title-copy"><b id="inboxContactNameTitle"><?=htmlspecialchars(zynkoUiText('Renombrar contacto'),ENT_QUOTES,'UTF-8')?></b><small>El número y la identidad del destinatario se conservan.</small></span></div><button type="button" class="modal-close" aria-label="<?=htmlspecialchars(zynkoUiText('Cerrar'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-xmark"></i></button></div><form id="inboxContactNameForm" class="inbox-contact-name-body"><input type="hidden" name="action" value="contact_update"><input type="hidden" name="csrf" value="<?=htmlspecialchars($inboxCsrf,ENT_QUOTES)?>"><input type="hidden" name="contact_id"><input type="hidden" name="conversation_id"><input type="hidden" name="profile_mode"><div class="field"><label for="inboxContactAlias">Nombre o alias</label><input id="inboxContactAlias" name="name" maxlength="160" required autocomplete="off"></div></form><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=htmlspecialchars(zynkoUiText('Cancelar'),ENT_QUOTES,'UTF-8')?></button><button type="submit" class="primary" form="inboxContactNameForm"><i class="fa-solid fa-floppy-disk"></i> <?=htmlspecialchars(zynkoUiText('Guardar'),ENT_QUOTES,'UTF-8')?></button></div></div></div>
<div class="modal-shell" id="newConversationModal"><div class="modal-card small-modal inbox-new-conversation"><div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-comment-medical"></i></span><span class="modal-title-copy"><b><?=htmlspecialchars(zynkoUiText('Iniciar conversación'),ENT_QUOTES,'UTF-8')?></b><small>Elige el canal y escribe el destinatario, sin pasos innecesarios.</small></span></div><button type="button" class="modal-close"><i class="fa-solid fa-xmark"></i></button></div>
<form id="conversationCreateForm" class="inbox-new-body"><input type="hidden" name="action" value="conversation_create"><input type="hidden" name="csrf" value="<?=htmlspecialchars($inboxCsrf)?>"><input type="hidden" name="address" value="">
<div class="field"><label>Canal de envío</label><select name="channel_id" class="select2" required><option value=""><?=htmlspecialchars(zynkoUiText('Seleccionar…'),ENT_QUOTES,'UTF-8')?></option><?php foreach($sendChannels as $ch):?><option data-type="<?=htmlspecialchars($ch['type'])?>" value="<?=$ch['id']?>"><?=htmlspecialchars($ch['name'].' · '.channelMeta($ch['type'])[1])?></option><?php endforeach?></select><small>Solo aparecen cuentas conectadas y autorizadas por tu plan.</small></div>
<div id="inboxNewPhone" hidden><div class="field"><label>Contacto existente (opcional)</label><select id="inboxSavedPhone" class="select2"><option value="">Buscar nombre o número…</option></select></div><div class="inbox-new-phone-grid"><div class="field"><label for="inboxNewCountry">País y código telefónico</label><select id="inboxNewCountry" name="country" class="select2 inbox-country-select"><?=InboxContact::options('HN',$lang??'es')?></select></div><div class="field"><label for="inboxLocalNumber">Número de WhatsApp</label><input id="inboxLocalNumber" type="tel" inputmode="tel" autocomplete="off" placeholder="Ej. 9999 0000"></div></div><small id="inboxNumberPreview">Honduras +504</small><small>Para iniciar una conversación oficial, utiliza una plantilla aprobada cuando Meta lo requiera.</small></div>
<div id="inboxKnownRecipient" hidden><div class="field"><label>Destinatario existente</label><select id="inboxRecipientSelect" class="select2"><option value="">Buscar contacto del canal…</option></select><small>Messenger, Instagram y otros canales requieren una identidad autorizada; no se puede usar un teléfono arbitrario.</small></div></div>
<div class="field"><label>¿Guardar el contacto?</label><select name="save_contact" class="select2"><option value="0">No, solamente abrir el chat</option><option value="1">Sí, guardar contacto</option></select></div><div class="field" id="inboxNewName" hidden><label>Nombre o alias</label><input name="contact_name" maxlength="160" placeholder="Nombre del cliente"></div>
<?php if(!$sendChannels):?><p>No hay canales externos conectados y disponibles para iniciar conversaciones.</p><?php endif?>
<script type="application/json" id="inboxRecipientData"><?=json_encode($knownRecipients,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script></form><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=htmlspecialchars(zynkoUiText('Cancelar'),ENT_QUOTES,'UTF-8')?></button><button type="submit" class="primary" form="conversationCreateForm" <?=$sendChannels?'':'disabled'?>> <i class="fa-solid fa-comment-medical"></i> Abrir chat</button></div></div></div>
<?php if($selected):?>
<div class="modal-shell" id="departmentTransferModal"><div class="modal-card small-modal">
 <div class="modal-head"><div><b><i class="fa-solid fa-building-user"></i> Transferir a departamento</b><small>La conversación y el historial permanecen intactos.</small></div><button type="button" class="modal-close" aria-label="<?=htmlspecialchars(zynkoUiText('Cerrar'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-xmark"></i></button></div>
 <form id="departmentTransferForm" class="modal-body" style="padding:20px;display:grid;gap:14px">
  <input type="hidden" name="action" value="department_transfer"><input type="hidden" name="conversation_id" value="<?= (int)($selected['id']??0) ?>">
  <div class="field"><label>Departamento</label><select class="select2" name="team_id" required><option value="">Seleccione el departamento</option><?php foreach($zynkoDepartments as $d):?><option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['name'],ENT_QUOTES,'UTF-8') ?></option><?php endforeach?></select></div>
  <div class="field"><label><?=htmlspecialchars(zynkoUiText('Asignación'),ENT_QUOTES,'UTF-8')?></label><select class="select2" name="mode"><option value="queue">Enviar a la cola departamental</option><option value="auto">Asignar a un agente disponible con menor carga</option></select><small>Si no hay un agente conectado y con capacidad, quedará en espera.</small></div>
 </form>
 <div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=htmlspecialchars(zynkoUiText('Cancelar'),ENT_QUOTES,'UTF-8')?></button><button type="submit" class="primary" form="departmentTransferForm"><i class="fa-solid fa-arrow-right-arrow-left"></i> <?=htmlspecialchars(zynkoUiText('Transferir'),ENT_QUOTES,'UTF-8')?></button></div>
</div></div>
<div class="modal-shell" id="assignModal" data-zynko-viewport><div class="modal-card small-modal"><div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-user-check"></i></span><span class="modal-title-copy"><b><?=zynkoUiText('Asignar conversación')?></b><small><?=$tr("Seleccione el responsable de atención.","Choose the agent responsible.")?></small></span></div><button class="modal-close"><i class="fa-solid fa-xmark"></i></button></div><form id="assignForm"><input type="hidden" name="action" value="conversation_assign"><input type="hidden" name="conversation_id" value="<?=$selected['id']?>"><div class="agent-picker">
 <div class="input-group agent-filter"><span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span><input type="search" data-agent-search placeholder="<?=$tr('Buscar agente…','Search agents…')?>" aria-label="<?=$tr('Buscar agente','Search agents')?>"></div>
 <div class="agent-options">
 <?php foreach($agents as $a):
 $role=$a['is_owner']?'owner':$a['role_code'];
 $roleLabel=['owner'=>$tr('Propietario','Owner'),'admin'=>$tr('Administrador','Administrator'),'supervisor'=>'Supervisor','agent'=>$tr('Agente','Agent')][$role]??$role;
 $initials=implode('',array_map(fn($word)=>mb_strtoupper(mb_substr($word,0,1)),array_slice(preg_split('/\s+/u',trim($a['name'])),0,2)));?>
 <label class="agent-option"><input type="radio" name="user_id" value="<?=(int)$a['id']?>" <?=$selected['assigned_user_id']==$a['id']?'checked':''?> required>
 <span class="agent-avatar"><?=htmlspecialchars($initials)?></span><span><strong><?=htmlspecialchars($a['name'])?></strong><small><?=htmlspecialchars($roleLabel)?></small><small><?=$tr('Usuario activo','Active user')?></small></span></label>
 <?php endforeach?></div><small hidden data-no-agent><?=$tr('Sin coincidencias','No matches')?></small></div></form><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cancelar')?></button><button type="submit" class="primary" form="assignForm"><i class="fa-solid fa-user-check"></i> <?=zynkoUiText('Asignar')?></button></div></div></div>
<div class="modal-shell" id="conversationActionsModal"><div class="modal-card small-modal conversation-actions-modal"><div class="modal-head"><div><b><?=zynkoUiText('Gestionar conversación')?></b><small>Ordena el ciclo de atención sin perder el historial.</small></div><button class="modal-close"><i class="fa-solid fa-xmark"></i></button></div><div class="conversation-action-grid">
 <button type="button" class="conversation-state-action" data-action="unread" data-conversation="<?=$selected['id']?>"><i class="fa-regular fa-envelope"></i><span><b><?=zynkoUiText('Marcar como no leída')?></b><small>La vuelve a destacar en la bandeja.</small></span></button>
 <?php if(in_array($selected['status'],['resolved','closed'],true)):?><button type="button" class="conversation-state-action" data-action="reopen" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-arrow-rotate-left"></i><span><b><?=zynkoUiText('Reabrir')?></b><small>Devuelve la conversación a atención activa.</small></span></button><?php else:?><button type="button" class="conversation-state-action" data-action="resolve" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-circle-check"></i><span><b><?=zynkoUiText('Finalizar chat')?></b><small>Cierra la atención, conserva el historial y solicita satisfacción en Web Chat.</small></span></button><?php endif?>
 <?php if(!empty($selected['archived_at'])):?><button type="button" class="conversation-state-action" data-action="restore" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-box-open"></i><span><b><?=zynkoUiText('Restaurar')?></b><small>Regresa la conversación a la bandeja.</small></span></button><?php else:?><button type="button" class="conversation-state-action" data-action="archive" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-box-archive"></i><span><b><?=zynkoUiText('Archivar')?></b><small>Ocúltala de la vista activa sin eliminarla.</small></span></button><?php endif?>
 <?php if($canDelete):?><button type="button" class="conversation-delete-action danger-action" data-conversation="<?=$selected['id']?>"><i class="fa-solid fa-trash-can"></i><span><b><?=zynkoUiText('Eliminar con autorización')?></b><small>Requiere tu contraseña y conserva auditoría.</small></span></button><?php endif?>
</div><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cerrar')?></button></div></div></div>
<?php endif?>

<?php if($selected):?>
<div class="modal-shell" id="client360DetailsModal" data-zynko-viewport aria-hidden="true">
 <div class="modal-card client360-details-modal" role="dialog" aria-modal="true" aria-labelledby="client360OptionsTitle">
  <div class="modal-head">
   <div class="modal-title-with-icon"><span class="modal-title-icon" data-tone="teal"><i class="fa-solid fa-address-card" aria-hidden="true"></i></span><span class="modal-title-copy"><b id="client360OptionsTitle"><?=$tr('Opciones de Cliente 360°','Client 360° options')?></b><small><?=$tr('Expediente, clasificaciones y atención','Client record, classifications and follow-up')?></small></span></div>
   <button type="button" class="modal-close" data-zynko-tone="secondary" aria-label="<?=$tr('Cerrar','Close')?>" data-zynko-tooltip="<?=$tr('Cerrar','Close')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
  </div>
  <div class="client360-details-body">
   <?php $clientDb=$pdo;$clientTenant=$tid;$clientActor=$uid;$profileClientId=(int)$selected['contact_id'];$profileConversationId=(int)$selected['id'];
   if($profileClientId)require __DIR__.'/partials/client-commercial-profile.php';?>
   <details class="premium-disclosure client360-modal-section">
    <summary data-tone="amber"><i class="fa-solid fa-tags" aria-hidden="true"></i><span><b><?=$tr('Clasificaciones','Classifications')?></b><small><?=$tr('Categorías de esta conversación','Categories for this conversation')?></small></span></summary>
    <div class="client360-section-content">
    <div class="client360-section-actions"><button type="button" class="primary" data-zynko-tone="primary" data-open="categoryModal"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?=$tr('Crear categoría','Create category')?></button></div>
    <form id="contactCategoriesForm"><input type="hidden" name="action" value="contact_categories_save"><input type="hidden" name="conversation_id" value="<?=$selected['id']?>"><div class="field full client360-category-field"><label for="client360CategorySelect"><?=$tr('Seleccionar categorías','Select categories')?></label><select id="client360CategorySelect" class="select2" data-placeholder="<?=$tr('Buscar y seleccionar categoría','Search and select a category')?>" aria-label="<?=$tr('Categorías de la conversación','Conversation categories')?>"><option value=""><?=$tr('Buscar y seleccionar categoría','Search and select a category')?></option><?php foreach($categories as $cat):?><option value="<?=htmlspecialchars((string)$cat['id'],ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8')?></option><?php endforeach?></select><div id="client360CategoryChips" class="client360-category-chips" aria-live="polite"><?php foreach($categories as $cat): if(!in_array((int)$cat['id'],$selectedCategories,true)) continue; ?><span class="client360-category-chip" data-category-id="<?=htmlspecialchars((string)$cat['id'],ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-tag" aria-hidden="true"></i><span><?=htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8')?></span><button type="button" class="client360-category-remove" aria-label="<?=$tr('Quitar categoría','Remove category')?> <?=htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8')?>" title="<?=$tr('Quitar categoría','Remove category')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button><input type="hidden" name="categories[]" value="<?=htmlspecialchars((string)$cat['id'],ENT_QUOTES,'UTF-8')?>"></span><?php endforeach?></div><small class="field-help"><i class="fa-solid fa-circle-info"></i> <?=$tr('Busca categorías y quita las que desees antes de guardar. Usa Crear categoría para agregar una nueva.','Search for categories and remove any before saving. Use Create category to add a new one.')?></small></div></form>
   </div></details>
   <details class="premium-disclosure client360-modal-section">
    <summary data-tone="blue"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span><b><?=$tr('Seguimiento','Follow-up')?></b><small><?=$tr('Programa la próxima atención','Schedule the next follow-up')?></small></span></summary>
    <div class="client360-section-content">
    <form id="followupForm" class="followup-form"><input type="hidden" name="action" value="followup_save"><input type="hidden" name="csrf" value="<?=htmlspecialchars(authCsrfToken(),ENT_QUOTES)?>"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>"><input type="hidden" name="conversation_id" value="<?=$selected['id']?>"><?php require_once dirname(__DIR__).'/Support/InboxFollowup.php';
    $followAgentId=(int)($followup['user_id']??$selected['assigned_user_id']??$uid);
    $followAvailability=InboxFollowup::availability($pdo,dirname(__DIR__,2),$tid,$agents);
    $commercialFollowup=json_decode((string)($followup['commercial_context']??''),true)?:[];
    $followSender=$followAvailability[$followAgentId]['sender']??null;
    $followReasons=[
      'email_config'=>$tr('Correo de seguimiento deshabilitado o remitente sin configurar.','Follow-up email disabled or sender setup incomplete.'),
      'email_recipient'=>$tr('El responsable debe verificar su correo.','The agent must verify their email.'),
      'whatsapp_config'=>$tr('WhatsApp de seguimiento deshabilitado o canal sin configurar.','Follow-up WhatsApp disabled or channel setup incomplete.'),
      'whatsapp_recipient'=>$tr('El responsable necesita autorización vigente para su WhatsApp personal.','The agent needs valid authorization for personal WhatsApp.')
    ];
    ?>
    <div class="field"><label for="followAgent"><i class="fa-solid fa-user"></i> <?=$tr('Responsable','Responsible agent')?></label>
    <select id="followAgent" name="responsible" class="select2" required data-followup-availability="<?=htmlspecialchars(json_encode($followAvailability,JSON_THROW_ON_ERROR),ENT_QUOTES)?>"><?php foreach($agents as $agent):?>
    <option value="<?=(int)$agent['id']?>" <?=($followup['user_id']??$selected['assigned_user_id']??$_SESSION['user']['id'])==$agent['id']?'selected':''?>><?=htmlspecialchars($agent['name'])?></option><?php endforeach?></select></div>
    <div class="settings-grid">
      <div class="field"><label for="followDate"><?=$tr('Fecha','Date')?></label><input id="followDate" type="date" name="follow_up_date" value="<?=htmlspecialchars(substr($followup['follow_up_at']??'',0,10))?>" required></div>
      <div class="field"><label for="followTime"><?=$tr('Hora','Time')?> · <?=htmlspecialchars($inboxNow->getTimezone()->getName())?></label><input id="followTime" type="time" name="follow_up_time" value="<?=htmlspecialchars(substr($followup['follow_up_at']??'',11,5))?>" required></div>
    </div>
    <div class="field"><label for="followNote"><?=zynkoUiText('Motivo')?></label><input id="followNote" name="follow_up_note" value="<?=htmlspecialchars($followup['note']??'')?>" placeholder="<?=$tr('Ej. Dar seguimiento a la solicitud','E.g. Follow up on the request')?>"></div>
    <div class="settings-grid">
      <div class="field"><label for="followProduct"><?=$tr('Producto de interés','Product of interest')?></label><input id="followProduct" name="commercial_product" maxlength="120" value="<?=htmlspecialchars($commercialFollowup['product']??$nivoProspect['product_interest']??'')?>"></div>
      <div class="field"><label for="followStart"><?=$tr('Fecha tentativa de inicio','Tentative start date')?></label><input id="followStart" type="date" name="commercial_start_date" value="<?=htmlspecialchars($commercialFollowup['start_date']??'')?>"></div>
    </div>
    <div class="field"><label for="followNext"><?=$tr('Próxima acción','Next action')?></label><input id="followNext" name="commercial_next_action" maxlength="240" value="<?=htmlspecialchars($commercialFollowup['next_action']??'')?>"></div>
    <div class="followup-alerts">
      <div class="followup-alert-heading"><i class="fa-solid fa-bell" aria-hidden="true"></i><div><b><?=$tr('Notificar al responsable','Notify agent')?></b><small><?=$tr('Seleccione los medios de seguimiento.','Choose follow-up delivery methods.')?></small></div></div>
      <div class="followup-alert-row" data-medium="internal">
        <i class="fa-regular fa-bell" aria-hidden="true"></i>
        <div><b><?=$tr('Aviso interno','Internal alert')?></b><small><?=$tr('Notificación dentro de ZYNKO.','Notification inside ZYNKO.')?></small></div>
        <i class="fa-regular fa-circle-check" role="img" aria-label="<?=$tr('Siempre activo','Always on')?>"></i>
      </div>
      <?php foreach(['email'=>['fa-solid fa-envelope',$tr('Correo electrónico','Email')],'whatsapp'=>['fa-brands fa-whatsapp',$tr('WhatsApp personal','Personal WhatsApp')]] as $medium=>[$icon,$label]):
        $reason=$followAvailability[$followAgentId][$medium]??$medium.'_config';
        $enabled=$reason==='';
      ?>
      <div class="followup-alert-row" data-medium="<?=$medium?>">
        <i class="<?=$icon?>" aria-hidden="true"></i>
        <div><label for="followup-<?=$medium?>"><b><?=$label?></b></label>
        <small data-followup-enabled <?=$enabled?'':'hidden'?>><?=$tr('Disponible para el responsable seleccionado.','Available for the selected agent.')?></small>
        <small class="followup-unavailable" data-followup-reason="<?=$medium?>" data-config="<?=htmlspecialchars($followReasons[$medium.'_config'],ENT_QUOTES)?>" data-recipient="<?=htmlspecialchars($followReasons[$medium.'_recipient'],ENT_QUOTES)?>" <?=$enabled?'hidden':''?>><?=htmlspecialchars($followReasons[$reason]??'')?></small></div>
        <div class="followup-alert-controls">
        <label class="switch-line followup-switch" aria-label="<?=$label?>"><input id="followup-<?=$medium?>" type="checkbox" role="switch" aria-label="<?=$label?>" name="notify_<?=$medium?>" <?=$enabled?'':'disabled'?> value="1" <?=$enabled&&in_array($medium,explode(',',$followup['media']??''),true)?'checked':''?>><span class="switch-control" aria-hidden="true"></span></label>
        <?php if(in_array($_SESSION['user']['role']??'',['owner','admin'],true)):?>
          <a class="followup-settings" href="?page=<?=$medium==='email'?'email':'channels'?>" title="<?=$tr('Ver configuración','View settings')?>" aria-label="<?=$tr('Ver configuración','View settings')?> · <?=$label?>"><i class="fa-solid fa-gear" aria-hidden="true"></i></a>
        <?php endif?>
        </div>
      </div>
      <?php endforeach?>
      <div class="field followup-sender" <?=$followSender?'':'hidden'?>>
        <label for="followSender"><?=$tr('Canal remitente autorizado','Authorized sender channel')?></label>
        <select id="followSender" name="whatsapp_sender" <?=$followSender?'':'disabled'?>>
          <?php if($followSender):?><option value="<?=$followSender['id']?>"><?=htmlspecialchars($followSender['name'])?></option><?php endif?>
        </select>
      </div>
      <small class="followup-privacy"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <?=$tr('Recordatorio privado. No se enviará al prospecto.','Private reminder. It will not be sent to the prospect.')?></small>
    </div></form>
   </div></details>
   <details class="premium-disclosure client360-modal-section">
    <summary data-tone="purple"><i class="fa-solid fa-note-sticky" aria-hidden="true"></i><span><b><?=$tr('Notas internas','Internal notes')?></b><small><?=$tr('Información privada para tu equipo','Private information for your team')?></small></span></summary>
    <div class="client360-section-content">
    <form id="noteForm"><input type="hidden" name="action" value="conversation_note_add"><input type="hidden" name="conversation_id" value="<?=$selected['id']?>"><div class="field"><textarea name="note" rows="3" placeholder="<?=$tr('Nota privada para el equipo. Puedes usar @nombre.','Private team note. You can use @name.')?>"></textarea></div></form><?php foreach($notes as $n):?><div class="mini-note"><b><?=htmlspecialchars($n['name'])?></b><span><?=htmlspecialchars($n['body'])?></span></div><?php endforeach?>
   </div></details>
  </div>
  <div class="modal-actions client360-modal-footer">
   <button type="button" class="soft modal-close" data-zynko-tone="secondary"><i class="fa-solid fa-xmark" aria-hidden="true"></i> <?=$tr('Cerrar','Close')?></button>
   <button type="submit" class="soft" form="contactCategoriesForm" data-zynko-tone="primary"><i class="fa-solid fa-tags" aria-hidden="true"></i> <?=$tr('Guardar categorías','Save categories')?></button>
   <button type="submit" class="soft" form="followupForm" data-zynko-tone="info"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> <?=$tr('Programar seguimiento','Schedule follow-up')?></button>
   <button type="submit" class="primary" form="noteForm" data-zynko-tone="advanced"><i class="fa-solid fa-note-sticky" aria-hidden="true"></i> <?=$tr('Agregar nota','Add note')?></button>
  </div>
 </div>
</div>
<?php endif?>

<?php require_once dirname(__DIR__).'/Support/MessageFormat.php'; ?>
<div class="modal-shell" id="quickReplyModal" data-zynko-viewport aria-hidden="true">
 <div class="modal-card quick-reply-modal">
  <div class="modal-head">
   <div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-bolt"></i></span><span class="modal-title-copy"><b><?=zynkoUiText('Respuestas rápidas')?></b><small>Inserta respuestas frecuentes o crea plantillas con formato tipo WhatsApp y adjuntos.</small></span></div>
   <button type="button" class="modal-close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="quick-reply-modal-body">
   <section class="quick-reply-library">
    <div class="quick-reply-library-head"><div><b><?=zynkoUiText('Biblioteca')?></b><small>Haz clic para usar una respuesta en el chat.</small></div></div>
    <div class="quick-reply-search">
      <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
      <input type="search" id="quickReplySearch" aria-label="<?=$tr('Buscar respuesta','Search replies')?>" placeholder="<?=$tr('Buscar respuesta o atajo…','Search replies or shortcuts…')?>">
      <button type="button" class="soft" id="quickReplyClear" title="<?=$tr('Limpiar búsqueda','Clear search')?>" aria-label="<?=$tr('Limpiar búsqueda','Clear search')?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="quick-reply-list" id="quickReplyList">
     <?php if(!$quickReplies):?><div class="empty-compact quick-reply-empty"><i class="fa-solid fa-bolt"></i><b>Aún no hay respuestas rápidas</b><span>Crea la primera para reutilizarla en cualquier conversación.</span></div><?php endif?>
     <?php foreach($quickReplies as $qr):$media=json_decode((string)($qr['media_json']??''),true)?:[];?>
      <div class="inbox-reply-row"><button type="button" data-shortcut="<?=htmlspecialchars($qr['shortcut'],ENT_QUOTES)?>" class="quick-reply-item" title="<?=$tr('Insertar respuesta en el editor','Insert reply into the editor')?>" data-quick-reply-id="<?=$qr['id']?>" data-rich-preview="<?=htmlspecialchars(MessageFormat::html($qr['body']),ENT_QUOTES,'UTF-8')?>" data-quick-reply-body="<?=htmlspecialchars($qr['body'],ENT_QUOTES,'UTF-8')?>" data-quick-reply-media="<?=htmlspecialchars(json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),ENT_QUOTES,'UTF-8')?>">
       <span class="quick-reply-item-icon"><i class="fa-solid <?=match(ltrim($qr['shortcut'],'/')){'bienvenida'=>'fa-hand','sistemas'=>'fa-layer-group','izzy'=>'fa-receipt','cami'=>'fa-heart-pulse','zynko'=>'fa-comments','planes'=>'fa-clipboard-list','demo'=>'fa-display','revisar'=>'fa-magnifying-glass','seguimiento'=>'fa-calendar-check','gracias'=>'fa-heart',default=>'fa-bolt'}?>"></i></span>
       <span class="quick-reply-item-copy"><b><?=htmlspecialchars($qr['title'])?></b><small><?=htmlspecialchars(mb_substr(preg_replace('/\s+/u',' ',MessageFormat::encode($qr['body'],'messenger')),0,90))?></small><em class="quick-reply-shortcut">/<?=htmlspecialchars(ltrim($qr['shortcut'],'/'))?></em><?php if($media):?><em><i class="fa-solid fa-paperclip"></i> <?=count($media)?> adjunto(s)</em><?php endif?></span>
       <span class="quick-reply-item-actions"><i class="fa-solid fa-file-import" aria-hidden="true"></i></span>
      </button><details class="quick-reply-actions"><summary title="<?=$tr('Acciones','Actions')?>"><i class="fa-solid fa-ellipsis"></i><span class="sr-only"><?=$tr('Acciones','Actions')?></span></summary><div>
      <button type="button" class="soft" data-preview-reply><i class="fa-solid fa-eye"></i> <?=$tr('Vista previa','Preview')?></button>
      <button type="button" class="soft" data-edit-reply title="<?=$tr('Editar respuesta','Edit reply')?>" aria-label="<?=htmlspecialchars($tr('Editar','Edit').' '.$qr['title'],ENT_QUOTES)?>"><i class="fa-solid fa-pen"></i> <?=$tr('Editar','Edit')?></button>
      <button type="button" class="soft" data-duplicate-reply><i class="fa-solid fa-copy"></i> <?=$tr('Duplicar','Duplicate')?></button>
      <button type="button" class="danger" data-delete-reply><i class="fa-solid fa-trash"></i> <?=$tr('Eliminar','Delete')?></button>
      </div></details></div>
     <?php endforeach?>
    </div>
    <p id="quickReplyNoMatches" hidden><?=$tr('Sin coincidencias','No matches')?></p>

   </section>
   <section class="quick-reply-preview" hidden>
     <h3></h3><p class="quick-reply-preview-text"></p>
     <button type="button" class="soft" data-preview-edit><i class="fa-solid fa-pen"></i> <?=$tr('Editar','Edit')?></button>
     <button type="button" class="primary" data-preview-insert><i class="fa-solid fa-file-import"></i> <?=$tr('Insertar respuesta','Insert reply')?></button>
   </section>
   <form id="quickReplyForm" class="quick-reply-editor" enctype="multipart/form-data" hidden>
    <input type="hidden" name="action" value="quick_reply_save"><input type="hidden" name="source_reply_id" value="0">
    <input type="hidden" name="quick_reply_id" value="0">
    <div class="quick-reply-editor-head"><div><b>Nueva respuesta rápida</b><small>El formato usa sintaxis compatible con WhatsApp.</small></div></div>
    <div class="settings-grid">
     <div class="field"><label><?=zynkoUiText('Título')?></label><input name="title" maxlength="120" required placeholder="Ej. Información de servicios"></div>
     <div class="field"><label><?=zynkoUiText('Atajo')?></label><div class="input-prefix"><span>/</span><input name="shortcut" maxlength="80" required placeholder="servicios"></div></div>
     <div class="field full"><label><?=zynkoUiText('Mensaje')?></label>
      <div class="whatsapp-format-toolbar" aria-label="Formato tipo WhatsApp">
       <button type="button" data-qr-format="bold" title="<?=htmlspecialchars(zynkoUiText('Negrita'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-bold"></i></button>
       <button type="button" data-qr-format="italic" title="<?=htmlspecialchars(zynkoUiText('Cursiva'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-italic"></i></button>
       <button type="button" data-qr-format="strike" title="Tachado"><i class="fa-solid fa-strikethrough"></i></button>
       <button type="button" data-qr-format="code" title="Código"><i class="fa-solid fa-code"></i></button>
       <span>WhatsApp: <b>*negrita*</b> · <i>_cursiva_</i> · ~tachado~ · ```código```</span>
      </div>
      <textarea name="body" id="quickReplyBody" rows="7" required maxlength="5000" placeholder="Escribe la respuesta que deseas reutilizar…"></textarea>
     </div>
     <div class="field full quick-reply-upload-field">
      <label><?=zynkoUiText('Adjunto opcional')?></label>
      <label class="upload-zone quick-reply-upload-zone" id="quickReplyUploadZone" tabindex="0" for="quickReplyMedia">
       <span class="upload-zone-main"><i class="fa-solid fa-cloud-arrow-up"></i><b>Arrastra, pega o selecciona un archivo</b></span>
       <small>Imagen, video, audio, PDF, Word, Excel o TXT · máximo 10 MB.</small>
       <span class="quick-reply-upload-cta"><i class="fa-solid fa-folder-open"></i> <?=zynkoUiText('Seleccionar archivo')?></span>
       <input type="file" name="media" id="quickReplyMedia" accept="image/*,video/mp4,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" hidden>
      </label>
      <div class="quick-reply-upload-preview" id="quickReplyUploadPreview" hidden></div>
     </div>
    </div>
   </form>
  </div>
  <div class="modal-actions quick-reply-modal-footer">
    <nav class="pagination quick-reply-pagination" aria-label="<?=$tr('Paginación','Pagination')?>">
      <button type="button" class="soft" data-reply-page="-1" aria-label="<?=$tr('Anterior','Previous')?>"><i class="fa-solid fa-chevron-left"></i></button>
      <output id="quickReplyCount"></output>
      <button type="button" class="soft" data-reply-page="1" aria-label="<?=$tr('Siguiente','Next')?>"><i class="fa-solid fa-chevron-right"></i></button>
    </nav>
   <button type="button" class="soft modal-close" id="quickReplyClose"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cerrar')?></button>
   <button type="button" class="soft" id="quickReplyBack" hidden><i class="fa-solid fa-arrow-left"></i> <?=zynkoUiText('Biblioteca')?></button>
   <button type="button" class="primary" id="quickReplyNew"><i class="fa-solid fa-plus"></i> Nueva respuesta</button>
   <button type="submit" class="primary" form="quickReplyForm" id="quickReplySave" hidden><i class="fa-solid fa-floppy-disk"></i> Guardar respuesta</button>
  </div>
 </div>
</div>
<div class="modal-shell" id="inboxMessageInfoModal" aria-hidden="true">
 <div class="modal-card inbox-message-dialog"><div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-circle-info"></i></span><span class="modal-title-copy"><b data-message-ui="infoTitle">Información del mensaje</b><small data-message-ui="infoSubtitle">Estado y detalles del envío</small></span></div><button type="button" class="modal-close" aria-label="<?=htmlspecialchars(zynkoUiText('Cerrar'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-xmark"></i></button></div>
 <div class="inbox-message-dialog-body"><div id="inboxMessageInfoRows" class="inbox-message-info-rows"></div></div><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cerrar')?></button></div></div>
</div>
<div class="modal-shell" id="inboxMessageForwardModal" aria-hidden="true">
 <div class="modal-card inbox-message-dialog"><div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-share"></i></span><span class="modal-title-copy"><b data-message-ui="forwardTitle">Reenviar mensaje</b><small data-message-ui="forwardSubtitle">Selecciona una conversación de destino</small></span></div><button type="button" class="modal-close" aria-label="<?=htmlspecialchars(zynkoUiText('Cerrar'),ENT_QUOTES,'UTF-8')?>"><i class="fa-solid fa-xmark"></i></button></div>
 <div class="inbox-message-dialog-body"><div class="field"><label for="inboxForwardTarget" data-message-ui="target">Conversación de destino</label><select id="inboxForwardTarget" class="select2"></select></div><div id="inboxForwardPreview" class="inbox-forward-preview"></div><small data-message-ui="forwardNote">Se enviará como un mensaje nuevo, sujeto a las reglas del canal.</small></div><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cancelar')?></button><button type="button" class="primary" id="inboxForwardSend" disabled><i class="fa-solid fa-share"></i> <span data-message-ui="forwardTitle">Reenviar mensaje</span></button></div></div>
</div>
<div class="modal-shell" id="messageMediaModal" data-zynko-viewport aria-hidden="true">
 <div class="modal-card message-media-modal-card">
  <div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon"><i class="fa-solid fa-file"></i></span><span class="modal-title-copy"><b>Vista del adjunto</b><small id="messageMediaModalName">Archivo de la conversación</small></span></div><button type="button" class="modal-close"><i class="fa-solid fa-xmark"></i></button></div>
  <div class="message-media-modal-body"><div id="expandedMedia" hidden></div><img id="messageMediaModalImage" alt="Vista ampliada del adjunto" hidden><iframe id="messageMediaModalPdf" title="Vista previa PDF" referrerpolicy="no-referrer" hidden></iframe><div id="messageMediaModalFiles" hidden></div></div>
  <div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cerrar')?></button><a class="primary" id="messageMediaModalDownload" href="#" target="_blank" rel="noopener" download><i class="fa-solid fa-download"></i> <?=zynkoUiText('Descargar')?></a></div>
 </div>
</div>
<div class="modal-shell" id="categoryModal"><div class="modal-card small-modal"><div class="modal-head"><div><b><?=zynkoUiText('Nueva categoría')?></b><small>Disponible para todos los agentes de esta empresa.</small></div><button class="modal-close"><i class="fa-solid fa-xmark"></i></button></div><form id="categoryForm"><input type="hidden" name="action" value="category_add"><div class="field"><label><?=zynkoUiText('Nombre')?></label><input name="category_name" required placeholder="Ej. Cliente potencial"></div></form><div class="modal-actions"><button type="button" class="soft modal-close"><i class="fa-solid fa-xmark"></i> <?=zynkoUiText('Cancelar')?></button><button type="submit" class="primary" form="categoryForm"><i class="fa-solid fa-plus"></i> <?=zynkoUiText('Crear categoría')?></button></div></div></div>
<?php if(!zynkoIsImpersonating()&&(!zynkoCanReadAdministrativeHistory()||!zynkoPlanAllowsModule($inboxPlan,'email'))): ?>
<div class="modal-shell" data-zynko-viewport id="inboxPersonalAlerts" aria-hidden="true">
 <div class="modal-card"><div class="modal-head"><b><?=zynkoUiText('Notificaciones')?></b>
 <button class="modal-close soft" type="button" aria-label="<?=zynkoUiText('Cerrar')?>"><i class="fa-solid fa-xmark"></i></button></div>
 <div class="modal-body"><?php require __DIR__.'/partials/browser-alert-settings.php'; ?></div></div>
</div>
<?php endif; ?>
<?php require __DIR__.'/partials/bottom.php'; ?>
