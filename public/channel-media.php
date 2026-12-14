<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));
require_once __DIR__.'/../app/Support/ConversationAttachment.php';
require_once __DIR__ . '/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/AdminSession.php';

$root=dirname(__DIR__);
require_once $root.'/app/Services/ChannelProviderGateway.php';
require_once $root.'/app/Services/AccountSecurity.php';
ini_set('session.use_strict_mode','1');session_start();
$user=$_SESSION['user']??[];$sid=(int)($_SESSION['zynko_session_row_id']??0);$delegated=$_SESSION['zynko_platform_context']??null;$factorUser=(int)($_SESSION['zynko_factor_user']??0);$lastActivity=(int)($_SESSION['zynko_last_activity']??0);
$sessionContext=zynkoSessionContext();
$remaining=zynkoSessionRemaining();
session_write_close();
$tid=(int)($user['tenant_id']??0);$uid=(int)($user['id']??0);$mid=(int)($_GET['message_id']??0);$index=(int)($_GET['index']??0);
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
if(!$tid||!$uid||$lastActivity<=0||$remaining<=0)zynkoSessionProblem(401,'SESSION_EXPIRED','Tu sesión venció. Inicia sesión nuevamente.','Your session expired. Sign in again.');
$expected=(string)($_SERVER['HTTP_X_ZYNKO_SESSION_CONTEXT']??'');
if($expected!==''&&!hash_equals($sessionContext,$expected))zynkoSessionProblem(409,'SESSION_CHANGED','La sesión o la empresa cambió.','The session or company changed.');
if(!$mid||$index<0){http_response_code(404);exit;}
try{
 $env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
 $pdo=new PDO('mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??3306).';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4',$env['DB_USERNAME']??'root',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $check=$pdo->prepare("SELECT tu.role_code FROM tenant_users tu JOIN users u ON u.id=tu.user_id JOIN tenants t ON t.id=tu.tenant_id WHERE tu.tenant_id=? AND tu.user_id=? AND u.status='active' AND t.status NOT IN ('suspended','closed')");
 $check->execute([$tid,$uid]);$role=$check->fetchColumn();if($role===false)throw new RuntimeException();
 require_once $root.'/app/Support/Plan.php';
 $platform=in_array($role,['owner','admin'],true) && $tid===zynkoPlatformTenantId($pdo);
 if (!zynkoPlanAllowsModule(zynkoPlanContext($pdo,$tid,$platform),'inbox')) throw new RuntimeException();
 $security=new AccountSecurity($pdo);
 $hasFactor=$security->hasAuthenticator($uid);
 if(($hasFactor&&$factorUser!==$uid)||(!$hasFactor&&($security->enrollmentPending($uid)||$security->requiresEnrollment($tid,$role))))throw new RuntimeException();
 $sessionUser=$delegated?(int)$delegated['user']['id']:$uid;
 $sessionId=$delegated?(int)$delegated['session_row_id']:$sid;
 $check=$pdo->prepare('SELECT 1 FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>NOW()');$check->execute([$sessionId,$sessionUser]);
 if(!$check->fetchColumn())zynkoSessionProblem(401,'SESSION_EXPIRED','Tu sesión venció. Inicia sesión nuevamente.','Your session expired. Sign in again.');
 $q=$pdo->prepare('SELECT ch.*,m.media_json,c.id media_conversation_id FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id WHERE m.id=? AND m.tenant_id=? AND m.meta_coexistence_revoked=0 AND c.api_only=0 AND c.deleted_at IS NULL');$q->execute([$mid,$tid]);$ch=$q->fetch();if(!$ch)throw new RuntimeException();
 if(!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tid,$platform),(string)$ch['type']))throw new RuntimeException();
 $f=(json_decode((string)$ch['media_json'],true)?:[])[$index]??null;if(!is_array($f))throw new RuntimeException();
 if(!empty($f['provider_id'])){$r=(new ChannelProviderGateway($pdo,$root))->downloadProviderMedia($ch,(string)$f['provider_id']);}
 else{$u=(string)($f['url']??'');$path=ConversationAttachment::path($root,$u,$tid,(int)$ch['media_conversation_id']);if(!$path)throw new RuntimeException();$r=['mime'=>AttachmentMime::file($path),'bytes'=>file_get_contents($path)];}
 $mime=(string)$r['mime'];if(!preg_match('#^(image/(jpeg|png|gif|webp)|audio/[a-z0-9.+-]+|video/[a-z0-9.+-]+|application/pdf)$#iD',$mime))$mime='application/octet-stream';
 $name=preg_replace('/[^A-Za-z0-9_.-]/','_',basename((string)($f['name']??'attachment')))?:'attachment';
 if(isset($_GET['download'])){
    $pdo->prepare('INSERT INTO conversation_audit_logs(tenant_id,conversation_id,user_id,action,details_json)
        VALUES(?,?,?,?,?)')->execute([$tid,$ch['media_conversation_id'],$uid,'message_attachment_download',
        json_encode(['message_id'=>$mid,'index'=>$index],JSON_THROW_ON_ERROR)]);
 }
 header('Content-Type: '.$mime);header('Content-Disposition: '.((str_starts_with($mime,'image/')||$mime==='application/pdf')&&!isset($_GET['download'])?'inline':'attachment').'; filename="'.$name.'"');header('Content-Length: '.strlen($r['bytes']));echo $r['bytes'];
}catch(Throwable $e){http_response_code(404);}
