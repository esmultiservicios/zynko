<?php

require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
require_once __DIR__.'/../app/Support/AdminSession.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));
require_once __DIR__.'/../app/Services/NivoMedia.php';
require_once __DIR__.'/../app/Services/OmniIdentity.php';

header("Content-Security-Policy: frame-ancestors 'self'");
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__.'/../app/Support/ZynkoTransport.php';
require_once __DIR__.'/../app/Support/ZynkoPasswords.php';
require_once __DIR__.'/../app/Support/ZynkoSecrets.php';
require_once __DIR__.'/../app/Support/ZynkoRealtimeTicket.php';
require_once __DIR__.'/../app/Support/ZynkoCredentialMigration.php';
require_once __DIR__ . '/../app/Support/Environment.php';
$root=dirname(__DIR__);
$releaseVersion='2.31.199';
require_once $root.'/app/Support/Language.php';
require_once $root.'/app/Support/SecuritySessions.php';
require_once $root.'/app/Support/LegalDocuments.php';
require_once $root.'/app/Support/AccountAuthentication.php';
require_once $root.'/app/Support/IncidentRoutes.php';
require_once $root.'/app/Support/InfrastructureRoutes.php';
require_once $root.'/app/Support/ActivationWorkflow.php';
require_once $root.'/app/Support/Realtime.php';
require_once $root.'/app/Support/Plan.php';
require_once $root.'/app/Support/EnvManager.php';
require_once $root.'/app/Support/ServerHealth.php';
require_once $root.'/app/Support/AccessPolicy.php';
require_once $root.'/app/Services/OpenAIProviderService.php';
require_once $root.'/app/Services/NivoWebsiteKnowledgeService.php';
require_once $root.'/app/Services/PublicEmailValidationService.php';
require_once $root.'/app/Services/ChannelProviderGateway.php';
require_once $root.'/app/Support/ChannelSchema.php';
require_once $root.'/app/Services/ChannelXOAuth.php';
require_once $root.'/app/Services/ThreadsConnector.php';
require_once $root.'/app/Support/MessageFormat.php';
require_once $root.'/app/Support/ChannelIdentity.php';
require_once $root.'/app/Support/MetaCoexistence.php';
require_once $root.'/app/Services/InboxConversationService.php';
require_once $root.'/app/Services/CampaignDispatcher.php';
require_once $root.'/app/Services/ServiceMonitor.php';
require_once $root.'/app/Services/InboundEmailService.php';
if (!is_file($root.'/storage/installed.lock')) { header('Location: install.php'); exit; }
$initialEnvironment=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
$secureSessionTransport=ZynkoTransport::isHttps($_SERVER,$initialEnvironment);
ini_set('session.use_strict_mode','1');
ini_set('session.cookie_httponly','1');
ini_set('session.cookie_samesite','Lax');
ini_set('session.gc_maxlifetime','3600');
if(!headers_sent()){
  session_set_cookie_params([
    'lifetime'=>0,
    'path'=>'/',
    'secure'=>$secureSessionTransport,
    'httponly'=>true,
    'samesite'=>'Lax',
  ]);
}
session_start();
$page=is_string($_GET['page']??null)?$_GET['page']:'home';
function envConfig(string $path): array { $v=@parse_ini_file($path,false,INI_SCANNER_RAW); if(!is_array($v)) throw new RuntimeException('ZYNKO: configuración externa no disponible o inválida.'); return $v; }
function appDb(): PDO { static $pdo; if($pdo)return $pdo; global $root; $e=envConfig(zynkoEnvFile($root)); $dsn='mysql:host='.($e['DB_HOST']??'127.0.0.1').';port='.($e['DB_PORT']??'3306').';dbname='.($e['DB_DATABASE']??'zynko').';charset=utf8mb4'; $pdo=new PDO($dsn,$e['DB_USERNAME']??'root',$e['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"); return $pdo; }
$loginError='';
function zynkoSystemLog(string $level,string $module,string $message,array $context=[]): void {
  if(!in_array($level,['info','warning','error'],true))$level='info';
  try{$pdo=appDb();$tid=(int)($_SESSION['user']['tenant_id']??mainTenantId());$uid=(int)($_SESSION['user']['id']??0);$redact=function(array $input)use(&$redact):array{foreach($input as $k=>&$v){if(preg_match('/password|secret|token|authorization|api_key|cookie|credential|bearer|qr$|^code$|^pin$/i',(string)$k))$v='[protegido]';elseif(is_array($v))$v=$redact($v);elseif(is_string($v))$v=ZynkoSecrets::redactLogText($v);}unset($v);return $input;};$safe=$redact($context);$pdo->prepare('INSERT INTO system_event_logs(tenant_id,user_id,level,module,message,context_json) VALUES(?,?,?,?,?,?)')->execute([$tid,$uid?:null,$level,mb_substr($module,0,120),mb_substr(ZynkoSecrets::redactLogText($message),0,500),$safe?json_encode($safe,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null]);}catch(Throwable $ignore){}
}
/** A successful password login is a new security event; restoring an existing session is not. */
function zynkoNotifyLogin(array $user,int $sessionId): void {
  global $root;
  try {
    require_once $root.'/app/Services/NotificationService.php';
    $result=(new NotificationService(appDb(),$root))->send((int)$user['tenant_id'],'login',(string)$user['email'],'Nuevo inicio de sesión en ZYNKO','Hola '.$user['name'].'. Se inició sesión en tu cuenta el '.date('d/m/Y H:i').' desde IP '.($_SERVER['REMOTE_ADDR']??'no disponible').'. Si fuiste tú, no necesitas realizar ninguna acción. Si no reconoces el acceso, cambia tu contraseña y contacta a soporte.',['user_id'=>(int)$user['id'],'session_id'=>$sessionId,'dedupe_key'=>'login:'.$user['id'].':'.$sessionId]);
    zynkoSystemLog(!empty($result['success'])?'info':(!empty($result['skipped'])?'warning':'error'),'email_security',!empty($result['success'])?'Aviso de inicio de sesión aceptado por el proveedor.':('Aviso de inicio de sesión no enviado: '.($result['message']??'Error de envío.')),['event'=>'login','session_id'=>$sessionId]);
  } catch(Throwable $e) {
    zynkoSystemLog('error','email_security','No se pudo procesar el aviso de inicio de sesión. Revise la configuración de correo.',['event'=>'login','session_id'=>$sessionId]);
    error_log('ZYNKO: error al procesar el correo de inicio de sesión.');
  }
}
function zynkoNotifyPasswordChanged(int $userId): void {
  global $root;
  try {
    $pdo=appDb();$q=$pdo->prepare('SELECT u.email,tu.tenant_id FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE u.id=? ORDER BY tu.is_owner DESC,tu.tenant_id LIMIT 1');$q->execute([$userId]);$u=$q->fetch();if(!$u)return;
    require_once $root.'/app/Services/NotificationService.php';
    $result=(new NotificationService($pdo,$root))->sendPasswordChanged((int)$u['tenant_id'],(string)$u['email']);
    if(empty($result['success']))error_log('ZYNKO: aviso de contraseña actualizada no aceptado; consulte el historial de correo.');
  }catch(Throwable $e){error_log('ZYNKO: error al procesar aviso de contraseña actualizada.');}
}
function jsonOut(bool $ok,string $message,array $data=[]): never {
  if($_SERVER['REQUEST_METHOD']==='POST' && isset($_SESSION['user']) && !in_array($_POST['action']??'',['inbox_composer_draft','inbox_view_catalog'],true)){try{
    $action=(string)($_POST['action']??'');
    $auditData=$action==='message_send'?array_intersect_key($data,['message_id'=>true]):$data;
    $auditMessage=$action==='message_send'?($ok?'Envío registrado.':'El envío requiere revisión.'):$message;
    if($ok&&$action!=='inbox_media_ai')zynkoNotifyAdministrativeAction($action,$auditMessage,$auditData);
    if($action==='integration_connection_change'){
      $operation=(string)($_POST['operation']??'');
      $allowed=['catalog','save','test','enable','disable','revoke','delete','nivo_policy','nivo_revoke'];
      $product=(string)($_POST['product_code']??'');
      zynkoSystemLog($ok&&in_array($data['status']??'up',['up','pending'],true)?'info':'warning','integration_connection','Integration connection operation',[
        'operation'=>in_array($operation,$allowed,true)?$operation:'unknown',
        'connection_id'=>$ok?(int)($data['id']??0):0,
        'product'=>in_array($product,['external','izzy_enterprise','izzy_pos','cami','cami_lab'],true)?$product:'',
        'result'=>$ok?($data['status']??'recorded'):'rejected',
        'stage'=>$data['stage']??null,'http_status'=>$data['http_status']??null,
      ]);
    }else{
      $context=['action'=>preg_match('/^[a-z0-9_]{1,64}$/D',$action)?$action:'unknown'];
      foreach(['id','tenant_id','user_id','conversation_id','message_id','channel_id','installation_id'] as $field){
        $id=filter_var($data[$field]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id!==false)$context[$field]=$id;
      }
      zynkoSystemLog($ok?'info':'warning','admin_action',$ok?'Operación completada.':'Operación rechazada.',$context);
    }
  }catch(Throwable $e){}}
  header('Cache-Control: no-store'); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>$ok,'message'=>zynkoUiText($message),'data'=>$data],JSON_UNESCAPED_UNICODE); exit;
}
function uuid4(): string { $d=random_bytes(16);$d[6]=chr((ord($d[6])&0x0f)|0x40);$d[8]=chr((ord($d[8])&0x3f)|0x80);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4)); }
function encryptSecret(string $plain,string $purpose='system'): ?string {
  if($plain==='')return null;
  return ZynkoSecrets::seal($plain,envConfig(zynkoEnvFile(dirname(__DIR__))),$purpose);
}
function zynkoLegalPlainToHtml(string $text): string {
  $text=trim($text);if($text==='')return '';
  $out='';foreach(preg_split('/\R{2,}/u',$text)?:[] as $block){$block=trim($block);if($block==='')continue;$lines=preg_split('/\R/u',$block)?:[];$first=trim((string)array_shift($lines));$rest=trim(implode("\n",$lines));if(preg_match('/^([0-9]+[.)]|[A-ZÁÉÍÓÚÑ][.)])\s+(.+)$/u',$first)){$out.='<h3>'.htmlspecialchars($first,ENT_QUOTES,'UTF-8').'</h3>';if($rest!=='')$out.='<p>'.nl2br(htmlspecialchars($rest,ENT_QUOTES,'UTF-8')).'</p>';}else{$whole=trim($first.($rest!==''?"\n".$rest:''));if($whole!=='')$out.='<p>'.nl2br(htmlspecialchars($whole,ENT_QUOTES,'UTF-8')).'</p>';}}
  return $out;
}
function zynkoSanitizeLegalHtml(string $html): string {
  $html=trim($html);if($html==='')return '';
  if($html===strip_tags($html))return zynkoLegalPlainToHtml($html);
  if(!class_exists('DOMDocument')){
    // Sin DOM, evita aceptar HTML potencialmente ambiguo; conserva el texto de forma segura.
    $plain=preg_replace('#</?(?:p|div|h[1-6]|li|ul|ol|blockquote|br|hr)\b[^>]*>#i',"\n",$html)??$html;
    return zynkoLegalPlainToHtml(html_entity_decode(strip_tags($plain),ENT_QUOTES|ENT_HTML5,'UTF-8'));
  }
  $allowed=['p','br','strong','b','em','i','u','h2','h3','h4','ul','ol','li','blockquote','a','hr'];
  $dom=new DOMDocument('1.0','UTF-8');$prev=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="utf-8" ?><div id="zynko-legal-root">'.$html.'</div>',LIBXML_HTML_NOIMPLIED|LIBXML_HTML_NODEFDTD);libxml_clear_errors();libxml_use_internal_errors($prev);
  $rootNode=$dom->getElementById('zynko-legal-root');if(!$rootNode)return '';
  $walk=function($node) use (&$walk,$allowed){foreach(iterator_to_array($node->childNodes) as $child){if($child->nodeType===XML_ELEMENT_NODE){$tag=strtolower($child->nodeName);if(!in_array($tag,$allowed,true)){if(in_array($tag,['script','style','iframe','object','embed','svg','math','template'],true)){$child->parentNode->removeChild($child);continue;}$walk($child);$frag=$child->ownerDocument->createDocumentFragment();while($child->firstChild)$frag->appendChild($child->firstChild);$child->parentNode->replaceChild($frag,$child);continue;}if($child->hasAttributes()){foreach(iterator_to_array($child->attributes) as $attr){$name=strtolower($attr->name);$value=trim($attr->value);$keep=false;if($tag==='a'&&$name==='href'&&preg_match('#^(https?://|mailto:|tel:|/)#i',$value))$keep=true;if($name==='style'&&preg_match('/^text-align\s*:\s*(left|center|right|justify)\s*;?$/i',$value))$keep=true;if(!$keep)$child->removeAttribute($attr->name);}if($tag==='a'&&$child->hasAttribute('href')){$child->setAttribute('target','_blank');$child->setAttribute('rel','noopener noreferrer');}}$walk($child);}}};$walk($rootNode);
  $out='';foreach($rootNode->childNodes as $child)$out.=$dom->saveHTML($child);return trim($out);
}
function zynkoLegalContentToHtml(string $content): string { return zynkoSanitizeLegalHtml($content); }

function mainTenantId(bool $allowFallback=true): int {
    try{
        $pdo=appDb();
        return $allowFallback?zynkoPlatformTenantId($pdo):zynkoNamedPlatformTenantId($pdo);
    }catch(Throwable $e){return 0;}
}
function zynkoNormalizeWebchatDomain(string $domain): string {
    $domain=strtolower(trim($domain));
    $domain=preg_replace('#^https?://#','',$domain);
    $domain=preg_replace('#/.*$#','',$domain);
    $domain=preg_replace('/:\\d+$/','',$domain);
    return preg_replace('/^www\\./','',$domain);
}
function zynkoCanonicalWebchatHost(): string {
    global $root;
    $host='';
    try{
        $q=appDb()->prepare("SELECT setting_value FROM system_settings WHERE setting_key='seo_site_url' LIMIT 1");
        $q->execute();
        $configured=trim((string)($q->fetchColumn()?:''));
        if($configured!=='')$host=(string)(parse_url($configured,PHP_URL_HOST)?:'');
    }catch(Throwable $e){}
    if($host===''){
        $env=envConfig(zynkoEnvFile($root));
        $configured=trim((string)($env['APP_URL']??''));
        if($configured!=='')$host=(string)(parse_url($configured,PHP_URL_HOST)?:'');
    }
    return zynkoNormalizeWebchatDomain($host);
}
function zynkoEnsureOfficialWebchatInstallation(PDO $pdo,int $tenantId,int $widgetId): array {
    if($tenantId!==mainTenantId()||$widgetId<=0)return ['id'=>0,'domain'=>'','installation_key'=>''];
    $canonicalHost=zynkoCanonicalWebchatHost();
    if($canonicalHost==='')return ['id'=>0,'domain'=>'','installation_key'=>''];

    $q=$pdo->prepare("SELECT * FROM webchat_installations WHERE tenant_id=? AND widget_id=? AND application_code='web' ORDER BY id ASC");
    $q->execute([$tenantId,$widgetId]);
    $rows=$q->fetchAll();

    $keeper=null;
    foreach($rows as $row){
        if(zynkoNormalizeWebchatDomain((string)($row['domain']??''))===$canonicalHost){$keeper=$row;break;}
    }
    if(!$keeper){
        foreach($rows as $row){
            if(empty($row['created_by'])){$keeper=$row;break;}
        }
    }

    if($keeper){
        $keeperId=(int)$keeper['id'];
        $key=trim((string)($keeper['installation_key']??''));
        if($key==='')$key=bin2hex(random_bytes(20));
        $label=trim((string)($keeper['label']??''));
        if($label==='')$label='Sitio principal ZYNKO';
        $pdo->prepare('UPDATE webchat_installations SET installation_key=?,domain=?,label=?,enabled=1,created_by=NULL WHERE id=? AND tenant_id=?')->execute([$key,$canonicalHost,$label,$keeperId,$tenantId]);
    }else{
        $key=bin2hex(random_bytes(20));
        $pdo->prepare("INSERT INTO webchat_installations(tenant_id,widget_id,installation_key,domain,label,enabled,created_by) VALUES(?,?,?,?,'Sitio principal ZYNKO',1,NULL)")->execute([$tenantId,$widgetId,$key,$canonicalHost]);
        $keeperId=(int)$pdo->lastInsertId();
        $label='Sitio principal ZYNKO';
    }

    // Limpia instalaciones automáticas heredadas creadas por hosts/alias anteriores.
    // Los sitios autorizados manualmente (IZZY, ES MULTISERVICIOS, clientes, etc.) conservan created_by y nunca se tocan aquí.
    $cleanup=$pdo->prepare("DELETE FROM webchat_installations WHERE tenant_id=? AND widget_id=? AND application_code='web' AND id<>? AND created_by IS NULL");
    $cleanup->execute([$tenantId,$widgetId,$keeperId]);

    // Evita también duplicados manuales accidentales del mismo dominio oficial.
    $dupes=$pdo->prepare("SELECT id,domain FROM webchat_installations WHERE tenant_id=? AND widget_id=? AND application_code='web' AND id<>?");
    $dupes->execute([$tenantId,$widgetId,$keeperId]);
    foreach($dupes->fetchAll() as $row){
        if(zynkoNormalizeWebchatDomain((string)$row['domain'])===$canonicalHost){
            $pdo->prepare('DELETE FROM webchat_installations WHERE id=? AND tenant_id=?')->execute([(int)$row['id'],$tenantId]);
        }
    }

    return ['id'=>$keeperId,'domain'=>$canonicalHost,'installation_key'=>$key,'label'=>$label];
}

function zynkoProvisionPlatformWebchat(PDO $pdo,int $platformTid): void {
    if ($platformTid < 1 || zynkoCanonicalWebchatHost() === '') return;
    $pdo->beginTransaction();
    try {
        $owner=$pdo->prepare('SELECT name FROM tenants WHERE id=? FOR UPDATE');
        $owner->execute([$platformTid]);
        if ($owner->fetchColumn()===false) throw new RuntimeException('Empresa no disponible.');
        $q=$pdo->prepare('SELECT * FROM webchat_widgets WHERE tenant_id=? ORDER BY enabled DESC,id ASC LIMIT 1');
        $q->execute([$platformTid]);
        $publicNivoWidget=$q->fetch();
        if (!$publicNivoWidget) {
            $query=$pdo->prepare("SELECT id FROM channels WHERE tenant_id=? AND type='webchat' ORDER BY id LIMIT 1");
            $query->execute([$platformTid]);
            $channelId=(int)$query->fetchColumn();
            if (!$channelId) {
                $pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,display_address,status,settings_json)
                    VALUES(?,?,'webchat','NIVO Web Chat','NIVO Web Chat','connected','{}')")->execute([$platformTid,uuid4()]);
                $channelId=(int)$pdo->lastInsertId();
            }
            $displayName=$pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='public_parent_name' LIMIT 1")->fetchColumn();
            $label=trim((string)$displayName) ?: 'ES MULTISERVICIOS';
            $pdo->prepare("INSERT INTO webchat_widgets(tenant_id,channel_id,name,public_key,enabled,position,display_mode,offset_x,offset_y,accent_color,launcher_label,sound_enabled,welcome_title,assistant_subtitle,welcome_message,ask_name,ask_email,profile_required,privacy_enabled,privacy_text,privacy_url,allow_multiple_domains,created_by)
                VALUES(?,?,'NIVO Web Chat',?,1,'bottom-right','launcher',24,24,'#0F766E','**NIVO Web Chat** · ¿Necesitas ayuda?',1,'¡Hola! Soy NIVO',?,'¿En qué puedo ayudarte hoy?',1,0,0,0,'','',1,NULL)")
                ->execute([$platformTid,$channelId,bin2hex(random_bytes(20)),'Asistente virtual de '.$label]);
            $publicNivoWidget=['id'=>(int)$pdo->lastInsertId(),'enabled'=>1];
        }
        if (!empty($publicNivoWidget['enabled'])) {
            $site=$pdo->prepare("SELECT 1 FROM webchat_installations WHERE tenant_id=? AND widget_id=? AND domain=? AND application_code='web' LIMIT 1");
            $site->execute([$platformTid,$publicNivoWidget['id'],zynkoCanonicalWebchatHost()]);
            if (!$site->fetchColumn()) zynkoEnsureOfficialWebchatInstallation($pdo,$platformTid,(int)$publicNivoWidget['id']);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function zynkoRunServiceCommand(string $command): array {
    $disabled=array_filter(array_map('trim',explode(',',strtolower((string)ini_get('disable_functions')))));
    $isAllowed=static fn(string $fn): bool => function_exists($fn) && !in_array(strtolower($fn),$disabled,true);
    $output='';$code=1;$backend='';
    if($isAllowed('exec')){
        $lines=[];@exec($command.' 2>&1',$lines,$code);$output=implode("\n",$lines);$backend='exec';
    } elseif($isAllowed('proc_open')){
        $desc=[1=>['pipe','w'],2=>['pipe','w']];$pipes=[];$proc=@proc_open($command,$desc,$pipes);
        if(is_resource($proc)){ $output=(string)stream_get_contents($pipes[1]).(string)stream_get_contents($pipes[2]);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);$code=proc_close($proc);$backend='proc_open';}
    } elseif($isAllowed('shell_exec')){
        $token='__ZYNKO_EXIT__';$raw=(string)@shell_exec($command.' 2>&1; printf "\n'.$token.'%s" "$?"');$backend='shell_exec';
        if(preg_match('/\n'.$token.'(\d+)\s*$/',$raw,$m)){$code=(int)$m[1];$output=preg_replace('/\n'.$token.'\d+\s*$/','',$raw)??$raw;}else{$output=$raw;$code=$raw!==''?0:1;}
    } elseif($isAllowed('system')){
        ob_start();@system($command.' 2>&1',$code);$output=(string)ob_get_clean();$backend='system';
    } elseif($isAllowed('passthru')){
        ob_start();@passthru($command.' 2>&1',$code);$output=(string)ob_get_clean();$backend='passthru';
    } elseif($isAllowed('popen')){
        $h=@popen($command.' 2>&1','r');if(is_resource($h)){while(!feof($h))$output.=fgets($h);$status=pclose($h);$code=is_int($status)?$status:1;$backend='popen';}
    }
    return ['available'=>$backend!=='','backend'=>$backend,'code'=>(int)$code,'output'=>trim($output)];
}
function isPlatformOwner(): bool { return isset($_SESSION['user']) && (int)$_SESSION['user']['tenant_id']===mainTenantId() && in_array($_SESSION['user']['role']??'', ['owner','admin'],true); }
function zynkoCanReadAdministrativeHistory(): bool {
    return in_array($_SESSION['user']['role']??'', ['owner','admin'],true) && !zynkoIsImpersonating();
}
function isMainOwnerOnly(): bool { return isset($_SESSION['user']) && (int)($_SESSION['user']['tenant_id']??0)===mainTenantId() && (string)($_SESSION['user']['role']??'')==='owner'; }
function zynkoCanLinkExistingWhatsApp(PDO $pdo,array $user): bool {
    $tenantId=(int)($user['tenant_id']??0);
    if($tenantId<=0||!empty($_SESSION['zynko_platform_context'])||($user['role']??'')!=='owner'||$tenantId!==mainTenantId(false))return false;
    $q=$pdo->prepare("SELECT 1 FROM tenant_users tu JOIN tenants t ON t.id=tu.tenant_id JOIN users u ON u.id=tu.user_id
        WHERE tu.tenant_id=? AND tu.user_id=? AND tu.role_code='owner' AND tu.is_owner=1 AND t.status NOT IN ('closed','suspended') AND u.status='active'");
    $q->execute([$tenantId,(int)($user['id']??0)]);
    return (bool)$q->fetchColumn();
}
function zynkoShowcaseDefaults(): array {
  $meta=[
    ['Dashboard','Resumen operativo','Indicadores, actividad y accesos rápidos de ZYNKO.'],
    ['Dashboard','Actividad y canales','Seguimiento visual de actividad y estado de canales.'],
    ['Dashboard','Analítica pública','Visitas y comportamiento del sitio público desde el panel.'],
    ['Bandeja','Atención omnicanal','Conversaciones, mensajes y contexto del cliente en una sola vista.'],
    ['Canales','Catálogo de canales','Canales disponibles y estado de conexión dentro de ZYNKO.'],
    ['Canales','Conectores disponibles','Configuración ordenada de conectores y servicios externos.'],
    ['NIVO Web Chat','Configuración del widget','Personalización, instalación y vista previa del canal web.'],
    ['NIVO Web Chat','Experiencia publicada','Configuración de experiencia y presentación del widget.'],
    ['NIVO Web Chat','Sitios autorizados','Administración de dominios y sitios autorizados para NIVO.'],
    ['NIVO Web Chat','Opciones del widget','Preferencias operativas y visuales del canal web.'],
    ['NIVO Web Chat','Políticas de atención','Reglas de experiencia, privacidad y comportamiento del widget.'],
    ['NIVO Web Chat','Instalaciones autorizadas','Control de instalaciones y dominios vinculados.'],
    ['NIVO Web Chat','Código de instalación','Código administrable para publicar NIVO Web Chat.'],
    ['NIVO Web Chat','Sitios y claves','Gestión segura de sitios, códigos y autorizaciones.'],
    ['Usuarios','Directorio','Usuarios, roles, estado y accesos del equipo.'],
    ['Usuarios','Roles y equipos','Organización de usuarios por responsabilidad y perfil.'],
    ['Empresas','Directorio de empresas','Administración centralizada de empresas dentro de ZYNKO.'],
    ['NIVO IA','Configuración general','Comportamiento y reglas principales del asistente NIVO.'],
    ['NIVO IA','Conocimiento','Fuentes y conocimiento que utiliza NIVO para responder.'],
    ['NIVO IA','Aprendizaje supervisado','Revisión y aprobación del aprendizaje de NIVO.'],
    ['NIVO IA','Políticas omnicanal','Reglas de NIVO para distintos canales y escenarios.'],
    ['NIVO IA','Transferencia humana','Escalamiento controlado de conversaciones hacia agentes.'],
    ['Automatizaciones','Flujos automáticos','Reglas y acciones automatizadas para la operación.'],
    ['Automatizaciones','Configuración de flujo','Diseño y mantenimiento de automatizaciones.'],
    ['Integraciones','API e integraciones','Conexión de ZYNKO con sistemas y servicios externos.'],
    ['Integraciones','Webhooks','Administración de eventos y endpoints externos.'],
    ['Integraciones','Claves API','Credenciales administrables con protección de información sensible.'],
    ['Suscripción','Planes y límites','Planes, beneficios, límites y disponibilidad comercial.'],
    ['Correo','Proveedor de correo','Configuración de SMTP y Microsoft Graph.'],
    ['Correo','Notificaciones','Reglas de envío y pruebas de correo.'],
    ['Configuración','Empresa y marca','Identidad, marca y preferencias generales de la plataforma.'],
    ['Configuración','Sitio público','Redes sociales, WhatsApp y configuración pública.'],
    ['Configuración','SEO y posicionamiento','Metadatos, URL canónica, robots y sitemap.'],
    ['Configuración','Salud del sistema','Diagnóstico del entorno y servicios de ZYNKO.'],
    ['Configuración','Tiempo real','Estado del servicio WebSocket y comunicación en tiempo real.'],
    ['Configuración','Servidor','Parámetros técnicos administrables del entorno.'],
    ['Configuración','Seguridad','Controles y verificaciones de seguridad del sistema.'],
    ['Configuración','Preferencias','Ajustes de experiencia y comportamiento del panel.'],
    ['Inicio guiado','Puesta en marcha','Pasos de configuración para iniciar correctamente con ZYNKO.'],
    ['Documentación','Versiones y cambios','Documentación técnica y registro de versiones de ZYNKO.'],
    ['Documentación','API pública','Referencia para integrar sistemas externos con ZYNKO.'],
    ['Documentación','Guías operativas','Información práctica para configurar y operar la plataforma.'],
    ['NIVO Web Chat','Vista móvil','Experiencia responsive de NIVO Web Chat en dispositivos móviles.'],
    ['Logs','Logs y diagnóstico','Eventos administrativos y técnicos centralizados para observabilidad.'],
    ['Encuestas','Encuestas y satisfacción','Calificación, utilidad de NIVO y resultado de la atención.']
  ];
  $out=[]; foreach($meta as $i=>$m){$n=$i+1;$out[]=['key'=>'shot-'.str_pad((string)$n,2,'0',STR_PAD_LEFT),'src'=>'assets/img/showcase/gallery/shot-'.str_pad((string)$n,2,'0',STR_PAD_LEFT).'.jpg','section'=>$m[0],'title'=>$m[1],'caption'=>$m[2]];} return $out;
}
function zynkoLoadPublicShowcase(): array {
  global $root; $items=zynkoShowcaseDefaults();$path=$root.'/storage/public-showcase.json';$saved=[];
  if(is_file($path)){$raw=@file_get_contents($path);$tmp=json_decode((string)$raw,true);if(is_array($tmp))$saved=$tmp;}
  foreach($items as &$item){$k=$item['key'];if(isset($saved[$k])&&is_array($saved[$k])){$o=$saved[$k];foreach(['src','section','title','caption'] as $f){if(isset($o[$f])&&is_string($o[$f])&&trim($o[$f])!=='')$item[$f]=trim($o[$f]);}}} unset($item); return $items;
}
function zynkoSavePublicShowcaseOverrides(array $data): void {
  global $root;$path=$root.'/storage/public-showcase.json';$json=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if($json===false||@file_put_contents($path,$json,LOCK_EX)===false)throw new RuntimeException('No se pudo guardar la configuración del showcase. Verifica permisos de storage.');
}

function zynkoIsImpersonating(): bool { return !empty($_SESSION['zynko_platform_context']['user']) && is_array($_SESSION['zynko_platform_context']['user']); }
function zynkoPlatformAudit(PDO $pdo,string $action,?int $tenantId=null,?int $userId=null,array $details=[]): void { try{$pdo->prepare('INSERT INTO platform_admin_audit(admin_user_id,tenant_id,target_user_id,action,details_json,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())')->execute([(int)($_SESSION['zynko_platform_context']['user']['id']??$_SESSION['user']['id']??0),$tenantId,$userId,$action,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),mb_substr((string)($_SERVER['REMOTE_ADDR']??''),0,64)]);}catch(Throwable $e){} }
function zynkoUniqueTenantSlug(PDO $pdo,string $name): string { $v=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name)?:$name;$base=strtolower($v);$base=trim((string)preg_replace('/[^a-z0-9]+/','-',$base),'-');if($base==='')$base='empresa';$base=mb_substr($base,0,95);$slug=$base;$q=$pdo->prepare('SELECT 1 FROM tenants WHERE slug=? LIMIT 1');for($i=0;$i<20;$i++){ $q->execute([$slug]);if(!$q->fetchColumn())return $slug;$slug=$base.'-'.substr(bin2hex(random_bytes(3)),0,6);}return $base.'-'.time(); }
function zynkoPlatformAdminEmail(PDO $pdo): string { try{$tid=mainTenantId();$q=$pdo->prepare("SELECT u.email FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND u.status='active' ORDER BY tu.is_owner DESC,FIELD(tu.role_code,'owner','admin','supervisor','agent'),u.id LIMIT 1");$q->execute([$tid]);$v=trim((string)($q->fetchColumn()?:''));return filter_var($v,FILTER_VALIDATE_EMAIL)?$v:'';}catch(Throwable $e){return '';}}
function zynkoTenantOwner(PDO $pdo,int $tenantId): array { try{$q=$pdo->prepare("SELECT u.id,u.name,u.email,t.name company FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id WHERE tu.tenant_id=? AND u.status='active' ORDER BY tu.is_owner DESC,FIELD(tu.role_code,'owner','admin','supervisor','agent'),u.id LIMIT 1");$q->execute([$tenantId]);return $q->fetch()?:[];}catch(Throwable $e){return [];}}
function zynkoNotifyAdministrativeAction(string $action,string $resultMessage,array $data=[]): void {
  /*
   * Central transactional audit mail for material configuration/account changes.
   * Deliberately excludes high-frequency operational activity (chat messages,
   * assignments, notes, searches, preferences and read-only/test actions) to
   * keep notifications useful instead of turning them into spam.
   */
  $catalog=[
    'company_create'=>['Empresa creada','Se creó una nueva empresa y su acceso principal en ZYNKO.','companies'],
    'company_update'=>['Empresa actualizada','Se actualizaron los datos o el estado de la empresa.','companies'],
    'company_user_manage'=>['Acceso de usuario actualizado','Se modificó el rol o estado de un usuario de la empresa.','users'],
    'company_user_temp_password'=>['Enlace de restablecimiento enviado','Se solicitó un enlace para el usuario. Las sesiones previas se cierran cuando cambia la contraseña.','users'],
    'company_impersonate'=>['Modo asistencia iniciado','El administrador principal inició una sesión de asistencia sobre la empresa.','companies'],
    'tenant_ai_save'=>['Configuración de NIVO IA actualizada','Se actualizaron las preferencias de NIVO IA de la empresa.','chatbot'],
    'api_key_create'=>['Clave API creada','Se creó una nueva credencial API para integraciones externas. La clave secreta no se incluye en este correo.','integrations'],
    'api_key_revoke'=>['Clave API revocada','Se revocó una credencial API de la empresa.','integrations'],
    'api_key_policy_save'=>['Permisos de API actualizados','Se modificaron los permisos o restricciones de una clave API.','integrations'],
    'channel_disconnect'=>['Canal desactivado','Se desactivó una conexión de la empresa.','channels'],
    'channel_qr_unlink'=>['WhatsApp desvinculado','Se desconectó una sesión de WhatsApp vinculada por QR.','channels'],
    'channel_cloud_register'=>['Registro de canal confirmado','Meta confirmó el registro del número Cloud. La disponibilidad del canal se valida por separado.','channels'],
    'channel_template_create'=>['Solicitud de plantilla creada','Se solicitó una plantilla de WhatsApp a Meta.','channels'],
    'channel_template_update'=>['Solicitud de plantilla actualizada','Se solicitó un cambio de plantilla a Meta.','channels'],
    'channel_template_delete'=>['Plantilla eliminada','Meta confirmó la eliminación de una plantilla.','channels'],
    'channel_connected_event'=>['Canal conectado','Se completó una validación y el canal quedó conectado.','channels'],
    'automation_flow_save'=>['Automatización creada','Se guardó una automatización de la empresa.','automations'],
    'automation_flow_status'=>['Estado de automatización actualizado','Se cambió el estado de una automatización.','automations'],
    'automation_flow_delete'=>['Automatización eliminada','Se eliminó una automatización.','automations'],
    'social_rule_save'=>['Regla social creada','Se registró una automatización social.','automations'],
    'social_rule_status'=>['Estado de regla social actualizado','Se modificó el estado de una automatización social.','automations'],
    'social_rule_delete'=>['Regla social eliminada','Se eliminó una automatización social.','automations'],
    'campaign_save'=>['Campaña registrada','Se guardó una campaña. Su envío todavía depende de la programación y el despacho.','automations'],
    'campaign_delete'=>['Campaña eliminada','Se eliminó una campaña de la empresa.','automations'],
    'env_save'=>['Configuración técnica actualizada','Se actualizó una variable de configuración. No se muestran los valores ni secretos.','settings'],
    'env_full_save'=>['Configuración técnica actualizada','Se actualizó la configuración del entorno. No se muestran los valores ni secretos.','settings'],
    'meta_platform_save'=>['Configuración Meta actualizada','Se guardó la configuración de integración de Meta.','settings'],
    'ai_provider_save'=>['Proveedor IA actualizado','Se modificó la configuración del proveedor de inteligencia artificial.','settings'],
    'service_monitor_save'=>['Monitor actualizado','Se cambiaron las preferencias del monitor de servicios.','settings'],
    'legal_terms_save'=>['Documento legal actualizado','Se guardó una modificación en los documentos legales.','settings'],
    'email_activate'=>['Proveedor de correo activado','Se activó un proveedor de correo.','email'],
    'email_delete'=>['Proveedor de correo retirado','Se retiró un proveedor del catálogo.','email'],
    'email_save'=>['Configuración de correo actualizada','Se guardó la configuración del proveedor de correo.','email'],
    'notification_settings_save'=>['Preferencias de notificación actualizadas','Se cambiaron las preferencias de avisos automáticos.','email'],
    'email_inbound_save'=>['Recepción de correo actualizada','Se guardó la configuración de recepción de correo.','email'],

    'integration_save'=>['Integración creada','Se registró una nueva integración/webhook. El secreto de firma no se incluye en este correo.','integrations'],
    'settings_save'=>['Configuración de empresa actualizada','Se actualizaron datos, marca o preferencias generales de la empresa.','settings'],
    'webchat_widget_save'=>['NIVO Web Chat actualizado','Se modificó la configuración del widget NIVO Web Chat.','channels'],
    'webchat_installation_add'=>['Sitio NIVO autorizado','Se autorizó un nuevo dominio para utilizar NIVO Web Chat.','channels'],
    'webchat_installation_update'=>['Sitio NIVO actualizado','Se actualizaron los datos de un dominio autorizado para NIVO Web Chat.','channels'],
    'webchat_installation_toggle'=>['Estado de sitio NIVO actualizado','Se cambió el estado de una instalación autorizada de NIVO Web Chat.','channels'],
    'webchat_installation_delete'=>['Sitio NIVO desautorizado','Se eliminó la autorización de un dominio para NIVO Web Chat.','channels'],
    'bot_save'=>['NIVO actualizado','Se modificó la configuración principal del asistente NIVO.','chatbot'],
    'nivo_rule_add'=>['Regla de NIVO creada','Se agregó una nueva regla de automatización/conocimiento para NIVO.','chatbot'],
    'nivo_rule_update'=>['Regla de NIVO actualizada','Se modificó una regla de NIVO.','chatbot'],
    'nivo_rule_delete'=>['Regla de NIVO eliminada','Se eliminó una regla de NIVO.','chatbot'],
    'nivo_solution_add'=>['Solución de NIVO creada','Se agregó una solución al catálogo de conocimiento de NIVO.','chatbot'],
    'nivo_module_add'=>['Módulo de NIVO creado','Se agregó un módulo a una solución de NIVO.','chatbot'],
    'knowledge_approve'=>['Conocimiento de NIVO publicado','Se aprobó y publicó una fuente de conocimiento para NIVO.','chatbot'],
    'knowledge_file_add'=>['Archivo de conocimiento agregado','Se importó una nueva fuente de conocimiento para NIVO.','chatbot'],
    'knowledge_delete'=>['Conocimiento de NIVO eliminado','Se eliminó una fuente de conocimiento de NIVO.','chatbot'],
    'knowledge_add'=>['Conocimiento de NIVO agregado','Se agregó y publicó una nueva fuente de conocimiento.','chatbot'],
    'knowledge_site_add'=>['Fuente web de NIVO creada','Se autorizó un nuevo sitio web como fuente de conocimiento para NIVO.','chatbot'],
    'knowledge_site_update'=>['Fuente web de NIVO actualizada','Se modificó la configuración de una fuente web de conocimiento.','chatbot'],
    'knowledge_site_sync'=>['Fuente web de NIVO sincronizada','NIVO volvió a leer el contenido público autorizado de una fuente web.','chatbot'],
    'knowledge_site_delete'=>['Fuente web de NIVO eliminada','Se eliminó un sitio web como fuente de conocimiento de NIVO.','chatbot'],
  ];
  if(!isset($catalog[$action]))return;
  if(in_array($action,['env_save','meta_platform_save'],true)&&empty($data['changed']))return;
  $pdo=appDb();$platformTid=mainTenantId();if($platformTid<=0)return;
  [$title,$description,$page]=$catalog[$action];
  $targetTid=(int)($_SESSION['user']['tenant_id']??0);
  if($action==='company_create'&&isPlatformOwner())$targetTid=(int)($data['tenant_id']??0);
  elseif(in_array($action,['company_update','company_user_manage','company_user_temp_password'],true)&&isPlatformOwner())$targetTid=(int)($_POST['tenant_id']??0);
  elseif($action==='company_impersonate'&&zynkoIsImpersonating())$targetTid=(int)($_SESSION['zynko_platform_context']['target_tenant_id']??$targetTid);
  if($targetTid<=0)$targetTid=(int)($_SESSION['user']['tenant_id']??0);
  $owner=$targetTid>0?zynkoTenantOwner($pdo,$targetTid):[];
  $company=(string)($owner['company']??($_SESSION['user']['company']??'Empresa'));
  $actor=(string)($_SESSION['user']['name']??'Usuario autorizado');
  $detail=$description."\n\nResultado: ".$resultMessage."\nEmpresa: ".$company."\nRealizado por: ".$actor."\nFecha: ".date('d/m/Y H:i');
  require_once $GLOBALS['root'].'/app/Services/NotificationService.php';$ns=new NotificationService($pdo,$GLOBALS['root']);
  $recipients=[];
  $customerMail=trim((string)($owner['email']??''));$customerAlreadyHandled=in_array($action,['channel_save'],true);if(!$customerAlreadyHandled&&filter_var($customerMail,FILTER_VALIDATE_EMAIL))$recipients[$customerMail]='customer';
  $adminMail=zynkoPlatformAdminEmail($pdo);if(filter_var($adminMail,FILTER_VALIDATE_EMAIL))$recipients[$adminMail]=isset($recipients[$adminMail])?'both':'admin';
  if(in_array($action,['company_user_manage','company_user_temp_password'],true)&&isPlatformOwner()){
    $uid=(int)($_POST['user_id']??0);$q=$pdo->prepare('SELECT u.email FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE u.id=? AND tu.tenant_id=? LIMIT 1');$q->execute([$uid,$targetTid]);$affected=trim((string)($q->fetchColumn()?:''));
    if(filter_var($affected,FILTER_VALIDATE_EMAIL)){
      foreach(array_keys($recipients) as $existing)if(strcasecmp($existing,$affected)===0)unset($recipients[$existing]);
      $recipients[$affected]='affected_user';
    }
  }
  foreach($recipients as $to=>$kind){
    $subjectTitle=$kind==='admin'?'Control ZYNKO · '.$title:$title;
    $meta=['action'=>$action,'tenant_id'=>$targetTid,'audience'=>$kind,'page'=>$page];
    try {
      $result=$kind==='affected_user'?$ns->sendUserLifecycle($platformTid,$to,$subjectTitle,$description.' Si no reconoces esta acción, contacta de inmediato con soporte.',$meta):$ns->sendAdministrativeEvent($platformTid,$to,$subjectTitle,$detail,$meta+['event'=>'admin_action']);
      if(empty($result['success']))zynkoSystemLog('warning','email_notifications','Aviso administrativo no enviado: '.($result['message']??'Error de envío.'),['action'=>$action,'audience'=>$kind]);
    }catch(Throwable $e){zynkoSystemLog('error','email_notifications','No se pudo procesar un aviso administrativo.',['action'=>$action,'audience'=>$kind]);}
  }
}

function zynkoSubscriptionStatusLabel(string $status): string { return ['active'=>'Activo','grace'=>'Período de gracia','suspended'=>'Suspendido','cancelled'=>'Cancelado','trial'=>'Prueba'][$status]??ucfirst($status); }
function zynkoPublicSettings(PDO $pdo): array { try{$q=$pdo->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key LIKE 'public_%'");$out=[];foreach($q->fetchAll() as $row)$out[(string)$row['setting_key']]=(string)$row['setting_value'];return $out;}catch(Throwable $e){return [];} }
function zynkoVerifyPublicTurnstile(PDO $pdo,string $token,string $ip=''): void {
  $cfg=zynkoPublicSettings($pdo);
  if(($cfg['public_turnstile_enabled']??'0')!=='1')return;
  $secretRaw=trim((string)($cfg['public_turnstile_secret']??''));
  $secret=decryptSecret($secretRaw);
  if($secret==='')throw new RuntimeException('La protección anti-spam no está configurada correctamente.');
  $token=trim($token);if($token==='')throw new RuntimeException('No se pudo validar que eres una persona. Intenta nuevamente.');
  $payload=['secret'=>$secret,'response'=>$token,'idempotency_key'=>uuid4()];if($ip!=='')$payload['remoteip']=$ip;
  $raw='';
  if(function_exists('curl_init')){
    $ch=curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_POSTFIELDS=>http_build_query($payload)]);
    $raw=(string)curl_exec($ch);$http=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=(string)curl_error($ch);unset($ch);
    if($raw===''||$http<200||$http>=300)throw new RuntimeException('No pudimos completar la validación anti-spam. Intenta nuevamente.');
  }else{
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query($payload),'timeout'=>12,'ignore_errors'=>true]]);
    $raw=(string)@file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify',false,$ctx);
    if($raw==='')throw new RuntimeException('No pudimos completar la validación anti-spam. Intenta nuevamente.');
  }
  $result=json_decode($raw,true);if(!is_array($result)||empty($result['success']))throw new RuntimeException('La validación anti-spam no fue aprobada. Actualiza la página e inténtalo nuevamente.');
  $action=trim((string)($result['action']??''));if($action!==''&&$action!=='public_contact')throw new RuntimeException('La validación de seguridad no corresponde a este formulario.');
  $expected=trim((string)($cfg['public_turnstile_hostname']??''));$actual=trim((string)($result['hostname']??''));if($expected!==''&&!hash_equals(strtolower($expected),strtolower($actual)))throw new RuntimeException('La validación de seguridad proviene de un dominio no autorizado.');
}
function userAvatarUrl(array $u): string { $v=trim((string)($u['avatar_path']??'')); return $v!==''?$v:''; }
function ensureRuntimeSchema(): void { global $releaseVersion; try{$pdo=appDb();ChannelSchema::ensure($pdo);zynkoEnsurePlanSchema($pdo);OpenAIProviderService::ensureSchema($pdo);$cols=$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch();if(!$cols)$pdo->exec("ALTER TABLE users ADD avatar_path VARCHAR(500) NULL AFTER email");
// Compatibilidad de instalaciones existentes: Empresas requiere estos metadatos.
try{if(!$pdo->query("SHOW COLUMNS FROM tenants LIKE 'business_id'")->fetch())$pdo->exec("ALTER TABLE tenants ADD business_id VARCHAR(80) NULL AFTER name");}catch(Throwable $e){}
try{if(!$pdo->query("SHOW COLUMNS FROM tenants LIKE 'contact_phone'")->fetch())$pdo->exec("ALTER TABLE tenants ADD contact_phone VARCHAR(50) NULL AFTER business_id");}catch(Throwable $e){}
try{if(!$pdo->query("SHOW COLUMNS FROM tenants LIKE 'registration_source'")->fetch())$pdo->exec("ALTER TABLE tenants ADD registration_source VARCHAR(30) NULL AFTER contact_phone");}catch(Throwable $e){}
$pdo->exec("CREATE TABLE IF NOT EXISTS system_settings(setting_key VARCHAR(80) PRIMARY KEY,setting_value VARCHAR(255) NOT NULL,updated_by BIGINT UNSIGNED NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
$planConfig154Applied=(bool)$pdo->query("SELECT 1 FROM system_settings WHERE setting_key='commercial_plan_config_2_31_154'")->fetchColumn();
if(!$planConfig154Applied){zynkoUpgradeCommercialCatalog144($pdo);zynkoUpgradePaidWhatsApp145($pdo);zynkoUpgradeCommercialCatalog146($pdo);}
$pdo->exec("CREATE TABLE IF NOT EXISTS mail_sender_routes (tenant_id BIGINT UNSIGNED NOT NULL, purpose VARCHAR(24) NOT NULL, mailbox VARCHAR(190) NOT NULL, verified_at DATETIME NULL, PRIMARY KEY(tenant_id,purpose)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS service_monitor_state(service_key VARCHAR(120) NOT NULL PRIMARY KEY,service_name VARCHAR(190) NOT NULL,current_status ENUM('up','degraded','down','inactive') NOT NULL DEFAULT 'inactive',detail VARCHAR(1000) NULL,last_checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,last_changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,last_notified_at DATETIME NULL,INDEX idx_service_monitor_status(current_status,last_checked_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS service_monitor_events(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,service_key VARCHAR(120) NOT NULL,service_name VARCHAR(190) NOT NULL,old_status ENUM('up','degraded','down','inactive') NOT NULL,new_status ENUM('up','degraded','down','inactive') NOT NULL,detail VARCHAR(1000) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_service_monitor_events(service_key,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES ('monitor_enabled','1'),('monitor_email',''),('monitor_auto_recover_ws','1'),('monitor_notify_recovery','1')");
$pdo->exec("CREATE TABLE IF NOT EXISTS public_contact_inquiries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,company VARCHAR(160) NULL,email VARCHAR(190) NOT NULL,phone VARCHAR(50) NULL,subject_code VARCHAR(60) NOT NULL,subject_label VARCHAR(160) NOT NULL,source_code VARCHAR(60) NOT NULL,source_label VARCHAR(190) NOT NULL,message TEXT NOT NULL,ip_address VARCHAR(64) NULL,user_agent VARCHAR(500) NULL,admin_mail_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',confirmation_mail_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_public_contact_created(created_at),INDEX idx_public_contact_email(email)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{$contactStatusCol=$pdo->query("SHOW COLUMNS FROM public_contact_inquiries LIKE 'confirmation_mail_status'")->fetch();if($contactStatusCol&&!str_contains(strtolower((string)($contactStatusCol['Type']??'')),'not_sent'))$pdo->exec("ALTER TABLE public_contact_inquiries MODIFY confirmation_mail_status ENUM('pending','sent','failed','not_sent') NOT NULL DEFAULT 'not_sent'");}catch(Throwable $e){}
$pdo->exec("CREATE TABLE IF NOT EXISTS public_contact_security_events(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,ip_hash CHAR(64) NULL,email_domain VARCHAR(190) NULL,risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',reasons_json JSON NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_public_contact_security_ip(ip_hash,created_at),INDEX idx_public_contact_security_verdict(verdict,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS public_site_visits(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,visitor_id CHAR(40) NOT NULL,ip_hash CHAR(64) NULL,referrer_host VARCHAR(190) NULL,device_type VARCHAR(20) NOT NULL DEFAULT 'desktop',browser VARCHAR(40) NULL,user_agent VARCHAR(500) NULL,visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_public_visit_date(visited_at),INDEX idx_public_visit_visitor(visitor_id,visited_at),INDEX idx_public_visit_device(device_type,visited_at),INDEX idx_public_visit_referrer(referrer_host,visited_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute(['app_version',$releaseVersion]);
$pdo->exec("INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES ('public_parent_name','ES MULTISERVICIOS'),('public_parent_url','https://esmultiservicios.com/'),('public_social_facebook_url','https://www.facebook.com/esmultiserv'),('public_social_facebook_enabled','1'),('public_social_facebook_order','1'),('public_social_instagram_url',''),('public_social_instagram_enabled','0'),('public_social_instagram_order','2'),('public_social_tiktok_url','https://www.tiktok.com/@evelasquez91'),('public_social_tiktok_enabled','1'),('public_social_tiktok_order','3'),('public_social_youtube_url',''),('public_social_youtube_enabled','0'),('public_social_youtube_order','4'),('public_social_linkedin_url',''),('public_social_linkedin_enabled','0'),('public_social_linkedin_order','5'),('public_social_float_enabled','1'),('public_social_float_side','right'),('public_social_float_vertical','center'),('public_social_footer_enabled','1'),('public_turnstile_enabled','0'),('public_turnstile_site_key',''),('public_turnstile_secret',''),('public_turnstile_hostname','zynkocloud.app'),('public_whatsapp_enabled','1'),('public_whatsapp_number','+504 8913-6844'),('public_whatsapp_message','Hola, quiero información sobre ZYNKO.')");
$pdo->exec("CREATE TABLE IF NOT EXISTS legal_documents(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,document_key VARCHAR(80) NOT NULL UNIQUE,title VARCHAR(190) NOT NULL,content LONGTEXT NOT NULL,title_en VARCHAR(190) NULL,content_en LONGTEXT NULL,version INT UNSIGNED NOT NULL DEFAULT 1,updated_by BIGINT UNSIGNED NULL,published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
zynkoPlanColumn($pdo,'legal_documents','title_en','title_en VARCHAR(190) NULL AFTER content');
zynkoPlanColumn($pdo,'legal_documents','content_en','content_en LONGTEXT NULL AFTER title_en');
$defaultTerms="1. Objeto y alcance\nEstos Términos y Condiciones regulan el acceso, registro y uso de ZYNKO, una plataforma SaaS omnicanal para la gestión de conversaciones, canales, contactos, usuarios y herramientas asociadas. Al registrar una empresa o utilizar el servicio, la persona usuaria acepta cumplir estas condiciones y las políticas vigentes que resulten aplicables.\n\n2. Registro, cuenta y verificación\nLa persona que registra una empresa declara que la información proporcionada es verdadera, actual y suficiente, y que cuenta con autorización para actuar en nombre de la empresa cuando corresponda. El correo electrónico debe verificarse mediante el código enviado por ZYNKO antes de completar la activación. Cada cuenta es personal y las credenciales no deben compartirse con personas no autorizadas.\n\n3. Administración de la empresa y usuarios autorizados\nLa empresa es responsable de administrar sus usuarios, roles, permisos y accesos internos. Las acciones realizadas por usuarios autorizados se considerarán efectuadas dentro del ámbito de la cuenta empresarial, salvo evidencia de acceso no autorizado reportado oportunamente. La empresa debe retirar accesos cuando una persona deje de estar autorizada.\n\n4. Uso aceptable del servicio\nZYNKO debe utilizarse de forma lícita, responsable y conforme a las reglas de los canales conectados. No se permite fraude, suplantación, spam, campañas no autorizadas, abuso, acoso, distribución de contenido ilícito, intento de acceso a cuentas ajenas, extracción masiva no autorizada, malware, ingeniería inversa abusiva ni actividades destinadas a degradar, interrumpir o evadir la seguridad o los límites del servicio.\n\n5. Mensajería, consentimiento y canales de terceros\nLa empresa es responsable de contar con las autorizaciones, bases legales y consentimientos necesarios para contactar a sus clientes y procesar sus datos. WhatsApp, Meta, correo electrónico, sitios web y otros canales o integraciones pueden estar sujetos a términos, políticas, revisiones, límites y disponibilidad de terceros. ZYNKO no controla cambios, suspensiones o restricciones impuestas directamente por dichos proveedores.\n\n6. Plan Gratis y límites de uso\nEl Plan Gratis incluye únicamente las capacidades, canales y límites mostrados en el registro o dentro de ZYNKO. Los límites pueden incluir cantidad de sitios, usuarios, conversaciones nuevas, almacenamiento, integraciones u otras capacidades. Cuando se alcance un límite, determinadas funciones pueden quedar restringidas hasta el siguiente período aplicable o hasta realizar un cambio de plan. Las condiciones visibles en el sistema prevalecen para determinar las capacidades vigentes del plan.\n\n7. Planes de pago, facturación y renovaciones\nCuando la empresa contrate un plan de pago, se aplicarán el precio, moneda, ciclo, fecha de renovación, impuestos y condiciones de cobro mostrados al momento de la contratación o acordados comercialmente. La continuidad de funciones de pago puede depender de que la suscripción se encuentre activa y al día. Cualquier condición comercial especial acordada por escrito se aplicará únicamente a la cuenta correspondiente.\n\n8. Datos, propiedad y responsabilidad de la empresa\nLa empresa conserva la responsabilidad sobre la información que incorpora, envía, recibe o administra mediante ZYNKO. Debe garantizar que cuenta con los derechos y autorizaciones necesarios sobre contactos, mensajes, archivos y demás contenido tratado en la plataforma. La empresa es responsable de la exactitud de sus datos y de las decisiones tomadas a partir de ellos.\n\n9. Privacidad y seguridad\nZYNKO aplica medidas técnicas y organizativas razonables para proteger la confidencialidad, integridad y disponibilidad de la información, incluyendo separación lógica entre empresas y controles de acceso. Ningún sistema puede garantizar seguridad absoluta. La empresa debe proteger sus credenciales, utilizar contraseñas seguras y comunicar de inmediato cualquier sospecha de acceso no autorizado o incidente relacionado con su cuenta.\n\n10. Integraciones, API y servicios externos\nLas funciones conectadas con servicios externos, APIs, webhooks o proveedores de mensajería dependen de la disponibilidad y condiciones de dichos servicios. La empresa es responsable de custodiar claves, tokens y credenciales de integración que administre. ZYNKO puede limitar o revocar una integración que genere riesgo de seguridad, abuso o incumplimiento.\n\n11. Disponibilidad, mantenimiento y evolución del servicio\nZYNKO puede realizar mantenimiento, correcciones, actualizaciones, mejoras técnicas, cambios de interfaz o ajustes necesarios para seguridad, rendimiento y continuidad. Cuando sea razonablemente posible, los mantenimientos que puedan afectar significativamente la disponibilidad serán gestionados buscando reducir el impacto operativo. Las funciones pueden evolucionar, ser sustituidas o reorganizadas entre versiones.\n\n12. Suspensión, restricciones y cierre de cuenta\nZYNKO puede limitar, suspender o cerrar el acceso cuando exista incumplimiento grave de estos términos, uso abusivo, fraude, riesgo de seguridad, falta de pago en servicios contratados, requerimiento legal o afectación a terceros o a la infraestructura. Cuando corresponda y sea razonablemente posible, se comunicará la situación a la empresa para que pueda corregirla.\n\n13. Conservación, exportación y eliminación de información\nLa disponibilidad de exportaciones, respaldos, retención y eliminación de información dependerá de las funciones del plan, la configuración de la cuenta y las obligaciones legales aplicables. Antes de cerrar definitivamente una cuenta, la empresa debe obtener las copias o exportaciones que necesite cuando la función esté disponible.\n\n14. Propiedad intelectual\nZYNKO, su interfaz, software, componentes, documentación, marcas y elementos propios están protegidos por los derechos correspondientes. Estos términos no transfieren propiedad intelectual sobre la plataforma. La empresa conserva los derechos que le correspondan sobre su propio contenido y datos.\n\n15. Limitación razonable de responsabilidad\nZYNKO busca ofrecer un servicio estable y seguro, pero pueden existir interrupciones, errores, eventos externos o fallas de proveedores de terceros. En la medida permitida por la normativa aplicable, ZYNKO no será responsable por pérdidas indirectas derivadas de usos indebidos, credenciales comprometidas por la empresa, fallas de servicios externos o decisiones tomadas exclusivamente con base en información ingresada por usuarios. Esta cláusula no excluye responsabilidades que legalmente no puedan limitarse.\n\n16. Cambios en estos Términos y Condiciones\nEstos términos pueden actualizarse para reflejar cambios legales, operativos, comerciales, de seguridad o funcionalidad. Cada publicación genera una nueva versión con su fecha correspondiente. Durante el registro se conserva la versión aceptada y la fecha de aceptación. Cuando un cambio requiera una nueva aceptación de usuarios existentes, ZYNKO podrá solicitarla dentro de la plataforma.\n\n17. Ley aplicable y disposiciones obligatorias\nLa relación se interpretará conforme a la legislación aplicable a la entidad que presta el servicio y a las normas imperativas que correspondan al cliente. Si alguna disposición resulta inválida o inaplicable, las demás continuarán vigentes en la medida permitida por la ley.\n\n18. Contacto y soporte\nLas consultas relacionadas con estos Términos y Condiciones, seguridad, privacidad o administración de la cuenta deben realizarse mediante los canales oficiales de soporte informados dentro de ZYNKO o por el proveedor del servicio.";
$pdo->prepare("INSERT IGNORE INTO legal_documents(document_key,title,content,version,updated_by,published_at) VALUES('terms_conditions','Términos y Condiciones',?,1,NULL,NOW())")->execute([$defaultTerms]);
zynkoSeedLegalDocuments($pdo);
$legacyTerms="1. Objeto\nEstos Términos y Condiciones regulan el registro y uso de ZYNKO y sus servicios asociados.\n\n2. Cuenta y verificación\nLa persona que registra la empresa declara que la información proporcionada es correcta y que cuenta con autorización para administrar la cuenta. El correo electrónico debe verificarse antes de activar la empresa.\n\n3. Uso aceptable\nLa cuenta debe utilizarse de forma lícita y responsable. No se permite utilizar ZYNKO para fraude, abuso, spam, acceso no autorizado, distribución de contenido ilícito o actividades que afecten la seguridad o disponibilidad del servicio.\n\n4. Plan Gratis\nEl Plan Gratis incluye las capacidades que se muestran durante el registro. Los límites, características y disponibilidad pueden actualizarse y siempre se mostrarán dentro del sistema.\n\n5. Datos y privacidad\nLa empresa es responsable de los datos que incorpora al servicio y de contar con las autorizaciones necesarias para tratarlos. ZYNKO aplica medidas razonables de seguridad y separación de información entre empresas.\n\n6. Disponibilidad y cambios\nPodemos realizar mantenimientos, mejoras técnicas o cambios necesarios para la seguridad y continuidad del servicio. Las funciones pueden evolucionar con nuevas versiones.\n\n7. Credenciales y seguridad\nCada usuario debe proteger sus credenciales y reportar accesos no autorizados. La empresa es responsable de administrar correctamente los accesos de su equipo.\n\n8. Suspensión o cierre\nZYNKO puede limitar o suspender una cuenta cuando exista incumplimiento de estos términos, uso abusivo, riesgo de seguridad o una obligación legal que así lo requiera.\n\n9. Actualizaciones de estos términos\nCuando estos términos cambien, se publicará una nueva versión. La versión aceptada durante el registro queda registrada junto con la solicitud de creación de cuenta.\n\n10. Contacto\nPara consultas relacionadas con estos términos, utiliza los canales oficiales de soporte informados por ZYNKO.";
try{$q=$pdo->prepare("SELECT id,content,version FROM legal_documents WHERE document_key='terms_conditions' LIMIT 1");$q->execute();$legacy=$q->fetch();if($legacy&&(int)$legacy['version']===1&&hash_equals(hash('sha256',$legacyTerms),hash('sha256',(string)$legacy['content']))){$pdo->prepare("UPDATE legal_documents SET content=?,version=2,published_at=NOW() WHERE id=?")->execute([$defaultTerms,(int)$legacy['id']]);}}catch(Throwable $e){}
try{zynkoCommercialEnsure($pdo);}catch(Throwable $commercialError){error_log('ZYNKO commercial schema: '.$commercialError->getMessage());}
try{$current=(string)$pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='app_version'")->fetchColumn();if($current===''||version_compare($current,$releaseVersion,'<')){$pdo->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='app_version'")->execute([$releaseVersion]);}}catch(Throwable $e){}
$pdo->exec("CREATE TABLE IF NOT EXISTS subscription_plans(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL,monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0,currency VARCHAR(8) NOT NULL DEFAULT 'HNL',max_users INT NULL,max_channels INT NULL,features_json JSON NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS tenant_subscriptions(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,plan_id BIGINT UNSIGNED NOT NULL,status VARCHAR(30) NOT NULL DEFAULT 'active',starts_at DATETIME NULL,ends_at DATETIME NULL,UNIQUE KEY uq_tenant_subscription(tenant_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS whatsapp_ai_calls(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,profile_id BIGINT UNSIGNED NOT NULL,channel_id BIGINT UNSIGNED NOT NULL,external_call_id VARCHAR(190) NULL,caller VARCHAR(190) NULL,status ENUM('ringing','answered','completed','failed','rejected') NOT NULL DEFAULT 'ringing',event_json JSON NULL,started_at DATETIME NULL,answered_at DATETIME NULL,ended_at DATETIME NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_ai_call_external(tenant_id,external_call_id),INDEX idx_ai_call_status(tenant_id,status,updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS api_request_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,api_key_id BIGINT UNSIGNED NOT NULL,endpoint VARCHAR(190) NOT NULL,idempotency_key VARCHAR(190) NULL,http_status SMALLINT NOT NULL,payload_hash CHAR(64) NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,created_at))");
$pdo->exec("CREATE TABLE IF NOT EXISTS api_idempotency(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,idempotency_key VARCHAR(190) NOT NULL,response_json JSON NOT NULL,http_status SMALLINT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_api_idem(tenant_id,idempotency_key))");
$pdo->exec("CREATE TABLE IF NOT EXISTS platform_admin_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_user_id BIGINT UNSIGNED NOT NULL,tenant_id BIGINT UNSIGNED NULL,target_user_id BIGINT UNSIGNED NULL,action VARCHAR(80) NOT NULL,details_json JSON NULL,ip_address VARCHAR(64) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_platform_audit_created(created_at),INDEX idx_platform_audit_tenant(tenant_id,created_at),INDEX idx_platform_audit_user(target_user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_agent_aliases(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,display_name VARCHAR(160) NOT NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,active))");
$pdo->exec("CREATE TABLE IF NOT EXISTS agent_presence(tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,status ENUM('online','busy','offline') NOT NULL DEFAULT 'online',updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(tenant_id,user_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS contact_categories(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(80) NOT NULL,color VARCHAR(20) NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_contact_category(tenant_id,name))");
$pdo->exec("CREATE TABLE IF NOT EXISTS contact_category_map(contact_id BIGINT UNSIGNED NOT NULL,category_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(contact_id,category_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS conversation_followups(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NOT NULL,follow_up_at DATETIME NOT NULL,status ENUM('pending','done','cancelled') NOT NULL DEFAULT 'pending',note VARCHAR(500) NULL,created_by BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,status,follow_up_at))");
$pdo->exec("CREATE TABLE IF NOT EXISTS contact_activity(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NULL,action VARCHAR(80) NOT NULL,detail VARCHAR(500) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,contact_id,created_at))");
$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_solutions(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,code VARCHAR(80) NOT NULL,description VARCHAR(700) NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_nivo_solution(tenant_id,code),INDEX(tenant_id,active))");
$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_solution_modules(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,solution_id BIGINT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,description VARCHAR(500) NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_nivo_module(solution_id,name),INDEX(tenant_id,solution_id,active))");
$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_contact_solutions(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,solution_id BIGINT UNSIGNED NOT NULL,external_customer_code VARCHAR(120) NULL,external_base_url VARCHAR(500) NULL,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_nivo_contact_solution(contact_id,solution_id),INDEX(tenant_id,contact_id,active))");
$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_rules (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(160) NOT NULL,keywords VARCHAR(500) NOT NULL,response TEXT NOT NULL,priority INT NOT NULL DEFAULT 100,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_nivo_rules_tenant(tenant_id,active,priority)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{$mainTid=mainTenantId();if($mainTid>0){$bp=$pdo->prepare('SELECT enabled FROM bot_profiles WHERE tenant_id=? LIMIT 1');$bp->execute([$mainTid]);$botOn=(int)($bp->fetchColumn()?:0)===1;if($botOn){$rq=$pdo->prepare('SELECT COUNT(*) FROM nivo_rules WHERE tenant_id=?');$rq->execute([$mainTid]);$rulesCount=(int)$rq->fetchColumn();$kq=$pdo->prepare("SELECT COUNT(*) FROM knowledge_sources WHERE tenant_id=? AND status='ready' AND content IS NOT NULL");$kq->execute([$mainTid]);$knowledgeCount=(int)$kq->fetchColumn();if($rulesCount===0&&$knowledgeCount===0){$starter=[['Saludo','hola,buenas,buenos dias,buenas tardes,buenas noches','¡Hola! Soy NIVO, el asistente virtual de ZYNKO. Puedo ayudarte con información de la plataforma, NIVO Web Chat, NIVO IA, canales, planes e integraciones. Si necesitas atención humana, solo pídemela.',10],['Qué es ZYNKO','que es zynko,qué es zynko,para que sirve zynko,para qué sirve zynko,plataforma zynko','ZYNKO es una plataforma SaaS omnicanal para centralizar conversaciones, atención, NIVO Web Chat, automatización, usuarios e integraciones desde un solo lugar.',20],['NIVO Web Chat','nivo web chat,web chat,chat de nivo','NIVO Web Chat es el canal web propio de ZYNKO. Permite atender visitantes desde sitios autorizados y llevar las conversaciones a la Bandeja omnicanal.',30],['NIVO IA','nivo ia,asistente nivo,inteligencia artificial','NIVO IA trabaja junto con NIVO Web Chat usando reglas y conocimiento aprobado. Si no tiene información suficiente o el visitante pide una persona, puede transferir la conversación a atención humana.',40],['Canales y Meta','whatsapp,messenger,instagram,canales,meta','ZYNKO puede administrar distintos canales. WhatsApp Business, Messenger e Instagram requieren la autorización oficial correspondiente de Meta antes de considerarse conectados.',50],['Integraciones','api,webhook,integraciones,integracion','ZYNKO permite conectar otros sistemas mediante API y webhooks seguros, según la configuración y permisos de la empresa.',60]];$ins=$pdo->prepare('INSERT INTO nivo_rules(tenant_id,name,keywords,response,priority,active) VALUES(?,?,?,?,?,1)');foreach($starter as $r)$ins->execute([$mainTid,$r[0],$r[1],$r[2],$r[3]]);}}}}catch(Throwable $e){}
// V2.31.133: se retiró el sembrado de reglas comerciales específicas. El conocimiento y las reglas pertenecen a cada tenant.
try{$mainTid=mainTenantId();if($mainTid>0){$pdo->prepare("UPDATE nivo_rules SET active=0 WHERE tenant_id=? AND name IN ('ES MULTISERVICIOS','IZZY','CAMI','Soluciones ES MULTISERVICIOS') AND priority IN (65,66,67,68)")->execute([$mainTid]);}}catch(Throwable $e){}

$ksSol=$pdo->query("SHOW COLUMNS FROM knowledge_sources LIKE 'solution_id'")->fetch();if(!$ksSol)$pdo->exec("ALTER TABLE knowledge_sources ADD solution_id BIGINT UNSIGNED NULL AFTER tenant_id");$ksMod=$pdo->query("SHOW COLUMNS FROM knowledge_sources LIKE 'module_id'")->fetch();if(!$ksMod)$pdo->exec("ALTER TABLE knowledge_sources ADD module_id BIGINT UNSIGNED NULL AFTER solution_id");$ksApproval=$pdo->query("SHOW COLUMNS FROM knowledge_sources LIKE 'approval_status'")->fetch();if(!$ksApproval)$pdo->exec("ALTER TABLE knowledge_sources ADD approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER status");
$pdo->exec("CREATE TABLE IF NOT EXISTS notification_runtime_settings(tenant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,login_enabled TINYINT(1) NOT NULL DEFAULT 1,message_enabled TINYINT(1) NOT NULL DEFAULT 1,handoff_enabled TINYINT(1) NOT NULL DEFAULT 1,critical_enabled TINYINT(1) NOT NULL DEFAULT 1,cooldown_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS user_preferences(user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,theme ENUM('system','light','dark') NOT NULL DEFAULT 'system',context_help TINYINT(1) NOT NULL DEFAULT 1,ui_preferences_json JSON NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
try{$c=$pdo->query("SHOW COLUMNS FROM user_preferences LIKE 'ui_preferences_json'")->fetch();if(!$c)$pdo->exec("ALTER TABLE user_preferences ADD ui_preferences_json JSON NULL AFTER context_help");}catch(Throwable $e){}
$pdo->exec("CREATE TABLE IF NOT EXISTS inbox_preferences(user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,channel_type VARCHAR(40) NOT NULL DEFAULT 'all',assignment_filter VARCHAR(30) NOT NULL DEFAULT 'all',priority_filter VARCHAR(30) NOT NULL DEFAULT 'all',updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
try{$c=$pdo->query("SHOW COLUMNS FROM inbox_preferences LIKE 'category_id'")->fetch();if(!$c)$pdo->exec("ALTER TABLE inbox_preferences ADD category_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER priority_filter");}catch(Throwable $e){}
try{$c=$pdo->query("SHOW COLUMNS FROM inbox_preferences LIKE 'state_filter'")->fetch();if(!$c)$pdo->exec("ALTER TABLE inbox_preferences ADD state_filter VARCHAR(30) NOT NULL DEFAULT 'active' AFTER category_id");}catch(Throwable $e){}
try{$c=$pdo->query("SHOW COLUMNS FROM inbox_preferences LIKE 'attention_filter'")->fetch();if(!$c)$pdo->exec("ALTER TABLE inbox_preferences ADD attention_filter VARCHAR(30) NOT NULL DEFAULT 'all' AFTER state_filter");}catch(Throwable $e){}
try{$c=$pdo->query("SHOW COLUMNS FROM conversations LIKE 'archived_at'")->fetch();if(!$c)$pdo->exec("ALTER TABLE conversations ADD archived_at DATETIME NULL AFTER last_message_at");}catch(Throwable $e){}
try{$c=$pdo->query("SHOW COLUMNS FROM conversations LIKE 'deleted_at'")->fetch();if(!$c)$pdo->exec("ALTER TABLE conversations ADD deleted_at DATETIME NULL AFTER archived_at");}catch(Throwable $e){}
try{$c=$pdo->query("SHOW COLUMNS FROM conversations LIKE 'deleted_by'")->fetch();if(!$c)$pdo->exec("ALTER TABLE conversations ADD deleted_by BIGINT UNSIGNED NULL AFTER deleted_at");}catch(Throwable $e){}
$pdo->exec("CREATE TABLE IF NOT EXISTS conversation_audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,action VARCHAR(40) NOT NULL,details_json JSON NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_conv_audit(tenant_id,conversation_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS conversation_surveys(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NOT NULL,visitor_id BIGINT UNSIGNED NULL,rating TINYINT UNSIGNED NULL,comment VARCHAR(1000) NULL,requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,responded_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_conversation_survey(tenant_id,conversation_id),INDEX idx_survey_tenant(tenant_id,responded_at,requested_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS dashboard_preferences(user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,widgets_json TEXT NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL,token_hash CHAR(64) NOT NULL,expires_at DATETIME NOT NULL,used_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(token_hash),INDEX(user_id,expires_at))");
$pdo->exec("CREATE TABLE IF NOT EXISTS channel_connector_catalog(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,code VARCHAR(50) NOT NULL UNIQUE,name VARCHAR(120) NOT NULL,icon_class VARCHAR(120) NOT NULL,icon_style VARCHAR(50) NOT NULL,description VARCHAR(500) NULL,connector_ready TINYINT(1) NOT NULL DEFAULT 0,visible TINYINT(1) NOT NULL DEFAULT 1,linkable TINYINT(1) NOT NULL DEFAULT 0,sort_order INT NOT NULL DEFAULT 100,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS webchat_widgets(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,channel_id BIGINT UNSIGNED NULL,name VARCHAR(120) NOT NULL DEFAULT 'NIVO Web Chat',public_key CHAR(40) NOT NULL UNIQUE,enabled TINYINT(1) NOT NULL DEFAULT 1,position VARCHAR(30) NOT NULL DEFAULT 'bottom-right',offset_x INT NOT NULL DEFAULT 24,offset_y INT NOT NULL DEFAULT 24,accent_color VARCHAR(20) NOT NULL DEFAULT '#0F766E',launcher_icon VARCHAR(30) NOT NULL DEFAULT 'nivo',welcome_title VARCHAR(160) NOT NULL DEFAULT '¡Hola! Soy NIVO',welcome_message VARCHAR(500) NOT NULL DEFAULT '¿En qué puedo ayudarte hoy?',ask_name TINYINT(1) NOT NULL DEFAULT 1,ask_email TINYINT(1) NOT NULL DEFAULT 0,allow_multiple_domains TINYINT(1) NOT NULL DEFAULT 1,created_by BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(tenant_id,enabled))");
try{if(!$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'experience_json'")->fetch())$pdo->exec("ALTER TABLE webchat_widgets ADD experience_json JSON NULL AFTER allow_multiple_domains");}catch(Throwable $e){}
try{if(!$pdo->query("SHOW COLUMNS FROM bot_profiles LIKE 'channel_policy_json'")->fetch())$pdo->exec("ALTER TABLE bot_profiles ADD channel_policy_json JSON NULL AFTER business_hours_json");}catch(Throwable $e){}
$wcMode=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'display_mode'")->fetch();if(!$wcMode)$pdo->exec("ALTER TABLE webchat_widgets ADD display_mode ENUM('launcher','open') NOT NULL DEFAULT 'launcher' AFTER position");$wcSubtitle=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'assistant_subtitle'")->fetch();if(!$wcSubtitle)$pdo->exec("ALTER TABLE webchat_widgets ADD assistant_subtitle VARCHAR(190) NULL AFTER welcome_title");$wcLauncher=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'launcher_label'")->fetch();if(!$wcLauncher)$pdo->exec("ALTER TABLE webchat_widgets ADD launcher_label VARCHAR(255) NULL AFTER launcher_icon");else{try{$wcLauncherLen=(int)$pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_widgets' AND COLUMN_NAME='launcher_label' LIMIT 1")->fetchColumn();if($wcLauncherLen>0&&$wcLauncherLen<255)$pdo->exec("ALTER TABLE webchat_widgets MODIFY launcher_label VARCHAR(255) NULL");}catch(Throwable $e){}}$wcSound=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'sound_enabled'")->fetch();if(!$wcSound)$pdo->exec("ALTER TABLE webchat_widgets ADD sound_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER launcher_label");$wcPrivacy=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'privacy_enabled'")->fetch();if(!$wcPrivacy)$pdo->exec("ALTER TABLE webchat_widgets ADD privacy_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER sound_enabled, ADD privacy_text VARCHAR(240) NULL AFTER privacy_enabled, ADD privacy_url VARCHAR(500) NULL AFTER privacy_text");$wcRequired=$pdo->query("SHOW COLUMNS FROM webchat_widgets LIKE 'profile_required'")->fetch();if(!$wcRequired)$pdo->exec("ALTER TABLE webchat_widgets ADD profile_required TINYINT(1) NOT NULL DEFAULT 0 AFTER ask_email");
$pdo->exec("CREATE TABLE IF NOT EXISTS quick_replies(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,shortcut VARCHAR(80) NOT NULL,title VARCHAR(120) NOT NULL,body TEXT NOT NULL,media_json JSON NULL,team_id BIGINT UNSIGNED NULL,active TINYINT(1) DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,UNIQUE KEY uq_qr(tenant_id,shortcut),INDEX idx_qr_tenant(tenant_id,active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try{if(!$pdo->query("SHOW COLUMNS FROM quick_replies LIKE 'media_json'")->fetch())$pdo->exec("ALTER TABLE quick_replies ADD media_json JSON NULL AFTER body");}catch(Throwable $e){}
try{if(!$pdo->query("SHOW COLUMNS FROM quick_replies LIKE 'created_at'")->fetch())$pdo->exec("ALTER TABLE quick_replies ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER active, ADD updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");}catch(Throwable $e){}

$pdo->exec("CREATE TABLE IF NOT EXISTS webchat_visitors(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,widget_id BIGINT UNSIGNED NOT NULL,visitor_token CHAR(64) NOT NULL UNIQUE,contact_id BIGINT UNSIGNED NULL,conversation_id BIGINT UNSIGNED NULL,name VARCHAR(160) NULL,email VARCHAR(190) NULL,origin_domain VARCHAR(255) NULL,last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,widget_id),INDEX(conversation_id))");
$pdo->exec("INSERT IGNORE INTO channel_connector_catalog(code,name,icon_class,icon_style,description,connector_ready,visible,linkable,sort_order) VALUES ('whatsapp','WhatsApp Business','fa-brands fa-whatsapp','whatsapp','Mensajes, multimedia, documentos y atención en tiempo real.',1,1,1,10),('messenger','Messenger','fa-brands fa-facebook-messenger','messenger','Conversaciones de páginas de Facebook conectadas a la empresa.',1,1,0,20),('instagram','Instagram Messaging','fa-brands fa-instagram','instagram','Mensajes de Instagram mediante la autorización oficial de Meta.',1,1,0,30),('webchat','NIVO Web Chat','fa-solid fa-message','webchat','Chat inteligente propio de ZYNKO para instalar en sitios y portales.',1,1,1,40),('telegram','Telegram','fa-brands fa-telegram','telegram','Mensajería mediante bots y API oficial de Telegram.',1,1,0,50),('email','Correo','fa-solid fa-envelope','email','Centraliza conversaciones recibidas por correo electrónico.',1,1,0,60)");
$pdo->exec("INSERT IGNORE INTO channel_connector_catalog(code,name,icon_class,icon_style,description,connector_ready,visible,linkable,sort_order) VALUES ('x','X / Twitter','fa-brands fa-x-twitter','webchat','Mensajes directos mediante OAuth y API de X.',1,0,0,70)");
$pdo->exec("UPDATE channel_connector_catalog SET name='NIVO Web Chat',description='Chat inteligente propio de ZYNKO para instalar en sitios y portales.',connector_ready=1,visible=1,linkable=1 WHERE code='webchat'");
try{$t=$pdo->query("SHOW COLUMNS FROM channels LIKE 'type'")->fetch();if($t && stripos((string)$t['Type'],'enum(')===0)$pdo->exec("ALTER TABLE channels MODIFY type VARCHAR(50) NOT NULL");}catch(Throwable $e){}
try{$t=$pdo->query("SHOW COLUMNS FROM tenant_channel_entitlements LIKE 'channel_type'")->fetch();if($t && stripos((string)$t['Type'],'enum(')===0)$pdo->exec("ALTER TABLE tenant_channel_entitlements MODIFY channel_type VARCHAR(50) NOT NULL");}catch(Throwable $e){}
$pdo->exec("INSERT IGNORE INTO channel_connector_catalog(code,name,icon_class,icon_style,description,connector_ready,visible,linkable,sort_order) VALUES ('threads','Threads','fa-brands fa-threads','instagram','Publicaciones, respuestas y menciones públicas mediante Threads API.',1,1,0,80)");
$pdo->exec("UPDATE channel_connector_catalog SET connector_ready=1,description='Publicaciones, respuestas y menciones públicas mediante Threads API.' WHERE code='threads' AND connector_ready=0");
if(!$planConfig154Applied)zynkoUpgradeCommercialCatalog152($pdo);
zynkoUpgradePlanConfiguration154($pdo);
if(!$pdo->query("SELECT 1 FROM system_settings WHERE setting_key='commercial_api_price_2_31_163'")->fetchColumn()){
    $pdo->beginTransaction();
    try{
        $marker=$pdo->prepare("INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES('commercial_api_price_2_31_163','1')");
        $marker->execute();
        if($marker->rowCount()){
            $price=$pdo->prepare("UPDATE subscription_plans SET monthly_price=? WHERE code=? AND currency='USD' AND monthly_price=? AND is_free_plan=0 AND is_default_free=0");
            foreach(['api_only'=>[0,15],'starter'=>[19,25],'pro'=>[49,59],'business'=>[99,119]] as $code=>[$before,$after]){
                $price->execute([$after,$code,$before]);
            }
        }
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

} catch(Throwable $e){} }
function zynkoClearAuthentication(bool $revokeDatabaseSession=true): void {
  if($revokeDatabaseSession){
    try{
      if(!empty($_SESSION['zynko_session_row_id'])){
        appDb()->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE id=?')->execute([(int)$_SESSION['zynko_session_row_id']]);
      }
      if(!empty($_COOKIE['zynko_remember'])){
        [$rememberId,$rememberToken]=array_pad(explode('.',(string)$_COOKIE['zynko_remember'],2),2,'');
        if($rememberId!==''&&$rememberToken!=='')appDb()->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE id=? AND token_hash=?')->execute([(int)$rememberId,hash('sha256',$rememberToken)]);
      }
    }catch(Throwable $e){}
  }

  // Recordar el correo es una preferencia, no una credencial de autenticacion.
  // Se conserva al cerrar/vencer sesion; iniciar sin Recordarme la elimina.
  foreach(['zynko_remember'] as $cookieName){
    if(isset($_COOKIE[$cookieName])){
      setcookie($cookieName,'',[ 'expires'=>time()-3600,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
      unset($_COOKIE[$cookieName]);
    }
  }

  $_SESSION=[];
  if(ini_get('session.use_cookies')){
    $params=session_get_cookie_params();
    setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
  }
  if(session_status()===PHP_SESSION_ACTIVE)session_destroy();
}

function restoreRememberedLogin(): void {
  if(isset($_SESSION['user'])||isset($_SESSION['zynko_pending_login'])||empty($_COOKIE['zynko_remember']))return;
  try{
    $raw=(string)$_COOKIE['zynko_remember'];
    [$id,$token]=array_pad(explode('.',$raw,2),2,'');
    if($id===''||$token==='')return;
    $st=appDb()->prepare("SELECT s.user_id,u.password_hash,u.name,u.email,u.locale,u.avatar_path,tu.tenant_id,tu.role_code,t.name company,t.status tenant_status FROM user_sessions s JOIN users u ON u.id=s.user_id JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id WHERE s.id=? AND s.token_hash=? AND s.remember_me=1 AND s.revoked_at IS NULL AND s.expires_at>NOW() AND s.created_at>=DATE_SUB(NOW(),INTERVAL 12 HOUR) AND u.status='active' ORDER BY tu.is_owner DESC,tu.tenant_id LIMIT 1");
    $st->execute([(int)$id,hash('sha256',$token)]);
    $u=$st->fetch();
    if(!$u||in_array($u['tenant_status'],['suspended','closed'],true))return;
    $u['id']=(int)$u['user_id'];
    $security=zynkoAccountSecurity();
    if($security->hasAuthenticator($u['id'])){
      zynkoSecurityPending($u,'verify',true,(string)($_GET['page']??'dashboard'),(int)$id);
      return;
    }
    if($security->enrollmentPending($u['id'])||$security->requiresEnrollment((int)$u['tenant_id'],$u['role_code']))return;
    zynkoFinishAccountLogin($u,true,'dashboard',false,(int)$id,false);
  }catch(Throwable $e){}
}

function zynkoSessionPresentation(): array
{
  $user=$_SESSION['user']??[];
  $key=envConfig(zynkoEnvFile($GLOBALS['root']))['APP_KEY']??'';
  $identity=(int)($user['tenant_id']??0).':'.(int)($user['id']??0);
  $private=$key!==''&&$user&&!zynkoIsImpersonating();
  return ['context'=>zynkoSessionContext(),'remaining'=>zynkoSessionRemaining(),
    'scope'=>$private?hash_hmac('sha256','session-return:'.$identity,$key):'',
    'draftKey'=>$private?hash_hmac('sha256','session-draft:'.$identity,$key):''];
}

function zynkoExpireAdminSession(string $reason='expired'): never
{
  zynkoClearAuthentication(true);
  if(zynkoJsonSessionRequest()||!empty($GLOBALS['inboxBackgroundRead'])){
    zynkoSessionProblem(401,'SESSION_EXPIRED','Tu sesión venció. Inicia sesión nuevamente.','Your session expired. Sign in again.');
  }
  header('Location: ?page=login&fresh=1&session_expired=1');
  exit;
}

function zynkoAdminRealtimeTicket(): ?string
{
    $user = $_SESSION['user'] ?? [];
    $sid = (int)($_SESSION['zynko_session_row_id'] ?? 0);
    if (!$user || !$sid || zynkoIsImpersonating()) return null;
    $claims = ['aud'=>'inbox','tenant_id'=>(int)$user['tenant_id'],'user_id'=>(int)$user['id'],'session_id'=>$sid];
    try {
        if (!zynkoPlanAllowsModule(zynkoPlanContext(appDb(), (int)$user['tenant_id'], isPlatformOwner()), 'inbox')) return null;
        return ZynkoRealtimeTicket::issue(envConfig(zynkoEnvFile($GLOBALS['root'])), $claims);
    } catch (RuntimeException $error) {
        return null;
    }
}

function zynkoEnforceSessionLifetime(): bool {
  if(empty($_SESSION['user']))return false;
  $now=time();
  $idleTimeout=AccountSecurity::SESSION_IDLE_SECONDS;
  $absoluteTimeout=12*60*60;
  $loginAt=(int)($_SESSION['zynko_login_at']??$now);
  $lastActivity=(int)($_SESSION['zynko_last_activity']??$now);
  if(($now-$lastActivity)>=$idleTimeout||($now-$loginAt)>=$absoluteTimeout)zynkoExpireAdminSession();
  $_SESSION['zynko_login_at']=$loginAt;
  $ajaxRead=($_SERVER['REQUEST_METHOD']??'GET')==='GET'
    && (zynkoJsonSessionRequest()||!empty($GLOBALS['inboxBackgroundRead']));
  $interactive=!isset($_GET['session_status'])&&((!$ajaxRead&&($_SERVER['HTTP_SEC_FETCH_DEST']??'')!=='empty')
    ||(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!empty($_POST['action'])));
  if($interactive)$_SESSION['zynko_last_activity']=$now;
  return $interactive;
}

$environment=$initialEnvironment;
ini_set('log_errors','1');
if(($environment['APP_ENV']??'production')==='production')ini_set('display_errors','0');
unset($environment);
$inboxBackgroundRead=($_SERVER['REQUEST_METHOD']??'')==='GET'&&$page==='inbox'&&
    (isset($_GET['browser_notifications'])||isset($_GET['inbox_snapshot'])||isset($_GET['notification_context'])||($_SERVER['HTTP_X_ZYNKO_INBOX_LIST']??'')==='1');
$realtimeTicketRead=($_SERVER['REQUEST_METHOD']??'')==='GET'&&isset($_GET['realtime_ticket']);
// Las URL legales tienen acceso anónimo y muestran exclusivamente el documento publicado.
if(defined('ZYNKO_PUBLIC_LEGAL_DOCUMENT')){
  $legalKey=(string)ZYNKO_PUBLIC_LEGAL_DOCUMENT;
  require $root.'/app/Views/legal-public.php';
  exit;
}
zynkoHandleAccountLogin();
$freshLogin=(($_GET['page']??'')==='login'&&($_GET['fresh']??'')==='1');
{
  $clientContext=(string)($_SERVER['HTTP_X_ZYNKO_SESSION_CONTEXT']??'');
  $adminRequest=zynkoJsonSessionRequest()||$inboxBackgroundRead;
  if (!$freshLogin&&!$adminRequest) restoreRememberedLogin();
  if($clientContext!==''&&isset($_SESSION['user'])&&!hash_equals(zynkoSessionContext(),$clientContext)){
      zynkoSessionProblem(409,'SESSION_CHANGED','La sesión o la empresa cambió. Vuelve a abrir esta página.','The session or company changed. Open this page again.');
  }
  if($adminRequest&&!isset($_SESSION['user'])&&(!in_array($page,['login','home','register','forgot-password','reset-password'],true)||$clientContext!==''||$realtimeTicketRead||isset($_GET['session_status']))){
      zynkoSessionProblem(401,'SESSION_EXPIRED','Tu sesión venció. Inicia sesión nuevamente.','Your session expired. Sign in again.');
  }
  $interactiveSession=zynkoEnforceSessionLifetime();
  zynkoEnforceAccountFactors();
  if($interactiveSession&&isset($_SESSION['user'],$_SESSION['zynko_session_row_id'])&&!zynkoIsImpersonating()){
      zynkoRecordSessionActivity(appDb(),(int)$_SESSION['zynko_session_row_id'],(int)$_SESSION['user']['id']);
  }
}
if(isset($_SESSION['user'])&&$adminRequest){
    header('X-ZYNKO-Session-Remaining: '.zynkoSessionRemaining());
    header_register_callback(static function():void{
        $status=http_response_code();
        foreach(headers_list() as $header)if(str_starts_with(strtolower($header),'x-zynko-error:'))return;
        if($status===403)header('X-ZYNKO-Error: FORBIDDEN');
        if($status>=500&&$status!==503)header('X-ZYNKO-Error: INTERNAL_ERROR');
        if($status===503)header('X-ZYNKO-Error: SERVICE_UNAVAILABLE');
    });
}
if(isset($_GET['session_status'])&&isset($_SESSION['user'])){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        assertAuthCsrf();
        $_SESSION['zynko_last_activity']=time();
        header('X-ZYNKO-Session-Remaining: '.zynkoSessionRemaining());
        if(!zynkoIsImpersonating())zynkoRecordSessionActivity(appDb(),(int)($_SESSION['zynko_session_row_id']??0),(int)$_SESSION['user']['id']);
    }
    header('Cache-Control: no-store, private');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'remaining'=>zynkoSessionRemaining()]);
    exit;
}
if (!$inboxBackgroundRead && !$realtimeTicketRead && !zynkoIsImpersonating() && isMainOwnerOnly()) {
    ensureRuntimeSchema();
    try {
        zynkoProvisionPlatformWebchat(appDb(), mainTenantId());
    } catch (Throwable $error) {
        error_log('ZYNKO: configuración del widget principal pendiente. '.get_class($error));
    }
    try {
        ZynkoCredentialMigration::run(appDb(),envConfig(zynkoEnvFile($root)));
    } catch (Throwable $error) {
        error_log('ZYNKO: migración de credenciales pendiente. '.get_class($error));
    }
}
if ($realtimeTicketRead) {
    header('Cache-Control: no-store');
    $ticket = zynkoAdminRealtimeTicket();
    if ($ticket === null) zynkoSessionProblem(403,'FORBIDDEN','Tiempo real no autorizado.','Realtime access is not authorized.');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['token'=>$ticket]);
    exit;
}

if(($_GET['action']??'')==='public_lang'){
  zynkoSelectLanguage(($_GET['lang']??'')==='en'?'en':'es');
  $return=(string)($_GET['return']??'home');$legalPaths=['terms'=>'terms.php','privacy'=>'privacy.php','commercial'=>'commercial.php','data-deletion'=>'data-deletion.php'];if(isset($legalPaths[$return])){$target=$legalPaths[$return];}else{$page=in_array($return,['home','login','register','forgot-password','reset-password'],true)?$return:'home';$args=['page'=>$page];if($page==='reset-password'&&isset($_GET['token']))$args['token']=(string)$_GET['token'];if($page==='login'&&isset($_GET['redirect'])&&preg_match('/^[a-z0-9-]+$/D',(string)$_GET['redirect']))$args['redirect']=(string)$_GET['redirect'];$target='?'.http_build_query($args);}header('Location: '.$target);exit;
}
if(($_GET['action']??'')==='lang'&&isset($_SESSION['user'])){
  zynkoSelectLanguage(($_GET['lang']??'')==='en'?'en':'es');
  $destination=['page'=>is_string($_GET['page']??null)?$_GET['page']:'dashboard'];
  foreach(['id','conversation','assignment','security_panel','q','kind','outcome','from','until','advanced','size','p','device_q','device_page','device_size','history_page','history_size','history_q','mail_page','mail_size','mail_q','monitor_tab','monitor_page','monitor_state','monitor_search','monitor_history','monitor_edit','editor_section','catalog_edit'] as $key){
    if(is_string($_GET[$key]??null))$destination[$key]=mb_substr($_GET[$key],0,200);
  }
  header('Location: ?'.http_build_query($destination));
  exit;
}
if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&$page==='inbox'&&(isset($_GET['browser_notifications'])||isset($_GET['inbox_snapshot'])||isset($_GET['notification_context']))){
    header('Cache-Control: no-store, private');
    header('Content-Type: application/json; charset=utf-8');
    if(!isset($_SESSION['user'])||zynkoIsImpersonating()){http_response_code(403);echo '{}';exit;}
    $db=appDb();
    $tenant=(int)$_SESSION['user']['tenant_id'];
    $plan=zynkoPlanContext($db,$tenant,isPlatformOwner());
    if(!zynkoPlanAllowsModule($plan,'inbox')){http_response_code(403);echo '{}';exit;}
    $notificationUser=(int)$_SESSION['user']['id'];
    $scope=$tenant.':'.$notificationUser;
    $cid=(int)($_GET['conversation']??0);
    $mid=(int)($_GET['notification_context']??0);
    $cursor=$_GET['after']??null;
    if($cursor!==null&&(!is_string($cursor)||!preg_match('/^\d{1,18}$/D',$cursor))){http_response_code(400);echo '{}';exit;}
    session_write_close();
    try{
        if(isset($_GET['inbox_snapshot'])){
            $data=zynkoInboxSnapshot($db,$tenant,$cid,(int)($_SESSION['user']['id']??0));
            http_response_code($data?200:404);
            echo json_encode(['ok'=>(bool)$data,'data'=>$data],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        }elseif(isset($_GET['notification_context'])){
            $data=hash_equals($scope,(string)($_GET['notice_scope']??''))?zynkoInboxNotificationContext($db,$tenant,$cid,$mid):null;
            if($data){
                $data['can_reply']=zynkoInboxCanReply($data,$plan);
                if($data['can_reply']&&in_array($data['channel_mode'],['meta_cloud','meta_coexistence'],true)){
                    $data['can_reply']=InboxMessageTrace::window($db,$tenant,$cid)['state']!=='closed';
                }

                if($data['can_reply']&&!isset($_GET['notice_delivery'])){
                    $data['quick_replies']=[];
                    foreach(zynkoInboxQuickReplies($db,$tenant) as $reply){
                        if(json_decode((string)$reply['media_json'],true))continue;
                        $data['quick_replies'][]=['shortcut'=>$reply['shortcut'],'title'=>$reply['title'],'body'=>$reply['body']];
                    }
                }
                if($id=(int)($_GET['notice_delivery']??0)){
                    $q=$db->prepare("SELECT status FROM messages WHERE id=? AND tenant_id=? AND conversation_id=? AND sender_user_id=? AND direction='out'");
                    $q->execute([$id,$tenant,$cid,$notificationUser]);
                    $data['delivery']=$q->fetchColumn()?:null;
                }
            }
            http_response_code($data?200:404);
            echo json_encode(['ok'=>(bool)$data,'data'=>$data],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        }else{
            $feed=zynkoInboxNotificationFeed($db,$tenant,$cursor===null?null:(int)$cursor);
            $feed['scope']=$scope;
            $q=$db->prepare("SELECT d.followup_id,f.conversation_id,ct.id contact_id FROM conversation_followup_delivery d JOIN conversation_followups f ON f.id=d.followup_id AND f.tenant_id=d.tenant_id LEFT JOIN conversations c ON c.id=f.conversation_id AND c.tenant_id=f.tenant_id JOIN contacts ct ON ct.id=COALESCE(f.contact_id,c.contact_id) AND ct.tenant_id=f.tenant_id WHERE d.tenant_id=? AND d.user_id=? AND d.medium='internal' AND d.state='ready' AND f.status='pending' AND ct.commercial_archived_at IS NULL AND (f.conversation_id IS NULL OR (c.api_only=0 AND c.deleted_at IS NULL)) ORDER BY d.due_utc LIMIT 5");
            $q->execute([$tenant,$notificationUser]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $item)if(!$item['conversation_id']||zynkoInboxConversation($db,$tenant,(int)$item['conversation_id']))$feed['followups'][]=$item;
            echo json_encode($feed,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }
    catch(Throwable $error){error_log('ZYNKO inbox read: '.get_class($error));http_response_code(503);echo '{}';}
    exit;
}
if(isset($_SESSION['zynko_pending_login'])&&($_GET['page']??'')==='login')header('Cache-Control: no-store, private');
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page==='settings'&&($_POST['action']??'')==='runtime_requirements'){
    if(!zynkoInfrastructureAllowed()){http_response_code(403);exit;}
    try{
        assertAuthCsrf();
        $uid=(int)$_SESSION['user']['id'];$tenant=(int)$_SESSION['user']['tenant_id'];
        zynkoPlatformAudit(appDb(),'infrastructure.requirements',$tenant,$uid,[]);
    }catch(Throwable $error){http_response_code(403);exit;}
    header('Location: ?page=settings&requirements=1#runtime-requirements',true,303);
    exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&$page==='incidents'&&in_array($_POST['action']??'',zynkoInfrastructureActions(),true)){
    zynkoInfrastructureHandle((string)$_POST['action']);
}
if(isset($_SESSION['user'])&&($_GET['page']??'')==='security'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST')zynkoHandleSecuritySettings();
if(isset($_SESSION['user'])&&($_GET['page']??'')==='security'&&($_GET['sessions_fragment']??'')==='1'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
    header('Cache-Control: no-store, private');
    $english=zynkoLanguage()==='en';
    $tr=static fn(string $es,string $en):string=>$english?$en:$es;
    $h=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
    $currentSession=(int)($_SESSION['zynko_session_row_id']??0);
    $canManage=!zynkoIsImpersonating();
    $db=appDb();
    $sessionZone=zynkoSecurityTimezone($db,(int)$_SESSION['user']['tenant_id']);
    $sessionData=zynkoSessionPage($db,(int)$_SESSION['user']['id'],$currentSession,$english,$_GET);
    require $root.'/app/Views/partials/security-session-results.php';
    exit;
}
function zynkoTrackPublicVisit(): void {
  try{
    $ua=mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500);
    if($ua===''||preg_match('/bot|crawler|spider|slurp|bingpreview|facebookexternalhit|whatsapp|telegrambot|uptime|monitor/i',$ua))return;
    $visitor=preg_replace('/[^a-f0-9]/','',strtolower((string)($_COOKIE['zynko_public_visitor']??'')));
    if(strlen($visitor)!==40){$visitor=bin2hex(random_bytes(20));setcookie('zynko_public_visitor',$visitor,['expires'=>time()+31536000,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);}
    $device='desktop';if(preg_match('/ipad|tablet|kindle|silk/i',$ua))$device='tablet';elseif(preg_match('/mobi|android|iphone|ipod|windows phone/i',$ua))$device='mobile';
    $browser='Otro';if(preg_match('/Edg\//i',$ua))$browser='Edge';elseif(preg_match('/OPR\//i',$ua))$browser='Opera';elseif(preg_match('/Chrome\//i',$ua))$browser='Chrome';elseif(preg_match('/Firefox\//i',$ua))$browser='Firefox';elseif(preg_match('/Safari\//i',$ua))$browser='Safari';
    $refHost='';$ref=trim((string)($_SERVER['HTTP_REFERER']??''));if($ref!=='')$refHost=strtolower((string)(parse_url($ref,PHP_URL_HOST)??''));$currentHost=strtolower(preg_replace('/:\d+$/','',(string)($_SERVER['HTTP_HOST']??'')));if($refHost===$currentHost)$refHost='Directo / interno';elseif($refHost==='')$refHost='Directo';
    $ip=trim((string)($_SERVER['REMOTE_ADDR']??''));$env=envConfig(zynkoEnvFile($GLOBALS['root']));$salt=(string)($env['APP_KEY']??'zynko-public-analytics');$ipHash=$ip!==''?hash('sha256',$salt.'|'.$ip):null;
    $q=appDb()->prepare('INSERT INTO public_site_visits(visitor_id,ip_hash,referrer_host,device_type,browser,user_agent) VALUES(?,?,?,?,?,?)');$q->execute([$visitor,$ipHash,$refHost?:null,$device,$browser,$ua?:null]);
  }catch(Throwable $e){}
}
function authCsrfToken(): string { if(empty($_SESSION['auth_csrf']))$_SESSION['auth_csrf']=bin2hex(random_bytes(24));return (string)$_SESSION['auth_csrf']; }
function assertAuthCsrf(): void { $v=(string)($_POST['csrf']??'');if($v!==''&&!empty($_SESSION['auth_csrf'])&&hash_equals((string)$_SESSION['auth_csrf'],$v))return;
if(zynkoJsonSessionRequest())zynkoSessionProblem(403,'CSRF_INVALID','El formulario ya no es válido. Actualiza la página e inténtalo de nuevo.','The form is no longer valid. Reload the page and try again.');
throw new RuntimeException('La sesión del formulario venció. Actualiza la página e inténtalo nuevamente.'); }
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST' && isset($_SESSION['user']) && in_array($_POST['action']??'',['commercial_service_save','commercial_plan_copy_save','activation_save','activation_update'],true)){
 $dest=str_starts_with((string)$_POST['action'],'commercial_')?'billing':'channels';
 try{assertAuthCsrf();if(zynkoIsImpersonating())throw new RuntimeException('No se puede gestionar una solicitud desde una sesión de suplantación.');$cpdo=appDb();$cuid=(int)$_SESSION['user']['id'];$ctid=(int)$_SESSION['user']['tenant_id'];$act=$_POST['action'];$commercialResult=[];
  if($act==='commercial_service_save'){if(!isMainOwnerOnly())throw new RuntimeException('No autorizado.');zynkoCommercialServiceSave($cpdo,$_POST);$msg='Servicio comercial guardado.';}
  elseif($act==='commercial_plan_copy_save'){if(!isMainOwnerOnly())throw new RuntimeException('No autorizado.');zynkoCommercialPlanCopySave($cpdo,$_POST);$msg='Presentación comercial guardada.';}
  elseif($act==='activation_update'){if(!isPlatformOwner())throw new RuntimeException('No autorizado.');zynkoActivationAdminUpdate($cpdo,$_POST,$cuid,$root);$msg='Seguimiento actualizado.';}
  else{if(!in_array($_SESSION['user']['role']??'', ['owner','admin'],true))throw new RuntimeException('No autorizado.');$commercialResult['request_id']=zynkoActivationSave($cpdo,$_POST,$ctid,$cuid,zynkoPlanContext($cpdo,$ctid,isPlatformOwner()),$root);$msg='Progreso de activación guardado.';}
  if(($_SERVER['HTTP_X_ZYNKO_AJAX']??'')==='1'){header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>$msg,'data'=>$commercialResult],JSON_UNESCAPED_UNICODE);exit;}
  $_SESSION['commercial_flash']=['success',$msg];
 }catch(Throwable $e){if(isset($cpdo)&&$cpdo->inTransaction())$cpdo->rollBack();$_SESSION['commercial_flash']=['error',$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'No se pudo procesar la solicitud. Revisa los registros.'];error_log('ZYNKO commercial: '.$e->getMessage());if(($_SERVER['HTTP_X_ZYNKO_AJAX']??'')==='1'){$message=$_SESSION['commercial_flash'][1];unset($_SESSION['commercial_flash']);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>false,'message'=>$message],JSON_UNESCAPED_UNICODE);exit;}}
 header('Location: ?page='.$dest.'#'.($dest==='billing'?'commercialServices':'activationGuide'));exit;
}
function zynkoPublicEmailValidator(): PublicEmailValidationService {
  global $root;
  return new PublicEmailValidationService(envConfig(zynkoEnvFile($root)));
}
function zynkoPublicContactFingerprint(string $ip): string {
  global $root;
  $env=envConfig(zynkoEnvFile($root));$salt=(string)($env['APP_KEY']??'zynko-contact-security');
  return $ip!==''?hash_hmac('sha256',$ip,$salt):'';
}
function zynkoPublicContactSpamScore(array $payload,string $ua,int $formAgeSeconds): array {
  $score=0;$reasons=[];$message=(string)($payload['message']??'');$name=(string)($payload['name']??'');$company=(string)($payload['company']??'');
  $links=preg_match_all('#https?://|www\.#iu',$message,$m);
  if($links>=3){$score+=4;$reasons[]='muchos_enlaces';}
  if(preg_match('/(?:viagra|casino|crypto\s*investment|seo\s*service|backlinks?|guest\s*post|loan|porn|betting)/iu',$message)){ $score+=5;$reasons[]='contenido_spam'; }
  if(preg_match('/(.)\1{9,}/u',$message)){ $score+=3;$reasons[]='repeticion_caracteres'; }
  if($formAgeSeconds>0&&$formAgeSeconds<2){$score+=2;$reasons[]='envio_demasiado_rapido';}
  if(preg_match('/(?:bot|crawler|spider|scrapy|curl|wget|python-requests|headless|phantom|selenium)/i',$ua)){ $score+=5;$reasons[]='user_agent_automatizado'; }
  if(mb_strlen(trim($name))<2||mb_strlen(trim($message))<15){$score+=2;$reasons[]='contenido_incompleto';}
  if($company!==''&&preg_match('/https?:\/\//i',$company)){ $score+=2;$reasons[]='empresa_con_url'; }
  return ['score'=>$score,'reasons'=>$reasons];
}
function zynkoLogPublicContactSecurity(PDO $pdo,string $ipHash,string $emailDomain,int $score,string $verdict,array $reasons): void {
  try{$pdo->prepare('INSERT INTO public_contact_security_events(ip_hash,email_domain,risk_score,verdict,reasons_json) VALUES(?,?,?,?,?)')->execute([$ipHash?:null,$emailDomain?:null,$score,$verdict,json_encode($reasons,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}catch(Throwable $e){}
}

$publicContactSubjects=[
 'demo'=>'Quiero conocer ZYNKO / solicitar información',
 'plans'=>'Planes, precios y capacidades',
 'meta'=>'Conectar WhatsApp, Messenger o Instagram',
 'nivo'=>'NIVO Web Chat o NIVO IA',
 'integration'=>'API, webhooks o integraciones',
 'other'=>'Otra consulta'
];
$publicContactSources=[
 'google'=>'Google / buscador',
 'social'=>'Redes sociales',
 'recommendation'=>'Recomendación de otra persona o empresa',
 'client'=>'Ya soy cliente de ES MULTISERVICIOS',
 'event'=>'Evento, presentación o reunión',
 'other'=>'Otro medio'
];

if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_SESSION['user']) && ($_POST['action']??'')==='public_contact_email_validate'){
  try{
    assertAuthCsrf();
    $now=time();$checks=array_values(array_filter((array)($_SESSION['public_contact_email_checks']??[]),fn($ts)=>$now-(int)$ts<60));
    if(count($checks)>=20)throw new RuntimeException('Espera unos segundos antes de validar nuevamente.');
    $checks[]=$now;$_SESSION['public_contact_email_checks']=$checks;
    $email=(string)($_POST['email']??'');$result=zynkoPublicEmailValidator()->validate($email,true,true);
    jsonOut(true,$result['message'],$result);
  }catch(Throwable $e){jsonOut(false,$e->getMessage());}
}
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_SESSION['user']) && ($_POST['action']??'')==='public_contact'){
 try{
  assertAuthCsrf();
  $pdo=appDb();$ip=mb_substr((string)($_SERVER['REMOTE_ADDR']??''),0,64);$ua=mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500);$ipHash=zynkoPublicContactFingerprint($ip);
  if(trim((string)($_POST['website']??''))!==''){zynkoLogPublicContactSecurity($pdo,$ipHash,'',10,'blocked',['honeypot']);jsonOut(true,'Gracias. Recibimos tu consulta.');}
  zynkoVerifyPublicTurnstile($pdo,(string)($_POST['cf_turnstile_response']??''),$ip);
  $now=time();$sessionSubmits=array_values(array_filter((array)($_SESSION['public_contact_submit_times']??[]),fn($ts)=>$now-(int)$ts<900));if(count($sessionSubmits)>=3)throw new RuntimeException('Has enviado varias consultas recientemente. Intenta nuevamente en unos minutos.');
  if($ip!==''){$q=$pdo->prepare("SELECT COUNT(*) FROM public_contact_inquiries WHERE ip_address=? AND created_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$q->execute([$ip]);if((int)$q->fetchColumn()>=4)throw new RuntimeException('Has enviado varias consultas recientemente. Intenta nuevamente en unos minutos.');}
  $name=mb_substr(trim((string)($_POST['name']??'')),0,120);$company=mb_substr(trim((string)($_POST['company']??'')),0,160);$email=strtolower(trim((string)($_POST['email']??'')));$phone=mb_substr(trim((string)($_POST['phone']??'')),0,50);
  $subjectCode=(string)($_POST['subject']??'');$sourceCode=(string)($_POST['source']??'');$sourceOther=mb_substr(trim((string)($_POST['source_other']??'')),0,160);$message=trim((string)($_POST['message']??''));
  if(mb_strlen($name)<2)throw new RuntimeException('Ingresa tu nombre.');
  $emailValidation=zynkoPublicEmailValidator()->validate($email,true,true);if(!$emailValidation['valid'])throw new RuntimeException((string)$emailValidation['message']);$email=(string)$emailValidation['email'];
  if(!isset($publicContactSubjects[$subjectCode]))throw new RuntimeException('Selecciona el motivo de tu consulta.');if(!isset($publicContactSources[$sourceCode]))throw new RuntimeException('Indica cómo conociste ZYNKO.');
  if($sourceCode==='other'&&mb_strlen($sourceOther)<2)throw new RuntimeException('Cuéntanos brevemente dónde conociste ZYNKO.');if(mb_strlen($message)<15)throw new RuntimeException('Escribe un poco más de detalle en tu consulta.');if(mb_strlen($message)>3000)throw new RuntimeException('El mensaje es demasiado largo. Máximo 3000 caracteres.');
  if($ip!==''&&$message!==''){$q=$pdo->prepare("SELECT COUNT(*) FROM public_contact_inquiries WHERE ip_address=? AND message=? AND created_at>=DATE_SUB(NOW(),INTERVAL 60 MINUTE)");$q->execute([$ip,$message]);if((int)$q->fetchColumn()>=2)throw new RuntimeException('Este mensaje ya fue enviado recientemente.');}
  $issued=(int)($_SESSION['public_contact_form_issued_at']??0);$age=$issued>0?max(0,$now-$issued):0;$spam=zynkoPublicContactSpamScore(['name'=>$name,'company'=>$company,'message'=>$message],$ua,$age);$score=(int)$spam['score'];$reasons=(array)$spam['reasons'];
  $verdict=$score>=7?'blocked':($score>=4?'suspicious':'clean');zynkoLogPublicContactSecurity($pdo,$ipHash,(string)$emailValidation['domain'],$score,$verdict,$reasons);if($verdict==='blocked')throw new RuntimeException('No pudimos procesar esta consulta por controles anti-spam. Revisa el contenido e inténtalo nuevamente.');
  $subjectLabel=$publicContactSubjects[$subjectCode];$sourceLabel=$publicContactSources[$sourceCode].($sourceCode==='other'&&$sourceOther!==''?' · '.$sourceOther:'');
  $q=$pdo->prepare('INSERT INTO public_contact_inquiries(name,company,email,phone,subject_code,subject_label,source_code,source_label,message,ip_address,user_agent,confirmation_mail_status) VALUES(?,?,?,?,?,?,?,?,?,?,?,\'not_sent\')');$q->execute([$name,$company?:null,$email,$phone?:null,$subjectCode,$subjectLabel,$sourceCode,$sourceLabel,$message,$ip?:null,$ua?:null]);$inquiryId=(int)$pdo->lastInsertId();
  $platformTid=mainTenantId();if(!$platformTid)throw new RuntimeException('No se encontró la configuración principal de ZYNKO.');
  $adminEmail='';try{$q=$pdo->prepare('SELECT destinatario FROM correo WHERE tenant_id=? AND is_default=1 AND estado=1 ORDER BY correo_id DESC LIMIT 1');$q->execute([$platformTid]);$adminEmail=trim((string)($q->fetchColumn()?:''));}catch(Throwable $e){}if(!filter_var($adminEmail,FILTER_VALIDATE_EMAIL))$adminEmail=zynkoPlatformAdminEmail($pdo);if(!filter_var($adminEmail,FILTER_VALIDATE_EMAIL))throw new RuntimeException('El correo interno de contacto no está configurado.');
  require_once $root.'/app/Services/NotificationService.php';$mailer=new NotificationService($pdo,$root);$payload=['inquiry_id'=>$inquiryId,'name'=>$name,'company'=>$company,'email'=>$email,'phone'=>$phone,'subject'=>$subjectCode,'subject_label'=>$subjectLabel,'source'=>$sourceCode,'source_label'=>$sourceLabel,'message'=>$message];
  $adminResult=$mailer->sendPublicContactAdmin($platformTid,$adminEmail,$payload);
  $pdo->prepare("UPDATE public_contact_inquiries SET admin_mail_status=?,confirmation_mail_status='not_sent' WHERE id=?")->execute([!empty($adminResult['success'])?'sent':'failed',$inquiryId]);
  if(empty($adminResult['success']))throw new RuntimeException('No pudimos entregar tu consulta en este momento. Intenta nuevamente.');
  $sessionSubmits[]=$now;$_SESSION['public_contact_submit_times']=$sessionSubmits;$_SESSION['public_contact_form_issued_at']=$now;
  jsonOut(true,'Tu consulta fue enviada correctamente. Nuestro equipo la recibió y responderá al correo indicado.',['email_valid'=>true,'confirmation_sent'=>false]);
 }catch(Throwable $e){jsonOut(false,$e->getMessage());}
}
$registerError='';$verifyError='';$verifyNotice='';
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_SESSION['user']) && in_array($_POST['action']??'',['register_request','registration_resend','registration_verify'],true)){
  try{
    assertAuthCsrf();require_once $root.'/app/Services/RegistrationService.php';$registration=new RegistrationService(appDb(),$root);$platformTid=mainTenantId();if(!$platformTid)throw new RuntimeException('ZYNKO todavía no tiene una empresa principal configurada.');$act=$_POST['action'];
    if($act==='register_request'){$res=$registration->request($_POST,(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''),$platformTid);$_SESSION['registration_request_id']=$res['request_id'];$_SESSION['registration_email']=$res['email'];header('Location: ?page=verify-email&sent=1');exit;}
    if($act==='registration_resend'){$rid=(int)($_SESSION['registration_request_id']??0);if(!$rid)throw new RuntimeException('Inicia nuevamente el registro.');$registration->resend($rid,(string)($_SERVER['REMOTE_ADDR']??''),$platformTid);$verifyNotice='Enviamos un código nuevo. Revisa tu bandeja de entrada y correo no deseado.';}
    if($act==='registration_verify'){$rid=(int)($_SESSION['registration_request_id']??0);if(!$rid)throw new RuntimeException('Inicia nuevamente el registro.');$customer=$registration->verify($rid,trim((string)($_POST['code']??'')),$platformTid);$_SESSION['registration_login_email']=$customer['email'];unset($_SESSION['registration_request_id'],$_SESSION['registration_email']);header('Location: ?page=login&registered=1');exit;}
  }catch(Throwable $e){if(($_POST['action']??'')==='register_request')$registerError=$e->getMessage();else $verifyError=$e->getMessage();}
}
// Track legacy/already-open PHP sessions too, so Administrar usuarios always shows the current access.
if(isset($_SESSION['user']) && !zynkoIsImpersonating() && empty($_SESSION['zynko_session_row_id'])){try{$uid=(int)$_SESSION['user']['id'];$ip=$_SERVER['REMOTE_ADDR']??'';$ua=substr($_SERVER['HTTP_USER_AGENT']??'',0,500);$tokenHash=hash('sha256','php:'.session_id().':'.bin2hex(random_bytes(16)));$exp=(new DateTimeImmutable('+12 hours'))->format('Y-m-d H:i:s');$q=appDb()->prepare('INSERT INTO user_sessions(user_id,token_hash,remember_me,ip_address,user_agent,expires_at) VALUES(?,?,0,?,?,?)');$q->execute([$uid,$tokenHash,$ip,$ua,$exp]);$_SESSION['zynko_session_row_id']=(int)appDb()->lastInsertId();}catch(Throwable $e){}}
if(isset($_SESSION['user'],$_SESSION['zynko_session_row_id']) && !zynkoIsImpersonating()){try{$q=appDb()->prepare('SELECT 1 FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>NOW()');$q->execute([(int)$_SESSION['zynko_session_row_id'],(int)$_SESSION['user']['id']]);if(!$q->fetchColumn()){$_SESSION=[];session_destroy();header('Location: ?page=login');exit;}}catch(Throwable $e){}}

if(isset($_SESSION['user']) && ($_GET['action']??'')==='return_platform' && zynkoIsImpersonating()){
  $ctx=$_SESSION['zynko_platform_context'];$_SESSION['user']=$ctx['user'];
  if(!empty($ctx['session_row_id']))$_SESSION['zynko_session_row_id']=(int)$ctx['session_row_id'];else unset($_SESSION['zynko_session_row_id']);
  unset($_SESSION['zynko_platform_context'],$_SESSION['auth_csrf'],$_SESSION['zynko_security_recent']);header('Location: ?page=companies');exit;
}

require_once $root.'/app/Support/MetaGraph.php';
require_once $root.'/app/Services/MessengerLink.php';
if(in_array($_GET['action']??'',['messenger_callback','messenger_begin','messenger_connect','initial_import'],true)){
    header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
    if(empty($_SESSION['user'])){header('Location: ?page=login');exit;}
    $action=$_GET['action'];
    try{
        $pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];$uid=(int)$_SESSION['user']['id'];
        $cfg=envConfig(zynkoEnvFile($root));$graph=zynkoMetaGraph($cfg);
        $plan=zynkoPlanContext($pdo,$tid);
        $scope=$action==='initial_import'?'whatsapp':'messenger';
        $role=$pdo->prepare("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id
            WHERE tu.tenant_id=? AND tu.user_id=? AND tu.role_code IN ('owner','admin') AND u.status='active' AND t.status='active'");
        $role->execute([$tid,$uid]);
        if(!$role->fetchColumn()||zynkoIsImpersonating()||!zynkoPlanAllowsModule($plan,'channels')||!zynkoPlanAllowsChannel($plan,$scope))throw new RuntimeException();
        if($action!=='messenger_callback')assertAuthCsrf();
        if($action==='initial_import'){
            $id=(int)($_POST['channel']??0);
            $result=MetaCoexistence::chooseImport($pdo,$graph,$tid,$id,$cfg,$_POST);
            $notice=$result;
        }else{
            if(!MessengerLink::ready($cfg)||!zynkoChannelCatalogAvailable($pdo,'messenger'))throw new RuntimeException();
            $owner=[$tid,$uid,hash('sha256',authCsrfToken())];
            $id=(int)($_POST['channel']??0);
            if($action==='messenger_begin'){
                if($id){
                    $q=$pdo->prepare("SELECT id FROM channels WHERE tenant_id=? AND id=? AND type='messenger'");
                    $q->execute([$tid,$id]);if(!$q->fetchColumn())throw new RuntimeException();
                }
                zynkoPlanRequireConnection($pdo,$tid,$plan,'messenger',$id);
                $url=MessengerLink::begin($cfg,$owner,$id);
                header('Location: '.$url, true,303);exit;
            }
            if($action==='messenger_callback'){
                MessengerLink::callback($graph,$cfg,$owner,$_GET);
                $notice='Seleccione una página autorizada para continuar.';
            }else{
                $id=MessengerLink::connect($pdo,$graph,$cfg,$owner,(string)($_POST['page_id']??''));
                $notice='Página vinculada. Compruebe la recepción y respuesta en Bandeja.';
            }
        }
        zynkoPlatformAudit($pdo,$action,$tid,$uid,['channel_id'=>$id]);
        $_SESSION['channel_oauth_notice']=['ok'=>true,'message'=>$notice];
    }catch(Throwable $error){
        error_log('ZYNKO '.$action.' '.get_class($error).' line '.$error->getLine());
        $_SESSION['channel_oauth_notice']=['ok'=>false,'message'=>'No se completó la autorización. Revise permisos, vigencia, página y disponibilidad del canal.'];
    }
    header('Location: ?page=channels',true,303);exit;
}

if(($_GET['action']??'')==='threads_oauth_callback'){
  header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
  $flow=$_SESSION['threads_oauth_flow']??[];unset($_SESSION['threads_oauth_flow']);
  if(!isset($_SESSION['user'])){header('Location: ./?page=login',true,303);exit;}
  try{
    $pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];$uid=(int)$_SESSION['user']['id'];
    $scope=$pdo->prepare("SELECT 1 FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id
        WHERE tu.tenant_id=? AND tu.user_id=? AND tu.role_code IN ('owner','admin') AND u.status='active' AND t.status='active'");
    $scope->execute([$tid,$uid]);
    if(!$scope->fetchColumn()||zynkoIsImpersonating()||!zynkoPlanAllowsModule(zynkoPlanContext($pdo,$tid),'channels')
       ||!ThreadsConnector::consume($flow,(string)($_GET['state']??''),$tid,$uid,session_id())||isset($_GET['error']))
        throw new RuntimeException('No se pudo confirmar la autorización de Threads.');
    $connector=new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root)));
    $result=$connector->finish($tid,(int)$flow['id'],(string)($_GET['code']??''));
    zynkoPlatformAudit($pdo,'threads_oauth_connected',$tid,$uid,['channel_id'=>$result['channel_id']]);
    $_SESSION['channel_oauth_notice']=['ok'=>true,'message'=>'Cuenta de Threads autorizada para las funciones concedidas.'];
  }catch(Throwable $error){
    error_log('ZYNKO Threads OAuth '.get_class($error));
    $_SESSION['channel_oauth_notice']=['ok'=>false,'message'=>'No se completó la autorización de Threads. Revise el acceso y vuelva a iniciar la vinculación.'];
  }
  header('Location: ./?page=channels',true,303);exit;
}

if(($_GET['action']??'')==='channel_x_callback'){
  header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
  $flow=$_SESSION['channel_x_flow']??[];unset($_SESSION['channel_x_flow']);
  if(!isset($_SESSION['user'])){header('Location: ?page=login');exit;}
  try{
    if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)||!empty($_GET['error']))throw new RuntimeException('Autorización cancelada o no disponible.');
    $pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];ChannelSchema::ensure($pdo);$q=$pdo->query("SELECT connector_ready AND visible AND linkable FROM channel_connector_catalog WHERE code='x'");if(!(int)$q->fetchColumn())throw new RuntimeException('El conector X no está habilitado.');
    $id=(new ChannelXOAuth($pdo,$root))->finish($flow,$tid,(int)$_SESSION['user']['id'],(string)($_GET['state']??''),(string)($_GET['code']??''),zynkoPlanContext($pdo,$tid,isPlatformOwner()));
    $_SESSION['channel_oauth_notice']=['ok'=>true,'message'=>'Cuenta de X autorizada.','id'=>$id];
  }catch(Throwable $e){$_SESSION['channel_oauth_notice']=['ok'=>false,'message'=>$e instanceof ChannelDispatchException?$e->getMessage():'No se pudo completar la autorización de X. Revise la configuración y repita el proceso.'];}
  header('Location: ?page=channels');exit;
}

if(!function_exists('zynkoXmlText')){
  function zynkoXmlText($value): string { $clean=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',(string)$value);return htmlspecialchars($clean??'', ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
  function zynkoColName(int $n): string { $s=''; while($n>0){$n--; $s=chr(65+($n%26)).$s; $n=intdiv($n,26);} return $s; }
  function zynkoBuildZip(array $files): string {
    $data='';$central='';$offset=0;$count=0;
    foreach($files as $name=>$content){$name=(string)$name;$content=(string)$content;$crc=crc32($content);if($crc<0)$crc+=4294967296;$size=strlen($content);$nameLen=strlen($name);$local=pack('VvvvvvVVVvv',0x04034b50,20,0x0800,0,0,0,$crc,$size,$size,$nameLen,0).$name.$content;$data.=$local;$central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0x0800,0,0,0,$crc,$size,$size,$nameLen,0,0,0,0,0,$offset).$name;$offset+=strlen($local);$count++;}
    $centralOffset=strlen($data);$data.=$central;$centralSize=strlen($central);$data.=pack('VvvvvVVv',0x06054b50,0,0,$count,$count,$centralSize,$centralOffset,0);return $data;
  }
  function zynkoExportXlsx(string $filename,string $title,string $subtitle,array $headers,array $rows,array $widths=[]): void {
    // Configurable options are bounded and never affect the underlying dataset or authorization.
    $customTitle=trim((string)($_GET['excel_title']??''));
    if($customTitle!=='' && (function_exists('mb_strlen')?mb_strlen($customTitle):strlen($customTitle))<=130) $title=$customTitle;
    $paper=in_array($_GET['excel_paper']??'letter',['letter','a4'],true)?($_GET['excel_paper']??'letter'):'letter';
    $orientation=in_array($_GET['excel_orientation']??'landscape',['portrait','landscape'],true)?($_GET['excel_orientation']??'landscape'):'landscape';
    $presentation=in_array($_GET['excel_density']??'comfortable',['compact','comfortable'],true)?($_GET['excel_density']??'comfortable'):'comfortable';
    // Protected by default, with an explicit opt-out in the download dialog.
    $protected=($_GET['excel_protected']??'1')!=='0';
    $operator=substr(trim((string)($_SESSION['user']['name']??$_SESSION['user']['email']??'Usuario autorizado')),0,75);
    $exportDate=date('d/m/Y H:i:s');
    $rowHeight=$presentation==='compact'?19:25;
    $useZipArchive=class_exists('ZipArchive');
    $tmp=$useZipArchive?tempnam(sys_get_temp_dir(),'zynko_xlsx_'):null;
    if($useZipArchive&&$tmp===false){http_response_code(500);exit('No se pudo crear el archivo temporal de Excel.');}
    $zip=null;$files=[];if($useZipArchive){$zip=new ZipArchive();if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){@unlink($tmp);http_response_code(500);exit('No se pudo construir el archivo Excel.');}}
    $addFile=function(string $name,string $content)use(&$zip,&$files,$useZipArchive){if($useZipArchive){if(!$zip->addFromString($name,$content)){throw new RuntimeException('No se pudo agregar '.$name.' al archivo Excel.');}}else{$files[$name]=$content;}};
    $maxCol=zynkoColName(max(1,count($headers)));$lastRow=max(4,4+count($rows));
    $sheet=['<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'];
    $sheet[]='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$maxCol.$lastRow.'"/><sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
    $sheet[]='<cols>';for($i=1;$i<=count($headers);$i++){ $w=max(8,(float)($widths[$i-1]??18));$sheet[]='<col min="'.$i.'" max="'.$i.'" width="'.$w.'" customWidth="1"/>'; }$sheet[]='</cols><sheetData>';
    $sheet[]='<row r="1" ht="30" customHeight="1"><c r="A1" s="1" t="inlineStr"><is><t>'.zynkoXmlText($title).'</t></is></c></row>';
    $sheet[]='<row r="2" ht="22" customHeight="1"><c r="A2" s="2" t="inlineStr"><is><t>'.zynkoXmlText($subtitle).'</t></is></c></row>';
    $sheet[]='<row r="3" ht="20" customHeight="1"><c r="A3" s="3" t="inlineStr"><is><t>'.zynkoXmlText('Registros: '.count($rows).' · Descargado: '.$exportDate.' · Por: '.$operator).'</t></is></c></row>';
    $sheet[]='<row r="4" ht="24" customHeight="1">';foreach($headers as $i=>$h){$c=zynkoColName($i+1).'4';$sheet[]='<c r="'.$c.'" s="4" t="inlineStr"><is><t>'.zynkoXmlText($h).'</t></is></c>';}$sheet[]='</row>';
    $rnum=5;foreach($rows as $ri=>$row){$style=$ri%2===0?5:6;$sheet[]='<row r="'.$rnum.'" ht="'.$rowHeight.'" customHeight="1">';for($i=0;$i<count($headers);$i++){$v=array_values($row)[$i]??'';$c=zynkoColName($i+1).$rnum;$sheet[]='<c r="'.$c.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.zynkoXmlText($v).'</t></is></c>';}$sheet[]='</row>';$rnum++;}
    $sheet[]='</sheetData>'.($protected?'<sheetProtection sheet="1" objects="1" scenarios="1" formatCells="1" formatColumns="1" formatRows="1" insertColumns="1" insertRows="1" deleteColumns="1" deleteRows="1" sort="0" autoFilter="0"/>':'').'<autoFilter ref="A4:'.$maxCol.$lastRow.'"/><mergeCells count="3"><mergeCell ref="A1:'.$maxCol.'1"/><mergeCell ref="A2:'.$maxCol.'2"/><mergeCell ref="A3:'.$maxCol.'3"/></mergeCells><printOptions horizontalCentered="1"/><pageMargins left="0.35" right="0.35" top="0.55" bottom="0.55" header="0.25" footer="0.25"/><pageSetup orientation="'.(($orientation==='portrait')?'portrait':'landscape').'" paperSize="'.(($paper==='a4')?'9':'1').'" fitToWidth="1" fitToHeight="0"/><headerFooter><oddHeader>&amp;L ZYNKO &amp;R '.zynkoXmlText($operator).'</oddHeader><oddFooter>&amp;L '.zynkoXmlText($exportDate).' &amp;C Página &amp;P de &amp;N &amp;R ZYNKO</oddFooter></headerFooter></worksheet>';
    $sheetXml=implode('',$sheet);
    $styles='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="0"/><fonts count="4"><font><sz val="10"/><name val="Aptos"/><family val="2"/><scheme val="minor"/></font><font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Aptos Display"/><family val="2"/></font><font><b/><sz val="11"/><color rgb="FF0F766E"/><name val="Aptos"/><family val="2"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Aptos"/><family val="2"/></font></fonts><fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEAF7F3"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF8FBFA"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFDCE7E4"/></left><right style="thin"><color rgb="FFDCE7E4"/></right><top style="thin"><color rgb="FFDCE7E4"/></top><bottom style="thin"><color rgb="FFDCE7E4"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" horizontal="left"/></xf><xf numFmtId="0" fontId="2" fillId="5" borderId="0" xfId="0"/><xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0"/><xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles><dxfs count="0"/><tableStyles count="0" defaultTableStyle="TableStyleMedium9" defaultPivotStyle="PivotStyleLight16"/></styleSheet>';
    $addFile('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>');
    $addFile('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>');
    $addFile('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr/><bookViews><workbookView xWindow="0" yWindow="0" windowWidth="24000" windowHeight="12000"/></bookViews><sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Reporte!$1:$4</definedName></definedNames><calcPr calcId="191029"/></workbook>');
    $addFile('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $addFile('xl/styles.xml',$styles);$addFile('xl/worksheets/sheet1.xml',$sheetXml);
    $now=gmdate('Y-m-d\TH:i:s\Z');
    $addFile('docProps/core.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>ZYNKO</dc:creator><dc:title>'.zynkoXmlText($title).'</dc:title><dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:modified></cp:coreProperties>');
    $addFile('docProps/app.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>Microsoft Excel</Application><DocSecurity>0</DocSecurity><ScaleCrop>false</ScaleCrop><HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>1</vt:i4></vt:variant></vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>Reporte</vt:lpstr></vt:vector></TitlesOfParts><Company>ZYNKO</Company><LinksUpToDate>false</LinksUpToDate><SharedDoc>false</SharedDoc><HyperlinksChanged>false</HyperlinksChanged><AppVersion>16.0300</AppVersion></Properties>');
    if($useZipArchive){$zip->close();if(!is_file($tmp)||filesize($tmp)<500){@unlink($tmp);http_response_code(500);exit('El archivo Excel no pudo generarse correctamente.');}$xlsxSize=filesize($tmp);}else{$xlsx=zynkoBuildZip($files);$xlsxSize=strlen($xlsx);if($xlsxSize<500){http_response_code(500);exit('El archivo Excel no pudo generarse correctamente.');}}
    while(ob_get_level()>0){@ob_end_clean();}
    $filenameBase=(string)pathinfo($filename,PATHINFO_FILENAME);
    // Unique name on every download (independent of browser's (1), (2) suffixes).
    $filename=$filenameBase.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="'.basename($filename).'"');header('Content-Length: '.$xlsxSize);header('Cache-Control: private, max-age=0, must-revalidate');header('Pragma: public');if($useZipArchive){readfile($tmp);@unlink($tmp);}else{echo $xlsx;}exit;
  }

  function zynkoPdfEsc(string $s): string { $x=@iconv('UTF-8','Windows-1252//TRANSLIT',preg_replace('/\s+/u',' ',trim($s)));if($x===false)$x=$s;return str_replace(["\\","(",")"],["\\\\","\\(","\\)"],$x); }
  function zynkoPdfWrap(string $text,int $max): array { $text=trim(preg_replace('/\s+/u',' ',$text));if($text==='')return [''];$words=preg_split('/\s+/u',$text);$out=[];$line='';foreach($words as $w){$test=$line===''?$w:$line.' '.$w;if((function_exists('mb_strlen')?mb_strlen($test):strlen($test))<=$max)$line=$test;else{if($line!=='')$out[]=$line;$line=$w;}}if($line!=='')$out[]=$line;return $out?:['']; }
  function zynkoExportPdf(string $filename,string $title,string $subtitle,array $cards,string $view='detail'): void {
    $view=$view==='mini'?'mini':'detail';$paper=($_GET['paper']??'letter')==='a4'?'a4':'letter';$landscape=($_GET['orientation']??'portrait')==='landscape';$pageW=$paper==='a4'?595:612;$pageH=$paper==='a4'?842:792;if($landscape)[$pageW,$pageH]=[$pageH,$pageW];$margin=34;$contentTop=$pageH-136;$footerY=28;$gap=12;$cols=$view==='mini'?2:1;$cardW=($pageW-2*$margin-($cols-1)*12)/$cols;$cardH=$view==='mini'?118:112;$xPositions=$view==='mini'?[$margin,$margin+$cardW+12]:[$margin];$rowsPerPage=max(1,(int)floor(($contentTop-55)/($cardH+$gap)));$perPage=$cols*$rowsPerPage;$pages=array_chunk($cards?:[['title'=>'Sin registros','lines'=>['No hay información disponible para este reporte.']]],$perPage);
    $objects=[];$pageObjs=[];$contentObjs=[];$obj=5;foreach($pages as $_){$pageObjs[]=$obj++;$contentObjs[]=$obj++;}$objects[1]='<< /Type /Catalog /Pages 2 0 R >>';$objects[2]='<< /Type /Pages /Kids [ '.implode(' ',array_map(fn($n)=>$n.' 0 R',$pageObjs)).' ] /Count '.count($pageObjs).' >>';$objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';$objects[4]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    foreach($pages as $pi=>$pageCards){$bannerY=$pageH-88;$titleY=$pageH-34;$metaY=$pageH-128;$metaTextY=$pageH-118;$bodyWidth=$pageW-2*$margin;$stream="q\n0.059 0.463 0.431 rg\n0 $bannerY $pageW 88 re f\nQ\nBT\n/F4 20 Tf\n1 1 1 rg\n36 $titleY Td\n(".zynkoPdfEsc($title).") Tj\n/F3 9 Tf\n0 -24 Td\n(".zynkoPdfEsc($subtitle).") Tj\nET\nq\n0.933 0.973 0.961 rg\n34 $metaY $bodyWidth 28 re f\nQ\nBT\n/F4 8 Tf\n0.16 0.35 0.33 rg\n44 $metaTextY Td\n(".zynkoPdfEsc('Vista '.($view==='mini'?'miniatura':'detalle').' · Total '.count($cards).' · Generado '.date('d/m/Y H:i').' · Página '.($pi+1).' de '.count($pages)).") Tj\nET\n";
      foreach($pageCards as $idx=>$card){$col=$idx%$cols;$row=intdiv($idx,$cols);$x=$xPositions[$col];$y=$contentTop-($row+1)*$cardH-$row*$gap+12;$stream.="q\n0.985 0.992 0.990 rg\n$x $y $cardW $cardH re f\n0.84 0.90 0.89 RG\n$x $y $cardW $cardH re S\nQ\nBT\n/F4 ".($view==='mini'?10:11)." Tf\n0.06 0.13 0.20 rg\n".($x+14).' '.($y+$cardH-24)." Td\n(".zynkoPdfEsc((string)($card['title']??'')).") Tj\n/F3 8 Tf\n0.25 0.34 0.42 rg\n"; $dy=16;$maxChars=$view==='mini'?48:92;$maxLines=$view==='mini'?5:4;$written=0;foreach(($card['lines']??[]) as $line){foreach(zynkoPdfWrap((string)$line,$maxChars) as $wl){if($written>=$maxLines)break 2;$stream.="0 -$dy Td\n(".zynkoPdfEsc($wl).") Tj\n";$written++;}}$stream.="ET\n";}
      $lineEndX=$pageW-34;$stream.="q\n0.84 0.90 0.91 RG\n34 42 m $lineEndX 42 l S\nQ\nBT\n/F3 7 Tf\n0.42 0.50 0.57 rg\n36 $footerY Td\n(".zynkoPdfEsc('ZYNKO · Reporte ejecutivo · uso administrativo').") Tj\nET\n";$objects[$contentObjs[$pi]]='<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."endstream";$objects[$pageObjs[$pi]]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.$pageW.' '.$pageH.'] /Resources << /Font << /F3 3 0 R /F4 4 0 R >> >> /Contents '.$contentObjs[$pi].' 0 R >>';}
    ksort($objects);$pdf="%PDF-1.4\n";$offset=[0=>0];foreach($objects as $n=>$body){$offset[$n]=strlen($pdf);$pdf.=$n." 0 obj\n".$body."\nendobj\n";}$xref=strlen($pdf);$max=max(array_keys($objects));$pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";for($i=1;$i<=$max;$i++)$pdf.=sprintf('%010d 00000 n ', $offset[$i]??0)."\n";$pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";header('Content-Type: application/pdf');header('Content-Disposition: '.(!empty($_GET['preview'])?'inline':'attachment').'; filename="'.$filename.'"');header('Content-Length: '.strlen($pdf));header('Cache-Control: no-store');echo $pdf;exit;
  }
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['mail_history_export_excel','mail_history_export_pdf'],true)){
  $tenantId=(int)($_SESSION['user']['tenant_id']??0);
  if($tenantId<=0||!zynkoCanReadAdministrativeHistory()||!zynkoPlanAllowsModule(zynkoPlanContext(appDb(),$tenantId,isPlatformOwner()),'email')){http_response_code(403);exit('No autorizado.');}
  $filter=trim(mb_substr((string)($_GET['mail_q']??''),0,120));
  $sql="SELECT id,recipient,subject,status,provider,error_message,metadata_json,created_at FROM notification_log WHERE tenant_id=? AND channel='email'";
  $params=[$tenantId];
  if($filter!==''){$sql.=" AND (subject LIKE ? OR recipient LIKE ? OR provider LIKE ? OR status LIKE ? OR error_message LIKE ? OR metadata_json LIKE ?)";$match='%'.$filter.'%';array_push($params,$match,$match,$match,$match,$match,$match);}
  $sql.=' ORDER BY id DESC';$st=appDb()->prepare($sql);$st->execute($params);
  $labels=['sent'=>'Aceptado por el proveedor','failed'=>'No enviado','skipped'=>'Omitido','queued'=>'Pendiente'];$rows=[];$cards=[];
  while($r=$st->fetch(PDO::FETCH_ASSOC)){
    $metadata=json_decode((string)($r['metadata_json']??''),true);$metadata=is_array($metadata)?$metadata:[];
    $status=$labels[(string)$r['status']]??(string)$r['status'];$sender=(string)($metadata['sender']??'');
    $rows[]=[(string)$r['id'],(string)$r['created_at'],(string)$r['subject'],(string)$r['recipient'],$sender,(string)$r['provider'],$status,(string)$r['error_message']];
    $cards[]=['title'=>(string)$r['subject'],'lines'=>['Fecha: '.$r['created_at'].' · Estado: '.$status,'Para: '.(string)$r['recipient'].' · Proveedor: '.$r['provider'],'Desde: '.$sender,'Detalle: '.(string)($r['error_message']??'')]];
  }
  $stamp=date('Y-m-d');$company=(string)($_SESSION['user']['company']??'Empresa');$caption=$company.($filter!==''?' · Búsqueda: '.$filter:' · Historial completo');
  if(($_GET['action']??'')==='mail_history_export_pdf')zynkoExportPdf('ZYNKO_Historial_Correos_'.$stamp.'.pdf','ZYNKO · Historial de notificaciones',$caption,$cards,'detail');
  zynkoExportXlsx('ZYNKO_Historial_Correos_'.$stamp.'.xlsx','ZYNKO · Historial de notificaciones',$caption,['ID','Fecha y hora','Asunto','Destinatario','Remitente','Proveedor','Estado','Detalle / Error'],$rows,[10,22,40,36,36,18,26,54]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['api_history_export_excel','api_history_export_pdf'],true)){
  $tid=(int)$_SESSION['user']['tenant_id'];$ctx=zynkoPlanContext(appDb(),$tid,isPlatformOwner());
  if(!zynkoCanReadAdministrativeHistory()||!zynkoPlanAllowsModule($ctx,'api')){http_response_code(403);exit('No autorizado.');}
  $filter=mb_substr(trim((string)($_GET['history_q']??'')),0,120);
  $sql="SELECT h.id,h.created_at,h.destination,h.delivery_mode,k.name integration,ch.name channel_name,m.status,o.state queue_state,o.last_error,m.uuid FROM api_message_history h JOIN messages m ON m.id=h.message_id AND m.tenant_id=h.tenant_id JOIN channels ch ON ch.id=h.channel_id AND ch.tenant_id=h.tenant_id LEFT JOIN api_keys k ON k.id=h.api_key_id AND k.tenant_id=h.tenant_id LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id WHERE h.tenant_id=?";$args=[$tid];
  if($filter!==''){$sql.=' AND (h.destination LIKE ? OR k.name LIKE ? OR m.uuid LIKE ? OR ch.name LIKE ?)';$like='%'.$filter.'%';array_push($args,$like,$like,$like,$like);}
  $sql.=' ORDER BY h.id DESC';$q=appDb()->prepare($sql);$q->execute($args);$data=[];$cards=[];
  foreach($q->fetchAll() as $r){$row=[(string)$r['id'],(string)$r['created_at'],(string)$r['destination'],(string)$r['integration'],(string)$r['channel_name'],(string)$r['delivery_mode'],(string)$r['status'],(string)$r['queue_state'],(string)$r['last_error'],(string)$r['uuid']];$data[]=$row;$cards[]=['title'=>$r['integration'].' · '.$r['destination'],'lines'=>['Fecha: '.$r['created_at'].' · Canal: '.$r['channel_name'],'Modo: '.$r['delivery_mode'].' · Estado: '.$r['status'].' / '.$r['queue_state'],'UUID: '.$r['uuid'].' · Error: '.($r['last_error']?:'Ninguno')]];}
  $cap=(string)($_SESSION['user']['company']??'Empresa').' · Historial API'.($filter!==''?' · Filtro: '.$filter:'');
  if($_GET['action']==='api_history_export_pdf')zynkoExportPdf('ZYNKO_Envios_API.pdf','ZYNKO · Historial de envíos API',$cap,$cards);
  zynkoExportXlsx('ZYNKO_Envios_API.xlsx','ZYNKO · Historial de envíos API',$cap,['ID','Fecha','Destino','Integración','Canal','Modo','Estado','Cola','Error','UUID'],$data,[9,23,23,22,20,19,16,17,40,40]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['plans_export','plans_export_excel','plans_export_pdf'],true)){
  if(!isPlatformOwner()){http_response_code(403);exit('No autorizado.');}
  $rows=appDb()->query('SELECT name,monthly_price,currency,max_users,max_channels,distinct_external_types,max_webchat_sites,max_daily_chats,max_monthly_chats,external_ai_included,is_featured,featured_label,is_available,availability_label,external_ai_monthly_tokens,external_ai_channels_json,allowed_channels_json,features_json,active,is_default_free FROM subscription_plans ORDER BY is_default_free DESC,monthly_price,name')->fetchAll();$stamp=date('Y-m-d');$action=$_GET['action'];
  $data=[];$cards=[];foreach($rows as $r){$aiChannels=implode(', ',zynkoDecodeList($r['external_ai_channels_json']??null));$channels=implode(', ',zynkoDecodeList($r['allowed_channels_json']??null));$features=implode(' | ',zynkoDecodeList($r['features_json']??null));$data[]=[(string)$r['name'],number_format((float)$r['monthly_price'],2,'.',''),(string)$r['currency'],$r['max_users']?:'Ilimitados',(zynkoPlanExternalConnectionLimit($r)??'Ilimitadas'),$r['max_webchat_sites']?:'Ilimitados',$r['max_daily_chats']?:'Ilimitados',$r['max_monthly_chats']?:'Ilimitados',!empty($r['external_ai_included'])?'Sí':'No',!empty($r['is_featured'])?'Sí':'No',(string)($r['featured_label']??''),!empty($r['is_available'])?'Disponible':'Próximamente',(string)($r['availability_label']??''),$r['external_ai_monthly_tokens']?:'Ilimitados',$channels,$features,!empty($r['active'])?'Activo':'Inactivo',!empty($r['is_default_free'])?'Sí':'No'];$cards[]=['title'=>$r['name'].' · '.$r['currency'].' '.number_format((float)$r['monthly_price'],2).'/mes','lines'=>['Estado: '.(!empty($r['active'])?'Activo':'Inactivo').' · Contratación: '.(!empty($r['is_available'])?'Disponible':'Próximamente').' · Predeterminado: '.(!empty($r['is_default_free'])?'Sí':'No'),'Usuarios: '.($r['max_users']?:'Ilimitados').' · Conexiones externas: '.(zynkoPlanExternalConnectionLimit($r)??'Ilimitadas').' · Sitios: '.($r['max_webchat_sites']?:'Ilimitados'),'Chats/día: '.($r['max_daily_chats']?:'Ilimitados').' · Chats/mes: '.($r['max_monthly_chats']?:'Ilimitados').' · IA externa: '.(!empty($r['external_ai_included'])?'Sí':'No'),'Canales: '.($channels?:'NIVO Web Chat')]];}
  if($action==='plans_export_pdf')zynkoExportPdf('ZYNKO_Planes_'.$stamp.'.pdf','ZYNKO · Planes disponibles','Administración comercial',$cards,$_GET['view']??'detail');
  zynkoExportXlsx('ZYNKO_Planes_'.$stamp.'.xlsx','ZYNKO · Planes disponibles','Administración comercial',['Plan','Precio mensual','Moneda','Usuarios','Conexiones externas','Sitios NIVO Web Chat','Chats/día','Chats/mes','IA externa','Destacado','Etiqueta destacada','Disponibilidad','Etiqueta disponibilidad','Tokens IA/mes','Canales incluidos','Características','Estado','Predeterminado'],$data,[24,15,10,12,16,18,14,14,12,12,20,16,22,15,30,38,12,15]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['users_export_excel','users_export_pdf'],true)){
  $tid=(int)($_SESSION['user']['tenant_id']??0);if(!$tid||!zynkoCanReadAdministrativeHistory()||!zynkoPlanAllowsModule(zynkoPlanContext(appDb(),$tid,isPlatformOwner()),'users')){http_response_code(403);exit('No autorizado.');}
  $q=appDb()->prepare("SELECT u.name,u.email,u.status,tu.role_code,tu.is_owner,u.created_at,
  CASE WHEN NOT EXISTS(SELECT 1 FROM tenant_users other WHERE other.user_id=u.id AND other.tenant_id<>tu.tenant_id)
    AND (?='owner' OR (tu.is_owner=0 AND tu.role_code<>'owner')) THEN u.last_login_at END AS last_login_at,
  CASE WHEN NOT EXISTS(SELECT 1 FROM tenant_users other WHERE other.user_id=u.id AND other.tenant_id<>tu.tenant_id)
    AND (?='owner' OR (tu.is_owner=0 AND tu.role_code<>'owner'))
    THEN (SELECT COUNT(*) FROM user_sessions s WHERE s.user_id=u.id AND s.revoked_at IS NULL AND s.expires_at>NOW()) END AS active_sessions FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? ORDER BY tu.is_owner DESC,FIELD(tu.role_code,'owner','admin','supervisor','agent'),u.name");$role=(string)$_SESSION['user']['role'];$q->execute([$role,$role,$tid]);$rows=$q->fetchAll();$action=$_GET['action'];$stamp=date('Y-m-d');$company=(string)($_SESSION['user']['company']??'Empresa');$data=[];$cards=[];
  foreach($rows as $r){$data[]=[(string)$r['name'],(string)$r['email'],ucfirst((string)$r['role_code']),$r['status']==='active'?'Activo':'Deshabilitado',!empty($r['is_owner'])?'Sí':'No',(string)$r['active_sessions'],$r['last_login_at']?:'Sin acceso',$r['created_at']?:''];$cards[]=['title'=>(string)$r['name'],'lines'=>[(string)$r['email'],'Rol: '.ucfirst((string)$r['role_code']).' · Estado: '.($r['status']==='active'?'Activo':'Deshabilitado').' · Principal: '.(!empty($r['is_owner'])?'Sí':'No'),'Sesiones activas: '.$r['active_sessions'].' · Último acceso: '.($r['last_login_at']?:'Sin acceso'),'Creado: '.($r['created_at']?:'N/D')]];}
  if($action==='users_export_pdf')zynkoExportPdf('ZYNKO_Usuarios_'.$stamp.'.pdf','ZYNKO · Directorio de usuarios',$company,$cards,$_GET['view']??'detail');
  zynkoExportXlsx('ZYNKO_Usuarios_'.$stamp.'.xlsx','ZYNKO · Directorio de usuarios',$company,['Usuario','Correo','Rol','Estado','Principal','Sesiones activas','Último acceso','Creado'],$data,[24,34,16,16,12,16,22,20]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['roles_export_excel','roles_export_pdf'],true)){
 $tid=(int)($_SESSION['user']['tenant_id']??0);if($tid<=0||zynkoIsImpersonating()||!zynkoPlanAllowsModule(zynkoPlanContext(appDb(),$tid,isPlatformOwner()),'users')){http_response_code(403);exit('No autorizado.');}
 $role=(string)($_SESSION['user']['role']??'');if(!in_array($role,['owner','admin','supervisor'],true)){http_response_code(403);exit('No autorizado.');}
 $q=appDb()->prepare("SELECT tu.role_code,COUNT(*) total,SUM(CASE WHEN u.status='active' THEN 1 ELSE 0 END) enabled FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? GROUP BY tu.role_code ORDER BY tu.role_code");$q->execute([$tid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 $data=[];$cards=[];foreach($rows as $row){$data[]=[ucfirst((string)$row['role_code']),(string)$row['total'],(string)$row['enabled']];$cards[]=['title'=>ucfirst((string)$row['role_code']),'lines'=>['Usuarios: '.$row['total'],'Activos: '.$row['enabled']]];}
 $stamp=date('Y-m-d');if(($_GET['action']??'')==='roles_export_pdf')zynkoExportPdf('ZYNKO_Roles_'.$stamp.'.pdf','ZYNKO · Roles de usuarios','Resumen por rol',$cards,$_GET['view']??'detail');
 zynkoExportXlsx('ZYNKO_Roles_'.$stamp.'.xlsx','ZYNKO · Roles de usuarios','Resumen por rol',['Rol','Usuarios','Activos'],$data,[28,17,17]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['departments_export_excel','departments_export_pdf'],true)){
 $tid=(int)($_SESSION['user']['tenant_id']??0);if($tid<=0||zynkoIsImpersonating()||!zynkoPlanAllowsModule(zynkoPlanContext(appDb(),$tid,isPlatformOwner()),'users')){http_response_code(403);exit('No autorizado.');}
 $role=(string)($_SESSION['user']['role']??'');if(!in_array($role,['owner','admin','supervisor'],true)){http_response_code(403);exit('No autorizado.');}
 $sql='SELECT t.name department,t.active,dm.user_id,dm.is_supervisor,dm.max_active,u.name AS member_name,u.email FROM teams t LEFT JOIN department_members dm ON dm.team_id=t.id AND dm.tenant_id=t.tenant_id AND dm.enabled=1 LEFT JOIN users u ON u.id=dm.user_id WHERE t.tenant_id=?';
 $params=[$tid];if($role==='supervisor'){$sql.=' AND EXISTS (SELECT 1 FROM department_members me WHERE me.tenant_id=t.tenant_id AND me.team_id=t.id AND me.user_id=? AND me.enabled=1 AND me.is_supervisor=1)';$params[]=(int)$_SESSION['user']['id'];}
 $sql.=' ORDER BY t.name,u.name';$st=appDb()->prepare($sql);$st->execute($params);$rows=$st->fetchAll(PDO::FETCH_ASSOC);$data=[];$cards=[];
 foreach($rows as $r){$type=!empty($r['is_supervisor'])?'Supervisor':'Agente';$data[]=[(string)$r['department'],!empty($r['active'])?'Activo':'Inactivo',(string)($r['member_name']??'Sin integrantes'),(string)($r['email']??''),$r['user_id']?$type:'—',$r['user_id']?(string)$r['max_active']:'—'];$cards[]=['title'=>(string)$r['department'].' · '.($r['member_name']??'Sin integrantes'),'lines'=>['Estado: '.(!empty($r['active'])?'Activo':'Inactivo'),'Usuario: '.($r['email']??'N/D'),'Responsabilidad: '.($r['user_id']?$type:'Sin integrantes').' · Capacidad: '.($r['max_active']??'—')]];}
 $stamp=date('Y-m-d');if(($_GET['action']??'')==='departments_export_pdf')zynkoExportPdf('ZYNKO_Departamentos_'.$stamp.'.pdf','ZYNKO · Departamentos y supervisores','Personal y áreas de atención',$cards,$_GET['view']??'detail');
 zynkoExportXlsx('ZYNKO_Departamentos_'.$stamp.'.xlsx','ZYNKO · Departamentos y supervisores','Personal y áreas de atención',['Departamento','Estado','Integrante','Correo','Responsabilidad','Capacidad'],$data,[30,16,27,37,20,14]);
}

if(isset($_SESSION['user']) && in_array($_GET['action']??'',['companies_export_excel','companies_export_pdf'],true)){
  if(!isPlatformOwner()){http_response_code(403);exit('No autorizado.');}
  $sql="SELECT t.name,t.business_id,t.contact_phone,t.status,t.created_at,sp.name plan_name,ts.status subscription_status,(SELECT COUNT(*) FROM tenant_users tu WHERE tu.tenant_id=t.id) user_count,(SELECT COUNT(*) FROM channels c WHERE c.tenant_id=t.id) channel_count,(SELECT u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=t.id ORDER BY tu.is_owner DESC,tu.user_id LIMIT 1) owner_name,(SELECT u.email FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=t.id ORDER BY tu.is_owner DESC,tu.user_id LIMIT 1) owner_email FROM tenants t LEFT JOIN tenant_subscriptions ts ON ts.tenant_id=t.id LEFT JOIN subscription_plans sp ON sp.id=ts.plan_id ORDER BY t.created_at DESC,t.name";$rows=appDb()->query($sql)->fetchAll();$action=$_GET['action'];$stamp=date('Y-m-d');$data=[];$cards=[];
  foreach($rows as $r){$data[]=[(string)$r['name'],$r['business_id']?:'N/D',$r['contact_phone']?:'N/D',ucfirst((string)$r['status']),$r['plan_name']?:'Sin plan',$r['subscription_status']?:'Sin estado',$r['owner_name']?:'Sin propietario',$r['owner_email']?:'Sin correo',(string)$r['user_count'],(string)$r['channel_count'],$r['created_at']?:''];$cards[]=['title'=>(string)$r['name'],'lines'=>['Estado: '.ucfirst((string)$r['status']).' · Plan: '.($r['plan_name']?:'Sin plan').' · Suscripción: '.($r['subscription_status']?:'Sin estado'),'RTN/ID: '.($r['business_id']?:'N/D').' · Tel: '.($r['contact_phone']?:'N/D'),'Propietario: '.($r['owner_name']?:'N/D').' · '.($r['owner_email']?:'N/D'),'Usuarios: '.$r['user_count'].' · Canales: '.$r['channel_count'].' · Creada: '.($r['created_at']?:'N/D')]];}
  if($action==='companies_export_pdf')zynkoExportPdf('ZYNKO_Empresas_'.$stamp.'.pdf','ZYNKO · Directorio de empresas','Administración central de plataforma',$cards,$_GET['view']??'detail');
  zynkoExportXlsx('ZYNKO_Empresas_'.$stamp.'.xlsx','ZYNKO · Directorio de empresas','Administración central de plataforma',['Empresa','RTN / ID','Teléfono','Estado','Plan','Suscripción','Propietario','Correo','Usuarios','Canales','Creada'],$data,[26,18,18,14,18,16,24,34,11,11,20]);
}


if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='integration_connection_change'){
  header('Cache-Control: no-store');
  $user=$_SESSION['user']??[];
  if(!in_array($user['role']??'',['owner','admin'],true)||zynkoIsImpersonating()){
    http_response_code(403);jsonOut(false,'Acceso no autorizado.');
  }
  try{
    assertAuthCsrf();
    $pdo=appDb();
    $tenant=(int)$user['tenant_id'];
    $op=(string)($_POST['operation']??'');
    $plan=zynkoPlanContext($pdo,$tenant,false);
    if(($op==='catalog'&&!isMainOwnerOnly())||($op!=='catalog'&&!zynkoPlanAllowsModule($plan,'integrations'))){
      http_response_code(403);jsonOut(false,'La cuenta o el plan no permiten esta operación.');
    }
    require_once $root.'/app/Services/IntegrationConnections.php';
    $service=new IntegrationConnections($pdo,$tenant,(int)$user['id'],$root,envConfig(zynkoEnvFile($root)),zynkoPlanAllowsModule($plan,'api'));
    if($op==='catalog'){
      $service->catalogChange((string)($_POST['product_code']??''),($_POST['enabled']??'')==='1');
      $data=[];
    }elseif(in_array($op,['nivo_policy','nivo_revoke'],true)){
      if($op==='nivo_policy'&&(!zynkoPlanAllowsModule($plan,'api')||!zynkoPlanAllowsModule($plan,'chatbot'))){
        http_response_code(403);jsonOut(false,'El plan no permite configurar NIVO privado.');
      }
      $choices=$_POST['nivo_grants']??[];
      if(!is_array($choices)||count($choices)>300||array_filter($choices,static fn($value)=>!is_string($value)))
        throw new DomainException('Capacidades seleccionadas inválidas.');
      $registry=new NivoNativeRegistry($pdo,envConfig(zynkoEnvFile($root)));
      $data=['id'=>$registry->change($tenant,(int)$user['id'],(string)($_POST['installation_ref']??''),$op,
        (int)($_POST['revision']??0),$choices,$op==='nivo_policy'&&($_POST['enabled']??'')==='1')];
    }else{
      $data=$service->change($op,$_POST);
    }
    $data['operation']=$op;
    $data['id']=$data['id']??(int)($_POST['connection_id']??0);
    jsonOut(true,(string)($data['detail']??'Cambio registrado.'),$data);
  }catch(DomainException $e){
    http_response_code(422);jsonOut(false,$e->getMessage());
  }catch(PDOException $e){
    http_response_code(409);jsonOut(false,'No se pudo guardar. Revisa el esquema y que la instalación no esté duplicada.');
  }catch(RuntimeException $e){
    http_response_code(422);jsonOut(false,'No se pudo completar la operación. Revisa la sesión o configuración privada.');
  }
}

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_SESSION['user']) && str_starts_with($_POST['action']??'','ajax_')===false && isset($_SERVER['HTTP_X_ZYNKO_AJAX'])){
 try{$pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];$action=$_POST['action']??'';$planCtx=zynkoPlanContext($pdo,$tid,isPlatformOwner());
 if(in_array($action,['client_save','client_interests','client_archive','client_restore','client_opportunity','client_product','client_followup_save','client_followup_done'],true)){
    require_once $root.'/app/Support/InboxFollowup.php';
    $role=$_SESSION['user']['role']??'';
    $actor=(int)$_SESSION['user']['id'];
    $manageAll=in_array($role,['owner','admin','supervisor'],true);
    if(zynkoIsImpersonating()||!in_array($role,ClientDirectory::ROLES,true)||!zynkoPlanAllowsModule($planCtx,'inbox')||
        (in_array($action,['client_archive','client_restore','client_product'],true)&&!in_array($role,['owner','admin'],true))){
        http_response_code(403);jsonOut(false,'Acceso no autorizado.');
    }
    assertAuthCsrf();
    $clients=new ClientDirectory($pdo,$tid);
    $client=(int)($_POST['contact_id']??0);$data=[];
    try{
        if($action==='client_save')$client=$clients->saveContact($actor,$_POST);
        elseif($action==='client_product')$clients->saveProduct($_POST);
        elseif($action==='client_opportunity')$data['opportunity_id']=$clients->saveOpportunity($client,$actor,$_POST);
        elseif($action==='client_followup_save')$data['followup_id']=InboxFollowup::save($pdo,$tid,$actor,$_POST,$manageAll);
        elseif($action==='client_followup_done')InboxFollowup::complete($pdo,$tid,$client,(int)($_POST['followup_id']??0),$actor,$manageAll);
        else $clients->changeContact($client,$actor,$action,$_POST);
    }catch(DomainException $error){http_response_code(422);jsonOut(false,zynkoUiText($error->getMessage()));}
    jsonOut(true,zynkoUiText('Cambio guardado.'),$data+['contact_id'=>$client]);
 }
 if(in_array($action,['channel_save','channel_validate','channel_qr_start','channel_templates_list','channel_template_create','channel_template_update','channel_template_delete','channel_qr_pair','channel_qr_unlink','channel_x_start','channel_metrics','channel_cloud_register','channel_disconnect','meta_signup_exchange','meta_signup_verify','message_send','inbox_message_retry','inbox_message_info','inbox_forward_targets'],true))ChannelSchema::ensure($pdo);
  if($action==='nivo_flow'){
   require_once $root.'/app/Support/NivoFlowRoutes.php';
   NivoFlowRoutes::handle($pdo,$tid,(int)$_SESSION['user']['id'],$planCtx);
  }
  $directoryActions=['user_create','user_update','user_avatar','user_reset_password','user_sessions_list','user_revoke_sessions','user_session_revoke'];
  if(in_array($action,$directoryActions,true)){
   $actorRole=(string)($_SESSION['user']['role']??'');
   $targetUser=(int)($_POST['user_id']??0);
   $ownAvatar=$action==='user_avatar'&&$targetUser===(int)$_SESSION['user']['id'];
   if((!$ownAvatar&&!in_array($actorRole,['owner','admin'],true))||zynkoIsImpersonating()){
    jsonOut(false,'No autorizado.');
   }
   if($action!=='user_create'&&$targetUser>0){
    $member=$pdo->prepare('SELECT m.role_code,m.is_owner,
        EXISTS(SELECT 1 FROM tenant_users other WHERE other.user_id=m.user_id AND other.tenant_id<>m.tenant_id) AS shared_account
        FROM tenant_users m WHERE m.tenant_id=? AND m.user_id=?');
    $member->execute([$tid,$targetUser]);
    $membership=$member->fetch(PDO::FETCH_ASSOC);
    if(!$membership||($actorRole!=='owner'&&((int)$membership['is_owner']===1||$membership['role_code']==='owner'))){
     jsonOut(false,'No autorizado.');
    }
    if(!$ownAvatar && (int)$membership['shared_account']===1){
     http_response_code(403);
     jsonOut(false,zynkoUiText('Esta cuenta pertenece a más de una empresa. Los cambios de cuenta y sesiones requieren administración de plataforma.'));
    }
   }
  }
  $sensitiveActions=['integration_save','integration_webhook_control','threads_oauth_start','api_key_create','api_key_rotate','api_key_revoke','channel_save','company_user_temp_password','company_user_role','user_reset_password','api_key_policy_save','channel_disconnect','user_update','user_revoke_sessions','user_session_revoke','env_save','env_full_save','functional_probe_save','functional_probe_revoke','administrative_maintenance_enable'];
  if(in_array($action,$sensitiveActions,true)){
   if(!zynkoHasRecentSecurityProof()){
    header('X-ZYNKO-Identity-Required: 1');
    header('Cache-Control: no-store, private');
    jsonOut(false,'Confirma tu identidad en Seguridad de la cuenta y vuelve a intentar esta operación.',[
      'reauth_required'=>true,
      'requires_factor'=>zynkoAccountSecurity()->hasAuthenticator((int)$_SESSION['user']['id']),
      'security_url'=>'?page=security&security_panel=confirmar-identidad'
    ]);
   }
   $requestToken=(string)($_SERVER['HTTP_X_ZYNKO_IDENTITY_CSRF']??'');
   if($requestToken===''||!hash_equals(authCsrfToken(),$requestToken)){
    jsonOut(false,'La sesión del formulario venció. Actualiza la página e inténtalo nuevamente.');
   }
  }
  if(str_starts_with($action,'company_')){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede gestionar empresas.');
   if($action==='company_create'){
    $name=mb_substr(trim((string)($_POST['company_name']??'')),0,160);$business=mb_substr(trim((string)($_POST['business_id']??'')),0,80);$phone=mb_substr(trim((string)($_POST['contact_phone']??'')),0,50);$ownerName=mb_substr(trim((string)($_POST['owner_name']??'')),0,160);$email=strtolower(trim((string)($_POST['owner_email']??'')));$plan=(int)($_POST['plan_id']??0);
    if(mb_strlen($name)<2)throw new RuntimeException('Ingresa el nombre de la empresa.');if(mb_strlen($ownerName)<3)throw new RuntimeException('Ingresa el nombre del usuario principal.');if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Ingresa un correo válido.');
    $q=$pdo->prepare('SELECT id FROM users WHERE email=? LIMIT 1');$q->execute([$email]);if($q->fetchColumn())throw new RuntimeException('Ese correo ya está registrado en ZYNKO.');if($business!==''){$q=$pdo->prepare('SELECT id FROM tenants WHERE business_id=? LIMIT 1');$q->execute([$business]);if($q->fetchColumn())throw new RuntimeException('La identificación fiscal ya pertenece a otra empresa.');}
    $q=$pdo->prepare('SELECT id FROM subscription_plans WHERE id=? AND active=1');$q->execute([$plan]);if(!$q->fetchColumn()){$plan=zynkoFreePlanId($pdo);}if(!$plan)throw new RuntimeException('No hay un plan disponible para asignar.');
    $pdo->beginTransaction();try{$slug=zynkoUniqueTenantSlug($pdo,$name);$pdo->prepare("INSERT INTO tenants(uuid,name,business_id,contact_phone,registration_source,slug,status,locale,bot_name) VALUES(?,?,?,?,? ,?,'active','es','NIVO')")->execute([uuid4(),$name,$business?:null,$phone?:null,'admin',$slug]);$newTid=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO users(uuid,name,email,email_verified_at,password_hash,locale,status) VALUES(?,?,?,NOW(),?,'es','active')")->execute([uuid4(),$ownerName,$email,ZynkoPasswords::hash(bin2hex(random_bytes(32)))]);$newUid=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO tenant_users(tenant_id,user_id,role_code,is_owner) VALUES(?,?,'owner',1)")->execute([$newTid,$newUid]);$pdo->prepare("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at) VALUES(?,?,'active',NOW())")->execute([$newTid,$plan]);zynkoApplyPlanEntitlements($pdo,$newTid,$plan);$pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,display_address,status,settings_json) VALUES(?,?, 'webchat','NIVO Web Chat','NIVO Web Chat','connected','{}')")->execute([$newTid,uuid4()]);$channelId=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO webchat_widgets(tenant_id,channel_id,name,public_key,enabled,position,display_mode,accent_color,welcome_title,assistant_subtitle,welcome_message,ask_name,ask_email,profile_required,allow_multiple_domains,created_by) VALUES(?,?,'NIVO Web Chat',?,1,'bottom-right','launcher','#0F766E','¡Hola! Soy NIVO',?,'¿En qué puedo ayudarte hoy?',1,0,0,0,?)")->execute([$newTid,$channelId,bin2hex(random_bytes(20)),'Asistente virtual de '.$name,$newUid]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    zynkoPlatformAudit($pdo,'company.create',$newTid,$newUid,['company'=>$name,'plan_id'=>$plan]);
    $invite=zynkoInviteNewUser($newUid,$newTid,$email);
    jsonOut(true,$invite?'Empresa creada. El proveedor aceptó el enlace de acceso.':'Empresa creada. El enlace de acceso quedó pendiente. Puedes reenviarlo desde Acciones.',['tenant_id'=>$newTid]);
   }
   if($action==='company_update'){
    $companyId=(int)($_POST['tenant_id']??0);if(!$companyId)throw new RuntimeException('Empresa inválida.');$q=$pdo->prepare('SELECT * FROM tenants WHERE id=?');$q->execute([$companyId]);$before=$q->fetch();if(!$before)throw new RuntimeException('Empresa no encontrada.');$name=mb_substr(trim((string)($_POST['company_name']??'')),0,160);$business=mb_substr(trim((string)($_POST['business_id']??'')),0,80);$phone=mb_substr(trim((string)($_POST['contact_phone']??'')),0,50);$status=(string)($_POST['status']??'active');if(!in_array($status,['trial','active','past_due','suspended','closed'],true))$status='active';if($companyId===mainTenantId()&&in_array($status,['suspended','closed'],true))throw new RuntimeException('No puedes suspender o cerrar la empresa principal de la plataforma.');if($name==='')throw new RuntimeException('El nombre es obligatorio.');if($business!==''){$q=$pdo->prepare('SELECT id FROM tenants WHERE business_id=? AND id<>? LIMIT 1');$q->execute([$business,$companyId]);if($q->fetchColumn())throw new RuntimeException('La identificación fiscal ya pertenece a otra empresa.');}$pdo->prepare('UPDATE tenants SET name=?,business_id=?,contact_phone=?,status=? WHERE id=?')->execute([$name,$business?:null,$phone?:null,$status,$companyId]);zynkoPlatformAudit($pdo,'company.update',$companyId,null,['before_status'=>$before['status'],'status'=>$status]);jsonOut(true,'Empresa actualizada correctamente.');
   }
   if($action==='company_user_manage'){
    $companyId=(int)($_POST['tenant_id']??0);$uid=(int)($_POST['user_id']??0);$role=(string)($_POST['role']??'agent');$status=(string)($_POST['status']??'active');if(!in_array($role,['owner','admin','supervisor','agent'],true))throw new RuntimeException('Rol inválido.');if(!in_array($status,['active','disabled'],true))throw new RuntimeException('Estado inválido.');$q=$pdo->prepare('SELECT tu.is_owner,u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? AND tu.user_id=?');$q->execute([$companyId,$uid]);$row=$q->fetch();if(!$row)throw new RuntimeException('Usuario no encontrado en esa empresa.');if((int)$row['is_owner']===1&&$role!=='owner')throw new RuntimeException('El usuario principal debe conservar el rol Owner.');if((int)$row['is_owner']===1&&$status==='disabled')throw new RuntimeException('No puedes deshabilitar el usuario principal. Restablece su contraseña o crea otro acceso administrativo.');$pdo->prepare('UPDATE tenant_users SET role_code=? WHERE tenant_id=? AND user_id=?')->execute([$role,$companyId,$uid]);$pdo->prepare('UPDATE users SET status=? WHERE id=?')->execute([$status,$uid]);if($status==='disabled'){
     $pdo->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$uid]);
     $pdo->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$uid]);
    }zynkoPlatformAudit($pdo,'company.user.manage',$companyId,$uid,['role'=>$role,'status'=>$status]);jsonOut(true,'Usuario actualizado correctamente.');
   }
   if($action==='company_user_temp_password'){
    $companyId=(int)($_POST['tenant_id']??0);$uid=(int)($_POST['user_id']??0);
    $q=$pdo->prepare("SELECT u.id,u.email,tu.tenant_id FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND u.id=? AND u.status='active'");
    $q->execute([$companyId,$uid]);$recipient=$q->fetch();
    if(!$recipient)throw new RuntimeException('Usuario no disponible para restablecimiento.');
    zynkoIssuePasswordReset($recipient);
    zynkoPlatformAudit($pdo,'company.user.password_reset',$companyId,$uid,[]);
    jsonOut(true,'El proveedor aceptó el enlace de restablecimiento para el usuario.');
   }
   if($action==='company_impersonate'){
    $companyId=(int)($_POST['tenant_id']??0);$uid=(int)($_POST['user_id']??0);$q=$pdo->prepare("SELECT u.id,u.name,u.email,u.avatar_path,u.locale,u.status,tu.role_code,t.name company,t.status tenant_status FROM users u JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id WHERE tu.tenant_id=? AND u.id=? LIMIT 1");$q->execute([$companyId,$uid]);$u=$q->fetch();if(!$u||$u['status']!=='active')throw new RuntimeException('El usuario debe estar activo para ingresar en modo asistencia.');if(in_array($u['tenant_status'],['suspended','closed'],true))throw new RuntimeException('La empresa está suspendida o cerrada.');$admin=$_SESSION['user'];$sessionRow=$_SESSION['zynko_session_row_id']??null;$_SESSION['zynko_platform_context']=['user'=>$admin,'session_row_id'=>$sessionRow,'started_at'=>date('c'),'target_tenant_id'=>$companyId,'target_user_id'=>$uid];unset($_SESSION['zynko_session_row_id'],$_SESSION['auth_csrf'],$_SESSION['zynko_security_recent']);$_SESSION['user']=['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'avatar_path'=>$u['avatar_path']??null,'tenant_id'=>$companyId,'company'=>$u['company'],'role'=>$u['role_code'],'locale'=>$u['locale']];zynkoPlatformAudit($pdo,'company.impersonate',$companyId,$uid,['target_company'=>$u['company']]);jsonOut(true,'Modo asistencia iniciado.',['redirect'=>'?page=dashboard']);
   }
  }
  if($action==='plan_save'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede administrar planes.');
   $id=(int)($_POST['plan_id']??0);$wasEdit=$id>0;$name=mb_substr(trim((string)($_POST['name']??'')),0,120);if($name==='')throw new RuntimeException('Ingresa el nombre del plan.');
   $price=max(0,(float)($_POST['monthly_price']??0));$currency=in_array($_POST['currency']??'HNL',['HNL','USD'],true)?$_POST['currency']:'HNL';$maxUsers=max(0,(int)($_POST['max_users']??0));$externalRaw=trim((string)($_POST['max_external_channels']??''));$maxChannels=array_key_exists('max_external_channels',$_POST)?($externalRaw===''?0:1+max(0,(int)$externalRaw)):max(0,(int)($_POST['max_channels']??0));$distinctTypes=isset($_POST['distinct_external_types'])?1:0;if($externalRaw!==''&&(!preg_match('/^\d{1,6}$/D',$externalRaw)))throw new RuntimeException('Ingresa una cantidad de conexiones externas válida.');$maxSites=max(0,(int)($_POST['max_webchat_sites']??0));$maxDaily=max(0,(int)($_POST['max_daily_chats']??0));$maxMonthly=max(0,(int)($_POST['max_monthly_chats']??0));$free=isset($_POST['is_default_free'])?1:0;$isFreePlan=($free||isset($_POST['is_free_plan']))?1:0;$featured=isset($_POST['is_featured'])?1:0;$featuredLabel=mb_substr(trim((string)($_POST['featured_label']??'')),0,60);$available=isset($_POST['is_available'])?1:0;$availabilityLabel=mb_substr(trim((string)($_POST['availability_label']??'')),0,80);$availabilityMessage=mb_substr(trim((string)($_POST['availability_message']??'')),0,255);$externalAi=isset($_POST['external_ai_included'])?1:0;$externalAiTokens=max(0,(int)($_POST['external_ai_monthly_tokens']??0));$externalAiChannels=array_values(array_unique(array_filter(array_map(fn($x)=>preg_replace('/[^a-z0-9_-]/','',strtolower((string)$x)),(array)($_POST['external_ai_channels']??[])))));
   $allowed=array_values(array_unique(array_filter(array_map(fn($x)=>preg_replace('/[^a-z0-9_-]/','',strtolower((string)$x)),(array)($_POST['allowed_channels']??[])))));if(!in_array('webchat',$allowed,true))$allowed[]='webchat';
   $known=$pdo->query('SELECT code FROM channel_connector_catalog')->fetchAll(PDO::FETCH_COLUMN);$allowed=array_values(array_intersect($allowed,array_unique(array_merge(['webchat'],$known))));
   $typeCount=count(array_diff($allowed,['webchat']));
   if($isFreePlan)$price=0; // Solo la tarifa cambia: no restringir funciones de otros planes gratuitos.
   if(!$free){if($typeCount===0)$maxChannels=1;if($distinctTypes&&$typeCount>0){if($maxChannels===0)$maxChannels=$typeCount+1;if($maxChannels>$typeCount+1)throw new RuntimeException('El máximo de conexiones externas no puede superar los tipos de canal seleccionados cuando se permite una cuenta por tipo.');}}

   $modules=['dashboard'=>1,'inbox'=>1,'channels'=>1,'webchat'=>1,'billing'=>1,'onboarding'=>1,'users'=>isset($_POST['module_users'])?1:0,'chatbot'=>isset($_POST['module_chatbot'])?1:0,'automations'=>isset($_POST['module_automations'])?1:0,'integrations'=>isset($_POST['module_integrations'])?1:0,'email'=>isset($_POST['module_email'])?1:0,'settings'=>isset($_POST['module_settings'])?1:0,'api'=>isset($_POST['module_api'])?1:0];if($externalAi){$modules['chatbot']=1;if(!$externalAiChannels)$externalAiChannels=['webchat'];}
   $features=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)($_POST['features']??''))?:[])));$active=isset($_POST['active'])?1:0;
   if($free){$distinctTypes=1;$price=0;$currency='USD';$maxUsers=0;$maxChannels=1;$maxSites=1;$maxDaily=5;$maxMonthly=0;$featured=0;$featuredLabel='';$available=1;$availabilityLabel='Disponible';$availabilityMessage='';$externalAi=0;$externalAiTokens=0;$externalAiChannels=[];$allowed=['webchat'];$modules=array_merge($modules,['users'=>1,'chatbot'=>0,'automations'=>0,'integrations'=>0,'email'=>0,'settings'=>0,'api'=>0]);}
   if(!$free&&!$available){if($availabilityLabel==='')$availabilityLabel='Próximamente';if($availabilityMessage==='')$availabilityMessage='Estamos trabajando para habilitar todos los canales y capacidades de este plan. Estará disponible muy pronto.';}
   if($available&&$availabilityLabel==='')$availabilityLabel='Disponible';
   $features=zynkoPlanDisplayFeatures(['features_json'=>$features]);
   $payload=[json_encode($allowed,JSON_UNESCAPED_SLASHES),json_encode($modules,JSON_UNESCAPED_SLASHES),json_encode($features,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),json_encode($externalAiChannels,JSON_UNESCAPED_SLASHES)];
   $planBefore=null;
   $pdo->beginTransaction();
   try{
   if($free)$pdo->prepare("UPDATE subscription_plans SET is_default_free=0,code=NULL WHERE id<>? AND (is_default_free=1 OR code='free')")->execute([$id]);
   if($id){$q=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);if(!$old)throw new RuntimeException('Plan no encontrado.');$planBefore=$old;$code=$free?'free':(($old['code']??'')==='free'?null:$old['code']);$pdo->prepare('UPDATE subscription_plans SET code=?,name=?,monthly_price=?,currency=?,max_users=?,max_channels=?,distinct_external_types=?,max_webchat_sites=?,max_daily_chats=?,max_monthly_chats=?,allowed_channels_json=?,module_access_json=?,features_json=?,external_ai_included=?,external_ai_monthly_tokens=?,external_ai_channels_json=?,is_default_free=?,is_free_plan=?,is_featured=?,featured_label=?,is_available=?,availability_label=?,availability_message=?,active=? WHERE id=?')->execute([$code,$name,$price,$currency,$maxUsers?:null,$maxChannels?:null,$distinctTypes,$maxSites?:null,$maxDaily?:null,$maxMonthly?:null,$payload[0],$payload[1],$payload[2],$externalAi,$externalAiTokens?:null,$payload[3],$free,$isFreePlan,$featured,$featuredLabel?:null,$available,$availabilityLabel?:null,$availabilityMessage?:null,$active,$id]);}
   else{$pdo->prepare('INSERT INTO subscription_plans(code,name,monthly_price,currency,max_users,max_channels,distinct_external_types,max_webchat_sites,max_daily_chats,max_monthly_chats,allowed_channels_json,module_access_json,features_json,external_ai_included,external_ai_monthly_tokens,external_ai_channels_json,is_default_free,is_free_plan,is_featured,featured_label,is_available,availability_label,availability_message,active) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$free?'free':null,$name,$price,$currency,$maxUsers?:null,$maxChannels?:null,$distinctTypes,$maxSites?:null,$maxDaily?:null,$maxMonthly?:null,$payload[0],$payload[1],$payload[2],$externalAi,$externalAiTokens?:null,$payload[3],$free,$isFreePlan,$featured,$featuredLabel?:null,$available,$availabilityLabel?:null,$availabilityMessage?:null,$active]);$id=(int)$pdo->lastInsertId();}
   $planCheck=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=?');$planCheck->execute([$id]);$savedPlan=$planCheck->fetch(PDO::FETCH_ASSOC);
   $assigned=$pdo->prepare('SELECT tenant_id FROM tenant_subscriptions WHERE plan_id=? ORDER BY tenant_id');$assigned->execute([$id]);
   foreach($assigned->fetchAll(PDO::FETCH_COLUMN) as $assignedTid){$assignedTid=(int)$assignedTid;if($assignedTid!==mainTenantId())zynkoReconcilePlanChannels($pdo,$assignedTid,$savedPlan);}
   $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   try{$planMail=$savedPlan;$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!==''){require_once $root.'/app/Services/NotificationService.php';(new NotificationService($pdo,$root))->sendPlanCatalogAdmin(mainTenantId(),$adminMail,$wasEdit?'updated':'created',$planMail,$planBefore);}}catch(Throwable $mailError){zynkoSystemLog('error','email_notifications','No se pudo enviar el aviso de actualización del plan.');}
   jsonOut(true,'Plan guardado correctamente.',['plan_id'=>$id]);
  }
  if($action==='plan_delete'){
   if(!isPlatformOwner())throw new RuntimeException('No autorizado.');$id=(int)($_POST['plan_id']??0);
   $q=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=?');$q->execute([$id]);$planMail=$q->fetch();if(!$planMail)throw new RuntimeException('Plan no encontrado.');
   if((int)$planMail['is_default_free']===1)throw new RuntimeException('El Plan Gratis del sistema no puede eliminarse.');
   $q=$pdo->prepare('SELECT COUNT(*) FROM tenant_subscriptions WHERE plan_id=?');$q->execute([$id]);if((int)$q->fetchColumn()>0)throw new RuntimeException('No puedes eliminar un plan que está asignado a empresas.');
   $pdo->prepare('DELETE FROM subscription_plans WHERE id=?')->execute([$id]);
   try{$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!==''){require_once $root.'/app/Services/NotificationService.php';(new NotificationService($pdo,$root))->sendPlanCatalogAdmin(mainTenantId(),$adminMail,'deleted',$planMail);}}catch(Throwable $mailError){}
   jsonOut(true,'Plan eliminado.');
  }
  if($action==='subscription_assign'){
   if(!isPlatformOwner())throw new RuntimeException('No autorizado.');
   $tenant=(int)($_POST['tenant_id']??0);$plan=(int)($_POST['plan_id']??0);$status=$_POST['status']??'active'; if(!in_array($status,['active','grace','suspended','cancelled'],true))throw new RuntimeException('Selecciona un estado de suscripción válido.');
   $q=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=? AND active=1');$q->execute([$plan]);$targetPlan=$q->fetch();if(!$targetPlan)throw new RuntimeException('Selecciona un plan activo.');
   $q=$pdo->prepare('SELECT ts.plan_id,ts.status,sp.name plan_name FROM tenant_subscriptions ts LEFT JOIN subscription_plans sp ON sp.id=ts.plan_id WHERE ts.tenant_id=? LIMIT 1');$q->execute([$tenant]);$previous=$q->fetch()?:[];
   if($previous && (int)$previous['plan_id']===$plan && (string)$previous['status']===$status)jsonOut(true,'La empresa ya tiene ese plan y estado. No se realizaron cambios.');
   $ownerContact=zynkoTenantOwner($pdo,$tenant);if(!$ownerContact)throw new RuntimeException('La empresa no tiene un propietario activo disponible.');
   $pdo->prepare("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),status=VALUES(status),starts_at=IF(plan_id<>VALUES(plan_id),NOW(),starts_at)")->execute([$tenant,$plan,$status]);
   zynkoApplyPlanEntitlements($pdo,$tenant,$plan);
   $pdo->prepare("UPDATE plan_upgrade_requests SET status=IF(plan_id=?,'approved','cancelled'),resolved_at=NOW(),resolved_by=? WHERE tenant_id=? AND status='pending'")->execute([$plan,(int)$_SESSION['user']['id'],$tenant]);
   $mailData=['tenant_id'=>$tenant,'company_name'=>$ownerContact['company']??'Empresa','plan_id'=>$plan,'plan_name'=>$targetPlan['name'],'previous_plan_name'=>$previous['plan_name']??'','previous_status_label'=>!empty($previous['status'])?zynkoSubscriptionStatusLabel((string)$previous['status']):'','status'=>$status,'status_label'=>zynkoSubscriptionStatusLabel($status),'source_label'=>'Asignación manual'];
   try{require_once $root.'/app/Services/NotificationService.php';$ns=new NotificationService($pdo,$root);$platformTid=mainTenantId();if(!empty($ownerContact['email']))$ns->sendSubscriptionCustomer($platformTid,(string)$ownerContact['email'],$mailData);$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!=='')$ns->sendSubscriptionAdmin($platformTid,$adminMail,$mailData);}catch(Throwable $mailError){}
   if(isPlatformOwner())zynkoPlatformAudit($pdo,'company.plan.assign',$tenant,null,['plan_id'=>$plan,'status'=>$status,'previous_plan_id'=>$previous['plan_id']??null]);
   jsonOut(true,'Plan asignado correctamente y notificaciones enviadas.');
  }

  if($action==='plan_promotion_save'){
   if(!isPlatformOwner()||zynkoIsImpersonating())throw new RuntimeException('Solo el administrador principal puede gestionar promociones.');
   assertAuthCsrf();
   $id=(int)($_POST['plan_id']??0);
   $pdo->beginTransaction();
   try{
    $q=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=? FOR UPDATE');
    $q->execute([$id]);$plan=$q->fetch();
    if(!$plan)throw new RuntimeException('Plan no encontrado.');
    $enabled=isset($_POST['promotion_enabled']);
    $offer=null;
    if($enabled){
     $raw=(string)($_POST['promotion_price']??'');
     $start=(string)($_POST['promotion_starts']??'');
     $end=(string)($_POST['promotion_ends']??'');
     $validDate=static function(string $value):bool{
      $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
      return $date!==false&&$date->format('Y-m-d')===$value;
     };
     if(!preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D',$raw)||(float)$raw<=0||(float)$raw>=(float)$plan['monthly_price']||!empty($plan['is_free_plan'])||!empty($plan['is_default_free']))throw new RuntimeException('El precio de oferta debe ser mayor que cero y menor que la mensualidad.');
     if(!$validDate($start)||!$validDate($end)||$end<$start)throw new RuntimeException('Indica una vigencia válida para la promoción.');
     $offer=json_encode(['enabled'=>true,'price'=>number_format((float)$raw,2,'.',''),'starts'=>$start,'ends'=>$end],JSON_THROW_ON_ERROR);
    }
    $pdo->prepare('UPDATE subscription_plans SET promotion_json=? WHERE id=?')->execute([$offer,$id]);
    $pdo->commit();
   }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
   jsonOut(true,$enabled?'Promoción guardada.':'Promoción desactivada.');
  }

  if($action==='plan_request'){
   if(zynkoIsImpersonating())throw new RuntimeException('El cliente debe aceptar las condiciones con su propia sesión.');
   if(isPlatformOwner())throw new RuntimeException('La cuenta principal administra los planes directamente.');
   if(!in_array($_SESSION['user']['role']??'', ['owner','admin'],true))throw new RuntimeException('Solo un propietario o administrador puede solicitar un cambio de plan.');
   $plan=(int)($_POST['plan_id']??0);$note=mb_substr(trim((string)($_POST['note']??'')),0,500);
   $q=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=? AND active=1 AND is_default_free=0 AND is_available=1');$q->execute([$plan]);$targetPlan=$q->fetch();if(!$targetPlan)throw new RuntimeException('El plan solicitado no está disponible.');
   if(empty($targetPlan['is_free_plan'])&&(float)$targetPlan['monthly_price']<=0)throw new RuntimeException('Este plan todavía no tiene precio configurado.');
   assertAuthCsrf();$acceptedDocs=zynkoCommercialValidate($pdo,$_POST);$acceptedRevision=(string)($_POST['plan_revision']??'');
   $q=$pdo->prepare('SELECT ts.plan_id,sp.name plan_name FROM tenant_subscriptions ts LEFT JOIN subscription_plans sp ON sp.id=ts.plan_id WHERE ts.tenant_id=? LIMIT 1');$q->execute([$tid]);$currentSubscription=$q->fetch()?:[];if((int)($currentSubscription['plan_id']??0)===$plan)throw new RuntimeException('Este ya es tu plan actual.');
   $q=$pdo->prepare("SELECT id FROM plan_upgrade_requests WHERE tenant_id=? AND plan_id=? AND status='pending' LIMIT 1");$q->execute([$tid,$plan]);if($q->fetchColumn())throw new RuntimeException('Ya tienes una solicitud pendiente para este plan.');
   $pdo->beginTransaction();try{$lock=$pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$lock->execute([$tid]);$pending=$pdo->prepare("SELECT id FROM plan_upgrade_requests WHERE tenant_id=? AND plan_id=? AND status='pending' LIMIT 1");$pending->execute([$tid,$plan]);if($pending->fetchColumn())throw new RuntimeException('Ya tienes una solicitud pendiente para este plan.');
   $lockedPlan=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=? AND active=1 AND is_default_free=0 AND is_available=1 FOR UPDATE');
   $lockedPlan->execute([$plan]);$targetPlan=$lockedPlan->fetch();
   if(!$targetPlan)throw new RuntimeException('El plan solicitado ya no está disponible.');
   $quote=zynkoCommercialPlanQuote($targetPlan);
   if(!hash_equals(zynkoCommercialPlanHash($quote),$acceptedRevision))throw new RuntimeException('El precio o las condiciones cambiaron. Actualiza la página y revisa el plan.');
   $pdo->prepare("INSERT INTO plan_upgrade_requests(tenant_id,plan_id,requested_by,status,note) VALUES(?,?,?,'pending',?)")->execute([$tid,$plan,(int)$_SESSION['user']['id'],$note?:null]);$requestId=(int)$pdo->lastInsertId();zynkoCommercialRecord($pdo,'plan_request',$requestId,$acceptedDocs,$tid,(int)$_SESSION['user']['id'],$quote);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   $ownerContact=zynkoTenantOwner($pdo,$tid);$requestData=['request_id'=>$requestId,'tenant_id'=>$tid,'company_name'=>$ownerContact['company']??($_SESSION['user']['company']??'Empresa'),'owner_name'=>$ownerContact['name']??($_SESSION['user']['name']??''),'email'=>$ownerContact['email']??($_SESSION['user']['email']??''),'plan_id'=>$plan,'plan_name'=>$targetPlan['name'],'previous_plan_name'=>$currentSubscription['plan_name']??'','monthly_price'=>$targetPlan['monthly_price'],'promotion'=>$quote['promotion']??null,'currency'=>$targetPlan['currency'],'note'=>$note];
   try{require_once $root.'/app/Services/NotificationService.php';$ns=new NotificationService($pdo,$root);$platformTid=mainTenantId();if(!empty($requestData['email']))$ns->sendPlanRequestCustomer($platformTid,(string)$requestData['email'],$requestData);$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!=='')$ns->sendPlanRequestAdmin($platformTid,$adminMail,$requestData);}catch(Throwable $mailError){}
   jsonOut(true,'Solicitud enviada. Te avisaremos por correo cuando sea revisada.',['request_id'=>$requestId]);
  }

  if($action==='plan_request_resolve'){
   if(!isPlatformOwner())throw new RuntimeException('No autorizado.');
   $requestId=(int)($_POST['request_id']??0);$resolution=in_array($_POST['resolution']??'',['approved','rejected'],true)?$_POST['resolution']:'';$note=mb_substr(trim((string)($_POST['note']??'')),0,500);if(!$requestId||$resolution==='')throw new RuntimeException('Solicitud inválida.');
   $q=$pdo->prepare("SELECT r.*,t.name company_name,sp.name plan_name,sp.active plan_active,sp.is_available plan_available,sp.is_free_plan,sp.monthly_price,sp.currency,u.name requester_name,u.email requester_email,cur.name previous_plan_name,ts.status previous_subscription_status FROM plan_upgrade_requests r JOIN tenants t ON t.id=r.tenant_id JOIN subscription_plans sp ON sp.id=r.plan_id JOIN users u ON u.id=r.requested_by LEFT JOIN tenant_subscriptions ts ON ts.tenant_id=r.tenant_id LEFT JOIN subscription_plans cur ON cur.id=ts.plan_id WHERE r.id=? AND r.status='pending' LIMIT 1");$q->execute([$requestId]);$req=$q->fetch();if(!$req)throw new RuntimeException('La solicitud ya fue atendida o no existe.');
   if($resolution==='approved' && empty($req['is_free_plan']) && (float)$req['monthly_price']>0 && ($_POST['payment_verified']??'')!=='1')throw new RuntimeException('Confirma que verificaste el pago fuera de ZYNKO antes de aprobar.');
   if($resolution==='approved' && (int)$req['plan_active']!==1)throw new RuntimeException('El plan solicitado ya no está activo.');if($resolution==='approved' && (int)($req['plan_available']??0)!==1)throw new RuntimeException('El plan solicitado todavía está marcado como Próximamente y no puede aprobarse.');
   if($resolution==='approved'){$a=$pdo->prepare("SELECT plan_json,documents_json FROM commercial_acceptances WHERE context='plan_request' AND reference_id=? AND tenant_id=?");$a->execute([$requestId,(int)$req['tenant_id']]);$accepted=$a->fetch();$p=$pdo->prepare('SELECT * FROM subscription_plans WHERE id=?');$p->execute([(int)$req['plan_id']]);$current=$p->fetch();$acceptedPlan=json_decode((string)($accepted['plan_json']??''),true);$acceptedBase=$acceptedPlan;unset($acceptedBase['promotion']);if(!$accepted||!$current||$acceptedBase!=zynkoCommercialPlanSnapshot($current))throw new RuntimeException('La solicitud no tiene aceptación vigente del plan. Recházala y solicita al cliente una nueva confirmación.');foreach(zynkoCommercialDocs($pdo) as $key=>$doc){$snapshot=json_decode((string)$accepted['documents_json'],true);if(($snapshot[$key]['version']??0)!==(int)$doc['version'])throw new RuntimeException('Las condiciones cambiaron. Solicita una nueva aceptación.');}}
   $pdo->beginTransaction();
   try{
    if($resolution==='approved'){$pdo->prepare("INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at) VALUES(?,?,'active',NOW()) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),status='active',starts_at=IF(plan_id<>VALUES(plan_id),NOW(),starts_at)")->execute([(int)$req['tenant_id'],(int)$req['plan_id']]);zynkoApplyPlanEntitlements($pdo,(int)$req['tenant_id'],(int)$req['plan_id']);$pdo->prepare("UPDATE plan_upgrade_requests SET status='cancelled',resolved_at=NOW(),resolved_by=? WHERE tenant_id=? AND status='pending' AND id<>?")->execute([(int)$_SESSION['user']['id'],(int)$req['tenant_id'],$requestId]);}
    $pdo->prepare('UPDATE plan_upgrade_requests SET status=?,note=?,resolved_at=NOW(),resolved_by=? WHERE id=?')->execute([$resolution,$note?:($req['note']??null),(int)$_SESSION['user']['id'],$requestId]);
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   $ownerContact=zynkoTenantOwner($pdo,(int)$req['tenant_id']);$mailData=['request_id'=>$requestId,'tenant_id'=>(int)$req['tenant_id'],'company_name'=>$req['company_name'],'plan_id'=>(int)$req['plan_id'],'plan_name'=>$req['plan_name'],'previous_plan_name'=>$req['previous_plan_name']??'','previous_status_label'=>!empty($req['previous_subscription_status'])?zynkoSubscriptionStatusLabel((string)$req['previous_subscription_status']):'','status'=>$resolution==='approved'?'active':'rejected','status_label'=>$resolution==='approved'?'Activo':'Solicitud rechazada','resolution'=>$resolution,'note'=>$note,'source_label'=>'Solicitud de cliente'];
   try{require_once $root.'/app/Services/NotificationService.php';$ns=new NotificationService($pdo,$root);$platformTid=mainTenantId();$customerMail=(string)($ownerContact['email']??$req['requester_email']??'');if($customerMail!=='')$ns->sendPlanRequestResolved($platformTid,$customerMail,$mailData);if($resolution==='approved'){$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!=='')$ns->sendSubscriptionAdmin($platformTid,$adminMail,$mailData);}else{$adminMail=zynkoPlatformAdminEmail($pdo);if($adminMail!=='')$ns->sendAdministrativeEvent($platformTid,$adminMail,'Solicitud de plan rechazada','La solicitud de plan de '.$req['company_name'].' para '.$req['plan_name'].' fue rechazada.'.($note!==''?' Comentario: '.$note:''),['event'=>'plan_request_rejected_admin','tenant_id'=>(int)$req['tenant_id'],'page'=>'billing']);}}catch(Throwable $mailError){}
   jsonOut(true,$resolution==='approved'?'Solicitud aprobada y plan activado.':'Solicitud rechazada y cliente notificado.');
  }
  if($action==='ai_provider_save'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede configurar OpenAI.');$svc=new OpenAIProviderService($pdo,$root);$svc->saveGlobal($_POST,(int)$_SESSION['user']['id']);jsonOut(true,'Configuración de OpenAI guardada. NIVO seguirá usando primero su motor interno.');
  }
  if($action==='ai_provider_test'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede probar OpenAI.');$svc=new OpenAIProviderService($pdo,$root);$r=$svc->testConnection();jsonOut(true,$r['message']);
  }
  if($action==='ai_provider_refresh_usage'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede consultar el costo de OpenAI.');$svc=new OpenAIProviderService($pdo,$root);$cost=$svc->refreshOrganizationCost();jsonOut(true,'Costo real de la organización actualizado: USD '.number_format($cost,4).'.',['cost'=>$cost]);
  }
  if($action==='tenant_ai_save'){
   zynkoPlanRequireModule($planCtx,'chatbot');
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('No autorizado.');$svc=new OpenAIProviderService($pdo,$root);$svc->saveTenant($tid,$_POST,(int)$_SESSION['user']['id'],$planCtx);jsonOut(true,'Preferencias de NIVO IA externa actualizadas.');
  }
  if($action==='department_transfer') {
   zynkoPlanRequireModule($planCtx,'inbox');
   require_once $root.'/app/Support/DepartmentOperations.php';
   $result=zynkoDepartmentTransfer($pdo,$tid,(int)$_SESSION['user']['id'],(string)($_SESSION['user']['role']??''),$_POST);
   zynkoRealtimePublishSafe($pdo,$tid,'conversation.assigned',['conversation_id'=>$result['conversation_id'],'agent_id'=>$result['agent_id'],'team_id'=>$result['team_id']],'conversation',(string)$result['conversation_id']);
   jsonOut(true,$result['message'],$result);
  }
  if(in_array($action,['department_save','department_member_save'],true)) {
   zynkoPlanRequireModule($planCtx,'users');
   require_once $root.'/app/Support/DepartmentOperations.php';
   $result=zynkoDepartmentAction($pdo,$tid,(int)$_SESSION['user']['id'],(string)($_SESSION['user']['role']??''),$action,$_POST);
   jsonOut(true,$result['message'],$result);
  }
  $moduleActions=['users'=>['user_create','user_update','user_avatar','user_reset_password','user_sessions_list','user_revoke_sessions','user_session_revoke'],'settings'=>['settings_save','env_save','env_full_save','websocket_restart','websocket_control','service_monitor_save','service_monitor_run'],'chatbot'=>['media_policy','attention_policy','bot_save','nivo_rule_add','nivo_rule_update','nivo_rule_delete','nivo_solution_add','nivo_module_add','knowledge_approve','knowledge_learning_approve','knowledge_learning_answer','knowledge_learning_reject','knowledge_file_add','nivo_suggest','knowledge_delete','knowledge_add','knowledge_site_add','knowledge_site_update','knowledge_site_sync','knowledge_site_delete'],'email'=>['email_test','email_sender_routes_save','email_activate','email_delete'],'integrations'=>['api_key_create','api_key_policy_save','api_key_rotate','api_key_revoke','integration_save','integration_webhook_control'],'automations'=>['automation_flow_save','automation_flow_status','automation_flow_delete','social_rule_save','social_rule_status','social_rule_delete','campaign_save','campaign_prepare','campaign_dispatch','campaign_delete','ai_call_profile_save','ai_call_profile_status','ai_call_profile_delete']];foreach($moduleActions as $module=>$actions){if(in_array($action,$actions,true))zynkoPlanRequireModule($planCtx,$module);}
  if (in_array($action,$moduleActions['chatbot'],true) && $action !== 'nivo_suggest'
      && (!in_array($_SESSION['user']['role']??'',['owner','admin'],true) || zynkoIsImpersonating())) {
      http_response_code(403);jsonOut(false,'No autorizado.');
  }
  $operationalActions=[
   'channels'=>['threads_oauth_start','threads_sync','threads_insights','threads_publish','channel_save','channel_validate','channel_qr_start','channel_templates_list','channel_template_create','channel_template_update','channel_template_delete','channel_qr_pair','channel_qr_unlink','channel_x_start','channel_metrics','channel_cloud_register','channel_disconnect'],
   'webchat'=>['webchat_widget_save','webchat_preview_save','webchat_preview_reset','webchat_installation_add','webchat_installation_update','webchat_installation_toggle','webchat_installation_delete'],
   'inbox'=>['inbox_view_catalog','inbox_view_change','inbox_composer_draft','inbox_media_ai','attention_hold','identity_refresh','conversation_create','conversation_assign','conversation_auto_assign','conversation_bulk_action','conversation_mark_state','conversation_note_add','conversation_secure_delete','conversation_snapshot','message_send','inbox_message_retry','inbox_message_info','inbox_message_star','inbox_approved_templates','inbox_forward_targets','contact_update','contact_categories_save','contact_categories_list','category_add','followup_seen','followup_save','quick_reply_save','quick_reply_delete'],
  ];foreach($operationalActions as $module=>$actions){if(in_array($action,$actions,true))zynkoPlanRequireModule($planCtx,$module);}
  if (($action === 'settings_save' || in_array($action,$moduleActions['automations'],true)
      || in_array($action,$operationalActions['webchat'],true))
      && (!in_array($_SESSION['user']['role']??'',['owner','admin'],true) || zynkoIsImpersonating())) {
      http_response_code(403);jsonOut(false,'No autorizado.');
  }
  if(in_array($action,$operationalActions['webchat'],true))assertAuthCsrf();
  // La bandeja nunca accede por ID a una conversación técnica del API.
  if(in_array($action,$operationalActions['inbox'],true)){
    $requestedCid=(int)($_POST['conversation_id']??$_POST['cid']??0);
    $requiresConversation=in_array($action,['conversation_assign','conversation_auto_assign','followup_save','conversation_note_add'],true);
    if(($requestedCid>0 || $requiresConversation) && !zynkoInboxConversation($pdo,$tid,$requestedCid))throw new RuntimeException('Conversación no disponible en la bandeja.');
    $requestedMid=(int)($_POST['message_id']??0);
    if($requestedMid>0){$visibility=$pdo->prepare('SELECT c.api_only FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id WHERE m.id=? AND m.tenant_id=?');$visibility->execute([$requestedMid,$tid]);$flag=$visibility->fetchColumn();if($flag===false||(int)$flag!==0)throw new RuntimeException('Mensaje disponible únicamente en el historial API.');}
  }

  if($action==='api_key_create'){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('No autorizado.');$name=mb_substr(trim((string)($_POST['name']??'')),0,120);if($name==='')throw new RuntimeException('Ingresa un nombre para la clave.');$prefix='zk_'.bin2hex(random_bytes(5));$plain=$prefix.'.'.bin2hex(random_bytes(24));$scopes=ZynkoAccessPolicy::normalizeScopes((array)($_POST['scopes']??[]));if(!$scopes)throw new RuntimeException('Seleccione al menos un permiso para la clave.');$expiresDays=(int)($_POST['expires_days']??0);$expiresDays=$expiresDays>0?min(3650,$expiresDays):90;$expires=date('Y-m-d H:i:s',time()+$expiresDays*86400);
   $channelId=(int)($_POST['channel_id']??0);$mode=(string)($_POST['delivery_mode']??'independent');
   if(!in_array($mode,['independent','inbox'],true))throw new RuntimeException('Modo de entrega no válido.');
   if($mode==='inbox'&&!zynkoPlanAllowsModule($planCtx,'inbox'))throw new RuntimeException('Este plan no incluye bandeja.');
   $emailScopes=array_values(array_filter($scopes,static fn(string $scope)=>str_starts_with($scope,'email:')));
   if($channelId===0){
    if(!zynkoPlanAllowsModule($planCtx,'email')||!array_intersect($emailScopes,['email:test','email:production'])
        ||array_diff($scopes,$emailScopes,['webhooks:subscribe'])||$mode!=='independent')
        throw new RuntimeException('Seleccione un canal o configure una clave independiente para Email API.');
    $channelId=null;$selectedType='email';
   }else{
    if($emailScopes)throw new RuntimeException('Email API requiere una credencial sin canal asignado.');
    $chq=$pdo->prepare('SELECT type FROM channels WHERE id=? AND tenant_id=?');$chq->execute([$channelId,$tid]);$selectedType=(string)$chq->fetchColumn();
    if($selectedType===''||!zynkoPlanAllowsChannel($planCtx,$selectedType))throw new RuntimeException('Canal no autorizado para este plan.');
   }
   if(($planCtx['plan_code']??'')==='api_only'&&array_intersect($scopes,['messages:receive','nivo:context']))throw new RuntimeException('El plan solo API no incluye recepción por integración ni NIVO.');
   if($selectedType!=='whatsapp'&&array_intersect($scopes,['whatsapp:send','whatsapp:bulk','whatsapp:status','whatsapp:templates:read','whatsapp:calls:config']))throw new RuntimeException('Los permisos WhatsApp requieren un canal WhatsApp.');if($selectedType==='whatsapp'&&in_array('messages:bulk',$scopes,true))throw new RuntimeException('Para lotes WhatsApp seleccione el permiso WhatsApp masivo.');$requiredIps=ZynkoAccessPolicy::validatedIpList((string)($_POST['allowed_ips']??''));if(!$requiredIps)throw new RuntimeException('Indica la IP pública de salida del sistema que usará esta clave, para protegerla contra usos desde otros servidores.');
   $pdo->prepare('INSERT INTO api_keys(tenant_id,uuid,name,key_prefix,key_hash,scopes_json,expires_at,channel_id,delivery_mode,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())')->execute([$tid,uuid4(),$name,$prefix,hash('sha256',$plain),json_encode($scopes,JSON_UNESCAPED_SLASHES),$expires,$channelId,$mode]);$keyId=(int)$pdo->lastInsertId();$origins=ZynkoAccessPolicy::validatedOriginList((string)($_POST['allowed_origins']??''));$ips=$requiredIps;$rate=max(10,min(5000,(int)($_POST['rate_limit_per_minute']??120)));$pdo->prepare('INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_origins_json,allowed_ips_json,rate_limit_per_minute,require_https,active) VALUES(?,?,?,?,?,?,1)')->execute([$keyId,$tid,json_encode($origins,JSON_UNESCAPED_SLASHES),json_encode($ips,JSON_UNESCAPED_SLASHES),$rate,isset($_POST['require_https'])?1:0]);jsonOut(true,'Clave API creada. Cópiala ahora: se mostrará una sola vez.',['api_key'=>$plain,'scopes'=>$scopes]);
  }
  if($action==='api_key_policy_save'){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('No autorizado.');$id=(int)($_POST['api_key_id']??0);$scopes=isset($_POST['scopes_present'])?ZynkoAccessPolicy::normalizeScopes((array)($_POST['scopes']??[])):null;if($scopes===[])throw new RuntimeException('Seleccione al menos un permiso.');if(($planCtx['plan_code']??'')==='api_only'&&$scopes!==null&&array_intersect($scopes,['messages:receive','nivo:context']))throw new RuntimeException('El plan solo API no permite recepción ni NIVO.');$q=$pdo->prepare('SELECT id,name,channel_id,delivery_mode,expires_at FROM api_keys WHERE id=? AND tenant_id=? AND revoked_at IS NULL');$q->execute([$id,$tid]);$keyRecord=$q->fetch();if(!$keyRecord)throw new RuntimeException('La clave API no existe o está revocada.');
   $newName=mb_substr(trim((string)($_POST['name']??$keyRecord['name'])),0,120);if($newName==='')throw new RuntimeException('El nombre del sistema es obligatorio.');
   $newChannel=(int)($_POST['channel_id']??$keyRecord['channel_id']);
   if($newChannel===0&&empty($keyRecord['channel_id'])&&zynkoPlanAllowsModule($planCtx,'email')){
    $newChannel=null;$newType='email';
    if($scopes!==null&&array_diff($scopes,array_filter($scopes,static fn(string $scope)=>str_starts_with($scope,'email:')),['webhooks:subscribe']))
        throw new RuntimeException('Seleccione permisos de Email API.');
   }else{
   if($newChannel<1||empty($keyRecord['channel_id']))throw new RuntimeException('Seleccione un canal autorizado.');
   $chCheck=$pdo->prepare('SELECT type FROM channels WHERE id=? AND tenant_id=?');$chCheck->execute([$newChannel,$tid]);$newType=(string)$chCheck->fetchColumn();if($newType===''||!zynkoPlanAllowsChannel($planCtx,$newType))throw new RuntimeException('El canal seleccionado no pertenece a la empresa o no está permitido por su plan.');
   }
   $newExpiry=$keyRecord['expires_at'];$rawExpiry=trim((string)($_POST['expires_at']??''));if($rawExpiry!==''){ $when=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$rawExpiry);if(!$when||$when->format('Y-m-d\TH:i')!==$rawExpiry||$when->getTimestamp()<=time())throw new RuntimeException('Indique una fecha de vencimiento futura válida.');$newExpiry=$when->format('Y-m-d H:i:s'); }
   if($scopes!==null&&$newType!=='whatsapp'&&array_intersect($scopes,['whatsapp:send','whatsapp:bulk','whatsapp:status','whatsapp:templates:read','whatsapp:calls:config']))throw new RuntimeException('Los permisos WhatsApp requieren un canal WhatsApp.');
   if($scopes!==null&&$newType==='whatsapp'&&in_array('messages:bulk',$scopes,true))throw new RuntimeException('Para lotes WhatsApp utilice el permiso WhatsApp masivo.');
   $mode=(string)($_POST['delivery_mode']??$keyRecord['delivery_mode']);if(!in_array($mode,['inbox','independent'],true))throw new RuntimeException('Modo de envío inválido.');if($mode==='inbox'&&!zynkoPlanAllowsModule($planCtx,'inbox'))throw new RuntimeException('El plan no incluye bandeja.');$origins=ZynkoAccessPolicy::validatedOriginList((string)($_POST['allowed_origins']??''));$ips=ZynkoAccessPolicy::validatedIpList((string)($_POST['allowed_ips']??''));if(($newChannel>0||$newType==='email')&&!$ips)throw new RuntimeException('Esta clave necesita al menos una IP/CIDR autorizada.');$rate=max(10,min(5000,(int)($_POST['rate_limit_per_minute']??120)));$pdo->beginTransaction();try{$lock=$pdo->prepare('SELECT id FROM api_keys WHERE id=? AND tenant_id=? AND revoked_at IS NULL FOR UPDATE');$lock->execute([$id,$tid]);if(!$lock->fetchColumn())throw new RuntimeException('La clave API no está disponible.');if($scopes!==null)$pdo->prepare('UPDATE api_keys SET scopes_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($scopes,JSON_UNESCAPED_SLASHES),$id,$tid]);$pdo->prepare('UPDATE api_keys SET name=?,channel_id=?,expires_at=?,delivery_mode=? WHERE id=? AND tenant_id=?')->execute([$newName,$newChannel,$newExpiry,$mode,$id,$tid]);$pdo->prepare('INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_origins_json,allowed_ips_json,rate_limit_per_minute,require_https,active) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE allowed_origins_json=VALUES(allowed_origins_json),allowed_ips_json=VALUES(allowed_ips_json),rate_limit_per_minute=VALUES(rate_limit_per_minute),require_https=VALUES(require_https),active=VALUES(active)')->execute([$id,$tid,json_encode($origins,JSON_UNESCAPED_SLASHES),json_encode($ips,JSON_UNESCAPED_SLASHES),$rate,isset($_POST['require_https'])?1:0,isset($_POST['active'])?1:0]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}jsonOut(true,'Política de seguridad y permisos de la clave API actualizados.');
  }
  if($action==='api_key_rotate'){
   require_once $root.'/app/Support/ApiIntegration.php';
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('No autorizado.');
   $id=(int)($_POST['api_key_id']??0);if($id<1)throw new RuntimeException('Identificador de clave API inválido.');

   $pdo->beginTransaction();
   try{
    ApiIntegration::lockTenant($pdo,$tid);
    $lock=$pdo->prepare('SELECT id,name,scopes_json,expires_at,channel_id,delivery_mode,integration_id FROM api_keys WHERE id=? AND tenant_id=? AND revoked_at IS NULL FOR UPDATE');$lock->execute([$id,$tid]);$old=$lock->fetch(PDO::FETCH_ASSOC);
    if(!$old)throw new RuntimeException('La clave API no existe, ya fue revocada o no pertenece a esta empresa.');
    $policy=$pdo->prepare('SELECT allowed_origins_json,allowed_ips_json,rate_limit_per_minute,require_https,active FROM api_client_policies WHERE api_key_id=? AND tenant_id=?');$policy->execute([$id,$tid]);$saved=$policy->fetch(PDO::FETCH_ASSOC);
    if(!$saved)throw new RuntimeException('La clave no tiene una política de seguridad válida. Edite y guarde su política antes de generar otra.');
    $prefix='zk_'.bin2hex(random_bytes(5));$plain=$prefix.'.'.bin2hex(random_bytes(24));
    $expires=!empty($old['expires_at'])&&strtotime($old['expires_at'])>time()?$old['expires_at']:date('Y-m-d H:i:s',time()+90*86400);
    $pdo->prepare('INSERT INTO api_keys(tenant_id,uuid,name,key_prefix,key_hash,scopes_json,expires_at,channel_id,delivery_mode,integration_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW())')->execute([$tid,uuid4(),$old['name'],$prefix,hash('sha256',$plain),$old['scopes_json'],$expires,$old['channel_id'],$old['delivery_mode'],ApiIntegration::id($old)]);
    $newId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_origins_json,allowed_ips_json,rate_limit_per_minute,require_https,active) VALUES(?,?,?,?,?,?,?)')->execute([$newId,$tid,$saved['allowed_origins_json'],$saved['allowed_ips_json'],$saved['rate_limit_per_minute'],$saved['require_https'],$saved['active']]);
    $pdo->prepare('UPDATE api_keys SET revoked_at=NOW() WHERE id=? AND tenant_id=? AND revoked_at IS NULL')->execute([$id,$tid]);
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   jsonOut(true,'Nueva clave generada. La clave anterior fue revocada; actualice la credencial cifrada del sistema externo.',['api_key'=>$plain,'api_key_id'=>$newId]);
  }
  if($action==='api_key_revoke'){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('No autorizado.');$id=(int)($_POST['api_key_id']??0);$q=$pdo->prepare('UPDATE api_keys SET revoked_at=NOW() WHERE id=? AND tenant_id=? AND revoked_at IS NULL');$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('La clave no existe o ya fue revocada.');jsonOut(true,'Clave API revocada correctamente.');
  }
  if(in_array($action,['integration_save','integration_webhook_control'],true)){
   if(zynkoIsImpersonating()||(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!isPlatformOwner())){
    throw new RuntimeException('No autorizado.');
   }
   require_once $root.'/app/Services/IntegrationWebhooks.php';
   $service=new IntegrationWebhooks($pdo,envConfig(zynkoEnvFile($root)),$root);
   if($action==='integration_webhook_control'){
    $id=(int)($_POST['webhook_id']??0);
    $operation=(string)($_POST['operation']??'');
    if(!in_array($operation,['pause','resume','retry'],true))throw new DomainException('Acción inválida.');
    $q=$pdo->prepare('SELECT b.*,w.active FROM outgoing_webhook_bindings b JOIN outgoing_webhooks w
        ON w.id=b.webhook_id AND w.tenant_id=b.tenant_id WHERE b.tenant_id=? AND b.webhook_id=?');
    $q->execute([$tid,$id]);
    $binding=$q->fetch();
    if(!$binding)throw new DomainException('Suscripción no encontrada.');
    if($operation!=='pause'&&!$service->allowedOperations($binding))throw new DomainException('La integración carece de permiso vigente.');
    if($operation==='retry'){
     if(!(int)$binding['active'])throw new DomainException('Reanude primero la suscripción.');
     $pdo->prepare("UPDATE outgoing_webhook_deliveries SET state='queued',attempts=0,available_at=UTC_TIMESTAMP(),finished_at=NULL
        WHERE webhook_id=? AND state IN ('blocked','failed')")->execute([$id]);
    }else{
     $pdo->prepare('UPDATE outgoing_webhooks SET active=? WHERE tenant_id=? AND id=?')
        ->execute([$operation==='resume'?1:0,$tid,$id]);
    }
    zynkoPlatformAudit($pdo,'webhook.'.$operation,$tid,null,['webhook_id'=>$id]);
    jsonOut(true,'Suscripción actualizada.');
   }
   $keyId=(int)($_POST['api_key_id']??0);
   $name=mb_substr(trim((string)($_POST['name']??'')),0,120);
   $url=trim((string)($_POST['url']??''));
   $events=array_values(array_intersect(IntegrationWebhooks::EVENTS,(array)($_POST['events']??[])));
   if($name===''||!$events)throw new DomainException('Indique el nombre y los eventos de la suscripción.');
   $q=$pdo->prepare('SELECT id,channel_id,integration_id FROM api_keys
       WHERE id=? AND tenant_id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW())');
   $q->execute([$keyId,$tid]);
   $key=$q->fetch();
   if(!$key)throw new DomainException('Seleccione una clave vigente.');
   $integration=ApiIntegration::id($key);
   $channel=(int)$key['channel_id'];
   if(($channel===0&&$events!==['email.status'])||($channel!==0&&in_array('email.status',$events,true)))
    throw new DomainException('Seleccione eventos compatibles con el tipo de credencial.');
   if(!$service->allowedOperations(['tenant_id'=>$tid,'integration_id'=>$integration,'channel_id'=>$channel])){
    throw new DomainException('La clave requiere permiso de webhook y permiso de consulta de la operación.');
   }
   $service->destination($url);
   $secret='whsec_'.bin2hex(random_bytes(32));
   $pdo->beginTransaction();
   try{
    $pdo->prepare('INSERT INTO outgoing_webhooks(tenant_id,uuid,name,url,secret_ciphertext,events_json)
        VALUES(?,?,?,?,?,?)')->execute([$tid,uuid4(),$name,$url,encryptSecret($secret,'webhook'),json_encode($events,JSON_THROW_ON_ERROR)]);
    $id=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO outgoing_webhook_bindings(webhook_id,tenant_id,integration_id,channel_id,starts_at,created_by)
        VALUES(?,?,?,?,UTC_TIMESTAMP(6),?)')->execute([$id,$tid,$integration,$channel,(int)$_SESSION['user']['id']]);
    $pdo->commit();
   }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
   zynkoPlatformAudit($pdo,'webhook.create',$tid,null,['webhook_id'=>$id,'integration_id'=>$integration,'channel_id'=>$channel]);
   jsonOut(true,'Suscripción creada. Guarda el secreto de firma.',['webhook_secret'=>$secret]);
  }
  if($action==='websocket_restart' || $action==='websocket_control'){
   $wsText=static fn(string $es,string $en):string=>zynkoLanguage()==='en'?$en:$es;
   if(!isPlatformOwner()||zynkoIsImpersonating())throw new RuntimeException($wsText('No autorizado.','Not authorized.'));
   assertAuthCsrf();
   $op=$action==='websocket_restart'?'restart':strtolower(trim((string)($_POST['operation']??'status')));
   if(!in_array($op,['status','start','stop','restart'],true))throw new RuntimeException('Acción de servicio no permitida.');
   $script=$root.'/bin/manage-websocket.sh';if(!is_file($script))throw new RuntimeException('No se encontró bin/manage-websocket.sh.');
   session_write_close();
   if($op!=='status')ignore_user_abort(true);
   $started=microtime(true);
   $result=zynkoRunServiceCommand('ZYNKO_WS_SOURCE=panel /bin/bash '.escapeshellarg($script).' '.escapeshellarg($op));
   if(!$result['available']){
      throw new RuntimeException($wsText('El hosting limita el control desde PHP web. Usa Terminal de cPanel con PHP CLI y consulta Salud del sistema.','The hosting provider restricts control from web PHP. Use cPanel Terminal with PHP CLI and review System Health.'));
   }
   $elapsed=round(microtime(true)-$started,2);
   $text=trim((string)$result['output']);
   $code=(int)$result['code'];
   $lines=explode("\n",$text);
   $lastLine=trim(end($lines));
   $running=str_starts_with($lastLine,'RUNNING ');
   $stopped=str_starts_with($lastLine,'STOPPED ');
   $expected=($op==='stop')?$stopped:$running;
   $payload=['duration'=>$elapsed,'output'=>$text,'backend'=>$result['backend']];
   if($running && preg_match('/\bpid=(\d+)\b/',$lastLine,$match)){
    require_once $root.'/app/Support/WebSocketRuntime.php';
    $payload['pid']=(int)$match[1];
    $runtime=ZynkoWebSocketRuntime::read($root);
    if((int)($runtime['pid']??0)===$payload['pid']&&in_array($runtime['source']??'', ['panel','monitor','terminal'],true))$payload['source']=$runtime['source'];
   }
   if($code===6)jsonOut(true,$wsText('Hay una operación en curso.','An operation is in progress.'),['state'=>'pending']+$payload);
   if($op==='status' && $code===0 && $running)jsonOut(true,$wsText('WebSocket operativo.','WebSocket is running.'),['state'=>'running']+$payload);
   if($op==='status' && $code===3 && $stopped)jsonOut(true,$wsText('WebSocket detenido.','WebSocket is stopped.'),['state'=>'stopped']+$payload);
   if($op==='status' && in_array($code,[4,5],true))jsonOut(true,$lastLine,['state'=>'broken']+$payload);
   if($code!==0||!$expected){
     zynkoPlatformAudit($pdo,'websocket.'.$op,$tid,null,['exit'=>$code,'backend'=>$result['backend']]);
     $detail=$lastLine!==''?$lastLine:$wsText('Revisa storage/logs/websocket.log.','Review storage/logs/websocket.log.');
     throw new RuntimeException($wsText('No se pudo verificar la operación WebSocket.','The WebSocket operation could not be verified.').' '.$detail);
   }
   $state=$running?'running':'stopped';
   zynkoPlatformAudit($pdo,'websocket.'.$op,$tid,null,['state'=>$state,'pid'=>$payload['pid']??null,'source'=>$payload['source']??null,'duration'=>$elapsed,'backend'=>$result['backend']]);
   $label=['start'=>'iniciado','stop'=>'detenido','restart'=>'reiniciado','status'=>'consultado'][$op];
   // Toda transición manual debe quedar registrada y notificada por correo igual
   // que una transición automática. No autorrecuperamos aquí para respetar un STOP
   // solicitado expresamente por el administrador.
   if($op!=='status'){
      try{
         $monitor=new ZynkoServiceMonitor($pdo,$root,envConfig(zynkoEnvFile($root)),mainTenantId());
         $monitor->run(true,false);
      }catch(Throwable $monitorError){}
   }
   jsonOut(true,'WebSocket '.$label.'.',['state'=>$state]+$payload);
  }
  if($action==='system_version_save' ){if(!isPlatformOwner())throw new RuntimeException('No autorizado.');$v=trim($_POST['version']??'');if(!preg_match('/^\d+\.\d+\.\d+$/',$v))throw new RuntimeException('Usa el formato 2.23.1.');$pdo->prepare("INSERT INTO system_settings(setting_key,setting_value,updated_by) VALUES('app_version',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)")->execute([$v,(int)$_SESSION['user']['id']]);jsonOut(true,'Versión actualizada a '.$v.'.');}
  if($action==='meta_platform_save'){
    if(!isMainOwnerOnly()||zynkoIsImpersonating()||empty($_SESSION['meta_platform_csrf'])||!hash_equals((string)$_SESSION['meta_platform_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('No autorizado.');
    $manager=new ZynkoEnvManager($root);$payload=[];foreach(ZynkoEnvManager::platformChannelKeys() as $key=>$meta)if(isset($_POST['env_'.$key]))$payload[$key]=(string)$_POST['env_'.$key];
    $changed=$manager->save($payload,true);try{$pdo->prepare('INSERT INTO platform_admin_audit(admin_user_id,tenant_id,action,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([(int)$_SESSION['user']['id'],$tid,'channel.platform.updated',json_encode(['keys'=>$changed]),$_SERVER['REMOTE_ADDR']??null]);}catch(Throwable $ignore){}
    jsonOut(true,$changed?'Configuración de canales guardada.':'Sin cambios.',['changed'=>$changed]);
  }
  if($action==='env_full_save'){
    if(!isMainOwnerOnly()||zynkoIsImpersonating())throw new RuntimeException('Solo el Owner principal puede administrar el .env.');
    assertAuthCsrf();$uid=(int)$_SESSION['user']['id'];$q=$pdo->prepare("SELECT password_hash FROM users WHERE id=? AND status='active' LIMIT 1");$q->execute([$uid]);$hash=(string)($q->fetchColumn()?:'');
    if($hash===''||!password_verify((string)($_POST['owner_password']??''),$hash))throw new RuntimeException('Contraseña de autorización incorrecta.');
    $key=(string)($_POST['env_key']??'');$new=$key==='__new__';if($new)$key=trim((string)($_POST['env_new_key']??''));
    $changed=(new ZynkoEnvManager($root))->saveKey($key,(string)($_POST['env_full_value']??''),$new,($_POST['allow_empty']??'')==='1');
    if($changed){try{$pdo->prepare('INSERT INTO platform_admin_audit(admin_user_id,tenant_id,action,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([$uid,$tid,'env.updated',json_encode(['keys'=>$changed]),$_SERVER['REMOTE_ADDR']??null]);}catch(Throwable $ignored){}}
    if($changed){try{zynkoNotifyAdministrativeAction('env_full_save','Variable guardada.');}catch(Throwable $e){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de configuración actualizada.');}}
    $envNow=(new ZynkoEnvManager($root))->values();$defs=array_merge(ZynkoEnvManager::editableKeys(),ZynkoEnvManager::platformChannelKeys());$value=(string)($envNow[$key]??'');$protected=!isset($defs[$key])||!empty($defs[$key]['secret']);
    header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>$changed?'Variable guardada. Respaldo del .env creado.':'Sin cambios.','data'=>['key'=>$key,'display'=>$protected?($value!==''?'Valor protegido · configurado':'Sin valor'):$value,'protected'=>$protected,'count'=>count($envNow)]],JSON_UNESCAPED_UNICODE);exit;
  }
  if($action==='env_save'){
    if(!isMainOwnerOnly()||zynkoIsImpersonating())throw new RuntimeException('Solo el Owner principal puede modificar la configuración del servidor.');
    assertAuthCsrf();$manager=new ZynkoEnvManager($root);$payload=[];
    foreach(ZynkoEnvManager::editableKeys() as $key=>$meta){$field='env_'.$key;if(array_key_exists($field,$_POST))$payload[$key]=(string)$_POST[$field];}
    $changed=$manager->save($payload);
    if(!$changed)jsonOut(true,'No había cambios pendientes en el archivo .env.');
    try{$pdo->prepare('INSERT INTO platform_admin_audit(admin_user_id,tenant_id,action,details_json,ip_address) VALUES(?,?,?,?,?)')->execute([(int)$_SESSION['user']['id'],$tid,'env.updated',json_encode(['keys'=>$changed],JSON_UNESCAPED_UNICODE),$_SERVER['REMOTE_ADDR']??null]);}catch(Throwable $ignore){}
    jsonOut(true,'Configuración del servidor actualizada de forma segura. Respaldo del .env creado automáticamente.',['changed'=>$changed,'reload_recommended'=>true]);
  }
  if($action==='public_showcase_save'){
    if(!isMainOwnerOnly())throw new RuntimeException('Solo el Owner principal puede administrar las imágenes del sitio público.');
    $key=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['key']??'')));$defaults=zynkoShowcaseDefaults();$valid=[];foreach($defaults as $d)$valid[$d['key']]=$d;if(!isset($valid[$key]))throw new RuntimeException('Vista del showcase no válida.');
    $path=$root.'/storage/public-showcase.json';$saved=[];if(is_file($path)){$tmp=json_decode((string)@file_get_contents($path),true);if(is_array($tmp))$saved=$tmp;}
    $section=mb_substr(trim((string)($_POST['section']??$valid[$key]['section'])),0,80);$title=mb_substr(trim((string)($_POST['title']??$valid[$key]['title'])),0,120);$caption=mb_substr(trim((string)($_POST['caption']??$valid[$key]['caption'])),0,280);if($section===''||$title===''||$caption==='')throw new RuntimeException('Sección, título y descripción son obligatorios.');
    $saved[$key]=array_merge($saved[$key]??[],['section'=>$section,'title'=>$title,'caption'=>$caption]);
    if(!empty($_FILES['image']['tmp_name'])){$f=$_FILES['image'];if(($f['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK)throw new RuntimeException('No se pudo recibir la imagen.');if(($f['size']??0)>12*1024*1024)throw new RuntimeException('La imagen no puede superar 12 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)throw new RuntimeException('Usa JPG, PNG o WEBP.');$info=@getimagesize($f['tmp_name']);if(!$info||$info[0]<480||$info[1]<280)throw new RuntimeException('Usa una captura de al menos 480 × 280 px.');$dir=__DIR__.'/uploads/showcase';if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('No se pudo crear la carpeta de imágenes.');foreach(glob($dir.'/'.$key.'-*')?:[] as $old)@unlink($old);$fn=$key.'-'.date('YmdHis').'-'.bin2hex(random_bytes(3)).'.'.$ext;if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$fn))throw new RuntimeException('No se pudo guardar la imagen.');$saved[$key]['src']='uploads/showcase/'.$fn;}
    zynkoSavePublicShowcaseOverrides($saved);jsonOut(true,'Vista pública actualizada correctamente.',['key'=>$key,'src'=>$saved[$key]['src']??$valid[$key]['src']]);
  }
  if($action==='public_showcase_reset'){
    if(!isMainOwnerOnly())throw new RuntimeException('Solo el Owner principal puede administrar las imágenes del sitio público.');$key=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['key']??'')));$path=$root.'/storage/public-showcase.json';$saved=[];if(is_file($path)){$tmp=json_decode((string)@file_get_contents($path),true);if(is_array($tmp))$saved=$tmp;}unset($saved[$key]);zynkoSavePublicShowcaseOverrides($saved);jsonOut(true,'Vista restaurada a la imagen incluida en ZYNKO.');
  }
  if($action==='public_faq_save'){
    if(!isPlatformOwner()||zynkoIsImpersonating())throw new RuntimeException('Solo la empresa principal puede administrar las preguntas frecuentes.');
    assertAuthCsrf();require_once $root.'/app/Support/PublicFaq.php';
    $input=$_POST['faq']??null;if(!is_array($input))throw new RuntimeException('Preguntas frecuentes no válidas.');
    $items=zynkoPublicFaqSettings($input);$pdo->beginTransaction();
    try{$st=$pdo->prepare('INSERT INTO system_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');foreach($items as $key=>$value)$st->execute([$key,$value,(int)$_SESSION['user']['id']]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    jsonOut(true,'Preguntas frecuentes guardadas correctamente.');
  }
  if($action==='public_site_save'){
    if(!isPlatformOwner())throw new RuntimeException('Solo la empresa principal puede administrar el sitio público y las redes sociales.');
    $parentName=mb_substr(trim((string)($_POST['public_parent_name']??'ES MULTISERVICIOS')),0,100);$parentUrl=trim((string)($_POST['public_parent_url']??''));
    if($parentName==='')throw new RuntimeException('Ingresa el nombre de la empresa propietaria.');
    if(!filter_var($parentUrl,FILTER_VALIDATE_URL)||!preg_match('#^https?://#i',$parentUrl))throw new RuntimeException('Ingresa una URL corporativa válida.');
    $floatSide=in_array(($_POST['public_social_float_side']??'right'),['left','right'],true)?$_POST['public_social_float_side']:'right';
    $floatVertical=in_array(($_POST['public_social_float_vertical']??'center'),['top','center','bottom'],true)?$_POST['public_social_float_vertical']:'center';
    $turnstileEnabled=isset($_POST['public_turnstile_enabled']);$turnstileSiteKey=mb_substr(trim((string)($_POST['public_turnstile_site_key']??'')),0,120);$turnstileHostname='zynkocloud.app';$turnstileSecretInput=trim((string)($_POST['public_turnstile_secret']??''));
    $whatsappEnabled=isset($_POST['public_whatsapp_enabled']);$whatsappNumber=mb_substr(trim((string)($_POST['public_whatsapp_number']??'+504 8913-6844')),0,40);$whatsappMessage=mb_substr(trim((string)($_POST['public_whatsapp_message']??'Hola, quiero información sobre ZYNKO.')),0,240);$whatsappDigits=preg_replace('/\D+/','',$whatsappNumber);if($whatsappEnabled&&(strlen($whatsappDigits)<8||strlen($whatsappDigits)>15))throw new RuntimeException('El número de WhatsApp no es válido. Incluye código de país.');if($whatsappMessage==='')$whatsappMessage='Hola, quiero información sobre ZYNKO.';
    $existingTurnstileSecret='';try{$qs=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='public_turnstile_secret' LIMIT 1");$qs->execute();$existingTurnstileSecret=(string)($qs->fetchColumn()?:'');}catch(Throwable $e){}
    $turnstileSecretStored=$turnstileSecretInput!==''?(string)encryptSecret($turnstileSecretInput):$existingTurnstileSecret;
    if($turnstileEnabled&&$turnstileSiteKey==='')throw new RuntimeException('Ingresa la Site Key de Cloudflare Turnstile.');
    if($turnstileEnabled&&$turnstileSecretStored==='')throw new RuntimeException('Ingresa la Secret Key de Cloudflare Turnstile.');
    $items=['public_parent_name'=>$parentName,'public_parent_url'=>$parentUrl,'public_social_float_enabled'=>isset($_POST['public_social_float_enabled'])?'1':'0','public_social_float_side'=>$floatSide,'public_social_float_vertical'=>$floatVertical,'public_social_footer_enabled'=>isset($_POST['public_social_footer_enabled'])?'1':'0','public_turnstile_enabled'=>$turnstileEnabled?'1':'0','public_turnstile_site_key'=>$turnstileSiteKey,'public_turnstile_secret'=>$turnstileSecretStored,'public_turnstile_hostname'=>$turnstileHostname,'public_whatsapp_enabled'=>$whatsappEnabled?'1':'0','public_whatsapp_number'=>$whatsappNumber,'public_whatsapp_message'=>$whatsappMessage];
    foreach(['facebook','instagram','tiktok','youtube','linkedin'] as $social){$url=trim((string)($_POST['public_social_'.$social.'_url']??''));if($url!==''&&!filter_var($url,FILTER_VALIDATE_URL))throw new RuntimeException('La URL de '.ucfirst($social).' no es válida.');$items['public_social_'.$social.'_url']=$url;$items['public_social_'.$social.'_enabled']=isset($_POST['public_social_'.$social.'_enabled'])?'1':'0';$items['public_social_'.$social.'_order']=(string)max(1,min(99,(int)($_POST['public_social_'.$social.'_order']??1)));}
    $st=$pdo->prepare('INSERT INTO system_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');foreach($items as $k=>$v)$st->execute([$k,$v,(int)$_SESSION['user']['id']]);
    jsonOut(true,'Sitio público, redes sociales, WhatsApp y protección anti-spam actualizados.');
  }
  if($action==='seo_save'){if(!isPlatformOwner())throw new RuntimeException('No autorizado.');$siteName=trim($_POST['seo_site_name']??'ZYNKO')?:'ZYNKO';$desc=trim($_POST['seo_description']??'');$siteUrl=rtrim(trim($_POST['seo_site_url']??''),'/');$locale=trim($_POST['seo_locale']??'es_HN')?:'es_HN';$twitter=trim($_POST['seo_twitter']??'');$google=trim($_POST['seo_google_verification']??'');$bing=trim($_POST['seo_bing_verification']??'');if($siteUrl!==''&&!filter_var($siteUrl,FILTER_VALIDATE_URL))throw new RuntimeException('La URL pública no es válida.');if($siteUrl!==''&&!preg_match('#^https?://#i',$siteUrl))throw new RuntimeException('La URL pública debe iniciar con http:// o https://.');if(mb_strlen($desc)>320)throw new RuntimeException('La descripción SEO no puede superar 320 caracteres.');$items=['seo_site_name'=>$siteName,'seo_description'=>$desc,'seo_site_url'=>$siteUrl,'seo_locale'=>$locale,'seo_twitter'=>$twitter,'seo_google_verification'=>$google,'seo_bing_verification'=>$bing];$st=$pdo->prepare('INSERT INTO system_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');foreach($items as $k=>$v)$st->execute([$k,$v,(int)$_SESSION['user']['id']]);jsonOut(true,'Configuración SEO actualizada. Robots, sitemap y metadatos usarán estos valores.');}
  if($action==='legal_terms_save'){
    if(!isMainOwnerOnly())throw new RuntimeException('Solo el Owner principal puede modificar los documentos legales.');
    assertAuthCsrf();
    $key=(string)($_POST['document_key']??'terms_conditions');
    if(!isset(zynkoLegalCatalog()[$key]))throw new RuntimeException('Documento legal no válido.');
    $title=mb_substr(trim((string)($_POST['title']??'')),0,190);
    $raw=(string)($_POST['content']??'');
    if(strlen($raw)>400000)throw new RuntimeException('El contenido supera el máximo permitido.');
    $content=zynkoSanitizeLegalHtml($raw);
    $plain=trim(html_entity_decode(strip_tags($content),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if(mb_strlen($title)<4)throw new RuntimeException('Ingresa un título válido.');
    if(mb_strlen($plain)<120)throw new RuntimeException('El contenido del documento es demasiado corto.');
    if(mb_strlen($content)>100000)throw new RuntimeException('El contenido supera el máximo permitido.');
    $titleEn=mb_substr(trim((string)($_POST['title_en']??'')),0,190);
    $rawEn=(string)($_POST['content_en']??'');if(strlen($rawEn)>400000)throw new RuntimeException('El contenido en inglés supera el máximo permitido.');
    $contentEn=zynkoSanitizeLegalHtml($rawEn);
    if(mb_strlen($titleEn)<4||mb_strlen(trim(html_entity_decode(strip_tags($contentEn),ENT_QUOTES|ENT_HTML5,'UTF-8')))<120)throw new RuntimeException('Publica el título y la traducción completa en inglés de la misma versión.');
    if(mb_strlen($contentEn)>100000)throw new RuntimeException('El contenido en inglés supera el máximo permitido.');
    $expectedVersion=filter_var($_POST['document_version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if($expectedVersion===false)throw new RuntimeException('Actualiza el dashboard antes de publicar.');
    if($expectedVersion>0){$archive=$pdo->prepare('SELECT * FROM legal_documents WHERE document_key=? AND version=?');$archive->execute([$key,$expectedVersion]);if($prior=$archive->fetch())zynkoCommercialArchive($pdo,$prior);}
    // No sobrescribir una versión publicada por otra sesión después de abrir el editor.
    if($expectedVersion===0){
      $q=$pdo->prepare('INSERT IGNORE INTO legal_documents(document_key,title,content,title_en,content_en,version,updated_by,published_at) VALUES(?,?,?,?,?,1,?,NOW())');
      $q->execute([$key,$title,$content,$titleEn,$contentEn,(int)$_SESSION['user']['id']]);
    }else{
      $q=$pdo->prepare('UPDATE legal_documents SET title=?,content=?,title_en=?,content_en=?,version=version+1,updated_by=?,published_at=NOW() WHERE document_key=? AND version=?');
      $q->execute([$title,$content,$titleEn,$contentEn,(int)$_SESSION['user']['id'],$key,$expectedVersion]);
    }
    if($q->rowCount()!==1)throw new RuntimeException('El documento cambió en otra sesión. Actualiza el dashboard antes de publicar.');
    jsonOut(true,'Documento legal publicado correctamente.',['document_key'=>$key,'version'=>$expectedVersion+1]);
  }
  if(in_array($action,['email_activate','email_delete'],true)){
    if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();
    $id=(int)($_POST['correo_id']??0);$q=$pdo->prepare('SELECT correo_id,is_default,estado,metodo_envio FROM correo WHERE correo_id=? AND tenant_id=?');$q->execute([$id,$tid]);$profile=$q->fetch();if(!$profile||!$profile['estado'])throw new RuntimeException('Proveedor no disponible.');
    require_once $root.'/app/Services/MailCenter.php';
    if(in_array($id,(new MailCenter($pdo,$tid))->managedIds(),true))throw new RuntimeException('Este transporte se administra en el Centro de correo.');
    $pdo->beginTransaction();try{if($action==='email_delete'){if($profile['is_default'])throw new RuntimeException('Active otro proveedor antes de eliminar el principal.');$pdo->prepare('UPDATE correo SET estado=0 WHERE correo_id=? AND tenant_id=?')->execute([$id,$tid]);}else{$pdo->prepare('UPDATE correo SET is_default=0 WHERE tenant_id=?')->execute([$tid]);$pdo->prepare('UPDATE correo SET is_default=1 WHERE correo_id=? AND tenant_id=?')->execute([$id,$tid]);if($profile['metodo_envio']==='GRAPH')$pdo->prepare('UPDATE mail_sender_routes SET verified_at=NULL WHERE tenant_id=?')->execute([$tid]);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    jsonOut(true,$action==='email_delete'?'Proveedor eliminado del catálogo.':'Proveedor activado. Pruebe la configuración.');
  }
  if($action==='email_sender_routes_save'){
    if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');
    assertAuthCsrf();
    $q=$pdo->prepare("SELECT metodo_envio FROM correo WHERE tenant_id=? AND is_default=1 AND estado=1 LIMIT 1");$q->execute([$tid]);if($q->fetchColumn()!=='GRAPH')throw new RuntimeException('Active Microsoft Graph para administrar varios remitentes.');
    $purposes=['notifications','noreply','billing','support'];
    $only=(string)($_POST['only_purpose']??'');
    if($only!==''&&!in_array($only,$purposes,true))throw new RuntimeException('Propósito de correo inválido.');
    $posted=$_POST['mailbox']??null;if(!is_array($posted))throw new RuntimeException('Indique los remitentes que desea guardar.');
    $routes=[];
    foreach($only!==''?[$only]:$purposes as $purpose){
      if(!array_key_exists($purpose,$posted)||!is_string($posted[$purpose]))throw new RuntimeException('Falta el campo de correo: '.$purpose);
      $address=trim($posted[$purpose]);
      if($address!==''&&(!filter_var($address,FILTER_VALIDATE_EMAIL)||strlen($address)>190))throw new RuntimeException('Correo inválido: '.$purpose);
      if(isPlatformOwner()&&strcasecmp($address,'administracion@esmultiservicios.com')===0)throw new RuntimeException('Use un buzón de ZYNKO para este propósito, no el correo administrativo de ES MULTISERVICIOS.');
      $routes[$purpose]=$address;
    }
    $pdo->beginTransaction();try{$up=$pdo->prepare('INSERT INTO mail_sender_routes(tenant_id,purpose,mailbox) VALUES(?,?,?) ON DUPLICATE KEY UPDATE verified_at=IF(mailbox=VALUES(mailbox),verified_at,NULL),mailbox=VALUES(mailbox)');$del=$pdo->prepare('DELETE FROM mail_sender_routes WHERE tenant_id=? AND purpose=?');foreach($routes as $purpose=>$address){if($address==='')$del->execute([$tid,$purpose]);else $up->execute([$tid,$purpose,$address]);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    $saved=$pdo->prepare('SELECT purpose,mailbox,verified_at FROM mail_sender_routes WHERE tenant_id=?');$saved->execute([$tid]);$result=[];foreach($saved->fetchAll() as $row)$result[$row['purpose']]=['mailbox'=>$row['mailbox'],'verified_at'=>$row['verified_at']];
    jsonOut(true,$only!==''?'Remitente guardado.':'Remitentes guardados. Los nuevos buzones se activarán al superar la prueba de envío.',['routes'=>$result]);
  }
  if(in_array($action,['mail_center_transport','mail_center_identity','mail_center_verify','mail_center_grant'],true)){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)||zynkoIsImpersonating()
      ||!zynkoPlanAllowsModule($planCtx,'email'))throw new RuntimeException('No autorizado.');
   assertAuthCsrf();
   require_once $root.'/app/Services/MailCenter.php';
   require_once $root.'/app/Services/NotificationService.php';
   $center=new MailCenter($pdo,$tid);
   if($action==='mail_center_transport')$center->saveTransport($_POST,static fn(string $secret)=>encryptSecret($secret,'mail'));
   if($action==='mail_center_identity')$center->saveIdentity($_POST);
   if($action==='mail_center_grant')$center->grant($_POST);
   if($action==='mail_center_verify'){
    $recipient=(string)($_SESSION['user']['email']??'');
    $mailer=new NotificationService($pdo,$root);
    if(!$center->verify((string)($_POST['identity']??''),static fn(array $config,string $from)=>$mailer->testIdentity($tid,$config,$from,$recipient)))
        jsonOut(false,'El proveedor no aceptó la prueba. Revise el historial y los permisos del remitente.');
   }
   zynkoPlatformAudit($pdo,$action,$tid);
   jsonOut(true,$action==='mail_center_verify'?'El proveedor aceptó la prueba de remitente.':'Configuración guardada.');
  }
  if($action==='email_test'){require_once $root.'/app/Services/NotificationService.php';$to=trim((string)($_SESSION['user']['email']??''));$purpose=(string)($_POST['purpose']??'primary');if($purpose!=='primary'){if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();}$res=(new NotificationService($pdo,$root))->sendTest($tid,$to,$purpose,isset($_POST['expected_mailbox'])?trim((string)$_POST['expected_mailbox']):null);if(empty($res['success']))throw new RuntimeException($res['message']??'No se pudo enviar la prueba.');jsonOut(true,'Proveedor aceptó el correo de prueba para '.$to.'. Revise su bandeja de entrada.',['purpose'=>$purpose,'mailbox'=>$res['sender_mailbox']??null,'verified'=>!empty($res['sender_verified'])]);}
  if($action==='theme_preference'){$theme=(string)($_POST['theme']??'system');if(!in_array($theme,['system','light','dark'],true))$theme='system';$pdo->prepare("INSERT INTO user_preferences(user_id,theme) VALUES(?,?) ON DUPLICATE KEY UPDATE theme=VALUES(theme)")->execute([(int)$_SESSION['user']['id'],$theme]);jsonOut(true,'Tema guardado.',['theme'=>$theme]);}
  if($action==='ui_preference'){
    $key=trim((string)($_POST['key']??''));$value=(string)($_POST['value']??'');
    assertAuthCsrf();
    $allowed=['sidebar.hidden','sidebar.collapsed','directory.users','directory.companies','directory.billing',
        'directory.clients','directory.followups','directory.products','directory.channels','inbox.enter','inbox.alerts'];
    if(!in_array($key,$allowed,true))throw new RuntimeException('Preferencia de interfaz no permitida.');
    if(mb_strlen($value)>40||(str_starts_with($key,'directory.')&&!in_array($value,['detail','mini'],true))
        ||($key==='inbox.enter'&&!in_array($value,['send','newline'],true))
        ||($key==='inbox.alerts'&&(!preg_match('/^[01]{5}:(?:100|[1-9]?[0-9])(?::[0-5]{3})?$/D',$value)||zynkoIsImpersonating())))
        throw new RuntimeException('Valor de preferencia inválido.');
    $uid=(int)$_SESSION['user']['id'];
    $pdo->prepare("INSERT INTO user_preferences(user_id,ui_preferences_json) VALUES(?,JSON_OBJECT(?,?))
        ON DUPLICATE KEY UPDATE ui_preferences_json=JSON_MERGE_PATCH(COALESCE(ui_preferences_json,JSON_OBJECT()),JSON_OBJECT(?,?))")
        ->execute([$uid,$key,$value,$key,$value]);
    jsonOut(true,'Preferencia guardada.',['key'=>$key,'value'=>$value]);
  }
  if($action==='channel_catalog_save'){if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede administrar el catálogo de canales.');$code=preg_replace('/[^a-z0-9_-]/','',strtolower($_POST['code']??''));if($code==='')throw new RuntimeException('Canal inválido.');$visible=isset($_POST['visible'])?1:0;$linkable=isset($_POST['linkable'])?1:0;$q=$pdo->prepare('SELECT connector_ready FROM channel_connector_catalog WHERE code=?');$q->execute([$code]);$ready=$q->fetchColumn();if($ready===false)throw new RuntimeException('El canal no existe en el catálogo.');if($linkable && (int)$ready!==1)throw new RuntimeException('No puedes habilitar la vinculación hasta que el conector real de este canal esté implementado.');$pdo->prepare('UPDATE channel_connector_catalog SET visible=?,linkable=? WHERE code=?')->execute([$visible,$linkable,$code]);jsonOut(true,'Disponibilidad del canal actualizada.');}
  // Embedded Signup pilots and authorized channel onboarding share the OAuth exchange.
  if(in_array($action,['meta_signup_exchange','meta_signup_verify'],true)){
    $reply=function(bool $ok,string $message,array $data=[]):never{jsonOut($ok,$message,$data);};
    $cfg=envConfig(zynkoEnvFile($root));$production=(string)($_POST['production']??'')==='1';$mode=(string)($_POST['mode']??'cloud');
    if(zynkoIsImpersonating()||!zynkoPlanAllowsModule($planCtx,'channels')||!zynkoPlanAllowsChannel($planCtx,'whatsapp'))$reply(false,'No autorizado.');
    $intent=(string)($_POST['intent']??'');$existingApp=$intent===MetaCoexistence::INTENT;
    $reconnect=max(0,(int)($_POST['reconnect_channel']??0));
    $allowProduction=in_array(strtolower((string)($cfg['META_EMBEDDED_SIGNUP_ENABLED']??'0')),['1','true','yes'],true);
    if(!in_array($mode,['cloud','coexistence'],true)||empty($_SESSION['meta_signup_csrf'])||!hash_equals((string)$_SESSION['meta_signup_csrf'],(string)($_POST['csrf']??'')))$reply(false,'No autorizado.');
    if($intent!==''&&!$existingApp)$reply(false,'No autorizado.');
    if($reconnect>0&&!$existingApp)$reply(false,'No autorizado.');
    if($existingApp){
      if(!$production||$mode!=='coexistence'||!zynkoCanLinkExistingWhatsApp($pdo,$_SESSION['user']))$reply(false,'No autorizado.');
      if(!MetaCoexistence::ready($cfg))$reply(false,'Completa la configuración de Coexistencia de Meta en el servidor.');
      if(!zynkoPlanAllowsModule($planCtx,'inbox'))$reply(false,'La vinculación requiere acceso a la Bandeja.');
    }elseif($production){if(!$allowProduction||!in_array($_SESSION['user']['role']??'',['owner','admin'],true)||!zynkoPlanAllowsChannel($planCtx,'whatsapp'))$reply(false,'Vinculación oficial todavía no habilitada.');if($mode==='coexistence'&&!in_array(strtolower((string)($cfg['META_COEXISTENCE_ENABLED']??'0')),['1','true','yes'],true))$reply(false,'Coexistence todavía no está habilitado.');}elseif(!isMainOwnerOnly())$reply(false,'No autorizado.');
    $appId=trim((string)($cfg['META_APP_ID']??'1466181682143463'));$secret=trim((string)($cfg['META_APP_SECRET']??''));
    if($secret==='')$reply(false,'Configure META_APP_SECRET en el servidor.');
    $graph=zynkoMetaGraph($cfg);
    try{
      if($action==='meta_signup_exchange'){
        unset($_SESSION['meta_signup_pilot']);$code=trim((string)($_POST['code']??''));if($code===''||strlen($code)>4096)throw new RuntimeException('Código de autorización inválido.');
        if($reconnect>0){
          $stored=$pdo->prepare('SELECT * FROM channels WHERE tenant_id=? AND id=?');$stored->execute([$tid,$reconnect]);
          $original=$stored->fetch()?:[];
          if(!MetaCoexistence::matchesRecovery($original,$tid,$reconnect,(string)($original['external_account_id']??''),(string)($original['external_phone_id']??''),$appId))
            throw new RuntimeException('El canal de recuperación no está disponible para esta autorización.');
        }
        if($existingApp&&$reconnect===0&&($cfg['META_COEXISTENCE_INITIAL_SYNC']??'0')==='1'){
          MetaCoexistence::requireSyncSchema($pdo);
        }
        $result=$graph('oauth/access_token',['client_id'=>$appId,'client_secret'=>$secret,'code'=>$code]);$token=(string)($result['access_token']??'');if($token==='')throw new RuntimeException('Meta no devolvió un token.');
        $expiresIn=(int)($result['expires_in']??0);
        $_SESSION['meta_signup_pilot']=['token'=>encryptSecret($token,'channel'),'until'=>time()+300,'tenant'=>$tid,'user'=>(int)$_SESSION['user']['id'],'production'=>$production,'mode'=>$mode,'intent'=>$intent,'reconnect'=>$reconnect,'expires_at'=>$expiresIn>0?time()+$expiresIn:null];$reply(true,'Autorización recibida.');
      }
      $pilot=$_SESSION['meta_signup_pilot']??[];if(($pilot['until']??0)<time()||($pilot['tenant']??0)!==$tid||($pilot['user']??0)!==(int)$_SESSION['user']['id']||($pilot['production']??false)!==$production||($pilot['mode']??'')!==$mode||($pilot['intent']??'')!==$intent)throw new RuntimeException('Autorización vencida. Reinicie la prueba.');
      if(($pilot['reconnect']??0)!==$reconnect)throw new RuntimeException('Cambió el canal seleccionado. Reinicie la autorización.');
      $waba=(string)($_POST['waba_id']??'');$phone=(string)($_POST['phone_number_id']??'');
      if(!preg_match('/^[0-9]{5,30}$/D',$waba)||(!preg_match('/^[0-9]{5,30}$/D',$phone)&&!($existingApp&&$phone==='')))throw new RuntimeException('Meta no devolvió los identificadores requeridos.');
      $token=decryptSecret($pilot['token'],'channel');if(!$token)throw new RuntimeException('No se pudo verificar la autorización.');
      $proof=['appsecret_proof'=>hash_hmac('sha256',$token,$secret)];
      $found=MetaCoexistence::findAuthorizedPhone($graph,$waba,$phone,$token,$proof);
      $phone=(string)$found['id'];
      $data=['waba_id'=>$waba,'phone_number_id'=>$phone,'display_phone_number'=>(string)($found['display_phone_number']??''),'verified_name'=>(string)($found['verified_name']??'')];
      if(!$production){unset($_SESSION['meta_signup_pilot']);$reply(true,'Cuenta y número verificados. El canal actual no se modificó.',$data);}
      if($mode==='coexistence'&&($_POST['signup_event']??'')!==MetaCoexistence::FINISH_EVENT)throw new RuntimeException('Meta no confirmó el flujo específico de Coexistence. No se modificó ningún número.');
      if($existingApp)MetaCoexistence::requireNumber($data['display_phone_number']);
      $target=ChannelIdentity::phone($data['display_phone_number'])===MetaCoexistence::PHONE;
      if($target&&($mode!=='coexistence'||!zynkoCanLinkExistingWhatsApp($pdo,$_SESSION['user'])||!zynkoPlanAllowsModule($planCtx,'inbox')))$reply(false,'Este número requiere Coexistencia autorizada por el propietario de ES MULTISERVICIOS.');
      $expiration=$pilot['expires_at']??null;
      if($target){
        $validatedExpiration=MetaCoexistence::validateAssets($graph,$appId,$secret,$token,$phone,$waba,$proof);
        if($validatedExpiration!==null)$expiration=$expiration===null?$validatedExpiration:min($expiration,$validatedExpiration);
      }
      $existingId=0;$pdo->beginTransaction();$locked=false;$phoneLocked=false;
      try{$pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);$lock=$pdo->query("SELECT GET_LOCK('zynko_channel_assets',10)");$locked=(int)$lock->fetchColumn()===1;if(!$locked)throw new RuntimeException('Otra vinculación está en proceso.');
        if($target){
          $phoneLocked=(int)$pdo->query("SELECT GET_LOCK('zynko_verified_wa_numbers',5)")->fetchColumn()===1;
          if(!$phoneLocked)throw new RuntimeException('Otra validación de WhatsApp está en proceso. Intenta nuevamente.');
        }
        $q=$pdo->prepare("SELECT * FROM channels WHERE type='whatsapp' AND external_phone_id=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.provider_mode')),'')<>'qr_bridge' FOR UPDATE");$q->execute([$phone]);$matches=$q->fetchAll();if(count($matches)>1)throw new RuntimeException('Activo ambiguo. Contacte al administrador.');$existing=$matches[0]??null;
        if($reconnect>0&&!MetaCoexistence::matchesRecovery($existing??[],$tid,$reconnect,$waba,$phone,$appId))
          throw new RuntimeException('Meta devolvió activos distintos al canal original. No se creó ni modificó un canal.');
        if($target){
          if($existing&&((int)$existing['tenant_id']!==$tid||ChannelSecurity::mode($existing)!=='meta_coexistence'
             ||(string)$existing['external_account_id']!==$waba)){
            throw new RuntimeException('La autorización no coincide con el canal original de Coexistence.');
          }
          MetaCoexistence::requireUnclaimedNumber($pdo,(int)($existing['id']??0));
        }
        if($existing&&(int)$existing['tenant_id']!==$tid)throw new RuntimeException('Este número ya está vinculado a otra empresa.');
        $checkWaba=$pdo->prepare("SELECT id FROM channels WHERE tenant_id<>? AND type='whatsapp' AND (external_account_id=? OR JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.business_id'))=?) LIMIT 1");$checkWaba->execute([$tid,$waba,$waba]);if($checkWaba->fetchColumn())throw new RuntimeException('La cuenta ya está asignada a otra empresa.');
        $providerMode=$mode==='coexistence'?'meta_coexistence':'meta_cloud';if($existing&&ChannelSecurity::mode($existing)!==$providerMode)throw new RuntimeException('El número está vinculado mediante otro tipo de conexión. No se modificó.');
        zynkoPlanRequireConnection($pdo,$tid,zynkoPlanContext($pdo,$tid,isPlatformOwner()),'whatsapp',(int)($existing['id']??0));
        // Ensure WABA identity and subscription with the customer-authorized token. No registration/migration in coexistence.
        if($target)MetaCoexistence::ensureWebhook($graph,$appId,$waba,$token,$proof);
        elseif(empty($graph($waba.'/subscribed_apps',[],$token,'POST')['success']))throw new RuntimeException('Meta no confirmó la suscripción de la WABA. No se guardó un canal falso.');
        $settings=$existing?ChannelSecurity::settings($existing):[];$settings['provider_mode']=$providerMode;
$settings['meta_app_id']=$appId;$settings['business_id']=$waba;$settings['embedded_signup']=true;$settings['webhook_subscribed']=true;if($existing&&$existing['status']==='connected'&&$providerMode==='meta_cloud')$settings['registration_confirmed']=true;if(empty($settings['verify_token']))$settings['verify_token']=encryptSecret(bin2hex(random_bytes(24)),'webhook');
        if($target){
          $settings['verified_phone']=MetaCoexistence::PHONE;
          $settings['webhook_scope']='app';
          if($existing)$settings['coexistence_reauthorized_at']=time();
          if(!$existing){
            $settings['attention_mode']='human';
            $settings['campaign_default']=false;
            $settings['coexistence_sync']=(object)[];
          }
        }
        if(!$existing&&$mode==='coexistence'){
          $settings['coexistence_sync']=(object)[];
          $settings['import_until']=$pilot['until']-300+86400;
          if($target||zynkoInstitutional($pdo,$tid))$settings['import_choice']='start_empty';
        }
        $exp=$expiration!==null?date('Y-m-d H:i:s',$expiration):null;$cipher=encryptSecret($token,'channel');$js=json_encode($settings,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);$display=$target?'+'.MetaCoexistence::PHONE:$data['display_phone_number'];$name=$target?'WhatsApp Business · 6844':mb_substr($data['verified_name']?:('WhatsApp '.$display),0,120);
        if($existing){$existingId=(int)$existing['id'];$pdo->prepare('UPDATE channels SET token_ciphertext=?,token_expires_at=?,settings_json=?,external_account_id=?,display_address=? WHERE id=? AND tenant_id=?')->execute([$cipher,$exp,$js,$waba,$display,$existingId,$tid]);}
        else{
          $pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,external_account_id,external_phone_id,display_address,token_ciphertext,token_expires_at,settings_json,status) VALUES(?,?,'whatsapp',?,?,?,?,?,?,?,?)")->execute([$tid,uuid4(),$name,$waba,$phone,$display,$cipher,$exp,$js,$target?'connected':'pending']);
          $existingId=(int)$pdo->lastInsertId();
          if($target)$pdo->prepare('INSERT INTO channel_verified_phones(phone,channel_id,tenant_id) VALUES(?,?,?)')->execute([MetaCoexistence::PHONE,$existingId,$tid]);
        }
        if($target&&$existing){
          $pdo->prepare("UPDATE channels SET status='connected' WHERE id=? AND tenant_id=?")->execute([$existingId,$tid]);
        }
        $pdo->commit();
      }catch(Throwable $err){if($pdo->inTransaction())$pdo->rollBack();throw $err;}finally{
        if($phoneLocked)$pdo->query("SELECT RELEASE_LOCK('zynko_verified_wa_numbers')");
        if($locked)$pdo->query("SELECT RELEASE_LOCK('zynko_channel_assets')");
      }
      unset($_SESSION['meta_signup_pilot']);
      if($target){
        $sync=[];
        $reply(true,'Meta verificó el número y la suscripción al webhook.',['channel_id'=>$existingId,'connected'=>true,'reconnected'=>(bool)$existing,'sync'=>$sync]);
      }
      $data['channel_id']=$existingId;$reply(true,'Cuenta autorizada. Valide el canal (Cloud puede requerir registro explícito del número).',$data);
    }catch(Throwable $e){$reply(false,$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():'No se pudo completar la autorización de Meta.');}
  }
  if(in_array($action,['channel_save','channel_qr_start','channel_validate','channel_templates_list','channel_template_create','channel_template_update','channel_template_delete','channel_qr_pair','channel_qr_unlink','channel_x_start','channel_metrics','channel_cloud_register','channel_disconnect'],true)){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');
   if(empty($_SESSION['channel_csrf'])||!hash_equals((string)$_SESSION['channel_csrf'],(string)($_POST['channel_csrf']??'')))throw new RuntimeException('Actualiza la página antes de continuar.');
  }
  if(in_array($action,['threads_oauth_start','threads_sync','threads_insights','threads_publish'],true)){
   if(zynkoIsImpersonating()||!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');
   if(empty($_SESSION['channel_csrf'])||!hash_equals((string)$_SESSION['channel_csrf'],(string)($_POST['channel_csrf']??'')))throw new RuntimeException('Actualiza la página antes de continuar.');
   $id=(int)($_POST['id']??0);$uid=(int)$_SESSION['user']['id'];
   $connector=new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root)));
   if($action==='threads_oauth_start'){
     $flow=$connector->start($tid,$uid,$id,session_id());$_SESSION['threads_oauth_flow']=$flow['flow'];
     jsonOut(true,'Autorice la cuenta en Threads.',['url'=>$flow['url']]);
   }
   if($action==='threads_sync')jsonOut(true,'Sincronización pública completada.',['count'=>$connector->sync($tid,$id)]);
   if($action==='threads_insights')jsonOut(true,'Estadísticas autorizadas consultadas.',['metrics'=>$connector->insights($tid,$id,(string)($_POST['provider_id']??''))]);
   if(($_POST['public_confirm']??'')!=='1')throw new RuntimeException('Confirme la publicación pública.');
   $provider=$connector->publish($tid,$id,$uid,(string)($_POST['request_id']??''),MessageFormat::encode(trim((string)($_POST['body']??'')),'threads'));
   zynkoPlatformAudit($pdo,'threads_post_published',$tid,$uid,['channel_id'=>$id,'provider_id'=>$provider]);
   jsonOut(true,'Threads confirmó la publicación.',['provider_id'=>$provider]);
  }
  if($action==='channel_metrics'){
    require_once $root.'/app/Services/ChannelMetrics.php';$days=max(1,min(90,(int)($_POST['days']??7)));$target=(int)($_POST['tenant_id']??$tid);if($target!==$tid&&!isMainOwnerOnly())throw new RuntimeException('No autorizado.');$data=ChannelMetrics::tenant($pdo,$target,$days);if(isMainOwnerOnly()&&(string)($_POST['platform']??'')==='1')$data['platform']=ChannelMetrics::platform($pdo,$days);
    header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>'Actividad consultada.','data'=>$data],JSON_UNESCAPED_UNICODE);exit;
  }
  if($action==='channel_x_start'){
   if(!zynkoPlanAllowsChannel($planCtx,'x'))throw new RuntimeException('Canal no incluido en el plan.');$q=$pdo->query("SELECT connector_ready AND visible AND linkable FROM channel_connector_catalog WHERE code='x'");if(!(int)$q->fetchColumn())throw new RuntimeException('El conector X no está habilitado.');
   $flow=(new ChannelXOAuth($pdo,$root))->start($tid,(int)$_SESSION['user']['id']);$_SESSION['channel_x_flow']=$flow['session'];header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>'Autorice su cuenta.','data'=>['url'=>$flow['url']]],JSON_UNESCAPED_SLASHES);exit;
  }
  if($action==='channel_save'){
   $type=preg_replace('/[^a-z0-9_-]/','',strtolower($_POST['type']??''));if(!zynkoPlanAllowsChannel($planCtx,$type))throw new RuntimeException('Este canal no está incluido en tu plan actual.');
   if($type==='threads'){
     if(zynkoIsImpersonating())throw new RuntimeException('No autorizado.');
     $connector=new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root)));
     $out=$connector->save($tid,(int)($_POST['id']??0),trim((string)($_POST['name']??'')),trim((string)($_POST['token']??'')));
     zynkoPlatformAudit($pdo,'threads_token_verified',$tid,(int)$_SESSION['user']['id'],['channel_id'=>$out['channel_id']]);
     jsonOut(true,'Token y cuenta de Threads verificados. Se habilitaron las funciones concedidas.',$out);
   }
   if(in_array($type,['messenger','instagram','whatsapp'],true)&&!isMainOwnerOnly()&&!($type==='whatsapp'&&($_POST['provider_mode']??'')==='qr_bridge'))throw new RuntimeException('Utiliza la vinculación oficial de Meta.');
   $cq=$pdo->prepare('SELECT connector_ready,visible,linkable,name catalog_name FROM channel_connector_catalog WHERE code=? LIMIT 1');$cq->execute([$type]);$connector=$cq->fetch();if(!$connector||(int)$connector['connector_ready']!==1)throw new RuntimeException('Este canal todavía no tiene un conector funcional implementado.');
   $name=trim($_POST['name']??'');if($name==='')throw new RuntimeException('Ingresa el nombre del canal.');
   $id=max(0,(int)($_POST['id']??0));$old=[];$wasExisting=$id>0;
   $createId=(string)($_POST['create_id']??'');
   if($createId!==''&&!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$createId))throw new RuntimeException('Identificador de solicitud inválido.');
   $pdo->beginTransaction();
   try{
   $pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);
   if(!$id&&$createId!==''){
     $retry=$pdo->prepare('SELECT id,status FROM channels WHERE tenant_id=? AND type=? AND uuid=?');
     $retry->execute([$tid,$type,$createId]);
     if($saved=$retry->fetch()){
       $pdo->commit();
       jsonOut(true,'La configuración anterior ya se guardó.',['channel_id'=>(int)$saved['id'],'validation_required'=>$saved['status']!=='connected']);
     }
   }
   if($id){$st=$pdo->prepare('SELECT * FROM channels WHERE tenant_id=? AND type=? AND id=? FOR UPDATE');$st->execute([$tid,$type,$id]);$old=$st->fetch();if(!$old)throw new RuntimeException('Canal no encontrado.');}

   zynkoPlanRequireConnection($pdo,$tid,zynkoPlanContext($pdo,$tid,isPlatformOwner()),$type,$id);
   $token=trim((string)($_POST['token']??''));$previous=json_decode((string)($old['settings_json']??''),true)?:[];
   $settings=$previous;$providerMode=trim((string)($_POST['provider_mode']??''))?:($type==='whatsapp'?'meta_cloud':$type);
   $allowedModes=$type==='whatsapp'?['meta_cloud','qr_bridge','meta_coexistence']:[$type];if(!in_array($providerMode,$allowedModes,true))throw new RuntimeException('Tipo de conexión inválido.');
   $settings['provider_mode']=$providerMode;
   if(!$id&&$providerMode==='meta_coexistence')throw new RuntimeException('Utiliza la autorización oficial de Coexistence.');
   if(isset($_POST['attention_mode'])){$att=(string)$_POST['attention_mode'];if(!in_array($att,['nivo','human','external_agent'],true))throw new RuntimeException('Modo de atención no válido.');$settings['attention_mode']=$att;}
   if(!empty($_POST['meta_app_secret']))$settings['meta_app_secret_ciphertext']=encryptSecret(trim((string)$_POST['meta_app_secret']),'channel');

   foreach(['meta_app_id','business_id','bridge_url','session_id'] as $key){if(array_key_exists($key,$_POST))$settings[$key]=trim((string)$_POST[$key]);}
   if(in_array($type,['whatsapp','messenger','instagram'],true)&&$providerMode!=='qr_bridge'&&empty($settings['meta_app_id']))$settings['meta_app_id']=(string)(envConfig(zynkoEnvFile($root))['META_APP_ID']??'1466181682143463');
   $modeOld=$previous['provider_mode']??($type==='whatsapp'?'meta_cloud':$type);
   if($id&&$modeOld!==$providerMode)throw new RuntimeException('Vincula un canal nuevo para cambiar el tipo de conexión. No se reemplazará el historial existente.');
   $verify=trim((string)($_POST['verify_token']??''));if($verify!==''&&$verify!==decryptSecret($previous['verify_token']??null,'webhook'))$settings['verify_token']=encryptSecret($verify,'webhook');elseif(empty($settings['verify_token']))$settings['verify_token']=encryptSecret(bin2hex(random_bytes(24)),'webhook');
   $cfg=envConfig(zynkoEnvFile($root));$account=trim((string)($_POST['external_account_id']??''));$phone=trim((string)($_POST['external_phone_id']??''));$display=trim((string)($_POST['display_address']??''));
   if($providerMode==='qr_bridge'){
     $base=rtrim((string)($cfg['ZYNKO_QR_BRIDGE_URL']??'http://127.0.0.1:8091'),'/');
     if(!$id){$settings['bridge_url']=$base;$settings['session_id']='tenant-'.$tid.'-'.bin2hex(random_bytes(12));$token=trim((string)($cfg['ZYNKO_QR_BRIDGE_TOKEN']??''));if($token==='')throw new RuntimeException('El administrador debe configurar el servicio QR general.');}
     else{foreach(['bridge_url','session_id'] as $k)$settings[$k]=$previous[$k]??'';}
     if(!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',(string)($settings['session_id']??'')))throw new RuntimeException('Session ID inválido.');
     if($id)$token='';
   }
   $cipher=$token!==''?encryptSecret($token,'channel'):null;
   $ident=$type==='whatsapp'?$phone:($phone!==''?$phone:$account);if(in_array($type,['whatsapp','messenger','instagram','x'],true)&&$providerMode!=='qr_bridge'&&$ident!==''&&!preg_match('/^[0-9]{1,30}$/D',$ident))throw new RuntimeException('Identificador externo inválido.');
   if($id&&$providerMode!=='qr_bridge'&&ChannelSecurity::asset($old)!==''&&$ident!==ChannelSecurity::asset($old))throw new RuntimeException('Vincula un canal nuevo para cambiar el activo; el historial anterior se conserva.');
   // Serialize ownership checks across tenants. The named lock is released on connection close or finally.
   $lock=$pdo->query("SELECT GET_LOCK('zynko_channel_assets',10)");$assetLock=(int)$lock->fetchColumn()===1;if(!$assetLock)throw new RuntimeException('Otra vinculación está en proceso. Intenta nuevamente.');
   if($providerMode==='qr_bridge'){$st=$pdo->prepare("SELECT id FROM channels WHERE id<>? AND type='whatsapp' AND JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.session_id'))=? LIMIT 1");$st->execute([$id,$settings['session_id']]);if($st->fetchColumn())throw new RuntimeException('La sesión QR ya está asignada a otro canal.');}
   elseif(in_array($type,['whatsapp','messenger','instagram','x'],true)&&$ident!==''){$st=$pdo->prepare("SELECT id FROM channels WHERE id<>? AND type=? AND COALESCE(NULLIF(external_phone_id,''),external_account_id)=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.provider_mode')),'')<>'qr_bridge' LIMIT 1");$st->execute([$id,$type,$ident]);if($st->fetchColumn())throw new RuntimeException('El activo ya está vinculado a otro canal.');}
   if($type==='whatsapp'&&$providerMode!=='qr_bridge'){$waba=(string)($settings['business_id']??'');if($waba==='')$waba=$account;if($waba!==''){$st=$pdo->prepare("SELECT id FROM channels WHERE tenant_id<>? AND type='whatsapp' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.provider_mode')),'')<>'qr_bridge' AND (external_account_id=? OR JSON_UNQUOTE(JSON_EXTRACT(settings_json,'$.business_id'))=?) LIMIT 1");$st->execute([$tid,$waba,$waba]);if($st->fetchColumn())throw new RuntimeException('La cuenta de WhatsApp ya está asignada a otra empresa.');}}
   if($id){$changed=$token!==''||$account!==(string)($old['external_account_id']??'')||$phone!==(string)($old['external_phone_id']??'')||!empty($_POST['meta_app_secret'])||($settings['meta_app_id']??'')!==($previous['meta_app_id']??'')||($settings['business_id']??'')!==($previous['business_id']??'')||(!empty($_POST['verify_token'])&&$settings['verify_token']!==($previous['verify_token']??''));
     $sql='UPDATE channels SET name=?,external_account_id=?,external_phone_id=?,display_address=?,settings_json=?,status=?'.($cipher?',token_ciphertext=?,token_expires_at=NULL':'').' WHERE id=? AND tenant_id=?';
     $args=[$name,$account,$phone,$display,json_encode($settings,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$changed?'pending':$old['status']];if($cipher)$args[]=$cipher;$args[]=$id;$args[]=$tid;$pdo->prepare($sql)->execute($args);
   }else{$pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,external_account_id,external_phone_id,display_address,token_ciphertext,settings_json,status) VALUES(?,?,?,?,?,?,?,?,?, 'pending')")->execute([$tid,$createId?:uuid4(),$type,$name,$account,$phone,$display,$cipher,json_encode($settings,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);$id=(int)$pdo->lastInsertId();}
   $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}finally{if(!empty($assetLock))$pdo->query("SELECT RELEASE_LOCK('zynko_channel_assets')");}
   try{$ownerContact=zynkoTenantOwner($pdo,$tid);if(!empty($ownerContact['email'])){require_once $root.'/app/Services/NotificationService.php';$label=(string)($connector['catalog_name']??$name);$msg='Se '.($wasExisting?'actualizó':'registró').' la configuración de '.$label.' para '.$ownerContact['company'].'. La conexión permanecerá pendiente hasta completar y validar la autorización oficial del proveedor.';(new NotificationService($pdo,$root))->sendChannelLifecycle(mainTenantId(),(string)$ownerContact['email'],'Configuración de canal actualizada',$msg,['tenant_id'=>$tid,'channel_type'=>$type,'channel_id'=>$id]);}}catch(Throwable $mailError){}
   jsonOut(true,'Configuración del canal guardada.',['channel_id'=>(int)$id,'validation_required'=>!$wasExisting||$changed]);
  }
  if(in_array($action,['channel_qr_pair','channel_qr_unlink'],true)){
   $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);$channel=$q->fetch();if(!$channel||!zynkoPlanAllowsChannel($planCtx,'whatsapp'))throw new RuntimeException('Canal no autorizado.');$g=new ChannelProviderGateway($pdo,$root);
   if($action==='channel_qr_pair'){zynkoPlanReserveReconnect($pdo,$tid,$planCtx,$channel);$pair=$g->qrPair($channel,(string)($_POST['phone']??''));header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>'Código generado por WhatsApp.','data'=>$pair]);exit;}
   if((string)($_POST['confirm']??'')!=='1')throw new RuntimeException('Confirme la desvinculación.');if(!$g->qrUnlink($channel))throw new RuntimeException('El bridge no confirmó la desvinculación.');$pdo->prepare("UPDATE channels SET status='disconnected' WHERE tenant_id=? AND id=?")->execute([$tid,$id]);jsonOut(true,'Dispositivo desvinculado. Historial conservado.');
  }
  if($action==='channel_qr_start'){
   $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=? LIMIT 1');$q->execute([$id,$tid]);$channel=$q->fetch();if(!$channel)throw new RuntimeException('Canal no encontrado.');if(!zynkoPlanAllowsChannel($planCtx,(string)$channel['type']))throw new RuntimeException('Canal no incluido en el plan.');zynkoPlanReserveReconnect($pdo,$tid,$planCtx,$channel);$result=(new ChannelProviderGateway($pdo,$root))->qrStart($channel);if(!$result[0])throw new RuntimeException((string)$result[1]);$connected=!empty($result[2]['connected']);if($connected){if(!ChannelIdentity::claim($pdo,$channel,(string)($result[2]['phone']??'')))throw new RuntimeException('No se pudo verificar la titularidad del número de WhatsApp.');$pdo->prepare("UPDATE channels SET status='connected',last_event_at=NOW() WHERE id=? AND tenant_id=? AND status<>'disconnected'")->execute([$id,$tid]);if(($channel['status']??'')!=='connected'){try{zynkoNotifyAdministrativeAction('channel_connected_event','Conexión QR validada correctamente.');}catch(Throwable $e){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de canal conectado.');}}}header('Cache-Control: no-store');header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>(string)$result[1],'data'=>['connected'=>$connected,'qr'=>$result[2]['qr']??null]],JSON_UNESCAPED_UNICODE);exit;
  }
  if(in_array($action,['channel_validate','channel_templates_list','channel_template_create','channel_template_update','channel_template_delete','channel_qr_pair','channel_qr_unlink','channel_x_start','channel_metrics','channel_cloud_register','channel_disconnect'],true)){
   $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=? LIMIT 1');$q->execute([$id,$tid]);$channel=$q->fetch();if(!$channel)throw new RuntimeException('Canal no encontrado.');if(!zynkoPlanAllowsChannel($planCtx,(string)$channel['type']))throw new RuntimeException('Canal no incluido en el plan.');
   $gateway=new ChannelProviderGateway($pdo,$root);$settings=ChannelSecurity::settings($channel);
   if($channel['type']==='threads'){
     if(zynkoIsImpersonating())throw new RuntimeException('No autorizado.');
     $connector=new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root)));
     if($action==='channel_disconnect'){
       $connector->disconnect($tid,$id);jsonOut(true,'Cuenta desvinculada de ZYNKO. Credencial local eliminada.');
     }
     if($action!=='channel_validate')throw new RuntimeException('Esta operación no está disponible en Threads.');
     jsonOut(true,'Autorización de Threads e identidad verificadas.',$connector->validate($tid,$id));
   }
   if($action==='channel_templates_list')jsonOut(true,'Plantillas consultadas.',$gateway->templates($channel,(string)($_POST['after']??'')));
   if(in_array($action,['channel_template_create','channel_template_update','channel_template_delete'],true)){
     if($action==='channel_template_delete'){if((string)($_POST['confirm']??'')!=='1')throw new RuntimeException('Confirme la eliminación.');$gateway->deleteTemplate($channel,(string)($_POST['template_id']??''));jsonOut(true,'Meta confirmó la eliminación de la plantilla.');}
     $examples=array_values(array_filter(array_map('trim',preg_split('/\R/u',(string)($_POST['examples']??''))?:[]),fn($v)=>$v!==''));$buttons=json_decode((string)($_POST['buttons_json']??'[]'),true,32,JSON_THROW_ON_ERROR);if(!is_array($buttons))throw new RuntimeException('Botones inválidos.');$category=strtoupper((string)($_POST['category']??'UTILITY'));$body=trim((string)($_POST['body']??''));$header=trim((string)($_POST['header']??''));$footer=trim((string)($_POST['footer']??''));
     if($action==='channel_template_create')$result=$gateway->createTemplate($channel,trim((string)($_POST['template_name']??'')),trim((string)($_POST['language']??'es')),$category,$body,$examples,$header,$footer,$buttons);
     else $result=$gateway->updateTemplate($channel,(string)($_POST['template_id']??''),$category,$body,$examples,$header,$footer,$buttons);
     jsonOut(true,'Solicitud de plantilla enviada a Meta.',['template'=>$result]);
   }
   if($action==='channel_cloud_register'){if(empty($settings['embedded_signup'])||!in_array(strtolower((string)(envConfig(zynkoEnvFile($root))['META_EMBEDDED_SIGNUP_ENABLED']??'0')),['1','true','yes'],true))throw new RuntimeException('Registro reservado al flujo Cloud autorizado.');$result=$gateway->registerCloud($channel,(string)($_POST['pin']??''));if(empty($result['success']))throw new RuntimeException('Meta no confirmó el registro.');$settings['registration_confirmed']=true;$pdo->prepare('UPDATE channels SET settings_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($settings,JSON_UNESCAPED_SLASHES),$id,$tid]);jsonOut(true,'Registro confirmado por Meta. Valida el canal.');}
   if($action==='channel_disconnect'){$pdo->prepare("UPDATE channels SET status='disconnected' WHERE id=? AND tenant_id=?")->execute([$id,$tid]);jsonOut(true,'Canal desactivado localmente. Historial y credenciales conservados.');}
   if(($_POST['automatic']??'')==='1'&&ChannelSecurity::mode($channel)==='qr_bridge'){
     jsonOut(false,'Abre la vinculación por QR y confirma la sesión desde Dispositivos vinculados.',['next_action'=>'qr_pair']);
   }
   if($channel['type']==='whatsapp'&&ChannelSecurity::mode($channel)==='meta_coexistence'){
     if(zynkoIsImpersonating())throw new RuntimeException('No autorizado.');
     [$ok,$message,$diagnostic]=array_pad($gateway->validate($channel),3,[]);
     $lifecycle=$settings['coexistence_lifecycle']['event']??null;
     if(in_array($lifecycle,['PARTNER_REMOVED','ACCOUNT_OFFBOARDED','ACCOUNT_RECONNECTED'],true))$diagnostic['lifecycle_event']=$lifecycle;
     // Validation cannot reserve a slot, clear a lifecycle event, or resume a paused number.
     // Update a pending/warning channel only when its exact configuration is still current.
     $changed=false;
     if($ok&&empty($settings['phone_conflict'])&&!empty($settings['verified_phone'])&&in_array($channel['status'],['pending','warning'],true)){
       $confirm=$pdo->prepare("UPDATE channels SET status='connected' WHERE id=? AND tenant_id=? AND status=?
         AND external_account_id=? AND external_phone_id=? AND token_ciphertext <=> ? AND settings_json <=> ?
         AND EXISTS(SELECT 1 FROM channel_verified_phones WHERE phone=? AND channel_id=? AND tenant_id=?)");
       $confirm->execute([$id,$tid,$channel['status'],$channel['external_account_id'],$channel['external_phone_id'],
           $channel['token_ciphertext'],$channel['settings_json'],$settings['verified_phone'],$id,$tid]);
       $changed=$confirm->rowCount()===1;
     }
     $status=$pdo->prepare('SELECT status FROM channels WHERE id=? AND tenant_id=?');
     $status->execute([$id,$tid]);
     $state=$status->fetchColumn()?:null;
     $data=['coexistence_diagnostic'=>$diagnostic,'status'=>$state,'status_changed'=>$changed];
     if($ok&&$state==='disconnected')$message='Meta confirmó la autorización. El canal sigue desactivado localmente.';
     if(!$ok)$data['next_action']='review_coexistence_diagnostic';
     header('Cache-Control: no-store');
     jsonOut($ok,$message,$data);
   }
   zynkoPlanReserveReconnect($pdo,$tid,$planCtx,$channel);
   $result=$gateway->validate($channel);$ok=(bool)$result[0];
   if($ok&&$channel['type']==='telegram'){
     $env=envConfig(zynkoEnvFile($root));
     $url=rtrim((string)($env['APP_URL']??''),'/').'/provider-webhook.php?channel='.rawurlencode($channel['uuid']);
     $secret=decryptSecret($settings['telegram_webhook_secret']??null,'webhook');
     $webhook=$gateway->telegramWebhookInfo($channel);
     $current=(string)($webhook['url']??'');
     if($current!==''&&!hash_equals($current,$url)){
       jsonOut(false,'Telegram tiene otro webhook activo. Revísalo con el responsable del bot.',['authorization_verified'=>true]);
     }
     if($current===''||empty($secret)){
       if(($_POST['install_webhook']??'')!=='1'){
         jsonOut(false,'Bot autorizado. Falta configurar el webhook de ZYNKO.',['authorization_verified'=>true,'next_action'=>'telegram_webhook']);
       }
       if(!str_starts_with($url,'https://'))throw new RuntimeException('Configura la URL pública HTTPS de ZYNKO antes de instalar el webhook.');
       $secret=$secret?:bin2hex(random_bytes(32));
       if(!$gateway->configureTelegramWebhook($channel,$url,$secret))throw new RuntimeException('Telegram no confirmó el webhook.');
       $settings['telegram_webhook_secret']=encryptSecret($secret,'webhook');
       $pdo->prepare('UPDATE channels SET settings_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),$id,$tid]);
     }
   }
   if($ok&&!empty($settings['embedded_signup'])&&ChannelSecurity::mode($channel)==='meta_cloud'&&empty($settings['registration_confirmed'])){$ok=false;$result[1]='La cuenta está autorizada. Si es un número nuevo, completa Registrar número Cloud y valida nuevamente.';}
   if($ok&&$channel['type']==='whatsapp'){$display=(string)($result[2]['display_phone_number']??$result[2]['phone']??'');if($display!==''&&!ChannelIdentity::claim($pdo,$channel,$display)){$ok=false;$result[1]='El número ya está asociado a otro canal o no pudo confirmarse.';}}
   if($ok&&$channel['type']==='x'){$pdo->prepare("INSERT IGNORE INTO channel_oauth_accounts(channel_id,tenant_id,provider) VALUES(?,?,'x')")->execute([$id,$tid]);}
   $pdo->prepare("UPDATE channels SET status=? WHERE id=? AND tenant_id=? AND status<>'disconnected'")->execute([$ok?'connected':'warning',$id,$tid]);if(!$ok)jsonOut(false,(string)$result[1],['next_action'=>!empty($settings['embedded_signup'])&&ChannelSecurity::mode($channel)==='meta_cloud'&&empty($settings['registration_confirmed'])?'cloud_registration':'review_credentials']);if(($channel['status']??'')!=='connected'){try{zynkoNotifyAdministrativeAction('channel_connected_event','Conexión validada correctamente.');}catch(Throwable $e){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de canal conectado.');}}jsonOut(true,'Autorización e identidad verificadas. Confirma la mensajería con un intercambio real en Bandeja.',['authorization_verified'=>true,'messaging_verified'=>false]);
  }
  if($action==='automation_flow_save'){
   $name=mb_substr(trim((string)($_POST['name']??'')),0,160);$trigger=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['trigger_type']??'message_received')));$channel=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['channel_type']??'all')));$status=(string)($_POST['status']??'draft');$condition=mb_substr(trim((string)($_POST['condition_value']??'')),0,1000);$actionType=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['action_type']??'nivo_reply')));$actionValue=mb_substr(trim((string)($_POST['action_value']??'')),0,5000);
   if(mb_strlen($name)<3)throw new RuntimeException('Ingresa un nombre válido para la automatización.');if(!in_array($status,['draft','active'],true))$status='draft';if(!in_array($channel,['all','whatsapp','instagram','messenger','webchat','telegram'],true))throw new RuntimeException('Canal no permitido.');
   $definition=['trigger'=>['type'=>$trigger,'value'=>$trigger==='keyword'?$condition:null],'condition'=>['type'=>$condition!==''?'contains':'none','value'=>$condition],'action'=>['type'=>$actionType,'value'=>$actionValue],'trigger_label'=>ucwords(str_replace('_',' ',$trigger)),'condition_label'=>$condition!==''?$condition:'Sin condición','action_label'=>ucwords(str_replace('_',' ',$actionType))];
   $pdo->prepare('INSERT INTO automation_flows(tenant_id,uuid,name,trigger_type,channel_type,status,definition_json,created_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$tid,uuid4(),$name,$trigger,$channel,$status,json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(int)$_SESSION['user']['id']]);jsonOut(true,'Automatización guardada correctamente.');
  }
  if($action==='automation_flow_status'){$id=max(1,(int)($_POST['id']??0));$status=(string)($_POST['status']??'paused');if(!in_array($status,['active','paused'],true))throw new RuntimeException('Estado inválido.');$q=$pdo->prepare('UPDATE automation_flows SET status=? WHERE id=? AND tenant_id=?');$q->execute([$status,$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Automatización no encontrada.');jsonOut(true,$status==='active'?'Automatización activada.':'Automatización pausada.');}
  if($action==='automation_flow_delete'){$id=max(1,(int)($_POST['id']??0));$q=$pdo->prepare('DELETE FROM automation_flows WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Automatización no encontrada.');jsonOut(true,'Automatización eliminada.');}
  if($action==='social_rule_save'){
   $name=mb_substr(trim((string)($_POST['name']??'')),0,160);$channel=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['channel_type']??'instagram')));$type=preg_replace('/[^a-z0-9_-]/','',strtolower((string)($_POST['rule_type']??'comment_to_dm')));$keywords=mb_substr(trim((string)($_POST['keywords']??'')),0,1000);$response=mb_substr(trim((string)($_POST['response_text']??'')),0,5000);$active=isset($_POST['active'])?1:0;
   if(mb_strlen($name)<3||$response==='')throw new RuntimeException('Completa el nombre y el mensaje privado.');if($channel!=='instagram'||$type!=='comment_to_dm')throw new RuntimeException('Regla social no permitida.');
   $pdo->prepare('INSERT INTO social_automation_rules(tenant_id,channel_type,rule_type,name,keywords,response_text,active,settings_json,created_by) VALUES(?,?,?,?,?,?,?,JSON_OBJECT(),?)')->execute([$tid,$channel,$type,$name,$keywords,$response,$active,(int)$_SESSION['user']['id']]);jsonOut(true,'Regla Comment-to-DM guardada.');
  }
  if($action==='social_rule_status'){$id=max(1,(int)($_POST['id']??0));$active=!empty($_POST['active'])?1:0;$q=$pdo->prepare('UPDATE social_automation_rules SET active=? WHERE id=? AND tenant_id=?');$q->execute([$active,$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Regla no encontrada.');jsonOut(true,$active?'Regla activada.':'Regla pausada.');}
  if($action==='social_rule_delete'){$id=max(1,(int)($_POST['id']??0));$q=$pdo->prepare('DELETE FROM social_automation_rules WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Regla no encontrada.');jsonOut(true,'Regla eliminada.');}
  if($action==='campaign_save'){
   $name=mb_substr(trim((string)($_POST['name']??'')),0,160);$audience=(string)($_POST['audience_type']??'all_contacts');$template=mb_substr(trim((string)($_POST['template_name']??'')),0,160);$body=mb_substr(trim((string)($_POST['message_body']??'')),0,5000);$scheduled=trim((string)($_POST['scheduled_at']??''));if($name===''||$body==='')throw new RuntimeException('Completa nombre y mensaje.');if(!in_array($audience,['all_contacts','unassigned','recent_30d'],true))throw new RuntimeException('Audiencia inválida.');$scheduledSql=null;if($scheduled!==''){$ts=strtotime($scheduled);if($ts===false)throw new RuntimeException('Fecha de programación inválida.');$scheduledSql=date('Y-m-d H:i:s',$ts);} $status=$scheduledSql?'scheduled':'draft';
   $pdo->prepare("INSERT INTO outbound_campaigns(tenant_id,uuid,name,channel_type,audience_type,template_name,message_body,status,scheduled_at,created_by) VALUES(?,?,?,'whatsapp',?,?,?,?,?,?)")->execute([$tid,uuid4(),$name,$audience,$template?:null,$body,$status,$scheduledSql,(int)$_SESSION['user']['id']]);jsonOut(true,'Campaña guardada. Prepara la audiencia antes del despacho.');
  }
  if($action==='campaign_prepare'){
   $id=max(1,(int)($_POST['id']??0));$q=$pdo->prepare('SELECT * FROM outbound_campaigns WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);$campaign=$q->fetch();if(!$campaign)throw new RuntimeException('Campaña no encontrada.');$sql="SELECT c.id,c.phone,(SELECT ci.external_id FROM contact_identities ci JOIN channels ch ON ch.id=ci.channel_id AND ch.tenant_id=ci.tenant_id AND ch.type='whatsapp' WHERE ci.contact_id=c.id AND ci.tenant_id=c.tenant_id AND NULLIF(ci.external_id,'') IS NOT NULL ORDER BY ci.id LIMIT 1) external_id FROM contacts c WHERE c.tenant_id=?";$args=[$tid];if($campaign['audience_type']==='recent_30d')$sql.=" AND c.updated_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)";if($campaign['audience_type']==='unassigned')$sql.=" AND NOT EXISTS(SELECT 1 FROM conversations cv WHERE cv.tenant_id=c.tenant_id AND cv.contact_id=c.id AND cv.assigned_user_id IS NOT NULL AND cv.status IN('open','pending'))";$sql.=" HAVING NULLIF(phone,'') IS NOT NULL OR NULLIF(external_id,'') IS NOT NULL ORDER BY c.id";$q=$pdo->prepare($sql);$q->execute($args);$rows=$q->fetchAll();$pdo->beginTransaction();try{
    $check=$pdo->prepare('SELECT status FROM outbound_campaigns WHERE tenant_id=? AND id=? FOR UPDATE');$check->execute([$tid,$id]);
    if(!in_array($check->fetchColumn(),['draft','scheduled','paused'],true))throw new RuntimeException('La campaña ya inició el despacho.');
    $check=$pdo->prepare("SELECT 1 FROM campaign_recipients WHERE tenant_id=? AND campaign_id=? AND status NOT IN ('pending','queued') LIMIT 1");$check->execute([$tid,$id]);
    if($check->fetchColumn())throw new RuntimeException('La audiencia ya tiene intentos de envío. Cree otra campaña para un nuevo despacho.');
    $pdo->prepare('DELETE FROM campaign_recipients WHERE tenant_id=? AND campaign_id=?')->execute([$tid,$id]);$ins=$pdo->prepare("INSERT INTO campaign_recipients(tenant_id,campaign_id,contact_id,destination,status) VALUES(?,?,?,?,'pending')");foreach($rows as $r){$dest=trim((string)($r['external_id']?:$r['phone']));if($dest!=='')$ins->execute([$tid,$id,(int)$r['id'],$dest]);}$count=(int)$pdo->query('SELECT ROW_COUNT()')->fetchColumn();$cq=$pdo->prepare('SELECT COUNT(*) FROM campaign_recipients WHERE tenant_id=? AND campaign_id=?');$cq->execute([$tid,$id]);$count=(int)$cq->fetchColumn();$pdo->prepare('UPDATE outbound_campaigns SET total_recipients=?,queued_count=0,sent_count=0,delivered_count=0,failed_count=0 WHERE id=? AND tenant_id=?')->execute([$count,$id,$tid]);$pdo->commit();jsonOut(true,'Audiencia preparada: '.$count.' destinatario'.($count===1?'':'s').'.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  }
  if($action==='campaign_dispatch'){
   $id=max(1,(int)($_POST['id']??0));$result=CampaignDispatcher::dispatch($pdo,$root,$tid,$id,100);jsonOut(true,'Lote de campaña procesado: '.(int)$result['sent'].' enviados, '.(int)$result['failed'].' fallidos, '.(int)$result['uncertain'].' por verificar, '.(int)$result['remaining'].' pendientes.',$result);
  }
  if($action==='campaign_delete'){$id=max(1,(int)($_POST['id']??0));$pdo->beginTransaction();try{$pdo->prepare('DELETE FROM campaign_recipients WHERE tenant_id=? AND campaign_id=?')->execute([$tid,$id]);$q=$pdo->prepare("DELETE FROM outbound_campaigns WHERE id=? AND tenant_id=? AND status IN('draft','scheduled','paused','cancelled')");$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Solo puedes eliminar campañas que no estén ejecutándose o completadas.');$pdo->commit();jsonOut(true,'Campaña eliminada.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
  if($action==='ai_call_profile_save'){
   $name=mb_substr(trim((string)($_POST['name']??'')),0,160);$channelId=max(0,(int)($_POST['channel_id']??0));$voice=mb_substr(trim((string)($_POST['voice_name']??'')),0,120);$prompt=mb_substr(trim((string)($_POST['system_prompt']??'')),0,8000);$enabled=isset($_POST['enabled'])?1:0;$handoff=isset($_POST['handoff_enabled'])?1:0;if($name==='')throw new RuntimeException('Ingresa el nombre del perfil.');if($channelId){$q=$pdo->prepare("SELECT id FROM channels WHERE id=? AND tenant_id=? AND type='whatsapp'");$q->execute([$channelId,$tid]);if(!$q->fetchColumn())throw new RuntimeException('El canal WhatsApp no pertenece a esta empresa.');}
   $pdo->prepare("INSERT INTO whatsapp_ai_call_profiles(tenant_id,name,channel_id,enabled,provider,voice_name,system_prompt,handoff_enabled,settings_json,created_by) VALUES(?,?,?,?,'meta',?,?,?,JSON_OBJECT(),?)")->execute([$tid,$name,$channelId?:null,$enabled,$voice?:null,$prompt?:null,$handoff,(int)$_SESSION['user']['id']]);jsonOut(true,'Perfil de llamadas con NIVO guardado.');
  }
  if($action==='ai_call_profile_status'){$id=max(1,(int)($_POST['id']??0));$enabled=!empty($_POST['enabled'])?1:0;$q=$pdo->prepare('UPDATE whatsapp_ai_call_profiles SET enabled=? WHERE id=? AND tenant_id=?');$q->execute([$enabled,$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Perfil no encontrado.');jsonOut(true,$enabled?'Perfil activado.':'Perfil desactivado.');}
  if($action==='ai_call_profile_delete'){$id=max(1,(int)($_POST['id']??0));$q=$pdo->prepare('DELETE FROM whatsapp_ai_call_profiles WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Perfil no encontrado.');jsonOut(true,'Perfil eliminado.');}
  if($action==='user_create'){
   if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('Solo el propietario o un administrador puede crear usuarios.');
   $name=trim($_POST['name']??'');$email=strtolower(trim($_POST['email']??''));$role=$_POST['role']??'agent';if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Revisa el nombre y el correo.');if(!in_array($role,['agent','supervisor','admin'],true))throw new RuntimeException('Selecciona un rol válido.');
   $existing=$pdo->prepare('SELECT 1 FROM users WHERE email=? LIMIT 1');$existing->execute([$email]);if($existing->fetchColumn())throw new RuntimeException('Ese correo ya está registrado en ZYNKO.');
   $avatarFile=null;
   $pdo->beginTransaction();try{$pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);$pc=zynkoPlanContext($pdo,$tid,isPlatformOwner());zynkoPlanRequireModule($pc,'users');$max=zynkoPlanLimit($pc,'max_users');if($max!==null){$c=$pdo->prepare('SELECT COUNT(*) FROM tenant_users WHERE tenant_id=?');$c->execute([$tid]);if((int)$c->fetchColumn()>=$max)throw new RuntimeException('Tu plan alcanzó el máximo de usuarios permitido.');}
   $pdo->prepare("INSERT INTO users(uuid,name,email,password_hash,status) VALUES(?,?,?,?, 'active')")->execute([uuid4(),$name,$email,ZynkoPasswords::hash(bin2hex(random_bytes(32)))]);$uid=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO tenant_users(tenant_id,user_id,role_code,is_owner) VALUES(?,?,?,0)')->execute([$tid,$uid,$role]);
   if(!empty($_FILES['avatar']['tmp_name'])){$f=$_FILES['avatar'];if($f['size']>3*1024*1024)throw new RuntimeException('La imagen no puede superar 3 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)throw new RuntimeException('Usa JPG, PNG o WEBP.');$dir=__DIR__.'/uploads/avatars/'.$tid;if(!is_dir($dir))mkdir($dir,0775,true);$fn='u'.$uid.'_'.bin2hex(random_bytes(5)).'.'.$ext;$dest=$dir.'/'.$fn;if(!move_uploaded_file($f['tmp_name'],$dest))throw new RuntimeException('No se pudo guardar la foto.');$avatarFile=$dest;$url='uploads/avatars/'.$tid.'/'.$fn;$pdo->prepare('UPDATE users SET avatar_path=? WHERE id=?')->execute([$url,$uid]);}
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($avatarFile!==null&&is_file($avatarFile))unlink($avatarFile);throw $e;}
   $invite=zynkoInviteNewUser($uid,$tid,$email);
   jsonOut(true,$invite?'Usuario creado. El proveedor aceptó el enlace de acceso.':'Usuario creado. El enlace de acceso quedó pendiente. Puedes reenviarlo desde Acciones.');
  }
  if($action==='user_update'){
   $uid=(int)($_POST['user_id']??0);$name=trim($_POST['name']??'');$role=$_POST['role']??'agent';$status=$_POST['status']??'active';if(!$uid||$name==='')throw new RuntimeException('Usuario inválido.');if(!in_array($role,['agent','supervisor','admin','owner'],true))throw new RuntimeException('Rol inválido.');if(!in_array($status,['active','disabled'],true))throw new RuntimeException('Estado inválido.');
   $q=$pdo->prepare('SELECT tu.is_owner,tu.role_code,u.status,u.email,u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? AND tu.user_id=?');$q->execute([$tid,$uid]);$before=$q->fetch();if(!$before)throw new RuntimeException('El usuario no pertenece a tu empresa.');
   if((int)$before['is_owner']===1||$before['role_code']==='owner'){$role='owner';$status='active';}
   elseif($role==='owner'){jsonOut(false,'El rol Propietario no se asigna desde el directorio.');}
   $pdo->beginTransaction();$pdo->prepare('UPDATE users SET name=?,status=? WHERE id=?')->execute([$name,$status,$uid]);if($status!=='active')$pdo->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$uid]);$pdo->prepare('UPDATE tenant_users SET role_code=? WHERE tenant_id=? AND user_id=?')->execute([$role,$tid,$uid]);if($status!=='active'||$before['role_code']!==$role)$pdo->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$uid]);$pdo->commit();
   if($before['role_code']!==$role||$before['status']!==$status){try{require_once $root.'/app/Services/NotificationService.php';$company=(string)($_SESSION['user']['company']??'tu empresa');$msg='Hola '.$name.'. Tu acceso a '.$company.' en ZYNKO fue actualizado. Rol: '.ucfirst($role).'. Estado: '.($status==='active'?'Activo':'Deshabilitado').'. Si no reconoces este cambio, contacta al administrador de tu empresa.';(new NotificationService($pdo,$root))->sendUserLifecycle(mainTenantId(),(string)$before['email'],'Tu acceso a ZYNKO fue actualizado',$msg,['tenant_id'=>$tid,'user_id'=>$uid,'role'=>$role,'status'=>$status]);}catch(Throwable $mailError){}}
   jsonOut(true,'Usuario actualizado correctamente.');
  }
  if($action==='user_avatar'){$uid=(int)($_POST['user_id']??0);$q=$pdo->prepare('SELECT 1 FROM tenant_users WHERE tenant_id=? AND user_id=?');$q->execute([$tid,$uid]);if(!$q->fetchColumn())throw new RuntimeException('Usuario inválido.');if(empty($_FILES['avatar']['tmp_name']))throw new RuntimeException('Selecciona una fotografía.');$f=$_FILES['avatar'];if($f['size']>3*1024*1024)throw new RuntimeException('La imagen no puede superar 3 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)throw new RuntimeException('Usa JPG, PNG o WEBP.');$dir=__DIR__.'/uploads/avatars/'.$tid;if(!is_dir($dir))mkdir($dir,0775,true);$fn='u'.$uid.'_'.bin2hex(random_bytes(5)).'.'.$ext;if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$fn))throw new RuntimeException('No se pudo guardar la fotografía.');$pdo->prepare('UPDATE users SET avatar_path=? WHERE id=?')->execute(['uploads/avatars/'.$tid.'/'.$fn,$uid]);jsonOut(true,'Fotografía actualizada.');}
  if($action==='user_reset_password'){
   $uid=(int)($_POST['user_id']??0);
   $q=$pdo->prepare("SELECT u.id,u.email,tu.tenant_id FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND u.id=? AND u.status='active'");
   $q->execute([$tid,$uid]);$recipient=$q->fetch();
   if(!$recipient)throw new RuntimeException('Usuario no disponible para restablecimiento.');
   zynkoIssuePasswordReset($recipient);
   jsonOut(true,'El proveedor aceptó el enlace de restablecimiento para el usuario.');
  }
  if($action==='user_sessions_list'){$uid=(int)($_POST['user_id']??0);if(!$uid)throw new RuntimeException('Usuario inválido.');$q=$pdo->prepare('SELECT 1 FROM tenant_users WHERE tenant_id=? AND user_id=? LIMIT 1');$q->execute([$tid,$uid]);if(!$q->fetchColumn())throw new RuntimeException('El usuario no pertenece a tu empresa.');$q=$pdo->prepare("SELECT id,user_id,ip_address,user_agent,remember_me,created_at,expires_at FROM user_sessions WHERE user_id=? AND revoked_at IS NULL AND expires_at>NOW() ORDER BY created_at DESC");$q->execute([$uid]);jsonOut(true,'Sesiones activas cargadas.',['sessions'=>$q->fetchAll()]);}
  if($action==='user_revoke_sessions'){
   $uid=(int)($_POST['user_id']??0);$q=$pdo->prepare('SELECT tu.is_owner,u.email,u.name FROM tenant_users tu JOIN users u ON u.id=tu.user_id WHERE tu.tenant_id=? AND tu.user_id=?');$q->execute([$tid,$uid]);$urow=$q->fetch();if(!$urow)throw new RuntimeException('Usuario inválido.');
   $pdo->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$uid]);
   try{require_once $root.'/app/Services/NotificationService.php';$company=(string)($_SESSION['user']['company']??'tu empresa');$msg='Hola '.$urow['name'].'. Se cerraron todas tus sesiones activas de ZYNKO para '.$company.'. Si no reconoces esta acción, contacta inmediatamente al administrador de tu empresa.';(new NotificationService($pdo,$root))->sendUserLifecycle(mainTenantId(),(string)$urow['email'],'Tus sesiones de ZYNKO fueron cerradas',$msg,['tenant_id'=>$tid,'user_id'=>$uid,'action'=>'revoke_all_sessions']);}catch(Throwable $mailError){}
   jsonOut(true,'Sesiones del usuario cerradas. Consulte el historial de correo para confirmar la notificación.');
  }
  if($action==='dashboard_preferences_save'){$allowed=['kpis','activity','channels','attention','quick_actions','service_center'];$widgets=array_values(array_intersect($allowed,(array)($_POST['widgets']??[])));$allowedQuick=['inbox','webchat','nivo','channels','automations','health','knowledge','email','surveys','documentation'];$quick=array_values(array_intersect($allowedQuick,(array)($_POST['quick_actions']??[])));$pdo->prepare("INSERT INTO dashboard_preferences(user_id,widgets_json,quick_actions_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE widgets_json=VALUES(widgets_json),quick_actions_json=VALUES(quick_actions_json)")->execute([(int)$_SESSION['user']['id'],json_encode($widgets),json_encode($quick)]);jsonOut(true,'Dashboard personalizado y guardado en tu cuenta.');}
  if($action==='user_session_revoke'){
   $sid=(int)($_POST['session_id']??0);$uid=(int)($_POST['user_id']??0);$q=$pdo->prepare('SELECT s.id,s.ip_address,s.user_agent,u.email,u.name FROM user_sessions s JOIN tenant_users tu ON tu.user_id=s.user_id JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.user_id=? AND tu.tenant_id=? AND s.revoked_at IS NULL');$q->execute([$sid,$uid,$tid]);$sessionRow=$q->fetch();if(!$sessionRow)throw new RuntimeException('Sesión inválida o ya cerrada.');
   $pdo->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE id=?')->execute([$sid]);
   try{require_once $root.'/app/Services/NotificationService.php';$msg='Hola '.$sessionRow['name'].'. Se cerró una sesión de tu cuenta ZYNKO'.(!empty($sessionRow['ip_address'])?' asociada a la IP '.$sessionRow['ip_address']:'').'. Si no reconoces esta acción, contacta al administrador de tu empresa.';(new NotificationService($pdo,$root))->sendUserLifecycle(mainTenantId(),(string)$sessionRow['email'],'Una sesión de ZYNKO fue revocada',$msg,['tenant_id'=>$tid,'user_id'=>$uid,'session_id'=>$sid,'action'=>'revoke_session']);}catch(Throwable $mailError){}
   jsonOut(true,'Sesión cerrada correctamente. Consulte el historial de correo para confirmar la notificación.');
  }
  if(in_array($action,['functional_probe_save','functional_probe_revoke','functional_probe_test','administrative_maintenance_enable'],true)){
   if(!isMainOwnerOnly()||zynkoIsImpersonating()||$tid!==mainTenantId(false))throw new RuntimeException('No autorizado.');
   assertAuthCsrf();
   if($action==='administrative_maintenance_enable'){
    if(($_POST['confirm_maintenance']??'')!=='1')throw new RuntimeException('Confirma el mantenimiento del dominio.');
    require_once $root.'/app/Support/MaintenanceMode.php';
    ZynkoMaintenanceMode::setAdministrative($root,true);
    zynkoPlatformAudit($pdo,'maintenance.administrative.enable',$tid);
    jsonOut(true,'Mantenimiento administrativo activo.');
   }
   $service=(string)($_POST['probe']??'');
   if(!in_array($service,['api','webchat'],true))throw new RuntimeException('Sondeo no válido.');
   $manager=new ZynkoEnvManager($root);
   $probeEnv=$manager->values();
   $credentials=new ZynkoMonitorProbeCredentials($pdo,$probeEnv,$tid);
   $monitor=new ZynkoServiceMonitor($pdo,$root,$probeEnv,$tid);
   if($action==='functional_probe_revoke'){
    $pdo->beginTransaction();
    try{
     if($service==='api'){
      $key=(string)$credentials->effective('api')['ZYNKO_MONITOR_API_KEY'];
      if($key!==''){
       $q=$pdo->prepare("UPDATE api_keys SET revoked_at=NOW() WHERE tenant_id=? AND key_hash=? AND revoked_at IS NULL AND JSON_VALID(scopes_json) AND JSON_LENGTH(scopes_json)=1 AND JSON_CONTAINS(scopes_json, JSON_QUOTE('health:read'))");
       $q->execute([$tid,hash('sha256',$key)]);
      }
     }
     $credentials->save($service,null);
     $pdo->commit();
    }catch(Throwable $error){
     if($pdo->inTransaction())$pdo->rollBack();
     throw $error;
    }
    zynkoPlatformAudit($pdo,'monitor.probe.revoke',$tid,null,['probe'=>$service]);
    jsonOut(true,zynkoUiText('Credencial de monitoreo desvinculada.'));
   }
   if($action==='functional_probe_test'){
    $result=$monitor->checkConfiguredProbe($service);
    zynkoPlatformAudit($pdo,'monitor.probe.test',$tid,null,['probe'=>$service,'stage'=>$result['stage'],'http'=>$result['http_status']??0,'status'=>$result['status'],
        'elapsed_ms'=>$result['elapsed_ms']??null,'curl_errno'=>$result['curl_errno']??null]);
    jsonOut($result['status']==='up',$result['detail'],['stage'=>$result['stage'],'http'=>$result['http_status']??0,
        'elapsed_ms'=>$result['elapsed_ms']??null,'curl_errno'=>$result['curl_errno']??null]);
   }
   if($service==='api'){
    $secret=trim((string)($_POST['monitor_key']??''));
    if(!preg_match('/^zk_[a-f0-9]{10}\.[a-f0-9]{48}$/D',$secret))throw new RuntimeException('Introduce una clave API de salud válida.');
    $q=$pdo->prepare("SELECT k.scopes_json FROM api_keys k JOIN channels c ON c.id=k.channel_id AND c.tenant_id=k.tenant_id AND c.status='connected'
      WHERE k.tenant_id=? AND k.key_prefix=? AND k.key_hash=? AND k.revoked_at IS NULL AND k.expires_at>NOW()");
    $q->execute([$tid,explode('.',$secret,2)[0],hash('sha256',$secret)]);
    if(json_decode((string)$q->fetchColumn(),true)!==['health:read'])throw new RuntimeException('Selecciona una clave vigente de esta empresa con canal conectado y solo health:read.');
    $result=$monitor->checkIntegrationApi($secret);
    if($result['status']!=='up')throw new RuntimeException($result['detail']);
    $credentials->save('api',['ZYNKO_MONITOR_API_KEY'=>$secret]);
   }else{
    $q=$pdo->prepare('SELECT i.installation_key,i.domain FROM webchat_installations i JOIN webchat_widgets w ON w.id=i.widget_id AND w.tenant_id=i.tenant_id WHERE i.id=? AND i.tenant_id=? AND i.enabled=1 AND w.enabled=1');
    $q->execute([(int)($_POST['installation_id']??0),$tid]);
    $site=$q->fetch(PDO::FETCH_ASSOC);
    if(!$site||!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tid,false),'webchat'))throw new RuntimeException('Selecciona un sitio habilitado de esta empresa.');
    $credentials->save('webchat',[
     'ZYNKO_MONITOR_WEBCHAT_TOKEN'=>bin2hex(random_bytes(32)),
     'ZYNKO_MONITOR_WEBCHAT_KEY'=>(string)$site['installation_key'],
     'ZYNKO_MONITOR_WEBCHAT_ORIGIN'=>'https://'.strtolower(trim((string)$site['domain'])),
    ]);
   }
   zynkoPlatformAudit($pdo,'monitor.probe.save',$tid,null,['probe'=>$service]);
   jsonOut(true,'Configuración de la sonda guardada.');
  }
  if($action==='service_monitor_save'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede configurar el monitoreo operativo.');
   $email=trim((string)($_POST['monitor_email']??''));if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Ingresa un correo válido para las alertas o déjalo vacío para usar el correo del administrador principal.');
   $values=['monitor_enabled'=>isset($_POST['monitor_enabled'])?'1':'0','monitor_email'=>$email,'monitor_auto_recover_ws'=>isset($_POST['monitor_auto_recover_ws'])?'1':'0','monitor_notify_recovery'=>isset($_POST['monitor_notify_recovery'])?'1':'0'];
   $st=$pdo->prepare('INSERT INTO system_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');foreach($values as $k=>$v)$st->execute([$k,$v,(int)$_SESSION['user']['id']]);
   jsonOut(true,'Monitoreo operativo actualizado correctamente.');
  }
  if($action==='service_monitor_run'){
   if(!isPlatformOwner())throw new RuntimeException('Solo el administrador principal puede ejecutar el monitoreo operativo.');
   $monitor=new ZynkoServiceMonitor($pdo,$root,envConfig(zynkoEnvFile($root)),mainTenantId());
   $result=$monitor->run(true,true);
   if($result['skipped'])jsonOut(false,zynkoUiText('Ya hay una revisión operativa en curso.'));
   $message=$result['alerts']===false?'Revisión operativa completada. No se pudo enviar la alerta.':'Revisión operativa completada.';
   jsonOut($result['alerts']!==false,zynkoUiText($message),['counts'=>$result['counts'],'changes'=>$result['changes'],'checked_at'=>$result['checked_at']]);
  }
  if($action==='settings_save'){$name=trim($_POST['company_name']??'');$theme=(string)($_POST['theme']??'system');if(!in_array($theme,['system','light','dark'],true))$theme='system';$contextHelp=isset($_POST['context_help'])?1:0;if($name==='')throw new RuntimeException('El nombre de empresa es obligatorio.');$locale=($_POST['locale']??'es')==='en'?'en':'es';$tz=trim($_POST['timezone']??'America/Tegucigalpa');$title=trim($_POST['tab_title']??'ZYNKO')?:'ZYNKO';$pdo->prepare('UPDATE tenants SET name=?,locale=?,timezone=? WHERE id=?')->execute([$name,$locale,$tz,$tid]);$q=$pdo->prepare('SELECT logo_path,logo_dark_path,favicon_path,login_image_path FROM branding_settings WHERE tenant_id=?');$q->execute([$tid]);$brand=$q->fetch()?:[];$map=['logo'=>'logo_path','logo_dark'=>'logo_dark_path','favicon'=>'favicon_path','login_image'=>'login_image_path'];$dir=__DIR__.'/uploads/branding/'.$tid;if(!is_dir($dir))mkdir($dir,0775,true);foreach($map as $field=>$col){if(empty($_FILES[$field]['tmp_name']))continue;$f=$_FILES[$field];if($f['size']>5*1024*1024)throw new RuntimeException('Cada imagen debe pesar máximo 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/svg+xml'=>'svg','image/x-icon'=>'ico','image/vnd.microsoft.icon'=>'ico'][$mime]??null;if(!$ext)throw new RuntimeException('Formato de imagen no permitido.');$fn=$field.'_'.bin2hex(random_bytes(5)).'.'.$ext;if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$fn))throw new RuntimeException('No se pudo guardar un archivo de marca.');$brand[$col]='uploads/branding/'.$tid.'/'.$fn;}$pdo->prepare('INSERT INTO branding_settings(tenant_id,app_title,logo_path,logo_dark_path,favicon_path,login_image_path) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE app_title=VALUES(app_title),logo_path=VALUES(logo_path),logo_dark_path=VALUES(logo_dark_path),favicon_path=VALUES(favicon_path),login_image_path=VALUES(login_image_path)')->execute([$tid,$title,$brand['logo_path']??null,$brand['logo_dark_path']??null,$brand['favicon_path']??null,$brand['login_image_path']??null]);$pdo->prepare("INSERT INTO user_preferences(user_id,theme,context_help) VALUES(?,?,?) ON DUPLICATE KEY UPDATE theme=VALUES(theme),context_help=VALUES(context_help)")->execute([(int)$_SESSION['user']['id'],$theme,$contextHelp]);$_SESSION['user']['company']=$name;$pdo->prepare('UPDATE users SET locale=? WHERE id=?')->execute([$locale,(int)$_SESSION['user']['id']]);$_SESSION['user']['locale']=$locale;$_SESSION['lang']=$locale;zynkoSaveVisitorLanguage($locale);jsonOut(true,'Configuración, marca y preferencias guardadas correctamente.',['theme'=>$theme,'context_help'=>$contextHelp]);}
  $normalizeWebchatDomain=static function(string $domain):string{$domain=strtolower(trim($domain));$domain=preg_replace('#^https?://#','',$domain);$domain=preg_replace('#/.*$#','',$domain);return $domain;};
  require_once $root.'/app/Support/WebchatSite.php';
  $webchatDomainKey=WebchatSite::domainKey(...);
  $officialWebchatHost=zynkoCanonicalWebchatHost();$isOfficialWebchatInstallation=static function(array $row,int $tenantId) use ($webchatDomainKey,$officialWebchatHost):bool{return $tenantId===mainTenantId()&&empty($row['created_by'])&&$officialWebchatHost!==''&&$webchatDomainKey((string)($row['domain']??''))===$officialWebchatHost;};

  if($action==='webchat_preview_save'){
   if(!in_array($_SESSION['user']['role']??'', ['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('Solo un Owner o administrador puede actualizar la captura del preview.');
   $q=$pdo->prepare('SELECT id,experience_json FROM webchat_widgets WHERE tenant_id=? ORDER BY id LIMIT 1');$q->execute([$tid]);$widget=$q->fetch();if(!$widget)throw new RuntimeException('Primero guarda la configuración base de NIVO Web Chat.');
   if(empty($_FILES['preview_image']['tmp_name']))throw new RuntimeException('Selecciona una imagen para actualizar el preview del admin.');
   $f=$_FILES['preview_image'];if(($f['size']??0)>12*1024*1024)throw new RuntimeException('La captura del preview admite hasta 12 MB.');
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext)throw new RuntimeException('Formato no permitido. Usa JPG, PNG o WEBP.');
   $experience=json_decode((string)($widget['experience_json']??'{}'),true)?:[];$old=trim((string)($experience['admin_preview_image']??''));
   $dir=__DIR__.'/uploads/webchat-preview/'.$tid;if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('No se pudo preparar la carpeta del preview.');
   $name='admin-preview-'.bin2hex(random_bytes(6)).'.'.$ext;if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))throw new RuntimeException('No se pudo guardar la captura del preview.');
   if($old!==''){ $oldDisk=__DIR__.'/'.ltrim($old,'/'); if(is_file($oldDisk))@unlink($oldDisk); }
   $experience['admin_preview_image']='uploads/webchat-preview/'.$tid.'/'.$name;
   $pdo->prepare('UPDATE webchat_widgets SET experience_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($experience,JSON_UNESCAPED_UNICODE),(int)$widget['id'],$tid]);
   jsonOut(true,'La captura del preview del admin se guardó correctamente.');
  }
  if($action==='webchat_preview_reset'){
   if(!in_array($_SESSION['user']['role']??'', ['owner','admin'],true)&&!isPlatformOwner())throw new RuntimeException('Solo un Owner o administrador puede restaurar el preview.');
   $q=$pdo->prepare('SELECT id,experience_json FROM webchat_widgets WHERE tenant_id=? ORDER BY id LIMIT 1');$q->execute([$tid]);$widget=$q->fetch();if(!$widget)throw new RuntimeException('Widget no encontrado.');
   $experience=json_decode((string)($widget['experience_json']??'{}'),true)?:[];$old=trim((string)($experience['admin_preview_image']??''));
   if($old!==''){ $oldDisk=__DIR__.'/'.ltrim($old,'/'); if(is_file($oldDisk))@unlink($oldDisk); }
   unset($experience['admin_preview_image']);unset($experience['admin_preview_mode']);
   $pdo->prepare('UPDATE webchat_widgets SET experience_json=? WHERE id=? AND tenant_id=?')->execute([json_encode($experience,JSON_UNESCAPED_UNICODE),(int)$widget['id'],$tid]);
   jsonOut(true,'La vista previa del admin volvió al modo generado.');
  }
  if($action==='webchat_widget_save'){
   $id=(int)($_POST['widget_id']??0);$name=trim($_POST['name']??'NIVO Web Chat');$position=$_POST['position']??'bottom-right';if(!in_array($position,['bottom-right','bottom-left','top-right','top-left'],true))$position='bottom-right';$displayMode=$_POST['display_mode']??'launcher';if(!in_array($displayMode,['launcher','open'],true))$displayMode='launcher';$color=trim($_POST['accent_color']??'#0F766E');if(!preg_match('/^#[0-9A-Fa-f]{6}$/',$color))$color='#0F766E';$multi=isset($_POST['allow_multiple_domains'])?1:0;$siteLimit=zynkoPlanLimit($planCtx,'max_webchat_sites');if($siteLimit===1)$multi=0;$enabled=isset($_POST['enabled'])?1:0;$sound=isset($_POST['sound_enabled'])?1:0;$privacy=isset($_POST['privacy_enabled'])?1:0;$required=isset($_POST['profile_required'])?1:0;$launcher=str_replace(["\r\n","\r"],"\n",trim(strip_tags((string)($_POST['launcher_label']??''))));$launcher=preg_replace('/[ \t]+/u',' ',$launcher);$launcher=preg_replace('/ *\n */u',"\n",$launcher);$launcher=preg_replace('/\n{3,}/u',"\n\n",$launcher);$launcherLines=explode("\n",$launcher);if(count($launcherLines)>2)$launcher=implode("\n",array_slice($launcherLines,0,2));$visibleLauncher=preg_replace('/(\*\*|__)/u','',$launcher);if(mb_strlen($visibleLauncher)>120)throw new RuntimeException('El texto junto al botón admite hasta 120 caracteres visibles.');$launcher=mb_substr($launcher,0,240);if(substr_count($launcher,'**')%2!==0)throw new RuntimeException('El formato de negrita del texto junto al botón está incompleto.');if(substr_count($launcher,'__')%2!==0)throw new RuntimeException('El formato de cursiva del texto junto al botón está incompleto.');if($launcher===''||mb_strtolower(trim(preg_replace('/(\*\*|__)/u','',$launcher)))==='¿necesitas ayuda?')$launcher='**NIVO Web Chat** · ¿Necesitas ayuda?';$privacyText=mb_substr(trim($_POST['privacy_text']??''),0,240);$privacyUrl=trim($_POST['privacy_url']??'');if($privacyUrl!==''&&!filter_var($privacyUrl,FILTER_VALIDATE_URL))throw new RuntimeException('La URL de privacidad no es válida.');
   $quick=array_values(array_filter(array_map('trim',preg_split('/\r?\n/',(string)($_POST['quick_replies']??'')))));
   $quick=array_slice(array_map(fn($x)=>mb_substr($x,0,80),$quick),0,8);
   $experience=[
    'auto_open_delay'=>max(0,min(30,(int)($_POST['auto_open_delay']??0))),
    'typing_indicator'=>isset($_POST['typing_indicator']),
    'typing_delay_ms'=>max(0,min(2500,(int)($_POST['typing_delay_ms']??450))),
    'show_timestamps'=>isset($_POST['show_timestamps']),
    'quick_replies_enabled'=>isset($_POST['quick_replies_enabled']),
    'quick_replies'=>$quick,
    'remember_open_state'=>isset($_POST['remember_open_state']),
    'max_message_length'=>max(120,min(3000,(int)($_POST['max_message_length']??1000))),
    'rate_limit_per_minute'=>max(2,min(30,(int)($_POST['rate_limit_per_minute']??12))),
    'antispam_ip_per_minute'=>max(10,min(120,(int)($_POST['antispam_ip_per_minute']??30))),
    'antispam_review_score'=>max(20,min(65,(int)($_POST['antispam_review_score']??40))),
    'antispam_block_score'=>max(60,min(100,(int)($_POST['antispam_block_score']??70))),
    'prevent_double_submit'=>isset($_POST['prevent_double_submit']),
    'show_branding'=>isset($_POST['show_branding']),
    'close_on_escape'=>isset($_POST['close_on_escape']),
    'hide_on_mobile'=>isset($_POST['hide_on_mobile']),
    'proactive_once'=>isset($_POST['proactive_once']),
    'page_title_alert'=>isset($_POST['page_title_alert']),
    'show_online_status'=>isset($_POST['show_online_status']),
    'launcher_animation'=>isset($_POST['launcher_animation']),
    'session_timeout_minutes'=>max(15,min(10080,(int)($_POST['session_timeout_minutes']??1440))),
    'initial_greeting_typing_ms'=>max(350,min(5000,(int)($_POST['initial_greeting_typing_ms']??1200))),
    'inactivity_nudge_minutes'=>max(1,min(120,(int)($_POST['inactivity_nudge_minutes']??5))),
    'inactivity_close_minutes'=>max(2,min(1440,(int)($_POST['inactivity_close_minutes']??15))),
    'inactivity_message'=>mb_substr(trim((string)($_POST['inactivity_message']??'¿Sigues por aquí? Si necesitas algo más, estoy pendiente para ayudarte.')),0,500),
    'inactivity_close_message'=>mb_substr(trim((string)($_POST['inactivity_close_message']??'Cerré esta sesión por inactividad. Cuando quieras, escribe y comenzamos una nueva conversación.')),0,500),
    'smart_greeting'=>isset($_POST['smart_greeting']),
    'persist_profile'=>isset($_POST['persist_profile']),
    'show_profile_chip'=>isset($_POST['show_profile_chip']),
    'contextual_branding'=>isset($_POST['contextual_branding']),
    'platform_brand_name'=>mb_substr(trim((string)($_POST['platform_brand_name']??'ES MULTISERVICIOS')),0,120),
    'poll_interval_seconds'=>max(3,min(60,(int)($_POST['poll_interval_seconds']??5))),
    'reconnect_seconds'=>max(1,min(30,(int)($_POST['reconnect_seconds']??3))),
    'allowed_paths'=>mb_substr(trim((string)($_POST['allowed_paths']??'')),0,1200),
    'blocked_paths'=>mb_substr(trim((string)($_POST['blocked_paths']??'')),0,1200),
    'unread_counter'=>isset($_POST['unread_counter']),
    'draft_persistence'=>isset($_POST['draft_persistence']),
    'reconnect_notice'=>isset($_POST['reconnect_notice']),
    'delivery_status'=>isset($_POST['delivery_status']),
    'human_handoff_notice'=>isset($_POST['human_handoff_notice']),
    'accessibility_announcements'=>isset($_POST['accessibility_announcements']),
    'sound_human_reply'=>isset($_POST['sound_human_reply']),
    'auto_scroll_messages'=>isset($_POST['auto_scroll_messages']),
    'offline_send_guard'=>isset($_POST['offline_send_guard']),
    'survey_enabled'=>isset($_POST['survey_enabled']),
    'retry_failed_message'=>isset($_POST['retry_failed_message'])
   ];
   if($id){try{$ep=$pdo->prepare('SELECT experience_json FROM webchat_widgets WHERE id=? AND tenant_id=? LIMIT 1');$ep->execute([$id,$tid]);$previousExperience=json_decode((string)($ep->fetchColumn()?:'{}'),true)?:[];if(!empty($previousExperience['admin_preview_image']))$experience['admin_preview_image']=$previousExperience['admin_preview_image'];}catch(Throwable $ignorePreview){}}
   $channel=$pdo->prepare("SELECT id FROM channels WHERE tenant_id=? AND type='webchat' ORDER BY id LIMIT 1");$channel->execute([$tid]);$channelId=(int)$channel->fetchColumn();if(!$channelId){$pdo->prepare("INSERT INTO channels(tenant_id,uuid,type,name,display_address,status,settings_json) VALUES(?,?, 'webchat',?,'NIVO Web Chat','connected','{}')")->execute([$tid,uuid4(),$name]);$channelId=(int)$pdo->lastInsertId();}
   $vals=[$channelId,$name,$enabled,$position,$displayMode,max(0,min(200,(int)($_POST['offset_x']??24))),max(0,min(200,(int)($_POST['offset_y']??24))),$color,$launcher,$sound,trim($_POST['welcome_title']??'¡Hola! Soy NIVO'),trim($_POST['assistant_subtitle']??''),trim($_POST['welcome_message']??'¿En qué puedo ayudarte hoy?'),isset($_POST['ask_name'])?1:0,isset($_POST['ask_email'])?1:0,$required,$privacy,$privacyText,$privacyUrl,$multi,json_encode($experience,JSON_UNESCAPED_UNICODE)];
   if($id){$sql="UPDATE webchat_widgets SET channel_id=?,name=?,enabled=?,position=?,display_mode=?,offset_x=?,offset_y=?,accent_color=?,launcher_label=?,sound_enabled=?,welcome_title=?,assistant_subtitle=?,welcome_message=?,ask_name=?,ask_email=?,profile_required=?,privacy_enabled=?,privacy_text=?,privacy_url=?,allow_multiple_domains=?,experience_json=? WHERE id=? AND tenant_id=?";$pdo->prepare($sql)->execute([...$vals,$id,$tid]);}
   else{$key=bin2hex(random_bytes(20));$sql="INSERT INTO webchat_widgets(channel_id,name,enabled,position,display_mode,offset_x,offset_y,accent_color,launcher_label,sound_enabled,welcome_title,assistant_subtitle,welcome_message,ask_name,ask_email,profile_required,privacy_enabled,privacy_text,privacy_url,allow_multiple_domains,experience_json,public_key,tenant_id,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";$pdo->prepare($sql)->execute([...$vals,$key,$tid,(int)$_SESSION['user']['id']]);$id=(int)$pdo->lastInsertId();}
   $verification=$pdo->prepare("SELECT w.enabled, EXISTS (
       SELECT 1 FROM webchat_installations i WHERE i.tenant_id=w.tenant_id AND i.widget_id=w.id
       AND i.enabled=1 AND i.installation_key<>'' AND i.domain<>''
   ) AS authorized_site FROM webchat_widgets w JOIN channels c ON c.id=w.channel_id AND c.tenant_id=w.tenant_id
      WHERE w.id=? AND w.tenant_id=? AND c.type='webchat'");
   $verification->execute([$id,$tid]);$state=$verification->fetch();
   $ready=!empty($state['enabled'])&&!empty($state['authorized_site']);
   $detail=$ready?'Configuración local verificada. Prueba el widget desde el sitio autorizado.':
       (empty($state['enabled'])?'Widget guardado y deshabilitado.':'Widget guardado. Autoriza un sitio antes de probar la conectividad.');
   jsonOut(true,$detail,['widget_id'=>$id,'configuration_verified'=>(bool)$state,'authorized_site'=>$ready,'messaging_verified'=>false]);
  }
  if($action==='webchat_installation_add'){
   $application=WebchatSite::application($_POST['application_code']??'web');
   $wid=(int)($_POST['widget_id']??0);$domain=$normalizeWebchatDomain((string)($_POST['domain']??''));if($domain===''||!preg_match('/^[a-z0-9.-]+(?::\d+)?$/',$domain))throw new RuntimeException('Ingresa un dominio válido.');
   $domain=$webchatDomainKey($domain);
   $pdo->beginTransaction();
   $pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);
   $q=$pdo->prepare('SELECT allow_multiple_domains FROM webchat_widgets WHERE id=? AND tenant_id=?');$q->execute([$wid,$tid]);$multi=$q->fetchColumn();if($multi===false)throw new RuntimeException('Widget no encontrado.');
   $all=$pdo->prepare('SELECT * FROM webchat_installations WHERE tenant_id=? ORDER BY id');$all->execute([$tid]);$existing=null;$activeForPlan=$activeForWidget=0;
   foreach($all->fetchAll() as $site){
    $belongs=(int)$site['widget_id']===$wid;
    if(!empty($site['enabled'])&&!$isOfficialWebchatInstallation($site,$tid)){$activeForPlan++;if($belongs)$activeForWidget++;}
    if($belongs&&$site['application_code']===$application&&$webchatDomainKey((string)$site['domain'])===$domain)$existing=$site;
   }
   $siteLimit=zynkoPlanLimit($planCtx,'max_webchat_sites');
   if(empty($existing['enabled'])&&!isPlatformOwner()&&$siteLimit!==null&&$activeForPlan>=$siteLimit)throw new RuntimeException('Tu plan alcanzó el máximo de sitios web autorizados.');
   if(empty($existing['enabled'])&&!isPlatformOwner()&&!(int)$multi&&$activeForWidget>0)throw new RuntimeException('Este widget está configurado para un solo sitio.');
   if($existing){
    if($isOfficialWebchatInstallation($existing,$tid)){$pdo->commit();jsonOut(true,'El sitio principal de ZYNKO ya está registrado y se administra automáticamente.',['installation_id'=>(int)$existing['id']]);}
    $pdo->prepare('UPDATE webchat_installations SET label=?,enabled=1 WHERE id=? AND tenant_id=?')->execute([mb_substr(trim((string)($_POST['label']??'')),0,120),(int)$existing['id'],$tid]);
    $pdo->commit();jsonOut(true,'Ese sitio ya estaba registrado. Se conserva su código único.',['installation_id'=>(int)$existing['id']]);
   }
   $siteKey=bin2hex(random_bytes(20));$pdo->prepare('INSERT INTO webchat_installations(tenant_id,widget_id,installation_key,domain,application_code,label,enabled,created_by) VALUES(?,?,?,?,?,?,1,?)')->execute([$tid,$wid,$siteKey,$domain,$application,mb_substr(trim((string)($_POST['label']??'')),0,120),(int)$_SESSION['user']['id']]);
   $registered=(int)$pdo->lastInsertId();$pdo->commit();
   jsonOut(true,'Sitio autorizado. Su código único ya está disponible en la tarjeta.',['installation_id'=>$registered]);
  }
  if($action==='webchat_installation_update'){
   require_once __DIR__.'/../app/Support/WebchatSurvey.php';
   $submitted=$_POST['survey_questions']??null;
   $questions=WebchatSurvey::questions($submitted);
   if ($submitted!==null && !$questions) {
    foreach ((array)$submitted as $question) {
     if (!is_string($question) || trim($question)!=='') throw new RuntimeException('Completa las tres preguntas o déjalas todas vacías.');
    }
   }
   $encoded=$questions===null?null:json_encode($questions,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   $iid=(int)($_POST['installation_id']??0);$label=mb_substr(trim((string)($_POST['label']??'')),0,120);$domain=$normalizeWebchatDomain((string)($_POST['domain']??''));if($domain===''||!preg_match('/^[a-z0-9.-]+(?::\d+)?$/',$domain))throw new RuntimeException('Ingresa un dominio válido.');
   $q=$pdo->prepare('SELECT * FROM webchat_installations WHERE id=? AND tenant_id=?');$q->execute([$iid,$tid]);$row=$q->fetch();if(!$row)throw new RuntimeException('Sitio autorizado no encontrado.');$official=$isOfficialWebchatInstallation($row,$tid);
   if($official){$label=$label!==''?$label:'Sitio principal ZYNKO';$domain=(string)$row['domain'];}
   $profile=$_POST['site_profile']??null;
   if($profile!==null&&!is_array($profile))throw new DomainException('El perfil del sitio no es válido.');
   $config=$row['profile_json'];
   if($profile!==null){
    $publish=zynkoPlanAllowsModule($planCtx,'chatbot');
    if(!$publish&&(isset($profile['solution_id'])||isset($profile['source_ids'])))throw new DomainException('El plan actual no permite publicar conocimiento de NIVO.');
    $settings=WebchatSite::validate($pdo,$tid,$domain,$profile);
    if(!$publish)$settings=array_replace($settings,array_intersect_key(WebchatSite::decode($config),['solution_id'=>true,'source_ids'=>true]));
    $config=json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   }
   $changed=$webchatDomainKey((string)$row['domain'])!==$webchatDomainKey($domain);
   if($changed&&$profile===null&&!empty(WebchatSite::decode($config)['logo_url']))throw new DomainException('Revise el logotipo antes de cambiar el dominio.');
   $all=$pdo->prepare('SELECT id,domain FROM webchat_installations WHERE tenant_id=? AND widget_id=? AND application_code=? AND id<>?');
   $all->execute([$tid,(int)$row['widget_id'],$row['application_code'],$iid]);
   foreach($all->fetchAll() as $candidate){if($webchatDomainKey((string)$candidate['domain'])===$webchatDomainKey($domain))throw new RuntimeException('Ese dominio ya está registrado para esta aplicación.');}
   $pdo->prepare('UPDATE webchat_installations SET domain=?,label=?,survey_questions=IF(?,?,survey_questions),profile_json=?,
       installation_key=?,first_seen_at=IF(?,NULL,first_seen_at),last_seen_at=IF(?,NULL,last_seen_at)
       WHERE id=? AND tenant_id=?')->execute([$domain,$label,(int)($submitted!==null),$encoded,$config,
       $changed?bin2hex(random_bytes(20)):$row['installation_key'],(int)$changed,(int)$changed,$iid,$tid]);
   jsonOut(true,$changed?'Dominio actualizado. Copie el código nuevo.':'Sitio autorizado actualizado.');
  }
  if($action==='webchat_installation_toggle'){
   $pdo->beginTransaction();
   $pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);
   $iid=(int)($_POST['installation_id']??0);$q=$pdo->prepare('SELECT * FROM webchat_installations WHERE id=? AND tenant_id=?');$q->execute([$iid,$tid]);$row=$q->fetch();if(!$row)throw new RuntimeException('Instalación no encontrada.');if($isOfficialWebchatInstallation($row,$tid))throw new RuntimeException('El sitio principal de ZYNKO permanece activo automáticamente.');
   if(!(int)$row['enabled']){$siteLimit=zynkoPlanLimit($planCtx,'max_webchat_sites');if($siteLimit!==null){$countSql='SELECT COUNT(*) FROM webchat_installations WHERE tenant_id=? AND enabled=1'.($tid===mainTenantId()?' AND created_by IS NOT NULL':'');$qc=$pdo->prepare($countSql);$qc->execute([$tid]);if((int)$qc->fetchColumn()>=$siteLimit)throw new RuntimeException('Tu plan alcanzó el máximo de sitios web autorizados.');}}
   $pdo->prepare('UPDATE webchat_installations SET enabled=IF(enabled=1,0,1) WHERE id=? AND tenant_id=?')->execute([$iid,$tid]);$pdo->commit();jsonOut(true,'Estado de instalación actualizado.');
  }
  if($action==='webchat_installation_delete'){
   $iid=(int)($_POST['installation_id']??0);$q=$pdo->prepare('SELECT * FROM webchat_installations WHERE id=? AND tenant_id=?');$q->execute([$iid,$tid]);$row=$q->fetch();if(!$row)throw new RuntimeException('Instalación no encontrada.');if($isOfficialWebchatInstallation($row,$tid))throw new RuntimeException('El sitio principal de ZYNKO es una instalación automática y no puede eliminarse.');
   $pdo->prepare('DELETE FROM webchat_installations WHERE id=? AND tenant_id=?')->execute([$iid,$tid]);jsonOut(true,'Sitio desautorizado. El widget dejará de funcionar allí.');
  }
  if(in_array($action,['media_policy','inbox_media_ai'],true)){
   assertAuthCsrf();
   zynkoPlanRequireModule($planCtx,'chatbot');
   if(zynkoIsImpersonating()){http_response_code(403);jsonOut(false,'No autorizado.');}
   $mediaService=new NivoMedia($pdo,dirname(__DIR__));
   $en=zynkoUiText('Cerrar')==='Close';
   if($action==='media_policy'){
    if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)){http_response_code(403);jsonOut(false,'No autorizado.');}
    try{$mediaService->save($tid,$_POST);}catch(DomainException){jsonOut(false,$en?'Check the mode and enable context for smart processing.':'Revise el modo y habilite el contexto para el procesamiento inteligente.');}
    jsonOut(true,$en?'Media settings saved.':'Configuración multimedia guardada.');
   }
   header('Cache-Control: private, no-store');
   try{
    $data=$mediaService->access($tid,(int)($_POST['message_id']??0),(int)($_POST['index']??-1),(int)$_SESSION['user']['id'],($_POST['operation']??'')==='start');
   }catch(DomainException $err){$data=['state'=>$err->getMessage()];}
   jsonOut(true,'',$data);
  }
  if($action==='attention_policy'){
   assertAuthCsrf();
   zynkoPlanRequireModule($planCtx,'chatbot');
   $scope=filter_var($_POST['scope']??null,FILTER_VALIDATE_INT);
   if($scope===false||$scope<0)jsonOut(false,'Canal inválido.');
   if($scope){
    $q=$pdo->prepare("SELECT type FROM channels WHERE tenant_id=? AND id=? AND status='connected'");
    $q->execute([$tid,$scope]);$type=$q->fetchColumn();
    if(!$type||!zynkoPlanAllowsChannel($planCtx,$type))jsonOut(false,'Canal no autorizado.');
   }
   $op=$_POST['operation']??'';
   if(!in_array($op,['save','simulate','inherit'],true))jsonOut(false,'Acción no válida.');
   try{
    $policy=$op==='inherit'?null:NivoAttention::parse($_POST);
    if($op==='simulate'){
      $when=trim((string)($_POST['when']??''));
      $at=$when===''?null:DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$when,new DateTimeZone($policy['zone']));
      if($at===false||($at&&$at->format('Y-m-d\TH:i')!==$when))jsonOut(false,'Revise la fecha y hora.');
      $out=NivoAttention::schedule($policy,$at);
      jsonOut(true,($out['open']?'Dentro de horario':'Fuera de horario').' · '.($out['allowed']?'NIVO según política':'Atención humana'),$out);
    }
    NivoAttention::save($pdo,$tid,$scope,$policy);
   }catch(InvalidArgumentException $e){jsonOut(false,$e->getMessage());}
   jsonOut(true,'Política de atención actualizada.',['channel_id'=>$scope,'operation'=>$op]);
  }
  if($action==='bot_save'){
   $enabled=isset($_POST['enabled'])?1:0;$mode=$_POST['mode']??'hybrid';if(!in_array($mode,['rules','hybrid'],true))$mode='hybrid';$min=$_POST['min_confidence']??'medium';if(!in_array($min,['low','medium','high'],true))$min='medium';$learn=$_POST['learn_mode']??'review';if(!in_array($learn,['off','review'],true))$learn='review';$tone=$_POST['tone']??'professional';if(!in_array($tone,['professional','friendly','concise'],true))$tone='professional';$maxLen=max(180,min(1500,(int)($_POST['max_response_length']??700)));$keywords=mb_substr(trim($_POST['handoff_keywords']??'agente, asesor, persona, humano, representante'),0,500);$handoff=json_encode(['min_confidence'=>$min,'auto_handoff'=>isset($_POST['auto_handoff']),'learn_mode'=>$learn,'tone'=>$tone,'max_response_length'=>$maxLen,'handoff_keywords'=>$keywords],JSON_UNESCAPED_UNICODE);
   $hours=json_encode(['enabled'=>isset($_POST['business_hours_enabled']),'start'=>preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$_POST['business_start']??'')?$_POST['business_start']:'08:00','end'=>preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$_POST['business_end']??'')?$_POST['business_end']:'17:00','saturday_start'=>preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$_POST['saturday_start']??'')?$_POST['saturday_start']:'08:00','saturday_end'=>preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$_POST['saturday_end']??'')?$_POST['saturday_end']:'12:00','days'=>array_values(array_intersect(array_map('intval',$_POST['business_days']??[]),[1,2,3,4,5,6,7])),'outside_message'=>mb_substr(trim($_POST['outside_message']??''),0,1000),'special_dates'=>(function(){ $out=[];$dates=$_POST['special_date']??[];$types=$_POST['special_type']??[];$starts=$_POST['special_start']??[];$ends=$_POST['special_end']??[];foreach($dates as $i=>$date){$date=trim((string)$date);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))continue;$type=($types[$i]??'closed')==='hours'?'hours':'closed';$start=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$starts[$i]??'')?$starts[$i]:'';$end=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$ends[$i]??'')?$ends[$i]:'';$out[]=['date'=>$date,'type'=>$type,'start'=>$start,'end'=>$end];}return $out;})()],JSON_UNESCAPED_UNICODE);
   $knownNivoCodes=['webchat','whatsapp','messenger','instagram','telegram','email','api'];try{$knownNivoCodes=array_values(array_unique(array_merge($knownNivoCodes,$pdo->query('SELECT code FROM channel_connector_catalog WHERE visible=1')->fetchAll(PDO::FETCH_COLUMN))));}catch(Throwable $ignore){}$channels=array_values(array_intersect(array_map('strval',(array)($_POST['nivo_channels']??[])),$knownNivoCodes));
   foreach($channels as $code)if(!($code==='api'?zynkoPlanAllowsModule($planCtx,'api'):zynkoPlanAllowsChannel($planCtx,$code)))throw new RuntimeException('Canal no autorizado para este plan.');
   $policy=[
    'channels'=>$channels?:array_values(array_filter($knownNivoCodes,fn($code)=>$code==='api'?zynkoPlanAllowsModule($planCtx,'api'):zynkoPlanAllowsChannel($planCtx,$code))),
    'identity_enabled'=>isset($_POST['identity_enabled']),
    'personalized_greeting'=>isset($_POST['personalized_greeting']),
    'language_auto'=>isset($_POST['language_auto']),
    'context_messages'=>max(0,min(20,(int)($_POST['context_messages']??6))),
    'duplicate_guard'=>isset($_POST['duplicate_guard']),
    'unknown_before_handoff'=>max(3,min(10,(int)($_POST['unknown_before_handoff']??3))),
    'max_auto_replies'=>max(0,min(10000,(int)($_POST['max_auto_replies']??0))),
    'cooldown_seconds'=>max(0,min(30,(int)($_POST['cooldown_seconds']??1))),
    'pause_when_assigned'=>isset($_POST['pause_when_assigned']),
    'channel_context'=>isset($_POST['channel_context']),
    'safe_unknown'=>isset($_POST['safe_unknown']),
    'max_input_chars'=>max(200,min(10000,(int)($_POST['max_input_chars']??3000))),
    'business_hours_only'=>isset($_POST['business_hours_only']),
    'blocked_keywords'=>mb_substr(trim((string)($_POST['blocked_keywords']??'')),0,1200),
    'sensitive_data_guard'=>isset($_POST['sensitive_data_guard']),
    'safe_links_only'=>isset($_POST['safe_links_only']),
    'typo_tolerance'=>isset($_POST['typo_tolerance']),
    'topic_continuity'=>isset($_POST['topic_continuity']),
    'direct_answer_mode'=>isset($_POST['direct_answer_mode']),
    'avoid_repeat_intro'=>isset($_POST['avoid_repeat_intro']),
    'strict_source_relevance'=>isset($_POST['strict_source_relevance'])
   ];
   $pdo->prepare("INSERT INTO bot_profiles(tenant_id,name,enabled,mode,provider,system_prompt,fallback_message,handoff_rules_json,business_hours_json,channel_policy_json,knowledge_enabled) VALUES(?,?,?,?,?,?,?,?,?,?,1) ON DUPLICATE KEY UPDATE name=VALUES(name),enabled=VALUES(enabled),mode=VALUES(mode),provider=VALUES(provider),system_prompt=VALUES(system_prompt),fallback_message=VALUES(fallback_message),handoff_rules_json=VALUES(handoff_rules_json),business_hours_json=VALUES(business_hours_json),channel_policy_json=JSON_MERGE_PATCH(VALUES(channel_policy_json),JSON_OBJECT('attention',JSON_EXTRACT(channel_policy_json,'$.attention'),'media',JSON_EXTRACT(channel_policy_json,'$.media'))),knowledge_enabled=1")->execute([$tid,trim($_POST['name']??'NIVO'),$enabled,$mode,'local',trim($_POST['system_prompt']??''),trim($_POST['fallback_message']??''),$handoff,$hours,json_encode($policy,JSON_UNESCAPED_UNICODE)]);
   jsonOut(true,'Configuración de NIVO guardada.');
  }
  if($action==='nivo_rule_add'){$pdo->exec("CREATE TABLE IF NOT EXISTS nivo_rules (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(160) NOT NULL,keywords VARCHAR(500) NOT NULL,response TEXT NOT NULL,priority INT NOT NULL DEFAULT 100,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_nivo_rules_tenant(tenant_id,active,priority)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$name=trim($_POST['name']??'');$keywords=trim($_POST['keywords']??'');$response=trim($_POST['response']??'');$priority=max(1,min(999,(int)($_POST['priority']??100)));if($name===''||$keywords===''||$response==='')throw new RuntimeException('Completa nombre, palabras clave y respuesta.');$pdo->prepare('INSERT INTO nivo_rules(tenant_id,name,keywords,response,priority,active) VALUES(?,?,?,?,?,?)')->execute([$tid,$name,$keywords,$response,$priority,isset($_POST['active'])?1:0]);jsonOut(true,'Regla de NIVO creada.');}
  if($action==='nivo_rule_update'){$id=(int)($_POST['rule_id']??0);$name=trim($_POST['name']??'');$keywords=trim($_POST['keywords']??'');$response=trim($_POST['response']??'');$priority=max(1,min(999,(int)($_POST['priority']??100)));if(!$id)throw new RuntimeException('Regla inválida.');if($name===''||$keywords===''||$response==='')throw new RuntimeException('Completa nombre, palabras clave y respuesta.');$q=$pdo->prepare('SELECT id FROM nivo_rules WHERE id=? AND tenant_id=? LIMIT 1');$q->execute([$id,$tid]);if(!$q->fetchColumn())throw new RuntimeException('La regla no existe o no pertenece a esta empresa.');$pdo->prepare('UPDATE nivo_rules SET name=?,keywords=?,response=?,priority=?,active=? WHERE id=? AND tenant_id=?')->execute([$name,$keywords,$response,$priority,isset($_POST['active'])?1:0,$id,$tid]);jsonOut(true,'Regla de NIVO actualizada.');}
  if($action==='nivo_rule_delete'){$id=(int)($_POST['rule_id']??0);$pdo->prepare('DELETE FROM nivo_rules WHERE id=? AND tenant_id=?')->execute([$id,$tid]);jsonOut(true,'Regla eliminada.');}
  if($action==='nivo_solution_add'){$name=trim($_POST['name']??'');$desc=trim($_POST['description']??'');if($name==='')throw new RuntimeException('Escribe el nombre de la solución.');$code=preg_replace('/[^a-z0-9]+/','-',strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name)?:$name));$code=trim($code,'-')?:'solution';$pdo->prepare('INSERT INTO nivo_solutions(tenant_id,name,code,description) VALUES(?,?,?,?)')->execute([$tid,mb_substr($name,0,120),mb_substr($code,0,80),mb_substr($desc,0,700)]);jsonOut(true,'Solución creada para NIVO.');}
  if($action==='nivo_module_add'){$sid=(int)($_POST['solution_id']??0);$name=trim($_POST['name']??'');if(!$sid||$name==='')throw new RuntimeException('Selecciona una solución y escribe el módulo.');$v=$pdo->prepare('SELECT id FROM nivo_solutions WHERE id=? AND tenant_id=?');$v->execute([$sid,$tid]);if(!$v->fetchColumn())throw new RuntimeException('La solución no pertenece a tu empresa.');$pdo->prepare('INSERT INTO nivo_solution_modules(tenant_id,solution_id,name,description) VALUES(?,?,?,?)')->execute([$tid,$sid,mb_substr($name,0,120),mb_substr(trim($_POST['description']??''),0,500)]);jsonOut(true,'Módulo agregado.');}
  if($action==='knowledge_approve'){$id=(int)($_POST['knowledge_id']??0);$pdo->prepare("UPDATE knowledge_sources SET approval_status='approved',status='ready' WHERE id=? AND tenant_id=?")->execute([$id,$tid]);jsonOut(true,'Conocimiento aprobado y publicado para NIVO.');}
  if($action==='knowledge_learning_answer'){
   $id=(int)($_POST['learning_id']??0);$answer=trim((string)($_POST['answer']??''));
   if($id<1)throw new RuntimeException('Sugerencia de aprendizaje inválida.');
   if(mb_strlen($answer)<3)throw new RuntimeException('Escribe una respuesta útil para enseñar a NIVO.');
   $q=$pdo->prepare("SELECT question,conversation_id FROM nivo_learning_queue WHERE id=? AND tenant_id=? AND status IN ('pending','review') LIMIT 1");$q->execute([$id,$tid]);$row=$q->fetch();
   if(!$row)throw new RuntimeException('La sugerencia no existe o ya fue revisada.');
   $question=trim((string)$row['question']);$name='Aprendizaje: '.mb_substr($question,0,140);$ref='learning:'.$id;$content=$answer;
   $pdo->prepare("INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,source_ref,content,status,approval_status) VALUES(?,NULL,NULL,?,'faq',?,?,'ready','approved') ON DUPLICATE KEY UPDATE name=VALUES(name),content=VALUES(content),status='ready',approval_status='approved',updated_at=NOW()")->execute([$tid,$name,$ref,$content]);
   $pdo->prepare("UPDATE nivo_learning_queue SET suggested_answer=?,status='approved',reviewed_by=?,reviewed_at=NOW() WHERE id=? AND tenant_id=?")->execute([$answer,(int)$_SESSION['user']['id'],$id,$tid]);
   jsonOut(true,'Respuesta publicada. NIVO ya aprendió esta pregunta para esta empresa.');
  }
  if($action==='knowledge_learning_approve'){
   $id=(int)($_POST['learning_id']??0);
   $pdo->exec("CREATE TABLE IF NOT EXISTS nivo_learning_queue (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NULL,channel_type VARCHAR(40) NULL,question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,normalized_question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,suggested_answer TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,source_hint VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,occurrences INT UNSIGNED NOT NULL DEFAULT 1,status ENUM('pending','review','approved','rejected') NOT NULL DEFAULT 'pending',first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,reviewed_by BIGINT UNSIGNED NULL,reviewed_at DATETIME NULL,INDEX idx_nivo_learning_tenant_status(tenant_id,status,last_seen_at),INDEX idx_nivo_learning_conversation(tenant_id,conversation_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
   $q=$pdo->prepare("SELECT question,suggested_answer FROM nivo_learning_queue WHERE id=? AND tenant_id=? AND status IN ('pending','review') LIMIT 1");$q->execute([$id,$tid]);$row=$q->fetch();
   if(!$row)throw new RuntimeException('La sugerencia de aprendizaje no existe o no pertenece a esta empresa.');
   $answer=trim((string)($row['suggested_answer']??''));if($answer==='')throw new RuntimeException('Esta pregunta todavía no tiene una respuesta humana candidata para publicar.');
   $name='Aprendizaje: '.mb_substr(trim((string)$row['question']),0,140);
   $ref='learning:'.$id;
   $content=$answer;$pdo->prepare("INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,source_ref,content,status,approval_status) VALUES(?,NULL,NULL,?,'faq',?,?,'ready','approved') ON DUPLICATE KEY UPDATE name=VALUES(name),content=VALUES(content),status='ready',approval_status='approved',updated_at=NOW()")->execute([$tid,$name,$ref,$content]);
   $pdo->prepare("UPDATE nivo_learning_queue SET status='approved',reviewed_by=?,reviewed_at=NOW() WHERE id=? AND tenant_id=?")->execute([(int)$_SESSION['user']['id'],$id,$tid]);
   jsonOut(true,'Aprendizaje aprobado. NIVO ya puede usar esta respuesta dentro de esta empresa.');
  }
  if($action==='knowledge_learning_reject'){
   $id=(int)($_POST['learning_id']??0);$q=$pdo->prepare("UPDATE nivo_learning_queue SET status='rejected',reviewed_by=?,reviewed_at=NOW() WHERE id=? AND tenant_id=? AND status IN ('pending','review')");$q->execute([(int)$_SESSION['user']['id'],$id,$tid]);if(!$q->rowCount())throw new RuntimeException('La sugerencia no existe o ya fue revisada.');jsonOut(true,'Sugerencia descartada.');
  }
  if($action==='knowledge_file_add'){if(empty($_FILES['file'])||$_FILES['file']['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Selecciona un archivo válido.');$f=$_FILES['file'];if($f['size']>2097152)throw new RuntimeException('El archivo supera el máximo de 2 MB.');$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));if(!in_array($ext,['txt','md','csv','json'],true))throw new RuntimeException('Formato no permitido. Usa TXT, MD, CSV o JSON.');$content=file_get_contents($f['tmp_name']);if($content===false||trim($content)==='')throw new RuntimeException('El archivo está vacío o no se pudo leer.');if(!mb_check_encoding($content,'UTF-8'))$content=mb_convert_encoding($content,'UTF-8','auto');$name=mb_substr(pathinfo($f['name'],PATHINFO_FILENAME),0,180);$sid=(int)($_POST['solution_id']??0);$mid=(int)($_POST['module_id']??0);
   if($sid){$v=$pdo->prepare('SELECT id FROM nivo_solutions WHERE id=? AND tenant_id=? AND active=1');$v->execute([$sid,$tid]);if(!$v->fetchColumn())throw new RuntimeException('La solución seleccionada no pertenece a esta empresa.');}
   if($mid){$sql='SELECT id FROM nivo_solution_modules WHERE id=? AND tenant_id=? AND active=1'.($sid?' AND solution_id=?':'');$v=$pdo->prepare($sql);$args=[$mid,$tid];if($sid)$args[]=$sid;$v->execute($args);if(!$v->fetchColumn())throw new RuntimeException('El módulo seleccionado no pertenece a esta empresa o solución.');}
   $pdo->prepare("INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,source_ref,content,status,approval_status) VALUES(?,?,?,?,'file',?,?,'pending','pending')")->execute([$tid,$sid?:null,$mid?:null,$name,$f['name'],$content]);jsonOut(true,'Archivo importado y enviado a revisión antes de publicarlo.');}
  if($action==='nivo_suggest'){
   $query=trim((string)($_POST['query']??''));if($query==='')throw new RuntimeException('No hay texto para analizar.');
   $pdo->exec("CREATE TABLE IF NOT EXISTS nivo_rules (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(160) NOT NULL,keywords VARCHAR(500) NOT NULL,response TEXT NOT NULL,priority INT NOT NULL DEFAULT 100,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_nivo_rules_tenant(tenant_id,active,priority)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
   $bp=$pdo->prepare('SELECT enabled,mode,fallback_message FROM bot_profiles WHERE tenant_id=?');$bp->execute([$tid]);$bot=$bp->fetch();if(!$bot||(int)$bot['enabled']!==1)throw new RuntimeException('NIVO está inactivo. Actívalo desde NIVO · IA.');
   $normalized=mb_strtolower($query,'UTF-8');$rq=$pdo->prepare('SELECT name,keywords,response FROM nivo_rules WHERE tenant_id=? AND active=1 ORDER BY priority ASC,id ASC');$rq->execute([$tid]);foreach($rq->fetchAll() as $rule){$keys=array_values(array_filter(array_map('trim',explode(',',mb_strtolower((string)$rule['keywords'],'UTF-8')))));foreach($keys as $key){if($key!==''&&mb_strpos($normalized,$key)!==false)jsonOut(true,'NIVO respondió mediante una regla configurada por este tenant.',['suggestion'=>$rule['response'],'confidence'=>'high','source'=>'Regla: '.$rule['name'],'matched'=>'rule']);}}
   require_once $root.'/app/Services/NivoConversationIntelligence.php';$brain=new NivoConversationIntelligence($pdo,$root);$knowledge=$brain->retrieve($tid,$query,6);
   if(($bot['mode']??'local')==='hybrid')try{$company=trim((string)($_SESSION['user']['company']??'Empresa'));$turn=(new OpenAIProviderService($pdo,$root))->conversationTurn($tid,0,'webchat',$query,'Prueba',$company,[],[], $knowledge);if($turn&&trim((string)($turn['reply']??''))!=='')jsonOut(true,'NIVO respondió con el orquestador conversacional multiempresa.',['suggestion'=>$turn['reply'],'confidence'=>$turn['confidence']??'ai','source'=>'Orquestador conversacional','matched'=>'conversation_ai']);}catch(Throwable $ignore){}
   if($knowledge){$best=$knowledge[0];$suggestion=mb_substr(trim((string)$best['content']),0,900);jsonOut(true,'NIVO encontró conocimiento autorizado del tenant.',['suggestion'=>$suggestion,'confidence'=>'medium','source'=>$best['title']??'Conocimiento aprobado','matched'=>'rag']);}
   jsonOut(true,'NIVO necesita más contexto o conocimiento aprobado.',['suggestion'=>trim((string)($bot['fallback_message']??''))?:'No tengo información suficiente para responder con seguridad. ¿Puedes darme un detalle más?','confidence'=>'low','source'=>null,'matched'=>'clarify']);
  }
  if($action==='quick_reply_save'){
   $id=max(0,(int)($_POST['quick_reply_id']??0));$title=mb_substr(trim((string)($_POST['title']??'')),0,120);$shortcut=mb_strtolower(trim((string)($_POST['shortcut']??'')),'UTF-8');$shortcut=preg_replace('/[^a-z0-9_-]+/u','',$shortcut)??'';$body=mb_substr(trim((string)($_POST['body']??'')),0,5000);
   if($title===''||$shortcut===''||$body==='')throw new RuntimeException('Completa título, atajo y mensaje.');
   $source=$id?:max(0,(int)($_POST['source_reply_id']??0));
   $media=[];if($source){$q=$pdo->prepare('SELECT media_json FROM quick_replies WHERE id=? AND tenant_id=? LIMIT 1');$q->execute([$source,$tid]);$existing=$q->fetchColumn();if($existing===false)throw new RuntimeException('Respuesta rápida no encontrada.');$media=json_decode((string)$existing,true)?:[];}
   if(!empty($_FILES['media']['name'])&&($_FILES['media']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
    if(($_FILES['media']['error']??1)!==UPLOAD_ERR_OK)throw new RuntimeException('No se pudo cargar el adjunto.');
    if(($_FILES['media']['size']??0)>10*1024*1024)throw new RuntimeException('El adjunto debe ser menor de 10 MB.');
    $tmp=$_FILES['media']['tmp_name'];$mime=AttachmentMime::file($tmp);
    $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf','text/plain'=>'txt','audio/mpeg'=>'mp3','audio/ogg'=>'ogg','video/mp4'=>'mp4','application/msword'=>'doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx','application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx'];
    $ext=$allowed[$mime]??null;if(!$ext)throw new RuntimeException('Ese tipo de adjunto no está permitido.');
    $dir=$root.'/storage/uploads/quick-replies/'.$tid;if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('No se pudo preparar la carpeta de adjuntos.');
    $fn=bin2hex(random_bytes(10)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$fn))throw new RuntimeException('No se pudo guardar el adjunto.');
    $media=[['name'=>basename((string)$_FILES['media']['name']),'url'=>'uploads/quick-replies/'.$tid.'/'.$fn,'mime'=>$mime]];
   }
   try{
    if($id)$pdo->prepare('UPDATE quick_replies SET shortcut=?,title=?,body=?,media_json=?,active=1 WHERE id=? AND tenant_id=?')->execute([$shortcut,$title,$body,$media?json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null,$id,$tid]);
    else $pdo->prepare('INSERT INTO quick_replies(tenant_id,shortcut,title,body,media_json,active) VALUES(?,?,?,?,?,1)')->execute([$tid,$shortcut,$title,$body,$media?json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null]);
   }catch(PDOException $e){if(($e->errorInfo[1]??0)===1062)throw new RuntimeException('Ya existe una respuesta rápida con ese atajo.');throw $e;}
   jsonOut(true,'Respuesta rápida guardada correctamente.');
  }
  if($action==='quick_reply_delete'){
   $id=max(1,(int)($_POST['quick_reply_id']??0));$q=$pdo->prepare('UPDATE quick_replies SET active=0 WHERE id=? AND tenant_id=?');$q->execute([$id,$tid]);if(!$q->rowCount())throw new RuntimeException('Respuesta rápida no encontrada.');jsonOut(true,'Respuesta rápida desactivada.');
  }
  if($action==='inbox_preferences_save'){$channel=trim($_POST['channel_type']??'all');$assignment=trim($_POST['assignment_filter']??'all');$priority=trim($_POST['priority_filter']??'all');$category=max(0,(int)($_POST['category_id']??0));$state=trim($_POST['state_filter']??'active');$attention=trim($_POST['attention_filter']??'all');if(!in_array($assignment,['all','mine','unassigned'],true))$assignment='all';if(!in_array($priority,['all','normal','high','urgent'],true))$priority='all';if(!in_array($state,['active','resolved','archived'],true))$state='active';if(!in_array($attention,['all','unread','followup','waiting','unanswered'],true))$attention='all';$pdo->prepare("INSERT INTO inbox_preferences(user_id,channel_type,assignment_filter,priority_filter,category_id,state_filter,attention_filter) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE channel_type=VALUES(channel_type),assignment_filter=VALUES(assignment_filter),priority_filter=VALUES(priority_filter),category_id=VALUES(category_id),state_filter=VALUES(state_filter),attention_filter=VALUES(attention_filter)")->execute([(int)$_SESSION['user']['id'],$channel,$assignment,$priority,$category,$state,$attention]);jsonOut(true,'Vista de bandeja guardada.');}
  if($action==='conversation_bulk_action'){$ids=array_values(array_filter(array_unique(array_map('intval',$_POST['conversation_ids']??[]))));$op=$_POST['bulk_action']??'';if(!$ids)throw new RuntimeException('Selecciona al menos una conversación.');$ph=implode(',',array_fill(0,count($ids),'?'));$base=array_merge([$tid],$ids);if($op==='resolve'){$pdo->prepare("UPDATE conversations SET status='resolved' WHERE tenant_id=? AND api_only=0 AND deleted_at IS NULL AND id IN ($ph)")->execute($base);jsonOut(true,'Conversaciones resueltas.');}if($op==='archive'){$pdo->prepare("UPDATE conversations SET archived_at=NOW() WHERE tenant_id=? AND api_only=0 AND deleted_at IS NULL AND id IN ($ph)")->execute($base);jsonOut(true,'Conversaciones archivadas.');}if($op==='assign_me'){$args=array_merge([$uid=(int)$_SESSION['user']['id'],$tid],$ids);$pdo->prepare("UPDATE conversations SET assigned_user_id=?,status='open',archived_at=NULL WHERE tenant_id=? AND api_only=0 AND deleted_at IS NULL AND id IN ($ph)")->execute($args);jsonOut(true,'Conversaciones asignadas a ti.');}throw new RuntimeException('Acción masiva no válida.');}
  if($action==='conversation_create'){
   assertAuthCsrf();$result=InboxConversationService::create($pdo,$tid,$planCtx,$_POST);
   if(!$result['reused'])zynkoRealtimePublishSafe($pdo,$tid,'conversation.created',$result,'conversation',(string)$result['conversation_id']);
   jsonOut(true,$result['reused']?'Conversación existente abierta.':'Conversación creada.',$result);
  }
  if($action==='conversation_assign'){$cid=(int)($_POST['conversation_id']??0);$uid=(int)($_POST['user_id']??0);$q=$pdo->prepare("SELECT u.name FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE u.id=? AND tu.tenant_id=? AND u.status='active'");$q->execute([$uid,$tid]);$name=$q->fetchColumn();if(!$name)throw new RuntimeException('El agente no está disponible.');$q=$pdo->prepare('UPDATE conversations SET assigned_user_id=?,status=\'open\' WHERE id=? AND tenant_id=?');$q->execute([$uid,$cid,$tid]);if(!$q->rowCount())throw new RuntimeException('Conversación no encontrada.');$pdo->prepare("INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,'assigned',?)")->execute([$tid,$cid,(int)$_SESSION['user']['id'],json_encode(['agent'=>$uid])]);$body='Hola 👋 ¿En qué puedo ayudarle?';$pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,sender_user_id,type,body,status,sent_at) VALUES(?,?,?,'out','system',?,'text',?,'queued',NOW())")->execute([$tid,$cid,uuid4(),$uid,$body]);$assignmentMessageId=(int)$pdo->lastInsertId();zynkoRealtimePublishMessage($pdo,$tid,$assignmentMessageId,['channel'=>'admin','sender'=>'system']);zynkoRealtimePublish($pdo,$tid,'conversation.assigned',['conversation_id'=>$cid,'agent'=>$name,'message'=>$body],'conversation',(string)$cid);jsonOut(true,'Conversación asignada a '.$name.'.',['greeting'=>$body,'message_id'=>$assignmentMessageId]);}
  if($action==='conversation_auto_assign'){$cid=(int)($_POST['conversation_id']??0);$q=$pdo->prepare("SELECT u.id,u.name FROM users u JOIN tenant_users tu ON tu.user_id=u.id LEFT JOIN agent_presence ap ON ap.user_id=u.id AND ap.tenant_id=tu.tenant_id WHERE tu.tenant_id=? AND u.status='active' AND tu.role_code IN ('agent','supervisor','admin','owner') AND COALESCE(ap.status,'online')='online' ORDER BY RAND() LIMIT 1");$q->execute([$tid]);$a=$q->fetch();$display=null;$uid=null;if($a){$uid=(int)$a['id'];$display=$a['name'];}elseif(isPlatformOwner()){$q=$pdo->prepare('SELECT display_name FROM nivo_agent_aliases WHERE tenant_id=? AND active=1 ORDER BY RAND() LIMIT 1');$q->execute([$tid]);$display=$q->fetchColumn();}if(!$display){$body='En este momento no hay agentes disponibles. Dejé tu conversación en cola para que el próximo agente disponible continúe contigo.';$pdo->prepare("UPDATE conversations SET status='pending',assigned_user_id=NULL WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);}else{$body='Hola 👋 ¿En qué puedo ayudarle?';$pdo->prepare("UPDATE conversations SET status='open',assigned_user_id=? WHERE id=? AND tenant_id=?")->execute([$uid,$cid,$tid]);}$pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,sender_user_id,type,body,status,sent_at) VALUES(?,?,?,'out','system',?,'text',?,'queued',NOW())")->execute([$tid,$cid,uuid4(),$uid,$body]);$assignmentMessageId=(int)$pdo->lastInsertId();zynkoRealtimePublishMessage($pdo,$tid,$assignmentMessageId,['channel'=>'admin','sender'=>'system']);zynkoRealtimePublish($pdo,$tid,'conversation.assigned',['conversation_id'=>$cid,'agent'=>$display,'message'=>$body],'conversation',(string)$cid);jsonOut(true,$display?'Conversación transferida.':'Conversación puesta en cola.',['agent'=>$display,'message'=>$body,'message_id'=>$assignmentMessageId]);}
  if($action==='inbox_forward_targets'){
   assertAuthCsrf();
   $q=$pdo->prepare("SELECT c.id,ct.name contact_name,ct.phone,ch.name channel_name,ch.type channel_type,ch.status channel_status FROM conversations c JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL AND c.status IN ('open','pending') AND ch.status='connected' AND ch.type IN ('webchat','whatsapp','messenger','instagram','telegram','x') AND (ch.type='webchat' OR EXISTS (SELECT 1 FROM contact_identities ci WHERE ci.contact_id=c.contact_id AND ci.tenant_id=c.tenant_id AND ci.channel_id=ch.id)) ORDER BY c.last_message_at DESC,c.id DESC");$q->execute([$tid]);$rows=[];
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){if(!zynkoPlanAllowsChannel($planCtx,(string)$r['channel_type']))continue;$rows[]=['id'=>(int)$r['id'],'label'=>OmniIdentity::label($r['channel_type'],(string)($r['contact_name']?:$r['phone']?:'Contacto')).' · '.(string)$r['channel_name'].(!empty($r['phone'])?' · '.$r['phone']:'')];}
   jsonOut(true,'Destinos disponibles.',['conversations'=>$rows]);
  }
  if($action==='inbox_approved_templates'){
   assertAuthCsrf();$cid=(int)($_POST['conversation_id']??0);
   $q=$pdo->prepare("SELECT ch.* FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
       WHERE c.id=? AND c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL AND c.archived_at IS NULL
       AND ch.type='whatsapp' AND ch.status='connected'");
   $q->execute([$cid,$tid]);$ch=$q->fetch(PDO::FETCH_ASSOC);
   if(!$ch||!zynkoPlanAllowsChannel($planCtx,'whatsapp')||!in_array(ChannelSecurity::mode($ch),['meta_cloud','meta_coexistence'],true))
       throw new RuntimeException('No hay plantillas disponibles para este canal.');
   $cursor=(string)($_POST['after']??'');
   if(strlen($cursor)>512)throw new RuntimeException('Página de plantillas inválida.');
   $rows=(new ChannelProviderGateway($pdo,$root))->templates($ch,$cursor);$approved=[];
   foreach($rows['templates'] as $row){
       if(($row['status']??'')==='APPROVED')$approved[]=['id'=>(string)$row['id'],'name'=>(string)$row['name'],'language'=>(string)$row['language']];
   }
   jsonOut(true,'Plantillas aprobadas.',['templates'=>$approved,'after'=>$rows['after']]);
  }
  if(in_array($action,['inbox_message_info','inbox_message_star'],true)){
   assertAuthCsrf();$mid=(int)($_POST['message_id']??0);$cid=(int)($_POST['conversation_id']??0);
   $uid=(int)$_SESSION['user']['id'];
   $q=$pdo->prepare('SELECT ch.id,ch.type,ch.display_address,ch.name,ch.settings_json
       FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
       JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
       WHERE m.id=? AND m.tenant_id=? AND c.id=? AND c.api_only=0 AND c.deleted_at IS NULL');
   $q->execute([$mid,$tid,$cid]);$connection=$q->fetch(PDO::FETCH_ASSOC);
   if(!$connection||!zynkoPlanAllowsChannel($planCtx,(string)$connection['type']))throw new RuntimeException('Mensaje no disponible.');
   $audit=static function(string $name)use($pdo,$tid,$cid,$uid,$mid):void{
     $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json)
         VALUES(?,?,?,?,?)')->execute([$tid,$cid,$uid,$name,json_encode(['message_id'=>$mid],JSON_THROW_ON_ERROR)]);
   };
   if($action==='inbox_message_star'){
     $star=$_POST['starred']??'';
     if(!in_array($star,['0','1'],true))throw new RuntimeException('Marca inválida.');
     $pdo->beginTransaction();
     try{
       $sql=$star==='1'?'INSERT IGNORE INTO inbox_message_stars(tenant_id,user_id,message_id) VALUES(?,?,?)'
           :'DELETE FROM inbox_message_stars WHERE tenant_id=? AND user_id=? AND message_id=?';
       $q=$pdo->prepare($sql);$q->execute([$tid,$uid,$mid]);
       if($q->rowCount())$audit($star==='1'?'message_starred':'message_unstarred');
       $pdo->commit();
     }catch(Throwable $e){$pdo->rollBack();throw $e;}
     jsonOut(true,'Marca actualizada.',['starred'=>$star==='1']);
   }
   $message=zynkoInboxMessages($pdo,$tid,$cid,$uid,$mid)[0]??null;
   if(!$message)throw new RuntimeException('Mensaje no disponible.');
   $zone=InboxMessageTrace::zone($pdo,$tid);
   $q=$pdo->prepare('SELECT status,observed_utc FROM inbox_message_delivery WHERE tenant_id=? AND message_id=? ORDER BY observed_utc,status');
   $q->execute([$tid,$mid]);$events=$q->fetchAll(PDO::FETCH_ASSOC);
   foreach($events as &$event)$event['time']=InboxMessageTrace::format($event['observed_utc'],$zone);unset($event);
   $attachments=[];
   $files=json_decode((string)($message['media_json']??''),true)?:[];
   if($files&&$message['direction']==='out'&&empty($message['revoked'])){
     $q=$pdo->prepare('SELECT attachment_index,delivery_status FROM channel_message_receipts WHERE tenant_id=? AND channel_id=? AND message_id=? AND attachment_index IS NOT NULL');
     $q->execute([$tid,$connection['id'],$mid]);$partStates=$q->fetchAll(PDO::FETCH_KEY_PAIR);
     foreach($files as $index=>$file)if(is_array($file)){
       $fallback=$connection['type']==='webchat'?'sent':(in_array($message['status'],['queued','retrying','sending'],true)?$message['status']:'unconfirmed');
       $attachments[]=['name'=>(string)($file['name']??''),'status'=>$partStates[$index]??$fallback];
     }
   }
   $audit('message_info');
   jsonOut(true,'Información del mensaje.',[
       'status'=>$message['status'],'delivery_error'=>$message['delivery_error'],
       'channel_name'=>$connection['display_address']?:$connection['name'],'connection'=>ChannelSecurity::mode($connection),
       'message'=>array_intersect_key($message,array_flip(['id','direction','sender_type','sender_name','type','sent_at','origin','source_name','template_name','historical','inbound_name','revoked','edited_at'])),
       'zone'=>$message['sent_utc']?$zone->getName():null,'events'=>$events,'attachments'=>$attachments,'technical_id'=>in_array($_SESSION['user']['role']??'',['owner','admin'],true)?$mid:null]);
  }
  if($action==='inbox_message_retry'){
   assertAuthCsrf();$mid=(int)($_POST['message_id']??0);$cid=(int)($_POST['conversation_id']??0);$gateway=new ChannelProviderGateway($pdo,$root);$retryId=$mid;
   $pdo->beginTransaction();try{
    $q=$pdo->prepare("SELECT m.*,ch.id channel_id,ch.type channel_type,ch.status channel_status,o.state outbox_state,o.last_error delivery_error FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id AND o.conversation_id=c.id AND o.channel_id=ch.id WHERE m.id=? AND m.tenant_id=? AND c.id=? AND c.deleted_at IS NULL AND m.direction='out' AND m.status='failed' FOR UPDATE");$q->execute([$mid,$tid,$cid]);$m=$q->fetch(PDO::FETCH_ASSOC);
    if(!$m||$m['channel_status']!=='connected'||!zynkoPlanAllowsChannel($planCtx,(string)$m['channel_type']))throw new RuntimeException('Mensaje o canal no disponible para reintentar.');
    if($m['sender_type']==='bot'){
     $attention=NivoAttention::state($pdo,$tid,$cid,true);
     if(!$attention['allowed']||$attention['after']>=$mid)throw new RuntimeException('La respuesta automática ya no está autorizada.');
    }
    $q=$pdo->prepare('SELECT delivery_status FROM channel_message_receipts WHERE tenant_id=? AND message_id=? FOR UPDATE');$q->execute([$tid,$mid]);$receipts=$q->fetchAll(PDO::FETCH_COLUMN);
    if(!$receipts&&$m['outbox_state']==='failed'&&empty($m['external_message_id'])){
     $pdo->prepare("UPDATE channel_outbox SET state='queued',attempts=0,next_attempt_at=NOW(),claimed_at=NULL,last_error=NULL WHERE message_id=? AND tenant_id=? AND state='failed'")->execute([$mid,$tid]);
     $pdo->prepare("UPDATE messages SET status='queued' WHERE id=? AND tenant_id=? AND status='failed'")->execute([$mid,$tid]);
    }elseif($receipts&&$m['outbox_state']==='sent'&&count(array_filter($receipts,static fn($v)=>$v==='failed'))===count($receipts)){
     // Provider confirmed every receipt failed; retain the original and create a new attempt.
     $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,sender_user_id,type,body,media_json,status,sent_at) VALUES(?,?,?,'out',?,?,?,?,?,'queued',NOW())")->execute([$tid,$cid,uuid4(),$m['sender_type'],$m['sender_user_id'],$m['type'],$m['body'],$m['media_json']]);$retryId=(int)$pdo->lastInsertId();
     $pdo->prepare('INSERT INTO channel_structured_outbox(message_id,tenant_id,channel_id,payload_json) SELECT ?,tenant_id,channel_id,payload_json FROM channel_structured_outbox WHERE message_id=? AND tenant_id=? AND channel_id=?')->execute([$retryId,$mid,$tid,(int)$m['channel_id']]);
     if(!$gateway->enqueue($tid,$cid,$retryId))throw new RuntimeException('No se pudo registrar el reintento.');
     $pdo->prepare("UPDATE channel_outbox SET state='superseded',last_error=? WHERE message_id=? AND tenant_id=? AND state='sent'")->execute([mb_substr(trim((string)($m['delivery_error']??'').' · Reintento registrado: #'.$retryId),0,500),$mid,$tid]);
     $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);
     zynkoRealtimePublishMessage($pdo,$tid,$retryId,['channel'=>'admin','sender'=>'retry']);
    }else throw new RuntimeException('No se puede repetir con seguridad: revise los comprobantes o el resultado anterior.');
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   $old=zynkoRealtimeMessage($pdo,$tid,$mid);if($old)zynkoRealtimePublishSafe($pdo,$tid,'message.status',['conversation_id'=>$cid,'message_id'=>$mid,'message'=>$old],'message',(string)$mid);
   $sent=$gateway->dispatchQueued($tid,$retryId,$cid);$updated=zynkoRealtimeMessage($pdo,$tid,$retryId);
   jsonOut((bool)$sent[0],(string)$sent[1],['message'=>$updated,'original'=>$old]);
  }
  if(in_array($action,['inbox_view_catalog','inbox_view_change'],true)){
   assertAuthCsrf();
   if($action==='inbox_view_change'&&zynkoIsImpersonating()){http_response_code(403);jsonOut(false,'No autorizado.');}
   require_once $root.'/app/Support/InboxViews.php';
   $views=new InboxViews($pdo,$tid,(int)$_SESSION['user']['id']);
   $q=$pdo->prepare('SELECT id,type,name FROM channels WHERE tenant_id=? ORDER BY type,name,id');$q->execute([$tid]);
   $allowed=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),static fn(array $row)=>zynkoPlanAllowsChannel($planCtx,$row['type'])));
   if($action==='inbox_view_change'){
    $operation=(string)($_POST['operation']??'');
    if($operation==='stages')$views->stages((array)($_POST['stage_ids']??[]));
    else $views->mutate($operation,$_POST,array_column($allowed,'id'));
    jsonOut(true,'Clasificaciones guardadas.');
   }
   $en=zynkoUiText('Cerrar')==='Close';
   $groups=$views->catalog($allowed,InboxMessageTrace::zone($pdo,$tid),static fn($es,$english)=>$en?$english:$es);
   jsonOut(true,'Clasificaciones.',['groups'=>$groups]);
  }
  if($action==='inbox_composer_draft'){
   assertAuthCsrf();
   if(zynkoIsImpersonating())throw new RuntimeException('Borrador no disponible.');
   require_once $root.'/app/Support/InboxComposerDraft.php';
   $cid=(int)($_POST['conversation_id']??0);
   $q=$pdo->prepare("SELECT ch.* FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
       WHERE c.id=? AND c.tenant_id=? AND c.api_only=0 AND c.deleted_at IS NULL");
   $q->execute([$cid,$tid]);$channel=$q->fetch(PDO::FETCH_ASSOC);
   if(!$channel||!zynkoPlanAllowsChannel($planCtx,$channel['type']))throw new RuntimeException('Borrador no disponible.');
   $draft=new InboxComposerDraft($pdo,$root,$tid,(int)$_SESSION['user']['id'],$cid,(int)$channel['id']);
   $draft->lock();
   header('Cache-Control: private, no-store');
   $operation=$_POST['operation']??'read';
   $draftEnv=envConfig(zynkoEnvFile($root));
   if($operation==='discard'){
    $state=$draft->discard((string)($_POST['discard']??''),(string)($_POST['mutation_id']??''));
    jsonOut(true,'Borrador actualizado.',$draft->describe($state,$draftEnv));
   }
   if($operation==='save'){
    $state=$draft->save($channel,(array)($_POST['file_ids']??[]),$_FILES['draft_files']??[],
        (array)($_POST['recorded_indexes']??[]),(string)($_POST['revision']??''),(string)($_POST['draft_text']??''),$draftEnv);
    jsonOut(true,'Borrador guardado.',$draft->describe($state,$draftEnv));
   }
   $state=$draft->read();
   if($operation==='file'){
    $asset=$draft->file($state,(string)($_POST['file_id']??''));
    $path=$draft->path($asset);
    header('Content-Type: '.$asset['mime']);header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment');
    header('Content-Length: '.filesize($path));readfile($path);exit;
   }
   jsonOut(true,'Borrador.',$draft->describe($state,$draftEnv));
  }
  if($action==='message_send'){
   assertAuthCsrf();$cid=(int)($_POST['conversation_id']??0);$body=trim($_POST['body']??'');
   $uid=(int)$_SESSION['user']['id'];
   $draftRevision=(string)($_POST['draft_revision']??'');
   if($draftRevision!==''&&(zynkoIsImpersonating()||!empty($_FILES)||isset($_POST['notice_message'])
       ||isset($_POST['structured_json'])||!empty($_POST['forward_message_id'])))
    throw new RuntimeException('El borrador no admite esta operación.');
   $requestId=null;
   $repeat=static function()use($pdo,$tid,$cid,$uid,&$requestId):void{
    if(!$requestId)return;
    $lookup=$pdo->prepare("SELECT id FROM messages WHERE uuid=? AND tenant_id=? AND conversation_id=? AND sender_user_id=? AND direction='out'");
    $lookup->execute([$requestId,$tid,$cid,$uid]);
    if($existing=(int)$lookup->fetchColumn()){
     header('Content-Type: application/json; charset=utf-8');
     echo json_encode(['ok'=>true,'data'=>['message_id'=>$existing,'message'=>zynkoRealtimeMessage($pdo,$tid,$existing),'already_registered'=>true]],JSON_INVALID_UTF8_SUBSTITUTE);
     exit;
    }
   };
   if(isset($_POST['notice_message'])){
    $mid=(int)$_POST['notice_message'];
    if(zynkoIsImpersonating()||!hash_equals("$tid:$uid",(string)($_POST['notice_scope']??''))||
       !($noticeChat=zynkoInboxNotificationContext($pdo,$tid,$cid,$mid))||
       !empty($_FILES)||isset($_POST['structured_json'])||!empty($_POST['quick_reply_id'])||!empty($_POST['forward_message_id'])||
       $body===''||mb_strlen($body)>4000)throw new RuntimeException('Respuesta de notificación no disponible.');
    // The existing unique message UUID makes one reply per agent and notification atomic across tabs.
    $hash=hash('sha256',"zynko:notification-reply:$tid:$uid:$cid:$mid");
    $requestId=substr($hash,0,8).'-'.substr($hash,8,4).'-8'.substr($hash,13,3).'-a'.substr($hash,17,3).'-'.substr($hash,20,12);
    $repeat();
    if(!zynkoInboxCanReply($noticeChat,$planCtx))throw new RuntimeException('Respuesta de notificación no disponible.');
   }elseif(isset($_POST['send_request'])){
    $requestId=(string)$_POST['send_request'];
    if(!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$requestId))throw new RuntimeException('Identificador de envío inválido.');
    $lockName='zynko_send_'.$requestId;
    $lock=$pdo->prepare('SELECT GET_LOCK(?,3)');
    $lock->execute([$lockName]);
    if((int)$lock->fetchColumn()!==1)throw new RuntimeException('El envío anterior sigue en curso. Inténtalo nuevamente.');
    register_shutdown_function(static function()use($pdo,$lockName):void{
      try{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);}catch(Throwable $error){}
    });
    $repeat();
   }
   $q=$pdo->prepare('SELECT ch.id,ch.type,ch.status,ch.settings_json,c.status conversation_status,c.archived_at FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=? AND c.deleted_at IS NULL AND c.api_only=0');$q->execute([$cid,$tid]);$sendChannel=$q->fetch();if(!$sendChannel||!zynkoPlanAllowsChannel($planCtx,(string)$sendChannel['type'])||($sendChannel['type']!=='webchat'&&$sendChannel['status']!=='connected')||(isset($noticeChat)&&(!in_array($sendChannel['conversation_status'],['open','pending'],true)||$sendChannel['archived_at']!==null)))throw new RuntimeException('Conversación o canal no disponible.');
   if($sendChannel['type']==='threads'){
     if(zynkoIsImpersonating()||($_POST['threads_public_confirm']??'')!=='1'||!$requestId||!empty($_FILES)
        ||isset($_POST['structured_json'])||isset($_POST['notice_message'])||!empty($_POST['forward_message_id'])
        ||!in_array($sendChannel['conversation_status'],['open','pending'],true)||$sendChannel['archived_at']!==null)
         throw new RuntimeException('Abra la interacción de Threads y confirme que la respuesta será pública.');
     $connector=new ThreadsConnector($pdo,envConfig(zynkoEnvFile($root)));
     $target=$connector->publicTarget($tid,$cid,(int)($_POST['quote_message_id']??0));
     if(!$target||$target['deleted'])throw new RuntimeException('La interacción pública ya no está disponible.');
     $provider=$connector->publish($tid,(int)$target['channel_id'],$uid,str_replace('-','',$requestId),
         MessageFormat::encode($body,'threads'),$target['provider_id']);
     $sent=$pdo->prepare('SELECT message_id FROM threads_items WHERE tenant_id=? AND channel_id=? AND provider_id=?');
     $sent->execute([$tid,$target['channel_id'],$provider]);$mid=(int)$sent->fetchColumn();
     zynkoPlatformAudit($pdo,'threads_reply_published',$tid,$uid,['channel_id'=>(int)$target['channel_id'],'conversation_id'=>$cid,'provider_id'=>$provider]);
     jsonOut(true,'Threads confirmó la respuesta pública.',['message_id'=>$mid,'message'=>$mid?zynkoRealtimeMessage($pdo,$tid,$mid):null]);
   }
   $structured=null;$structuredChannel=null;$templateName=null;
   $quote=null;
   if(!empty($_POST['quote_message_id'])){
     if($sendChannel['type']!=='whatsapp'||!in_array(ChannelSecurity::mode(['type'=>'whatsapp','settings_json'=>$sendChannel['settings_json']??'{}']),['meta_cloud','meta_coexistence'],true)
        ||isset($_POST['structured_json'])||!empty($_POST['forward_message_id'])){
        throw new RuntimeException('Este envío no admite citas.');
     }
     $quote=InboxMessageTrace::quoteForSend($pdo,$tid,$cid,(int)$_POST['quote_message_id']);
     if(!$quote)throw new RuntimeException('El mensaje citado no está disponible para este canal.');
   }
   if(isset($_POST['structured_json'])){
     if(empty($_SESSION['structured_message_csrf'])||!hash_equals((string)$_SESSION['structured_message_csrf'],(string)($_POST['structured_csrf']??'')))throw new RuntimeException('Actualiza la bandeja antes de continuar.');
     $sq=$pdo->prepare('SELECT ch.* FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=? AND c.deleted_at IS NULL');$sq->execute([$cid,$tid]);$structuredChannel=$sq->fetch();if(!$structuredChannel||$structuredChannel['status']!=='connected'||!zynkoPlanAllowsChannel($planCtx,(string)$structuredChannel['type']))throw new RuntimeException('Canal no autorizado o desconectado.');
     $input=json_decode((string)$_POST['structured_json'],true,32,JSON_THROW_ON_ERROR);if(!is_array($input))throw new RuntimeException('Mensaje inválido.');$structured=ChannelStructuredMessage::build($structuredChannel,$input);$body=ChannelStructuredMessage::body($structured);
     if($structured['kind']==='template'){$t=(new ChannelProviderGateway($pdo,$root))->ownedTemplate($structuredChannel,$structured['template_id']);if(($t['status']??'')!=='APPROVED')throw new RuntimeException('La plantilla no está aprobada.');ChannelTemplateComponents::forSend($t,$structured['values']);$templateName=$t['name']??null;foreach($t['components']??[] as $c)if(($c['type']??'')==='BODY'){$body=preg_replace_callback('/\{\{([1-9][0-9]*)\}\}/',fn($m)=>$structured['values'][(int)$m[1]-1]??'',(string)$c['text']);break;}}
     if(!empty($_FILES)||!empty($_POST['quick_reply_id']))throw new RuntimeException('No combine este mensaje con archivos o respuestas rápidas.');
   }
   if($sendChannel['type']==='whatsapp'&&in_array(ChannelSecurity::mode($sendChannel),['meta_cloud','meta_coexistence'],true)
      &&($structured['kind']??'')!=='template'&&InboxMessageTrace::window($pdo,$tid,$cid)['state']==='closed'){
      throw new RuntimeException('La ventana de atención cerró. Usa una plantilla aprobada.');
   }
   $media=[];$quickReplyId=max(0,(int)($_POST['quick_reply_id']??0));$forwardId=(int)($_POST['forward_message_id']??0);$forwardFiles=[];$uploadMarkers=[];
   if($forwardId){
    if($structured!==null||$quickReplyId||!empty($_FILES)||$body!==''||!in_array($sendChannel['conversation_status'],['open','pending'],true)||$sendChannel['archived_at']!==null||!in_array($sendChannel['type'],['webchat','whatsapp','messenger','instagram','telegram','x'],true))throw new RuntimeException('Destino no disponible o solicitud de reenvío inválida.');
    require_once $root.'/app/Support/InboxMessageForward.php';
    $forward=InboxMessageForward::prepare($pdo,$root,$tid,$forwardId,(int)($_POST['forward_source_conversation_id']??0),$cid,(string)$sendChannel['type']);$body=$forward['body'];$media=$forward['media'];$forwardFiles=$forward['created'];
   }
   if($quickReplyId){$qr=$pdo->prepare('SELECT body,media_json FROM quick_replies WHERE id=? AND tenant_id=? AND active=1 LIMIT 1');$qr->execute([$quickReplyId,$tid]);if($row=$qr->fetch()){if($body==='')$body=trim((string)$row['body']);$media=json_decode((string)($row['media_json']??''),true)?:[];}}
   if($draftRevision!==''){
    require_once $root.'/app/Support/InboxComposerDraft.php';
    $sendDraft=new InboxComposerDraft($pdo,$root,$tid,$uid,$cid,(int)$sendChannel['id']);
    $sendDraft->lock();
    [$attachments,$uploadMarkers]=$sendDraft->forSend($sendChannel,$draftRevision,count($media));
    $media=array_merge($media,$attachments);
   }
   if(isset($_FILES['attachments'])){
    require_once $root.'/app/Support/InboxSendMedia.php';
    if(is_array($_FILES['attachments']['name']??null)&&count($media)+count($_FILES['attachments']['name'])>InboxSendMedia::MAX_FILES){
      throw new RuntimeException('Seleccione hasta cinco archivos por envío.');
    }
    [$attachments,$forwardFiles,$uploadMarkers]=InboxSendMedia::store($_FILES['attachments'],$sendChannel,$root,$tid,$cid);
    foreach((array)($_POST['recorded_indexes']??[]) as $index){
      if(is_scalar($index)&&ctype_digit((string)$index)&&($attachments[(int)$index]['mime']??null)==='audio/ogg')
        $attachments[(int)$index]['voice']=true;
    }
    if(($_POST['recorded_audio']??'')==='1'&&count($attachments)===1&&$attachments[0]['mime']==='audio/ogg'){
      $attachments[0]['voice']=true;
    }
    $media=array_merge($media,$attachments);
   }
   if($body===''&&!$media)throw new RuntimeException('Escribe un mensaje o adjunta un archivo.');
   try{
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,sender_user_id,type,body,media_json,status,sent_at) VALUES(?,?,?,'out','user',?,?,?,?,?,NOW())")->execute([$tid,$cid,$requestId??uuid4(),$uid,$media?'media':'text',$body?:null,$media?json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null,$sendChannel['type']==='webchat'?'sent':'queued']);
    $messageId=(int)$pdo->lastInsertId();
    NivoAttention::hold($pdo,$tid,$cid,'agent');
    InboxMessageTrace::record($pdo,$tid,$messageId,['origin'=>'agent_web','template'=>$templateName,'quote'=>$quote]);
    $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,?,?)')
       ->execute([$tid,$cid,$uid,$forwardId?'message_forward':'message_send',json_encode(['message_id'=>$messageId],JSON_THROW_ON_ERROR)]);
    if($structured!==null)$pdo->prepare('INSERT INTO channel_structured_outbox(message_id,tenant_id,channel_id,payload_json) VALUES(?,?,?,?)')->execute([$messageId,$tid,(int)$structuredChannel['id'],json_encode($structured,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    (new ChannelProviderGateway($pdo,$root))->enqueue($tid,$cid,$messageId);
    $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);
    zynkoRealtimePublishMessage($pdo,$tid,$messageId,['channel'=>'admin','sender'=>'user']);
    zynkoRealtimePublish($pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'channel'=>'admin','reason'=>'agent_message','message_id'=>$messageId],'conversation',(string)$cid);
    $pdo->commit();
   }catch(Throwable $messageError){if($pdo->inTransaction())$pdo->rollBack();foreach($forwardFiles as $path)unlink($path);if($messageError instanceof PDOException&&($messageError->errorInfo[0]??null)==='23000')$repeat();throw $messageError;}
   if($uploadMarkers)InboxSendMedia::forgetUploads($uploadMarkers);
   if(isset($sendDraft))$sendDraft->clear();
   try{
    $dq=$pdo->prepare('SELECT c.channel_id,ch.type FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=?');$dq->execute([$cid,$tid]);$dc=$dq->fetch();
    if($dc && !in_array((string)$dc['type'],['webchat','email'],true)){
      $sent=(new ChannelProviderGateway($pdo,$root))->dispatchByConversation($tid,$cid,$messageId);
      if(!$sent[0])throw new RuntimeException((string)$sent[1]);
    }
   }catch(Throwable $dispatchError){$pdo->prepare("UPDATE messages SET status='failed' WHERE id=? AND tenant_id=? AND status='queued' AND NOT EXISTS (SELECT 1 FROM channel_outbox WHERE message_id=?)")->execute([$messageId,$tid,$messageId]);jsonOut(false,'El mensaje quedó guardado. Revisa el estado antes de reenviar: '.$dispatchError->getMessage(),['message_id'=>$messageId,'message'=>zynkoRealtimeMessage($pdo,$tid,$messageId)]);}
   if($body!==''&&$structured===null&&!$forwardId){
    try{
     $bp=$pdo->prepare('SELECT handoff_rules_json FROM bot_profiles WHERE tenant_id=? LIMIT 1');$bp->execute([$tid]);$learnCfg=json_decode((string)($bp->fetchColumn()?:'{}'),true)?:[];
     if(($learnCfg['learn_mode']??'review')==='review'){
      $pdo->exec("CREATE TABLE IF NOT EXISTS nivo_learning_queue (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,conversation_id BIGINT UNSIGNED NULL,channel_type VARCHAR(40) NULL,question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,normalized_question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,suggested_answer TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,source_hint VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,occurrences INT UNSIGNED NOT NULL DEFAULT 1,status ENUM('pending','review','approved','rejected') NOT NULL DEFAULT 'pending',first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,reviewed_by BIGINT UNSIGNED NULL,reviewed_at DATETIME NULL,INDEX idx_nivo_learning_tenant_status(tenant_id,status,last_seen_at),INDEX idx_nivo_learning_conversation(tenant_id,conversation_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $iq=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in' AND body IS NOT NULL ORDER BY id DESC LIMIT 1");$iq->execute([$tid,$cid]);$question=trim((string)($iq->fetchColumn()?:''));
      if($question!==''){
       $normLearn=mb_strtolower($question,'UTF-8');$normLearn=strtr($normLearn,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);$normLearn=preg_replace('/\s+/u',' ',trim($normLearn))?:trim($normLearn);
       $lq=$pdo->prepare("SELECT id FROM nivo_learning_queue WHERE tenant_id=? AND normalized_question=? AND status IN ('pending','review') ORDER BY id DESC LIMIT 1");$lq->execute([$tid,mb_substr($normLearn,0,1200)]);$learnId=(int)($lq->fetchColumn()?:0);
       if($learnId)$pdo->prepare("UPDATE nivo_learning_queue SET suggested_answer=?,status='review',conversation_id=?,occurrences=GREATEST(occurrences,1),last_seen_at=NOW() WHERE id=? AND tenant_id=?")->execute([mb_substr($body,0,10000),$cid,$learnId,$tid]);
       else $pdo->prepare("INSERT INTO nivo_learning_queue(tenant_id,conversation_id,channel_type,question,normalized_question,suggested_answer,source_hint,status) SELECT ?,?,ch.type,?,?,?,?, 'review' FROM conversations c JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=? LIMIT 1")->execute([$tid,$cid,mb_substr($question,0,1200),mb_substr($normLearn,0,1200),mb_substr($body,0,10000),'human-agent',$cid,$tid]);
      }
     }
    }catch(Throwable $ignore){}
   }
   jsonOut(true,'Mensaje preparado para envío por el canal.',['media'=>$media,'message_id'=>$messageId,'message'=>zynkoRealtimeMessage($pdo,$tid,$messageId)]);
  }
  if($action==='nivo_alias_add'){if(!isPlatformOwner())throw new RuntimeException('Solo la empresa principal puede configurar agentes de demostración.');$name=trim($_POST['display_name']??'');if($name==='')throw new RuntimeException('Ingresa un nombre.');$pdo->prepare('INSERT INTO nivo_agent_aliases(tenant_id,display_name,active) VALUES(?,?,1)')->execute([$tid,$name]);jsonOut(true,'Agente de demostración agregado.');}
  if($action==='nivo_alias_delete'){if(!isPlatformOwner())throw new RuntimeException('Acción no autorizada.');$pdo->prepare('DELETE FROM nivo_agent_aliases WHERE id=? AND tenant_id=?')->execute([(int)($_POST['alias_id']??0),$tid]);jsonOut(true,'Agente eliminado.');}
  if(in_array($action,['attention_hold','identity_refresh'],true)){
   assertAuthCsrf();
   if(!$requestedCid||zynkoIsImpersonating()||!in_array($_SESSION['user']['role']??'',['admin','owner','agent','supervisor'],true))jsonOut(false,'No autorizado.');
   $cid=$requestedCid;
   if($action==='identity_refresh'){
    $ok=OmniIdentity::refresh($pdo,$tid,$cid,$environment);
    jsonOut($ok,$ok?'Perfil actualizado.':'Perfil en caché o sin autorización del proveedor.',['conversation_id'=>$cid]);
   }
   zynkoPlanRequireModule($planCtx,'chatbot');
   $op=$_POST['operation']??'';
   if(!in_array($op,['manual','resume'],true))jsonOut(false,'Acción no válida.');
   $pdo->beginTransaction();
   try{
    $s=NivoAttention::state($pdo,$tid,$cid,true);
    if(!$s['configured'])throw new RuntimeException('Configure primero la política.');
    NivoAttention::hold($pdo,$tid,$cid,$op==='resume'?'':'manual');
    $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,?,?)')
        ->execute([$tid,$cid,$_SESSION['user']['id'],'nivo_'.$op,'{}']);
    $s=NivoAttention::state($pdo,$tid,$cid);
    $pdo->commit();
   }catch(Throwable $e){$pdo->rollBack();throw $e;}
   zynkoRealtimePublishSafe($pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'reason'=>'attention'],'conversation',(string)$cid);
   jsonOut(true,'Atención actualizada.',['conversation_id'=>$cid,'allowed'=>$s['allowed'],'paused'=>$s['paused']]);
  }
  if($action==='contact_update'){
   assertAuthCsrf();$contact=(int)($_POST['contact_id']??0);$cid=(int)($_POST['conversation_id']??0);$mode=(string)($_POST['profile_mode']??'');if(in_array($mode,['rename','save'],true)){
    $name=mb_substr(trim((string)($_POST['name']??'')),0,160);if($name==='')throw new RuntimeException('El nombre del contacto es obligatorio.');
    $pdo->beginTransaction();try{$q=$pdo->prepare('SELECT ct.id FROM contacts ct JOIN conversations c ON c.contact_id=ct.id AND c.tenant_id=ct.tenant_id WHERE ct.id=? AND ct.tenant_id=? AND c.id=? AND c.deleted_at IS NULL FOR UPDATE');$q->execute([$contact,$tid,$cid]);if(!$q->fetchColumn())throw new RuntimeException('Contacto no disponible.');
    $pdo->prepare("UPDATE contacts SET commercial_revision=commercial_revision+1,custom_fields=JSON_SET(COALESCE(custom_fields,JSON_OBJECT()),'$.agent_named',1) WHERE id=? AND tenant_id=?")->execute([$contact,$tid]);
    if($mode==='save')$pdo->prepare("UPDATE contacts SET name=?,custom_fields=JSON_SET(COALESCE(custom_fields,JSON_OBJECT()),'$.inbox_saved',true) WHERE id=? AND tenant_id=?")->execute([$name,$contact,$tid]);else $pdo->prepare('UPDATE contacts SET name=? WHERE id=? AND tenant_id=?')->execute([$name,$contact,$tid]);
    $pdo->prepare('INSERT INTO contact_activity(tenant_id,contact_id,user_id,action,detail) VALUES(?,?,?,?,?)')->execute([$tid,$contact,(int)$_SESSION['user']['id'],$mode==='save'?'contact.saved':'contact.renamed',$name]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    zynkoRealtimePublishSafe($pdo,$tid,'contact.updated',['contact_id'=>$contact,'conversation_id'=>$cid],'contact',(string)$contact);jsonOut(true,$mode==='save'?'Contacto guardado.':'Contacto renombrado.');}
   $name=mb_substr(trim((string)($_POST['name']??'')),0,160);$email=mb_substr(trim((string)($_POST['email']??'')),0,190);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Correo electrónico inválido.');$priority=(string)($_POST['priority']??'normal');
   if(!in_array($priority,['low','normal','high','urgent'],true))$priority='normal';if($name==='')throw new RuntimeException('El nombre del contacto es obligatorio.');
   $q=$pdo->prepare('SELECT ct.id,ch.type FROM contacts ct JOIN conversations c ON c.contact_id=ct.id AND c.tenant_id=ct.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE ct.id=? AND ct.tenant_id=? AND c.id=? AND c.deleted_at IS NULL');$q->execute([$contact,$tid,$cid]);$found=$q->fetch();if(!$found)throw new RuntimeException('Contacto no disponible.');
   $pdo->beginTransaction();try{
    $pdo->prepare("UPDATE contacts SET name=?,email=?,commercial_revision=commercial_revision+1,custom_fields=JSON_SET(COALESCE(custom_fields,JSON_OBJECT()),'$.agent_named',1,'$.inbox_saved',true) WHERE id=? AND tenant_id=?")->execute([$name,$email?:null,$contact,$tid]);
    $pdo->prepare('UPDATE conversations SET priority=? WHERE id=? AND tenant_id=? AND contact_id=?')->execute([$priority,$cid,$tid,$contact]);
    $pdo->prepare('INSERT INTO contact_activity(tenant_id,contact_id,user_id,action,detail) VALUES(?,?,?,?,?)')->execute([$tid,$contact,(int)$_SESSION['user']['id'],'contact.updated','Perfil y prioridad actualizados']);$pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
   zynkoRealtimePublishSafe($pdo,$tid,'contact.updated',['contact_id'=>$contact,'conversation_id'=>$cid],'contact',(string)$contact);jsonOut(true,'Contacto guardado.');
  }

  if($action==='conversation_mark_state'){
    $cid=(int)($_POST['conversation_id']??0);$op=trim((string)($_POST['conversation_action']??''));$uid=(int)$_SESSION['user']['id'];
    $q=$pdo->prepare('SELECT c.id,c.status,c.archived_at,c.deleted_at,c.contact_id,ch.type channel_type FROM conversations c JOIN channels ch ON ch.id=c.channel_id WHERE c.id=? AND c.tenant_id=? LIMIT 1');$q->execute([$cid,$tid]);$conv=$q->fetch();if(!$conv||!empty($conv['deleted_at']))throw new RuntimeException('Conversación no disponible.');
    if($op==='read'){
      assertAuthCsrf();
      if(isset($_POST['notice_message'])){
        $mid=(int)$_POST['notice_message'];
        if(zynkoIsImpersonating()||!hash_equals("$tid:$uid",(string)($_POST['notice_scope']??''))||!zynkoInboxNotificationContext($pdo,$tid,$cid,$mid))throw new RuntimeException('Conversación no disponible.');
        $pdo->prepare("UPDATE conversations SET unread_count=LEAST(unread_count,(SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in' AND id>?)) WHERE id=? AND tenant_id=?")->execute([$tid,$cid,$mid,$cid,$tid]);
      }else $pdo->prepare('UPDATE conversations SET unread_count=0 WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);
      $msg='Conversación marcada como leída.';
    }
    elseif($op==='unread'){$pdo->prepare('UPDATE conversations SET unread_count=GREATEST(unread_count,1) WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);$msg='Conversación marcada como no leída.';}
    elseif($op==='resolve'){
      $pdo->prepare("UPDATE conversations SET status='resolved',unread_count=0 WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);
      if(($conv['channel_type']??'')==='webchat'){
        $vq=$pdo->prepare('SELECT id FROM webchat_visitors WHERE tenant_id=? AND conversation_id=? ORDER BY id DESC LIMIT 1');$vq->execute([$tid,$cid]);$visitorId=(int)($vq->fetchColumn()?:0);
        $pdo->prepare("INSERT INTO conversation_surveys(tenant_id,conversation_id,visitor_id,requested_at) VALUES(?,?,NULLIF(?,0),NOW()) ON DUPLICATE KEY UPDATE visitor_id=COALESCE(VALUES(visitor_id),visitor_id),rating=NULL,comment=NULL,requested_at=NOW(),responded_at=NULL")->execute([$tid,$cid,$visitorId]);
        $closeText='La atención fue finalizada por nuestro equipo. Gracias por conversar con nosotros. Si quieres, puedes calificar tu experiencia desde NIVO Web Chat.';
        $last=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' ORDER BY id DESC LIMIT 1");$last->execute([$tid,$cid]);
        if(trim((string)($last->fetchColumn()?:''))!==$closeText)$pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','system','text',?,'sent',NOW())")->execute([$tid,$cid,uuid4(),$closeText]);
      }
      $msg='Chat finalizado correctamente.';
    }
    elseif($op==='reopen'){$pdo->prepare("UPDATE conversations SET status='open',archived_at=NULL WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);$msg='Conversación reabierta.';}
    elseif($op==='archive'){$pdo->prepare("UPDATE conversations SET archived_at=NOW() WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);$msg='Conversación archivada. Puedes restaurarla desde el filtro Archivadas.';}
    elseif($op==='restore'){$pdo->prepare("UPDATE conversations SET archived_at=NULL,status=IF(status='closed','open',status) WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);$msg='Conversación restaurada.';}
    else throw new RuntimeException('Acción de conversación no válida.');
    $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,?,?)')->execute([$tid,$cid,$uid,$op,json_encode(['status_before'=>$conv['status']],JSON_UNESCAPED_UNICODE)]);
    zynkoRealtimePublish($pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'action'=>$op],'conversation',(string)$cid);jsonOut(true,$msg);
  }
  if($action==='conversation_secure_delete'){
    $cid=(int)($_POST['conversation_id']??0);$password=(string)($_POST['password']??'');$uid=(int)$_SESSION['user']['id'];$role=(string)($_SESSION['user']['role']??'');
    if(!in_array($role,['owner','admin'],true))throw new RuntimeException('Solo un administrador u owner puede eliminar conversaciones.');
    if($password==='')throw new RuntimeException('Escribe tu contraseña para autorizar la eliminación.');
    $q=$pdo->prepare('SELECT password_hash FROM users WHERE id=? AND status=\'active\' LIMIT 1');$q->execute([$uid]);$hash=(string)($q->fetchColumn()?:'');if($hash===''||!password_verify($password,$hash))throw new RuntimeException('La contraseña de autorización no es correcta.');
    $q=$pdo->prepare('SELECT id,status FROM conversations WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$cid,$tid]);$conv=$q->fetch();if(!$conv)throw new RuntimeException('Conversación no disponible.');
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE conversations SET deleted_at=NOW(),deleted_by=?,archived_at=COALESCE(archived_at,NOW()),status='closed',unread_count=0 WHERE id=? AND tenant_id=?")->execute([$uid,$cid,$tid]);
    $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json) VALUES(?,?,?,?,?)')->execute([$tid,$cid,$uid,'delete',json_encode(['soft_delete'=>true,'status_before'=>$conv['status']],JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();zynkoRealtimePublish($pdo,$tid,'conversation.deleted',['conversation_id'=>$cid],'conversation',(string)$cid);jsonOut(true,'Conversación eliminada de forma segura. El historial queda protegido para auditoría.');
  }
if($action==='contact_categories_list'){
    $q=$pdo->prepare('SELECT id,name FROM contact_categories WHERE tenant_id=? AND active=1 ORDER BY name,id');
    $q->execute([$tid]);
    jsonOut(true,'Categorías disponibles.',['categories'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
  }
  if($action==='category_add'){$name=trim($_POST['category_name']??'');if($name==='')throw new RuntimeException('Escribe el nombre de la categoría.');$pdo->prepare('INSERT INTO contact_categories(tenant_id,name,color) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active=1')->execute([$tid,$name,'#14b8a6']);$createdCategory=$pdo->prepare('SELECT id,name FROM contact_categories WHERE tenant_id=? AND name=? LIMIT 1');$createdCategory->execute([$tid,$name]);$categoryRow=$createdCategory->fetch(PDO::FETCH_ASSOC);jsonOut(true,'Categoría creada.',['category_id'=>(int)($categoryRow['id']??0),'category_name'=>(string)($categoryRow['name']??$name)]);}
  if($action==='contact_categories_save'){$conversation=(int)($_POST['conversation_id']??0);$ids=array_values(array_unique(array_map('intval',$_POST['categories']??[])));$q=$pdo->prepare('SELECT id FROM conversations WHERE id=? AND tenant_id=? AND deleted_at IS NULL');$q->execute([$conversation,$tid]);if(!$q->fetchColumn())throw new RuntimeException('Conversación no disponible.');$pdo->beginTransaction();$pdo->prepare('DELETE ccm FROM conversation_category_map ccm JOIN contact_categories cc ON cc.id=ccm.category_id WHERE ccm.conversation_id=? AND cc.tenant_id=?')->execute([$conversation,$tid]);$ins=$pdo->prepare('INSERT INTO conversation_category_map(conversation_id,category_id) SELECT ?,id FROM contact_categories WHERE id=? AND tenant_id=?');foreach($ids as $id)if($id>0)$ins->execute([$conversation,$id,$tid]);$pdo->commit();jsonOut(true,'Categorías de la conversación actualizadas.');}
  if($action==='followup_seen'){
    $q=$pdo->prepare("UPDATE conversation_followup_delivery d JOIN conversation_followups f ON f.id=d.followup_id AND f.tenant_id=d.tenant_id SET d.state='seen',d.updated_utc=UTC_TIMESTAMP() WHERE d.tenant_id=? AND d.user_id=? AND COALESCE(f.conversation_id,0)=? AND d.followup_id=? AND d.medium='internal' AND d.state='ready'");
    $q->execute([$tid,(int)$_SESSION['user']['id'],$requestedCid,(int)$_POST['followup_id']]);
    jsonOut($q->rowCount()===1,'Seguimiento');
  }
  if($action==='followup_save'){
    require_once dirname(__DIR__).'/app/Support/InboxFollowup.php';
    assertAuthCsrf();
    $role=$_SESSION['user']['role']??'';
    if(zynkoIsImpersonating()||!in_array($role,ClientDirectory::ROLES,true)){http_response_code(403);jsonOut(false,'Acceso no autorizado.');}
    $id=InboxFollowup::save($pdo,$tid,(int)$_SESSION['user']['id'],$_POST,in_array($role,['owner','admin','supervisor'],true));
    jsonOut(true,'Seguimiento programado.',['followup_id'=>$id]);
  }
  if($action==='conversation_note_add'){$cid=(int)($_POST['conversation_id']??0);$body=trim($_POST['note']??'');if($body==='')throw new RuntimeException('Escribe una nota interna.');$pdo->prepare('INSERT INTO conversation_notes(tenant_id,conversation_id,user_id,body) VALUES(?,?,?,?)')->execute([$tid,$cid,(int)$_SESSION['user']['id'],$body]);jsonOut(true,'Nota interna agregada.');}
  if($action==='conversation_snapshot'){
   $data=zynkoInboxSnapshot($pdo,$tid,(int)($_POST['conversation_id']??0),(int)$_SESSION['user']['id']);
   header('Content-Type: application/json; charset=utf-8');
   header('Cache-Control: no-store, private');
   echo json_encode(['ok'=>(bool)$data,'data'=>$data],JSON_INVALID_UTF8_SUBSTITUTE);
   exit;
  }
  if($action==='knowledge_site_add'){$svc=new NivoWebsiteKnowledgeService($pdo,$root);$id=$svc->create($tid,$_POST);$sync=!empty($_POST['sync_now']);$data=['website_id'=>$id];if($sync)$data=array_merge($data,$svc->sync($tid,$id));jsonOut(true,$sync?'Fuente web creada y sincronizada.':'Fuente web creada. Puedes sincronizarla cuando quieras.',$data);}
  if($action==='knowledge_site_update'){$id=(int)($_POST['website_id']??0);if(!$id)throw new RuntimeException('Fuente web inválida.');$svc=new NivoWebsiteKnowledgeService($pdo,$root);$svc->update($tid,$id,$_POST);jsonOut(true,'Fuente web actualizada.');}
  if($action==='knowledge_site_sync'){$id=(int)($_POST['website_id']??0);if(!$id)throw new RuntimeException('Fuente web inválida.');$svc=new NivoWebsiteKnowledgeService($pdo,$root);$data=$svc->sync($tid,$id);jsonOut(true,'Fuente web sincronizada: '.(int)$data['pages'].' página(s) aprendidas.',$data);}
  if($action==='knowledge_site_delete'){$id=(int)($_POST['website_id']??0);if(!$id)throw new RuntimeException('Fuente web inválida.');$svc=new NivoWebsiteKnowledgeService($pdo,$root);$svc->delete($tid,$id);jsonOut(true,'Fuente web eliminada junto con el conocimiento sincronizado.');}
  if($action==='knowledge_delete'){$id=(int)($_POST['knowledge_id']??0);$pdo->prepare('DELETE FROM knowledge_sources WHERE id=? AND tenant_id=?')->execute([$id,$tid]);jsonOut(true,'Fuente de conocimiento eliminada.');}
  if($action==='knowledge_add'){$name=trim($_POST['name']??'');$content=trim($_POST['content']??'');if($name===''||$content==='')throw new RuntimeException('Agrega un nombre y contenido para que NIVO aprenda.');$sid=(int)($_POST['solution_id']??0);$mid=(int)($_POST['module_id']??0);
   if($sid){$v=$pdo->prepare('SELECT id FROM nivo_solutions WHERE id=? AND tenant_id=? AND active=1');$v->execute([$sid,$tid]);if(!$v->fetchColumn())throw new RuntimeException('La solución seleccionada no pertenece a esta empresa.');}
   if($mid){$v=$pdo->prepare('SELECT id FROM nivo_solution_modules WHERE id=? AND tenant_id=? AND active=1'.($sid?' AND solution_id=?':''));$args=[$mid,$tid];if($sid)$args[]=$sid;$v->execute($args);if(!$v->fetchColumn())throw new RuntimeException('El módulo seleccionado no pertenece a esta empresa o solución.');}
   $pdo->prepare("INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,content,status,approval_status) VALUES(?,?,?,?,'text',?,'ready','approved')")->execute([$tid,$sid?:null,$mid?:null,$name,$content]);jsonOut(true,'Conocimiento aprobado y publicado en NIVO.');}
  throw new RuntimeException('Acción no disponible.');
 }catch(Throwable $e){
   if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
   if($e instanceof PDOException||!($e instanceof RuntimeException||$e instanceof DomainException||$e instanceof InvalidArgumentException)){
     error_log('ZYNKO admin request: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
     zynkoSessionProblem(500,'INTERNAL_ERROR','No se pudo completar la operación.','The operation could not be completed.');
   }
   jsonOut(false,$e->getMessage());
 }
}
function decryptSecret(?string $cipher,string $purpose='system'): string {
  return ZynkoSecrets::open($cipher,envConfig(zynkoEnvFile(dirname(__DIR__))),$purpose,true);
}
function resetEmailSend(array $user, string $url): array
{
    global $root;

    $pdo = appDb();
    $tenantId = (int)$user['tenant_id'];
    $recipient = trim((string)($user['email'] ?? ''));

    require_once $root . '/app/Services/NotificationService.php';

    try {
        $notifications = new NotificationService($pdo, $root);
        return $notifications->sendPasswordReset($tenantId, $recipient, $url);
    } catch (Throwable $e) {
        // El flujo público mantiene su respuesta genérica por seguridad.
        error_log('ZYNKO: error al procesar el correo de recuperación.');
        return ['success'=>false,'message'=>'No se pudo procesar el correo de recuperación. Revise el historial de correo.'];
    }
}
/** Create a fresh recovery link, keeping the previous valid link if delivery fails. */
function zynkoIssuePasswordReset(array $recipient): void
{
    $base=ZynkoTransport::recoveryBase(envConfig(zynkoEnvFile(dirname(__DIR__))));
    $db=appDb();
    $user=(int)$recipient['id'];
    $token=bin2hex(random_bytes(32));
    $lock='zynko_reset_'.$user;
    $stmt=$db->prepare('SELECT GET_LOCK(?,0)');$stmt->execute([$lock]);
    if((int)$stmt->fetchColumn()!==1)throw new RuntimeException('Ya se está procesando un enlace de recuperación.');
    try{
        $q=$db->prepare('SELECT 1 FROM password_reset_tokens WHERE user_id=? AND created_at>NOW()-INTERVAL 60 SECOND LIMIT 1');
        $q->execute([$user]);
        if($q->fetchColumn())throw new RuntimeException('Espera un minuto antes de solicitar otro enlace.');
        $db->prepare('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))')
           ->execute([$user,hash('sha256',$token)]);
        $id=(int)$db->lastInsertId();
        $result=resetEmailSend($recipient,$base.'?page=reset-password#token='.$token);
        if(empty($result['success'])){
            $db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE id=? AND user_id=?')->execute([$id,$user]);
            throw new RuntimeException('No se pudo enviar el enlace de restablecimiento.');
        }
        $db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND id<? AND used_at IS NULL')->execute([$user,$id]);
    }finally{
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

function zynkoInviteNewUser(int $userId,int $tenantId,string $email): bool
{
    try {
        zynkoIssuePasswordReset(['id'=>$userId,'tenant_id'=>$tenantId,'email'=>$email]);
        return true;
    } catch (Throwable $error) {
        return false;
    }
}

$isRecoveryRequest=in_array($page,['forgot-password','reset-password'],true)||
    (($_SERVER['REQUEST_METHOD']??'')==='POST'&&in_array($_POST['action']??null,['forgot_password','reset_password'],true));
if($isRecoveryRequest){
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    if(($initialEnvironment['APP_ENV']??'production')==='production'&&!$secureSessionTransport){
        http_response_code(403);
        exit(zynkoUiText('La recuperación requiere una conexión HTTPS.'));
    }
}
$resetMessage='';$resetError='';
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='forgot_password'){
    $resetMessage='Si el correo está registrado, recibirás un enlace para restablecer la contraseña.';
    try{
        assertAuthCsrf();
        $email=mb_strtolower(trim((string)($_POST['email']??'')));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Correo inválido.');
        $security=zynkoAccountSecurity();
        if($security->allowAttempt('password-reset-ip',$_SERVER['REMOTE_ADDR']??'',10) &&
            $security->allowAttempt('password-reset-email',$email,3)){
            $q=appDb()->prepare("SELECT u.id,u.email,tu.tenant_id FROM users u JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id WHERE u.email=? AND u.status='active' AND t.status NOT IN ('closed','suspended') ORDER BY tu.is_owner DESC,tu.tenant_id LIMIT 1");
            $q->execute([$email]);
            if($recipient=$q->fetch())zynkoIssuePasswordReset($recipient);
        }
    }catch(Throwable $error){}
}
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='reset_password'){
    $db=appDb();
    try{
        assertAuthCsrf();
        $token=(string)($_POST['token']??'');
        $pass=(string)($_POST['password']??'');
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new RuntimeException('El enlace es inválido o ya venció.');
        ZynkoPasswords::validate($pass);
        if($pass!==($_POST['password_confirm']??null))throw new RuntimeException('Las contraseñas no coinciden.');
        $digest=hash('sha256',$token);
        $lookup=$db->prepare('SELECT user_id FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()');
        $lookup->execute([$digest]);$user=(int)$lookup->fetchColumn();
        if(!$user)throw new RuntimeException('El enlace es inválido o ya venció.');
        $hash=ZynkoPasswords::hash($pass);
        $db->beginTransaction();
        $lock=$db->prepare("SELECT id FROM users WHERE id=? AND status='active' FOR UPDATE");
        $lock->execute([$user]);
        if(!$lock->fetchColumn())throw new RuntimeException('El enlace es inválido o ya venció.');
        $q=$db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND token_hash=? AND used_at IS NULL AND expires_at>NOW()');
        $q->execute([$user,$digest]);
        if($q->rowCount()!==1)throw new RuntimeException('El enlace es inválido o ya venció.');
        $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$hash,$user]);
        $db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$user]);
        $db->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$user]);
        $db->prepare('DELETE FROM account_recognized_devices WHERE user_id=?')->execute([$user]);
        $db->commit();
        zynkoNotifyPasswordChanged($user);$resetMessage='Contraseña actualizada. Ya puedes iniciar sesión.';
    }catch(Throwable $error){
        if($db->inTransaction())$db->rollBack();
        $resetError=$error instanceof RuntimeException&&!($error instanceof PDOException)?$error->getMessage():'No se pudo restablecer la contraseña.';
    }
}

$emailSettingsMessage=''; $emailSettingsError='';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='notification_settings_save' && isset($_SESSION['user'])) {
 try{if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();$tid=(int)$_SESSION['user']['tenant_id'];$pc=zynkoPlanContext(appDb(),$tid,isPlatformOwner());if(!zynkoPlanAllowsModule($pc,'email'))throw new RuntimeException('La configuración de correo requiere un plan superior.');$cool=max(0,min(120,(int)($_POST['cooldown_minutes']??10)));appDb()->prepare('INSERT INTO notification_runtime_settings(tenant_id,login_enabled,message_enabled,handoff_enabled,critical_enabled,cooldown_minutes) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE login_enabled=VALUES(login_enabled),message_enabled=VALUES(message_enabled),handoff_enabled=VALUES(handoff_enabled),critical_enabled=VALUES(critical_enabled),cooldown_minutes=VALUES(cooldown_minutes)')->execute([$tid,isset($_POST['login_enabled'])?1:0,isset($_POST['message_enabled'])?1:0,isset($_POST['handoff_enabled'])?1:0,isset($_POST['critical_enabled'])?1:0,$cool]);$emailSettingsMessage='Preferencias de notificación guardadas correctamente.';try{zynkoNotifyAdministrativeAction('notification_settings_save',$emailSettingsMessage);}catch(Throwable $mailError){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de configuración de correo.');}}catch(Throwable $e){$emailSettingsError=$e->getMessage();}
}
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='email_inbound_save' && isset($_SESSION['user'])){
  try{$pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();$pc=zynkoPlanContext($pdo,$tid,isPlatformOwner());if(!zynkoPlanAllowsChannel($pc,'email'))throw new RuntimeException('El correo omnicanal no está incluido en tu plan.');$q=$pdo->prepare('SELECT * FROM correo WHERE tenant_id=? AND is_default=1 ORDER BY correo_id DESC LIMIT 1');$q->execute([$tid]);$cfg=$q->fetch();if(!$cfg)throw new RuntimeException('Primero guarda un proveedor de envío SMTP o Microsoft Graph.');$mode=strtoupper(trim((string)($_POST['inbound_method']??'NONE')));if(!in_array($mode,['NONE','IMAP','GRAPH'],true))$mode='NONE';$secure=strtolower((string)($_POST['imap_secure']??'ssl'));if($mode==='IMAP'&&!in_array($secure,['ssl','tls'],true))throw new RuntimeException('IMAP requiere TLS o SSL.');$imapPass=(string)($_POST['imap_password']??'');$imapCipher=$imapPass!==''?encryptSecret($imapPass,'mail'):($cfg['imap_password']??null);$enabled=isset($_POST['inbound_enabled'])&&$mode!=='NONE'?1:0;$pdo->prepare('UPDATE correo SET inbound_method=?,imap_host=?,imap_port=?,imap_secure=?,imap_username=?,imap_password=?,imap_folder=?,inbound_enabled=?,inbound_last_test_status=NULL,inbound_last_test_message=NULL WHERE correo_id=? AND tenant_id=?')->execute([$mode,trim((string)($_POST['imap_host']??'')),max(1,(int)($_POST['imap_port']??993)),$secure,trim((string)($_POST['imap_username']??'')),$imapCipher,trim((string)($_POST['imap_folder']??'INBOX'))?:'INBOX',$enabled,(int)$cfg['correo_id'],$tid]);zynkoSystemLog('info','email_inbound','Configuración de recepción de correo actualizada.',['method'=>$mode,'enabled'=>$enabled]);$emailSettingsMessage='Configuración de recepción guardada. Usa “Probar recepción” para validarla.';try{zynkoNotifyAdministrativeAction('email_inbound_save',$emailSettingsMessage);}catch(Throwable $mailError){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de configuración de correo.');}}catch(Throwable $e){$emailSettingsError=$e->getMessage();zynkoSystemLog('error','email_inbound',get_class($e));}
}
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='email_inbound_test' && isset($_SESSION['user'])){
  try{$pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();$pc=zynkoPlanContext($pdo,$tid,isPlatformOwner());if(!zynkoPlanAllowsChannel($pc,'email'))throw new RuntimeException('El correo omnicanal no está incluido en tu plan.');$q=$pdo->prepare('SELECT * FROM correo WHERE tenant_id=? AND is_default=1 ORDER BY correo_id DESC LIMIT 1');$q->execute([$tid]);$cfg=$q->fetch();if(!$cfg)throw new RuntimeException('Primero guarda el proveedor de correo.');$res=(new InboundEmailService($pdo,$root))->test($cfg);$pdo->prepare('UPDATE correo SET inbound_last_test_at=NOW(),inbound_last_test_status=?,inbound_last_test_message=? WHERE correo_id=?')->execute([$res['ok']?'ok':'error',mb_substr($res['message'],0,500),(int)$cfg['correo_id']]);zynkoSystemLog($res['ok']?'info':'warning','email_inbound',$res['message'],['method'=>$cfg['inbound_method']??'NONE']);jsonOut((bool)$res['ok'],$res['message']);}catch(Throwable $e){zynkoSystemLog('error','email_inbound',get_class($e));jsonOut(false,$e->getMessage());}
}
if($page==='home'&&!isset($_SESSION['user']))zynkoTrackPublicVisit();
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='email_save' && isset($_SESSION['user'])){
  try{if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true))throw new RuntimeException('No autorizado.');assertAuthCsrf();$pdo=appDb();$tid=(int)$_SESSION['user']['tenant_id'];$pc=zynkoPlanContext($pdo,$tid,isPlatformOwner());if(!zynkoPlanAllowsModule($pc,'email'))throw new RuntimeException('La configuración de correo requiere un plan superior.');$method=strtoupper(trim($_POST['method']??'SMTP'));if(!in_array($method,['SMTP','GRAPH'],true))throw new RuntimeException('Método inválido.');$sender=$method==='GRAPH'?trim($_POST['graph_user']??''):trim($_POST['sender']??'');if(!filter_var($sender,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Correo emisor inválido.');$e=envConfig(zynkoEnvFile($root));$hex=$e['APP_KEY']??'';if(!preg_match('/^[a-f0-9]{64}$/i',$hex))throw new RuntimeException('APP_KEY inválida.');$enc=static fn(string $plain)=>encryptSecret($plain,'mail');$type=(int)$pdo->query("SELECT correo_tipo_id FROM correo_tipo WHERE codigo='email_tests' LIMIT 1")->fetchColumn();if(!$type)throw new RuntimeException('Falta el catálogo de correo.');$old=$pdo->prepare('SELECT * FROM correo WHERE tenant_id=? AND is_default=1 ORDER BY correo_id DESC LIMIT 1');$old->execute([$tid]);$old=$old->fetch()?:[];$smtpPass=$_POST['smtp_password']??'';$clientSecret=$_POST['client_secret']??'';$password=$smtpPass!==''?$enc($smtpPass):($old['password']??null);$clientCipher=$clientSecret!==''?$enc($clientSecret):($old['client_secret']??null);$inboundMethod=strtoupper((string)($old['inbound_method']??'NONE'));if(!in_array($inboundMethod,['NONE','IMAP','GRAPH'],true))$inboundMethod='NONE';$imapCipher=$old['imap_password']??null;$imapSecure=strtolower((string)($old['imap_secure']??'ssl'));if(!in_array($imapSecure,['ssl','tls'],true)){$imapSecure='ssl';$inboundMethod='NONE';}$inboundEnabled=(int)($old['inbound_enabled']??0);$pdo->beginTransaction();
$profileData=[
 'correo_tipo_id'=>$type,'nombre'=>'Principal','metodo_envio'=>$method,
 'server'=>trim($_POST['server']??($old['server']??'')),
 'correo'=>$method==='SMTP'?$sender:((($old['metodo_envio']??'')==='SMTP'||!empty($old['server']))?($old['correo']??$sender):$sender),
 'destinatario'=>trim($_POST['recipient']??''),'copia'=>trim($_POST['bcc']??''),'password'=>$password,
 'port'=>(int)($_POST['port']??($old['port']??587)),'smtp_secure'=>strtolower($_POST['smtp_secure']??($old['smtp_secure']??'tls')),
 'tenant_graph_id'=>trim($_POST['graph_tenant']??($old['tenant_graph_id']??'')),'client_id'=>trim($_POST['client_id']??($old['client_id']??'')),
 'client_secret'=>$clientCipher,'graph_user'=>trim($_POST['graph_user']??($old['graph_user']??'')),
 'save_to_sent_items'=>$method==='GRAPH'?(isset($_POST['save_to_sent'])?1:0):(int)($old['save_to_sent_items']??1),
 'inbound_method'=>$inboundMethod,'imap_host'=>trim((string)($old['imap_host']??'')),'imap_port'=>max(1,(int)($old['imap_port']??993)),
 'imap_secure'=>$imapSecure,'imap_username'=>trim((string)($old['imap_username']??'')),'imap_password'=>$imapCipher,
 'imap_folder'=>trim((string)($old['imap_folder']??'INBOX'))?:'INBOX','inbound_enabled'=>$inboundEnabled,'estado'=>1,'is_default'=>1
];
if($method==='GRAPH'&&($profileData['tenant_graph_id']===''||$profileData['client_id']===''||empty($profileData['client_secret'])))throw new RuntimeException('Complete Tenant ID, Client ID y Client Secret de Microsoft Graph.');
if($method==='SMTP'&&($profileData['server']===''||empty($profileData['password'])||$profileData['port']<1||$profileData['port']>65535||!in_array($profileData['smtp_secure'],['tls','ssl'],true)))throw new RuntimeException('Complete servidor, puerto, seguridad y contraseña SMTP.');
$graphChanged=$method==='GRAPH'&&(($old['metodo_envio']??'')!=='GRAPH'||$profileData['tenant_graph_id']!==($old['tenant_graph_id']??'')||$profileData['client_id']!==($old['client_id']??'')||$clientSecret!=='');
$graphInboundChanged=$method==='GRAPH'&&$profileData['graph_user']!==($old['graph_user']??'');
if($graphChanged)$pdo->prepare('UPDATE mail_sender_routes SET verified_at=NULL WHERE tenant_id=?')->execute([$tid]);
if(($graphChanged||$graphInboundChanged)&&$inboundMethod==='GRAPH'){$profileData['inbound_last_test_status']=null;$profileData['inbound_last_test_message']=null;$profileData['inbound_last_test_at']=null;}
$keys=array_keys($profileData);$vals=array_values($profileData);
$pdo->prepare('UPDATE correo SET is_default=0 WHERE tenant_id=?')->execute([$tid]);
if(!empty($old['correo_id'])&&($old['metodo_envio']??'')===$method){$assign=implode(',',array_map(fn($k)=>$k.'=?',$keys));$pdo->prepare('UPDATE correo SET '.$assign.' WHERE correo_id=? AND tenant_id=?')->execute(array_merge($vals,[(int)$old['correo_id'],$tid]));}
else{$pdo->prepare('INSERT INTO correo(tenant_id,'.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys)+1,'?')).')')->execute(array_merge([$tid],$vals));}
$pdo->prepare("INSERT INTO notification_preferences(tenant_id,correo_tipo_id,email_enabled,in_app_enabled) SELECT ?,correo_tipo_id,1,1 FROM correo_tipo WHERE activo=1 ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)")->execute([$tid]);$pdo->commit();$emailSettingsMessage='Configuración de correo guardada correctamente.';try{zynkoNotifyAdministrativeAction('email_save',$emailSettingsMessage);}catch(Throwable $mailError){zynkoSystemLog('error','email_notifications','No se pudo procesar el aviso de configuración de correo.');}}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$emailSettingsError=$e->getMessage();}
}
if($page==='logout'){
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
    try { assertAuthCsrf(); } catch (RuntimeException $e) { http_response_code(403); exit; }
    zynkoClearAuthentication(true);header('Location: ?page=login');exit;
}
$allowed=['home','login','register','verify-email','forgot-password','reset-password','dashboard','inbox','clients','channels','webchat','users','companies','chatbot','automations','integrations','billing','email','settings','onboarding','surveys','documentation','logs','public-showcase','security','incidents'];if(!in_array($page,$allowed,true))$page='dashboard';$publicPages=['home','login','register','verify-email','forgot-password','reset-password'];if(!in_array($page,$publicPages,true)&&!isset($_SESSION['user'])){header('Location: ?page=login');exit;}if(in_array($page,$publicPages,true)&&isset($_SESSION['user'])&&!in_array($page,['home','reset-password'],true)){header('Location: ?page=dashboard');exit;}if($page==='companies'&&!isPlatformOwner()){header('Location: ?page=dashboard');exit;}if($page==='public-showcase'&&!isMainOwnerOnly()){header('Location: ?page=dashboard');exit;}if($page==='incidents'){
    if(!zynkoCanViewIncidents()){http_response_code(403);exit('No autorizado.');}
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')zynkoHandleIncidentPost();
}
if(isset($_SESSION['user'])&&!in_array($page,$publicPages,true)&&!isPlatformOwner()){$pagePlan=zynkoPlanContext(appDb(),(int)$_SESSION['user']['tenant_id'],false);if(!in_array($page,['security','incidents'],true)&&!zynkoPlanAllowsPage($pagePlan,$page)){http_response_code(403);$lockedPage=$page;require $root.'/app/Views/upgrade.php';exit;}}if($page==='integrations'&&($_GET['api_history_fragment']??'')==='1'){
  if(!zynkoCanReadAdministrativeHistory()||(!isPlatformOwner()&&!zynkoPlanAllowsPage(zynkoPlanContext(appDb(),(int)$_SESSION['user']['tenant_id']),$page))){http_response_code(403);exit('No autorizado.');}
  header('Cache-Control: no-store, private');
  require $root.'/app/Views/partials/api_history.php';exit;
}
if(in_array($page,['integrations','email','logs'],true)&&!zynkoCanReadAdministrativeHistory()){
    http_response_code(403);exit(zynkoUiText('No autorizado.'));
}
if($page==='inbox'){
    // Do not commit the page or a navigation fragment before the thread has rendered.
    $bufferLevel=ob_get_level();
    ob_start();
    try{
        require $root.'/app/Views/inbox.php';
        ob_end_flush();
    }catch(Throwable $error){
        while(ob_get_level()>$bufferLevel)ob_end_clean();
        $sqlState=$error instanceof PDOException ? (string)($error->errorInfo[0]??'') : '';
        $driverCode=$error instanceof PDOException ? (int)($error->errorInfo[1]??0) : 0;
        error_log('ZYNKO inbox render: '.get_class($error).' at '.basename($error->getFile()).':'.$error->getLine()
            .(preg_match('/^[A-Z0-9]{5}$/D',$sqlState)?' SQLSTATE '.$sqlState.' driver '.$driverCode:''));
        http_response_code(503);
        header('Cache-Control: private, no-store');
        header('Content-Type: text/plain; charset=utf-8');
        echo zynkoLanguage()==='en'?'The inbox is temporarily unavailable.':'La Bandeja no está disponible temporalmente.';
    }
    exit;
}
require $root.'/app/Views/'.$page.'.php';
