<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));
require_once __DIR__.'/../app/Services/NivoAttention.php';
require_once __DIR__.'/../app/Services/OmniIdentity.php';
require_once __DIR__.'/../app/Support/ConversationAttachment.php';
require_once __DIR__ . '/../app/Support/Environment.php';
$root=dirname(__DIR__);require_once $root.'/app/Support/Realtime.php';require_once $root.'/app/Support/Plan.php';require_once $root.'/app/Support/Cors.php';require_once $root.'/app/Services/NivoEngine.php';
require_once $root.'/app/Support/WebchatSite.php';
require_once $root.'/app/Services/AutomationEngine.php';
require_once $root.'/app/Support/ZynkoVisitorTokens.php';
require_once $root.'/app/Support/ZynkoRealtimeTicket.php';
require_once $root.'/app/Support/ZynkoTransport.php';
function envc($p){$v=@parse_ini_file($p,false,INI_SCANNER_RAW);return is_array($v)?$v:[];}
function nivoWsTcpAlive(string $host,int $port,float $timeout=0.25):bool{
    $host=trim($host);if($host===''||$port<1||$port>65535)return false;
    if(strtolower($host)==='localhost')$host='127.0.0.1';
    $target=str_contains($host,':')?'['.$host.']':$host;$errno=0;$errstr='';
    $fp=@stream_socket_client('tcp://'.$target.':'.$port,$errno,$errstr,$timeout,STREAM_CLIENT_CONNECT);
    if(!is_resource($fp))return false;@fclose($fp);return true;
}
function nivoWebSocketAvailable(string $root,array $env):bool{
    if(is_file($root.'/storage/websocket.manual-stop'))return false;
    $host=trim((string)($env['WS_HOST']??'127.0.0.1'))?:'127.0.0.1';
    if(strtolower($host)==='localhost')$host='127.0.0.1';
    $port=(int)($env['WS_PORT']??8080);
    return nivoWsTcpAlive($host,$port);
}
function db(){
    static $p;
    if($p)return $p;
    global $root;
    $e=envc(zynkoEnvFile($root));
    $p=new PDO('mysql:host='.($e['DB_HOST']??'127.0.0.1').';port='.($e['DB_PORT']??3306).';dbname='.($e['DB_DATABASE']??'zynko').';charset=utf8mb4',$e['DB_USERNAME']??'root',$e['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $p->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    return $p;
}function out($ok,$msg,$data=[],$code=200){http_response_code($code);header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, nosnippet', true);header('Cache-Control: no-store');echo json_encode(['ok'=>$ok,'message'=>$msg,'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}function uuid4(){ $d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}function nivoNorm($s){$s=mb_strtolower(trim((string)$s),'UTF-8');$s=strtr($s,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);return preg_replace('/\s+/u',' ',$s);}function nivoWords($s){$stop=['que','como','para','por','con','una','uno','unos','unas','del','las','los','este','esta','esto','esa','ese','soy','eres','es','son','hay','muy','mas','pero','porque','donde','cuando','puedo','puede','quiero','quiere','necesito','me','mi','tu','su','de','la','el','y','o','a','en','un'];$words=array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u',nivoNorm($s)),fn($x)=>mb_strlen($x)>=3&&!in_array($x,$stop,true))));return $words;}
function nivoAssignAvailableAgent(PDO $pdo, int $tenantId, int $conversationId): ?array
{
    if ($tenantId < 1 || $conversationId < 1) {
        return null;
    }

    try {
        $query = $pdo->prepare(
            "SELECT u.id,u.name,COUNT(c.id) active_chats
             FROM users u
             JOIN tenant_users tu ON tu.user_id=u.id AND tu.tenant_id=?
             LEFT JOIN agent_presence ap ON ap.user_id=u.id AND ap.tenant_id=tu.tenant_id
             LEFT JOIN conversations c ON c.tenant_id=tu.tenant_id AND c.assigned_user_id=u.id AND c.status IN ('open','pending') AND c.deleted_at IS NULL
             WHERE u.status='active'
               AND tu.role_code IN ('agent','supervisor','admin','owner')
               AND COALESCE(ap.status,'online')='online'
             GROUP BY u.id,u.name
             ORDER BY active_chats ASC, COALESCE(ap.updated_at,'1970-01-01') DESC, u.id ASC
             LIMIT 1"
        );
        $query->execute([$tenantId]);
        $agent = $query->fetch();
        if (!$agent) {
            return null;
        }

        $userId = (int) $agent['id'];
        $name = trim((string) $agent['name']);
        $assign=$pdo->prepare("UPDATE conversations SET assigned_user_id=?,status='open'
            WHERE id=? AND tenant_id=? AND assigned_user_id IS NULL AND archived_at IS NULL
            AND deleted_at IS NULL AND status IN ('open','pending')");
        $assign->execute([$userId,$conversationId,$tenantId]);
        if(!$assign->rowCount())return null;

        return ['id' => $userId, 'name' => $name !== '' ? $name : 'Agente'];
    } catch (Throwable $error) {
        error_log('NIVO auto assignment failed: ' . get_class($error));
        return null;
    }
}

function nivoRequestDomain(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $port = (int) (parse_url($url, PHP_URL_PORT) ?: 0);

    if ($host === '') {
        return '';
    }

    return $host . ($port > 0 ? ':' . $port : '');
}

function nivoDomainKey(string $domain): string
{
    return WebchatSite::domainKey($domain);
}

function nivoCorsKey(array $input = []): string
{
    $raw = (string) ($_GET['key'] ?? $input['key'] ?? '');
    return preg_replace('/[^a-f0-9]/', '', strtolower($raw)) ?: '';
}

function nivoOrigin(): string
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        return '';
    }

    $parts = parse_url($origin);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }

    $scheme = strtolower((string) $parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }

    $normalized = $scheme . '://' . strtolower((string) $parts['host']);
    if (!empty($parts['port'])) {
        $normalized .= ':' . (int) $parts['port'];
    }

    return $normalized;
}

function nivoRequestIpHash(array $env): string
{
    $ip = ZynkoTransport::visitorAddress($_SERVER, $env);
    if ($ip === '') {
        return '';
    }

    $secret = (string) ($env['APP_KEY'] ?? '');
    if ($secret === '') throw new RuntimeException('Falta la configuración criptográfica de Web Chat.');

    return hash_hmac('sha256', $ip, $secret);
}

function nivoSecurityAssessment(
    PDO $pdo,
    int $tenantId,
    int $widgetId,
    int $installationId,
    ?array $visitor,
    string $originHost,
    string $body,
    array $input,
    array $env,
    array $experience
): array {

    $score = 0;
    $reasons = [];
    $hardBlock = false;
    $normalized = nivoNorm($body);
    $ua = mb_substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 500);
    $ipHash = nivoRequestIpHash($env);
    $bodyHash = hash('sha256', $normalized);

    // Honeypot invisible: a normal visitor never fills this field.
    $honeypot = trim((string) ($input['website'] ?? ''));
    if ($honeypot !== '') {
        $score += 100;
        $reasons[] = 'honeypot';
        $hardBlock = true;
    }

    if ($ua === '') {
        $score += 20;
        $reasons[] = 'sin_user_agent';
    } elseif (preg_match('/(?:curl|wget|python-requests|scrapy|httpclient|headless|phantomjs|selenium|bot\b|crawler|spider)/i', $ua)) {
        $score += 35;
        $reasons[] = 'user_agent_automatizado';
    }

    if (preg_match('/(.)\1{24,}/u', $body)) {
        $score += 20;
        $reasons[] = 'repeticion_excesiva';
    }

    preg_match_all('~https?://|www\.~iu', $body, $urlMatches);
    $urlCount = count($urlMatches[0] ?? []);
    if ($urlCount >= 4) {
        $score += 35;
        $reasons[] = 'muchos_enlaces';
    } elseif ($urlCount >= 2) {
        $score += 15;
        $reasons[] = 'varios_enlaces';
    }

    if (preg_match('~^\s*(?:https?://|www\.)\S+\s*$~iu', $body)) {
        $score += 30;
        $reasons[] = 'solo_enlace';
    }

    $clientElapsed = (int) ($input['client_elapsed_ms'] ?? 0);
    if ($clientElapsed > 0 && $clientElapsed < 700) {
        $score += 25;
        $reasons[] = 'envio_demasiado_rapido';
    }

    if ($visitor && !empty($visitor['created_at'])) {
        $age = time() - strtotime((string) $visitor['created_at']);
        if ($age >= 0 && $age < 1) {
            $score += 20;
            $reasons[] = 'sesion_instantanea';
        }
    }

    if ($ipHash !== '') {
        $q = $pdo->prepare("SELECT COUNT(*) FROM webchat_security_events WHERE tenant_id=? AND ip_hash=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE)");
        $q->execute([$tenantId, $ipHash]);
        $perMinute = (int) $q->fetchColumn();
        $hardLimit = max(10, min(120, (int) ($experience['antispam_ip_per_minute'] ?? 30)));
        if ($perMinute >= $hardLimit) {
            $score += 80;
            $reasons[] = 'limite_ip';
            $hardBlock = true;
        } elseif ($perMinute >= max(6, (int) floor($hardLimit / 2))) {
            $score += 25;
            $reasons[] = 'trafico_ip_alto';
        }

        $q = $pdo->prepare("SELECT COUNT(*) FROM webchat_security_events WHERE tenant_id=? AND ip_hash=? AND body_hash=? AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
        $q->execute([$tenantId, $ipHash, $bodyHash]);
        $duplicates = (int) $q->fetchColumn();
        // Repetir una pregunta es comportamiento humano normal (pruebas, reintentos, mala conexión).
        // Nunca debe provocar por sí solo que el mensaje desaparezca de la Bandeja.
        if ($duplicates >= 8) {
            $score += 25;
            $reasons[] = 'mensaje_repetido_frecuente';
        } elseif ($duplicates >= 3) {
            $score += 12;
            $reasons[] = 'mensaje_repetido';
        }
    }

    // Mensajes humanos cortos habituales nunca se bloquean solo por ser breves.
    $safeShort = ['hola','hello','hi','buenas','buenos dias','buenas tardes','buenas noches','quien eres','quién eres','ayuda','info','informacion','información'];
    if (in_array($normalized, array_map('nivoNorm', $safeShort), true)) {
        $score = min($score, 35);
        $reasons = array_values(array_filter($reasons, static fn($r) => !in_array($r, ['sesion_instantanea','envio_demasiado_rapido'], true)));
    }

    $blockThreshold = max(60, min(100, (int) ($experience['antispam_block_score'] ?? 70)));
    $reviewThreshold = max(20, min($blockThreshold - 5, (int) ($experience['antispam_review_score'] ?? 40)));

    // Bloqueo silencioso eliminado: un score heurístico alto no basta para tirar mensajes.
    // Solo señales inequívocas (honeypot o límite duro de IP) bloquean. El resto se
    // persiste como suspicious para que la conversación siempre llegue a la Bandeja.
    if (!$hardBlock && in_array('user_agent_automatizado', $reasons, true) && $urlCount >= 4 && $score >= $blockThreshold) {
        $hardBlock = true;
        $reasons[] = 'automatizacion_con_spam';
    }

    $verdict = $hardBlock ? 'blocked' : ($score >= $reviewThreshold ? 'suspicious' : 'clean');

    return [
        'score' => min(100, $score),
        'verdict' => $verdict,
        'reasons' => $reasons,
        'origin_domain' => $originHost,
        'ip_hash' => $ipHash,
        'user_agent' => $ua,
        'body_hash' => $bodyHash,
        'installation_id' => $installationId,
        'widget_id' => $widgetId
    ];
}

function nivoLogSecurityEvent(PDO $pdo, int $tenantId, ?array $visitor, int $conversationId, array $assessment): void
{
    $pdo->prepare(
        "INSERT INTO webchat_security_events(tenant_id,widget_id,installation_id,visitor_id,conversation_id,origin_domain,ip_hash,user_agent,body_hash,score,verdict,reasons_json)
         VALUES(?,?,?,?,?,?,?,?,?,?,?,?)"
    )->execute([
        $tenantId,
        (int) ($assessment['widget_id'] ?? 0),
        (int) ($assessment['installation_id'] ?? 0) ?: null,
        (int) ($visitor['id'] ?? 0) ?: null,
        $conversationId ?: null,
        $assessment['origin_domain'] ?? null,
        $assessment['ip_hash'] ?? null,
        $assessment['user_agent'] ?? null,
        $assessment['body_hash'] ?? null,
        (int) ($assessment['score'] ?? 0),
        (string) ($assessment['verdict'] ?? 'clean'),
        json_encode($assessment['reasons'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ]);

    if ($conversationId > 0) {
        $reasonText = implode(', ', (array) ($assessment['reasons'] ?? []));
        $pdo->prepare(
            "INSERT INTO webchat_conversation_security(tenant_id,conversation_id,origin_domain,ip_hash,user_agent,risk_score,verdict,blocked_events,last_reason)
             VALUES(?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
                origin_domain=VALUES(origin_domain),
                ip_hash=VALUES(ip_hash),
                user_agent=VALUES(user_agent),
                risk_score=GREATEST(risk_score,VALUES(risk_score)),
                verdict=CASE
                    WHEN verdict='blocked' OR VALUES(verdict)='blocked' THEN 'blocked'
                    WHEN verdict='suspicious' OR VALUES(verdict)='suspicious' THEN 'suspicious'
                    ELSE 'clean'
                END,
                blocked_events=blocked_events + VALUES(blocked_events),
                last_reason=VALUES(last_reason)"
        )->execute([
            $tenantId,
            $conversationId,
            $assessment['origin_domain'] ?? null,
            $assessment['ip_hash'] ?? null,
            $assessment['user_agent'] ?? null,
            (int) ($assessment['score'] ?? 0),
            (string) ($assessment['verdict'] ?? 'clean'),
            ($assessment['verdict'] ?? '') === 'blocked' ? 1 : 0,
            mb_substr($reasonText, 0, 500)
        ]);
    }
}

function nivoFindAuthorizedInstallation(PDO $pdo, string $key, string $originHost): array
{
    if ($key === '' || $originHost === '') {
        return [null, null];
    }

    $installation = null;
    $widget = null;

    $query = $pdo->prepare(
        'SELECT i.* FROM webchat_installations i '
        . 'JOIN webchat_widgets w ON w.id=i.widget_id AND w.tenant_id=i.tenant_id '
        . 'WHERE i.installation_key=? AND i.enabled=1 AND w.enabled=1 '
        . 'LIMIT 1'
    );
    $query->execute([$key]);
    $candidate = $query->fetch() ?: null;

    if ($candidate && nivoDomainKey((string) $candidate['domain']) === nivoDomainKey($originHost)) {
        $installation = $candidate;

        $widgetQuery = $pdo->prepare(
            'SELECT w.*,t.name company,t.logo_path FROM webchat_widgets w '
            . 'JOIN tenants t ON t.id=w.tenant_id '
            . "WHERE w.id=? AND w.enabled=1 AND t.status NOT IN ('suspended','closed') LIMIT 1"
        );
        $widgetQuery->execute([(int) $installation['widget_id']]);
        $widget = $widgetQuery->fetch() ?: null;
    }

    // Compatibilidad con scripts anteriores que todavía usan public_key.
    if (!$widget) {
        $widgetQuery = $pdo->prepare(
            'SELECT w.*,t.name company,t.logo_path FROM webchat_widgets w '
            . 'JOIN tenants t ON t.id=w.tenant_id '
            . "WHERE w.public_key=? AND w.enabled=1 AND t.status NOT IN ('suspended','closed') LIMIT 1"
        );
        $widgetQuery->execute([$key]);
        $legacyWidget = $widgetQuery->fetch() ?: null;

        if ($legacyWidget) {
            $installations = $pdo->prepare(
                'SELECT * FROM webchat_installations WHERE widget_id=? AND tenant_id=? AND enabled=1 ORDER BY id'
            );
            $installations->execute([(int)$legacyWidget['id'],(int)$legacyWidget['tenant_id']]);

            $matches=array_values(array_filter($installations->fetchAll(),static fn(array $site)=>$site['application_code']==='web'&&
                nivoDomainKey((string)$site['domain'])===nivoDomainKey($originHost)));
            if(count($matches)===1){
                $installation=$matches[0];
                $widget=$legacyWidget;
            }
        }
    }

    return [$installation, $widget];
}

function nivoSendCorsHeaders(string $origin): void
{
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    header('Access-Control-Max-Age: 600');
    header('Vary: Origin, Access-Control-Request-Method, Access-Control-Request-Headers');
}

$origin = ZynkoCors::requestOrigin();
if ($origin==='' && array_key_exists('HTTP_ORIGIN',$_SERVER)) out(false,'Origen web inválido.',[],403);
$originHost = ZynkoCors::originHost($origin);

// En peticiones normales sin Origin (por ejemplo same-origin), usamos Referer
// únicamente para validar el dominio. Nunca se utiliza para conceder CORS.
if ($originHost === '') {
    $originHost = nivoRequestDomain((string) ($_SERVER['HTTP_REFERER'] ?? ''));
}

$isPreflight = ZynkoCors::isPreflight();
$env=envc(zynkoEnvFile($root));
if(($env['APP_ENV']??'production')==='production'&&!ZynkoTransport::isHttps($_SERVER,$env)){
    if ($origin !== '') ZynkoCors::send($origin, ['POST','OPTIONS'], ['Content-Type','Accept']);
    out(false,'Se requiere una conexión HTTPS.',[],403);
}

if(($_GET['health']??null)==='1'){
    header('Cache-Control: no-store');
    if(($_SERVER['REQUEST_METHOD']??'')!=='GET'||!ZynkoTransport::isHttps($_SERVER,$env))out(false,'Sondeo no autorizado.',[],403);
    $bearer=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
    require_once $root.'/app/Support/MonitorProbeCredentials.php';
    try{
        $pdo=db();
        $platformTenant=zynkoPlatformTenantId($pdo);
        $probeEnv=(new ZynkoMonitorProbeCredentials($pdo,$env,$platformTenant))->effective('webchat');
    }catch(Throwable $error){
        out(false,'Sondeo funcional no disponible.',[],503);
    }
    $token=(string)$probeEnv['ZYNKO_MONITOR_WEBCHAT_TOKEN'];
    if(!preg_match('/^[a-f0-9]{64}$/Di',$token)||!hash_equals('Bearer '.$token,$bearer))out(false,'Sondeo no autorizado.',[],401);
    $installationKey=(string)($_SERVER['HTTP_X_ZYNKO_INSTALLATION']??'');
    if($origin===''||$originHost===''||!hash_equals((string)($probeEnv['ZYNKO_MONITOR_WEBCHAT_KEY']??''),$installationKey)
        ||!hash_equals(rtrim((string)($probeEnv['ZYNKO_MONITOR_WEBCHAT_ORIGIN']??''),'/'),$origin))out(false,'Instalación no autorizada.',[],403);
    try{
        $pdo=db();
        [$installation,$widget]=nivoFindAuthorizedInstallation($pdo,$installationKey,$originHost);
        $tenant=(int)($widget['tenant_id']??0);
        if(!$installation||!$widget||$tenant!==$platformTenant||!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tenant,false),'webchat'))out(false,'Instalación no disponible.',[],403);
        $pdo->query('SELECT token_generation,conversation_id FROM webchat_visitors WHERE 1=0');
        $pdo->query('SELECT conversation_id,direction FROM messages WHERE 1=0');
        out(true,'Lectura funcional disponible.',['probe'=>'webchat','tenant_id'=>$tenant]);
    }catch(Throwable $error){
        error_log('ZYNKO Web Chat functional probe failed: '.get_class($error));
        out(false,'Sondeo funcional no disponible.',[],503);
    }
}

try {
    $pdo = db();

    /*
     * CORS seguro y multiempresa:
     * El preflight no contiene el body del POST. Por eso nivo-widget.js incluye
     * la installation key también en el query string de webchat-api.php.
     * Con key + Origin podemos validar el sitio antes de devolver ACAO.
     */
    if ($isPreflight) {
        $preflightKey = nivoCorsKey();

        if ($origin === '' || $originHost === '' || $preflightKey === '') {
            if ($origin !== '') {
                ZynkoCors::send($origin, ['POST', 'OPTIONS'], ['Content-Type', 'Accept']);
            }
            http_response_code(403);
            exit;
        }

        [$preflightInstallation, $preflightWidget] = nivoFindAuthorizedInstallation(
            $pdo,
            $preflightKey,
            $originHost
        );

        if (!$preflightInstallation || !$preflightWidget) {
            ZynkoCors::send($origin, ['POST', 'OPTIONS'], ['Content-Type', 'Accept']);
            http_response_code(403);
            exit;
        }

        ZynkoCors::send($origin, ['POST', 'OPTIONS'], ['Content-Type', 'Accept']);
        http_response_code(204);
        exit;
    }

    // PHP parses multipart uploads into $_FILES; only read the textual request body here.
    $multipart = str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data');
    $rawInput = $multipart ? '' : (string)file_get_contents('php://input', false, null, 0, 1048577);
    if (strlen($rawInput) > 1048576) out(false, 'La solicitud supera el tamaño permitido.', [], 413);
    $decodedInput = json_decode($rawInput, true);
    $input = is_array($decodedInput) ? $decodedInput : $_POST;
    if (!$input && $rawInput !== '') {
        parse_str($rawInput, $formInput);
        if (is_array($formInput)) {
            $input = $formInput;
        }
    }
    $action = $input['action'] ?? ($_GET['action'] ?? 'bootstrap');
    $key = nivoCorsKey($input);

    // Permite que el navegador lea respuestas controladas; la autorización real
    // sigue dependiendo de installation_key + dominio autorizado.
    if ($origin !== '') {
        ZynkoCors::send($origin, ['POST', 'OPTIONS'], ['Content-Type', 'Accept']);
    }

    if ($originHost === '') {
        out(false, 'No fue posible validar el dominio de origen.', [], 403);
    }

    [$installation, $w] = nivoFindAuthorizedInstallation($pdo, $key, $originHost);

    if (!$w || !$installation) {
        out(false, 'Este código de NIVO Web Chat no está autorizado para este dominio.', [], 403);
    }

    if (nivoDomainKey((string) $installation['domain']) !== nivoDomainKey($originHost)) {
        out(false, 'Este código de NIVO Web Chat pertenece a otro dominio.', [], 403);
    }


$tid = (int) $w['tenant_id'];
$wid = (int) $w['id'];
$siteId=(int)$installation['id'];
$legacySite=($installation['application_code']??'web')==='web';
$planCtx = zynkoPlanContext($pdo, $tid, false);

if (!zynkoPlanAllowsChannel($planCtx, 'webchat')) {
    out(false, 'NIVO Web Chat no está habilitado en el plan actual.', [], 403);
}

if($action==='site_check'){
    $q=$pdo->prepare("SELECT 1 FROM channels WHERE tenant_id=? AND id=? AND type='webchat' AND status='connected'");
    $q->execute([$tid,(int)$w['channel_id']]);
    if(!$q->fetchColumn())out(false,'El canal web todavía no está disponible.', ['authorization'=>'verified','delivery'=>'unavailable'],409);
    out(true,'Dominio, código y canal verificados.',['authorization'=>'verified','channel'=>'connected','transcript'=>'not_checked','application'=>$installation['application_code']]);
}

require_once __DIR__.'/../app/Support/WebchatSurvey.php';
$siteProfile=WebchatSite::decode($installation['profile_json']??null);
$publicKnowledge=WebchatSite::knowledge($pdo,$tid,$siteProfile);
$english=($siteProfile['language']??(preg_match('/^en(?:[-,;]|$)/i',$_SERVER['HTTP_ACCEPT_LANGUAGE']??'')?'en':'es'))==='en';
$siteText=static fn(string $es,string $en): string=>$english?$en:$es;
foreach(['welcome_title','assistant_subtitle','welcome_message','position','accent_color','launcher_label','display_mode','sound_enabled'] as $field)
    if(array_key_exists($field,$siteProfile))$w[$field]=$siteProfile[$field];
$experience = json_decode((string) ($w['experience_json'] ?? '{}'), true) ?: [];
$experience['survey_questions'] = WebchatSurvey::questions($installation['survey_questions'] ?? null)??WebchatSurvey::defaults($english);
if(isset($siteProfile['survey_enabled']))$experience['survey_enabled']=$siteProfile['survey_enabled'];
$surveyEnabled=($experience['survey_enabled']??true)!==false;
$tenantNameQuery = $pdo->prepare('SELECT name,slug,timezone FROM tenants WHERE id=? LIMIT 1');
$tenantNameQuery->execute([$tid]);
$tenantRecord = $tenantNameQuery->fetch() ?: [];
try{$siteNow=new DateTimeImmutable('now',new DateTimeZone((string)($tenantRecord['timezone']??'UTC')));}
catch(Exception $error){$siteNow=new DateTimeImmutable('now',new DateTimeZone('UTC'));}
$siteOpen=NivoEngine::inBusinessHours($siteProfile['hours']??[],$siteNow);
$tenantCompany = trim((string) ($tenantRecord['name'] ?? $w['company'] ?? ''));
if ($tenantCompany === '') {
    $tenantCompany = 'Tu empresa';
}
$assistantCompany = $tenantCompany;
$platformBrand = $tenantCompany;
$platformCode = strtolower(preg_replace('/\s+/u','',$tenantCompany) ?? '');
$isPlatformTenant = in_array($platformCode,['esmultiservicios','esmultsiervicios'],true)
    || preg_match('/^es-(?:multiservicios|multsiervicios)(?:-|$)/i',(string)($tenantRecord['slug']??''))===1;
$installationLabel = trim((string) ($installation['label'] ?? ''));
$installationDomain = strtolower(trim((string) ($installation['domain'] ?? '')));
$contextHaystack = mb_strtolower($installationLabel . ' ' . $installationDomain, 'UTF-8');
$siteContext = '';

foreach ([
    'IZZY' => 'izzy',
    'CAMI' => 'cami',
    'ZYNKO' => 'zynko',
    'ES MULTISERVICIOS' => 'esmultiservicios'
] as $label => $needle) {
    if (str_contains($contextHaystack, $needle)) {
        $siteContext = $label;
        break;
    }
}

if ($siteContext === '' && $installationLabel !== '' && !str_contains(mb_strtolower($installationLabel, 'UTF-8'), 'sitio principal')) {
    $siteContext = mb_substr($installationLabel, 0, 80);
}

$smartGreeting = !array_key_exists('smart_greeting', $experience) || !empty($experience['smart_greeting']);
$contextualBranding = !array_key_exists('contextual_branding', $experience) || !empty($experience['contextual_branding']);
$clientHourRaw=(string)($input['client_hour']??$_POST['client_hour']??'');
$hour=(preg_match('/^(?:[01]?\d|2[0-3])$/',$clientHourRaw)?(int)$clientHourRaw:(int)date('G'));
$timeGreeting = ($hour >= 5 && $hour < 12) ? $siteText('Buenos días','Good morning') : (($hour >= 12 && $hour < 19) ? $siteText('Buenas tardes','Good afternoon') : $siteText('Buenas noches','Good evening'));
$baseWelcome = trim((string) ($w['welcome_message'] ?? '¿En qué puedo ayudarte hoy?'));
if($english&&!isset($siteProfile['welcome_message'])&&$baseWelcome==='¿En qué puedo ayudarte hoy?')$baseWelcome='How can I help you today?';

if (!$smartGreeting) {
    $timeGreeting = $siteText('Hola','Hello');
}

if (!$contextualBranding) {
    $initialGreeting = $timeGreeting . ' 👋 ' . $baseWelcome;
    $headerTitle = trim((string) ($w['welcome_title'] ?? '')) ?: 'NIVO';
    $headerSubtitle = trim((string) ($w['assistant_subtitle'] ?? '')) ?: ('Asistente virtual de ' . $assistantCompany);
} elseif ($isPlatformTenant) {
    if ($siteContext !== '' && $siteContext !== $platformBrand && $siteContext !== 'ES MULTISERVICIOS') {
        $initialGreeting = $timeGreeting . ' 👋 Soy NIVO, el asistente virtual de ' . $platformBrand . ' para ' . $siteContext . '. '
            . 'Puedo ayudarte con ' . $siteContext . ' y, si quieres, también contarte sobre las demás soluciones de ' . $platformBrand . '. '
            . $baseWelcome;
        $headerSubtitle = 'Asistente virtual para ' . $siteContext;
    } else {
        $initialGreeting = $timeGreeting . ' 👋 Soy NIVO, el asistente virtual de ' . $platformBrand . '. ' . $baseWelcome;
        $headerSubtitle = 'Asistente virtual de ' . $platformBrand;
    }
    $headerTitle = 'NIVO · ' . $platformBrand;
} else {
    $initialGreeting = $timeGreeting . ' 👋 Soy NIVO, el asistente virtual de ' . $tenantCompany . '. ' . $baseWelcome;
    $headerTitle = 'NIVO · ' . $tenantCompany;
    $headerSubtitle = 'Asistente virtual de ' . $tenantCompany;
}

$brandFooter = 'NIVO Web Chat · Tecnología ZYNKO by ES MULTISERVICIOS';
if($english){
    $headerSubtitle='Virtual assistant for '.($siteContext?:$assistantCompany);
    $initialGreeting=$timeGreeting.' 👋 I’m NIVO, the virtual assistant for '.($siteContext?:$assistantCompany).'. '.$baseWelcome;
    $brandFooter='NIVO Web Chat · ZYNKO by ES MULTISERVICIOS';
}
$headerTitle=$siteProfile['welcome_title']??$headerTitle;
$headerSubtitle=$siteProfile['assistant_subtitle']??$headerSubtitle;

// V2.31.94 · El saludo inicial es un único evento de apertura de la conversación.
// Se inserta solamente cuando nace una conversación y nunca se reconstruye durante
// lecturas, polling o refrescos. El orden visual también lo fuerza como primer mensaje.
$ensureInitialGreeting = static function (int $conversationId) use ($pdo, $tid, $initialGreeting): int {
    if ($conversationId <= 0 || trim($initialGreeting) === '') {
        return 0;
    }

    $already = $pdo->prepare(
        "SELECT id FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' "
        . "AND (type='greeting' OR body LIKE '%Soy NIVO, el asistente virtual%') ORDER BY id ASC LIMIT 1"
    );
    $already->execute([$tid, $conversationId]);
    $existingId = (int) ($already->fetchColumn() ?: 0);
    if ($existingId > 0) {
        return $existingId;
    }

    $pdo->prepare(
        "INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','bot','greeting',?,'sent',NOW())"
    )->execute([$tid, $conversationId, uuid4(), $initialGreeting]);

    return (int) $pdo->lastInsertId();
};

function nivoConversationMenu(PDO $pdo,int $tenantId,int $conversationId): ?array
{
    if($conversationId<1)return null;
    require_once dirname(__DIR__).'/app/Services/NivoFlowGraph.php';
    try{
        $query=$pdo->prepare("SELECT r.node_id,v.graph_json FROM nivo_flow_runs r
            JOIN nivo_flow_versions v ON v.tenant_id=r.tenant_id AND v.flow_id=r.flow_id AND v.number=r.version
            JOIN conversations c ON c.tenant_id=r.tenant_id AND c.id=r.conversation_id
            WHERE r.tenant_id=? AND r.conversation_id=? AND r.state='waiting' AND c.status NOT IN ('resolved','closed') AND c.assigned_user_id IS NULL");
        $query->execute([$tenantId,$conversationId]);
        $row=$query->fetch();
    }catch(PDOException $error){
        if(($error->errorInfo[0]??'')==='42S02')return null;
        throw $error;
    }
    if(!$row)return null;
    $graph=json_decode($row['graph_json'],true);
    $node=array_column($graph['nodes']??[],null,'id')[$row['node_id']]??null;
    return ($node['type']??'')==='menu'&&!empty($node['menuMode'])?NivoFlowGraph::menuControls($node):null;
}

function nivoVisitorSurvey(PDO $pdo,int $tenant,int $conversation,int $visitor,bool $enabled): array
{
    $row=false;
    if($enabled){
        $query=$pdo->prepare('SELECT rating,responded_at FROM conversation_surveys WHERE tenant_id=? AND conversation_id=? AND visitor_id=?');
        $query->execute([$tenant,$conversation,$visitor]);$row=$query->fetch();
    }
    return ['conversation_id'=>$conversation,'requested'=>(bool)$row,'answered'=>!empty($row['responded_at']),'rating'=>$row['rating']??null];
}

function nivoConversationMessages(PDO $pdo, int $tenantId, int $conversationId): array
{
    if ($conversationId <= 0) {
        return [];
    }

    $query = $pdo->prepare(
        "SELECT m.id,m.uuid,m.conversation_id,m.direction,m.sender_type,m.sender_user_id,u.name sender_name,"
        . "m.type,m.body,m.media_json,m.status,m.sent_at,m.created_at "
        . "FROM messages m LEFT JOIN users u ON u.id=m.sender_user_id "
        . "WHERE m.tenant_id=? AND m.conversation_id=? "
        . "ORDER BY CASE WHEN m.type='greeting' THEN 0 ELSE 1 END,m.sent_at,m.id"
    );
    $query->execute([$tenantId, $conversationId]);
    require_once dirname(__DIR__).'/app/Support/MessageFormat.php';
    require_once dirname(__DIR__).'/app/Support/InboxMessageTrace.php';
    $rows=$query->fetchAll()?:[];
    foreach($rows as &$row)if($row['direction']==='out')$row['runs']=MessageFormat::runs(InboxMessageTrace::displayBody($row));
    return $rows;
}

function nivoCloseConversation(PDO $pdo,int $tenant,int $conversation,int $visitor,bool $expired,string $message,bool $survey,?int $idleSeconds,bool $clearProfile): array
{
    $status=$expired?'closed':'resolved';
    $pdo->beginTransaction();
    try{
        $close=$pdo->prepare("UPDATE conversations SET status=?,unread_count=0,last_message_at=NOW()
            WHERE id=? AND tenant_id=? AND deleted_at IS NULL AND status NOT IN ('resolved','closed')
            AND (? IS NULL OR TIMESTAMPDIFF(SECOND,last_message_at,NOW())>=?)");
        $close->execute([$status,$conversation,$tenant,$idleSeconds,$idleSeconds]);
        $changed=$close->rowCount()===1;
        if($changed){
            $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at)
                VALUES(?,?,?,'out','bot',?,?,'sent',NOW())")->execute([$tenant,$conversation,uuid4(),$expired?'inactivity_close':'text',$message]);
            $messageId=(int)$pdo->lastInsertId();
            if($survey)$pdo->prepare("INSERT INTO conversation_surveys(tenant_id,conversation_id,visitor_id)
                VALUES(?,?,?) ON DUPLICATE KEY UPDATE id=id")->execute([$tenant,$conversation,$visitor]);
            if($expired&&$clearProfile)$pdo->prepare('UPDATE webchat_visitors SET name=NULL,email=NULL WHERE id=? AND tenant_id=? AND conversation_id=?')
                ->execute([$visitor,$tenant,$conversation]);
            zynkoRealtimePublishMessage($pdo,$tenant,$messageId,['visitor_id'=>$visitor,'channel'=>'webchat','sender'=>'bot']);
            zynkoRealtimePublish($pdo,$tenant,'conversation.'.$status,[
                'conversation_id'=>$conversation,'visitor_id'=>$visitor,'channel'=>'webchat',
                'reason'=>$expired?'visitor_inactivity':'visitor_finished'
            ],'conversation',(string)$conversation);
        }
        $read=$pdo->prepare('SELECT status FROM conversations WHERE id=? AND tenant_id=? AND deleted_at IS NULL');
        $read->execute([$conversation,$tenant]);
        $actualStatus=$read->fetchColumn();
        $pdo->commit();
        return [$actualStatus,$changed];
    }catch(Throwable $error){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $error;
    }
}

$closeMinutes=max(2,min(1440,(int)($experience['inactivity_close_minutes']??30)));
$closeText=static function(bool $expired)use($experience,$siteText,$surveyEnabled):string{
    $custom=$expired?trim((string)($experience['inactivity_close_message']??'')):'';
    if($custom!=='')return $custom;
    $text=$expired?$siteText('Cerré esta sesión por inactividad.','This conversation was closed due to inactivity.'):
        $siteText('Gracias por conversar con nosotros. La atención quedó finalizada.','Thank you for chatting with us. This conversation is closed.');
    if($surveyEnabled)$text.=$siteText(' Si quieres, califica tu experiencia.',' You can rate your experience.');
    return $text.$siteText(' Puedes iniciar un nuevo chat.',' You can start a new chat.');
};
$visitor = is_string($input['visitor_token'] ?? null) ? $input['visitor_token'] : '';
$visitorOrigin = nivoDomainKey($originHost);
$v = ZynkoVisitorTokens::find($pdo,$visitor,$tid,$wid,$siteId,$visitorOrigin,$legacySite);
if ($v && $v['origin_domain'] && nivoDomainKey((string)$v['origin_domain']) !== $visitorOrigin) $v = null;

if ($action === 'bootstrap') {
    if (!$v) {
        require_once $root.'/app/Services/AccountSecurity.php';
        $budget = new AccountSecurity($pdo);
        $site = (string)$installation['id'];
        $peer = ZynkoTransport::visitorAddress($_SERVER, $env);
        // Limit the number of stored counters even when source addresses rotate.
        $bucket = substr(hash('sha256',$peer),0,3);
        if (!$budget->allowAttempt('visitor-source',$site.'-'.$bucket,60)
            || !$budget->allowAttempt('visitor-installation',$site,3000)) {
            header('Retry-After: '.(300-time()%300));
            out(false,'Inténtalo más tarde.',[],429);
        }
        $visitor = ZynkoVisitorTokens::create($pdo,$tid,$wid,$siteId,$visitorOrigin);
        $v = ZynkoVisitorTokens::find($pdo,$visitor,$tid,$wid,$siteId,$visitorOrigin,$legacySite);
    } elseif ($v['current_token'] && (!$v['token_rotated_at'] || strtotime($v['token_rotated_at'].' UTC') < time()-604800)) {
        $visitor = ZynkoVisitorTokens::rotate($pdo, $v, true) ?? $visitor;
        $v = ZynkoVisitorTokens::find($pdo,$visitor,$tid,$wid,$siteId,$visitorOrigin,$legacySite);
    }
    if (!$v) out(false, 'Sesión del visitante inválida.', [], 401);
    $pdo->prepare('UPDATE webchat_installations SET first_seen_at=COALESCE(first_seen_at,NOW()),last_seen_at=NOW()
        WHERE tenant_id=? AND id=?')->execute([$tid,$siteId]);
    $pdo->prepare('UPDATE webchat_visitors SET last_seen_at=NOW(),origin_domain=? WHERE id=? AND tenant_id=?')
        ->execute([$visitorOrigin, $v['id'], $tid]);

    $messages = [];
    $cid = ZynkoVisitorTokens::recoverConversation($pdo, $v, (int)$w['channel_id']);

    if ($cid) {
        $conversationQuery = $pdo->prepare('SELECT status,archived_at,deleted_at,TIMESTAMPDIFF(SECOND,last_message_at,NOW()) AS idle_seconds FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
        $conversationQuery->execute([$cid, $tid]);
        $conversation = $conversationQuery->fetch();

        $serverExpired = $conversation
            && in_array((string) ($conversation['status'] ?? ''), ['open','pending'], true)
            && (int)($conversation['idle_seconds']??0)>=$closeMinutes*60;

        if ($serverExpired) {
            [$actualStatus,$changed]=nivoCloseConversation($pdo,$tid,$cid,(int)$v['id'],true,$closeText(true),$surveyEnabled,
                $closeMinutes*60,($experience['persist_profile']??true)===false);
            if($actualStatus)$conversation['status']=$actualStatus;
            if($changed&&($experience['persist_profile']??true)===false)$v['name']=$v['email']=null;
        }

        if (!$conversation || !empty($conversation['deleted_at'])) {
            $pdo->prepare('UPDATE webchat_visitors SET conversation_id=NULL WHERE id=?')->execute([$v['id']]);
            $cid = 0;
        } else {
            if (!empty($conversation['archived_at']) && !in_array((string) ($conversation['status'] ?? ''), ['resolved', 'closed'], true)) {
                $pdo->prepare("UPDATE conversations SET archived_at=NULL,status='open' WHERE id=? AND tenant_id=?")
                    ->execute([$cid, $tid]);
            }

            // No insertamos saludos retroactivamente en conversaciones existentes.
            // El saludo se persiste únicamente al crear una conversación nueva para evitar duplicados o re-presentaciones tardías.
            $messages = nivoConversationMessages($pdo, $tid, $cid);
        }
    }

    $conversationStatus = 'new';
    $conversationAssignedUserId = 0;
    $conversationAgentName = '';
    $survey = null;
    if ($cid) {
        try {
            $sq = $pdo->prepare('SELECT c.status,c.assigned_user_id,u.name agent_name FROM conversations c LEFT JOIN users u ON u.id=c.assigned_user_id WHERE c.id=? AND c.tenant_id=? LIMIT 1');
            $sq->execute([$cid, $tid]);
            $conversationRow = $sq->fetch() ?: [];
            $conversationStatus = (string) ($conversationRow['status'] ?? 'open');
            $conversationAssignedUserId = (int) ($conversationRow['assigned_user_id'] ?? 0);
            $conversationAgentName = trim((string) ($conversationRow['agent_name'] ?? ''));
            $surveyQuery = $pdo->prepare('SELECT conversation_id,rating,resolved,nivo_helpful,comment,requested_at,responded_at FROM conversation_surveys WHERE tenant_id=? AND conversation_id=? LIMIT 1');
            $surveyQuery->execute([$tid, $cid]);
            $surveyRow = $surveyQuery->fetch();
            if ($surveyRow) {
                $survey = [
                    'conversation_id' => (int) $surveyRow['conversation_id'],
                    'requested' => true,
                    'answered' => !empty($surveyRow['responded_at']),
                    'rating' => $surveyRow['rating'] !== null ? (int) $surveyRow['rating'] : null,
                    'resolved' => $surveyRow['resolved'] !== null ? (int)$surveyRow['resolved'] : null,
                    'nivo_helpful' => $surveyRow['nivo_helpful'] !== null ? (int)$surveyRow['nivo_helpful'] : null
                ];
            }
        } catch (Throwable $ignoreSurvey) {
        }
    }

    $ws=ZynkoTransport::realtimeUrl($_SERVER,$env);
    $ticket = null;
    if ($v['current_token']) {
        try {
            $ticket = ZynkoRealtimeTicket::issue($env, [
                'aud'=>'webchat','tenant_id'=>$tid,'visitor_id'=>(int)$v['id'],'widget_id'=>$wid,
                'installation_id'=>(int)$installation['id'],'generation'=>(int)$v['token_generation']
            ]);
        } catch (RuntimeException $error) {
            // HTTP reconciliation remains available when realtime signing is unavailable.
        }
    }
    $aiEnabled = false;

    try {
        $aiQuery = $pdo->prepare('SELECT enabled FROM bot_profiles WHERE tenant_id=? LIMIT 1');
        $aiQuery->execute([$tid]);
        $aiEnabled = zynkoPlanAllowsModule($planCtx,'chatbot') && (int) ($aiQuery->fetchColumn() ?: 0) === 1;
    } catch (Throwable $ignore) {
    }

    // El Web Chat intenta recuperar el daemon si una sustitución manual/deploy dejó el proceso detenido.
    // Si el hosting bloquea exec/shell_exec o el daemon no arranca, no anunciamos WSS al navegador:
    // el widget entra en reconciliación HTTP sin inundar la consola con reconexiones fallidas.
    $wsRuntimeReady = $ticket !== null && $ws !== null && nivoWebSocketAvailable($root, $env);

    $profileName = trim((string) ($v['name'] ?? ''));
    if (mb_strtolower($profileName, 'UTF-8') === 'visitante web') {
        $profileName = '';
    }

    out(true, 'NIVO Web Chat listo.', [
        'visitor_token' => $v['current_token'] ? $visitor : null,
        'conversation_id' => $cid,
        'flow_menu' => nivoConversationMenu($pdo,$tid,(int)$cid),
        'conversation_status' => $conversationStatus,
        'conversation_closed' => in_array($conversationStatus, ['resolved','closed'], true),
        'conversation_pending' => $conversationStatus === 'pending',
        'human_assigned' => $conversationAssignedUserId > 0,
        'handoff_agent' => $conversationAssignedUserId > 0 ? ['id'=>$conversationAssignedUserId,'name'=>$conversationAgentName ?: 'Agente'] : null,
        'survey' => $surveyEnabled?$survey:null,
        'visitor_profile' => [
            'name' => $profileName,
            'email' => trim((string) ($v['email'] ?? ''))
        ],
        'widget' => [
            'language'=>$english?'en':'es', 'theme'=>$siteProfile['theme']??'auto',
            'logo_url'=>$siteProfile['logo_url']??null, 'business_open'=>$siteOpen,
            'company' => $tenantCompany,
            'brand_owner' => $assistantCompany,
            'site_context' => $siteContext,
            'header_title' => $headerTitle,
            'header_subtitle' => $headerSubtitle,
            'brand_footer' => $brandFooter,
            'initial_greeting' => $initialGreeting,
            'name' => $w['name'],
            'position' => $w['position'],
            'display_mode' => $w['display_mode'] ?? 'launcher',
            'offset_x' => (int) $w['offset_x'],
            'offset_y' => (int) $w['offset_y'],
            'accent_color' => $w['accent_color'],
            'welcome_title' => $w['welcome_title'],
            'assistant_subtitle' => $headerSubtitle,
            'welcome_message' => $baseWelcome,
            'ask_name' => (bool) $w['ask_name'],
            'ask_email' => (bool) $w['ask_email'],
            'profile_required' => (bool) ($w['profile_required'] ?? 0),
            'launcher_label' => $w['launcher_label'] ?? '',
            'sound_enabled' => (bool) ($w['sound_enabled'] ?? 1),
            'privacy_enabled' => (bool) ($w['privacy_enabled'] ?? 0),
            'privacy_text' => $w['privacy_text'] ?? '',
            'privacy_url' => $w['privacy_url'] ?? '',
            'nivo_ai_enabled' => $aiEnabled,
            'experience' => $experience
        ],
        'messages' => $messages,
        'ws_url' => $wsRuntimeReady ? $ws : null,
        'ws_token' => $wsRuntimeReady ? $ticket : null,
        'realtime_mode' => $wsRuntimeReady ? 'websocket' : 'http_reconciliation'
    ]);
}

if (!$v || (!$v['current_token'] && $action !== 'messages')) {
    out(false, 'Sesión del visitante inválida.', [], 401);
}

if ($action === 'attachment') {
    $query = $pdo->prepare("SELECT m.media_json FROM messages m JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id
        JOIN webchat_visitors v ON v.tenant_id=c.tenant_id AND v.conversation_id=c.id AND v.contact_id=c.contact_id
        WHERE v.id=? AND v.widget_id=? AND c.tenant_id=? AND c.channel_id=? AND m.id=? AND c.deleted_at IS NULL");
    $query->execute([$v['id'],$wid,$tid,$w['channel_id'],(int)($input['message_id']??0)]);
    $files = json_decode((string)$query->fetchColumn(),true);
    $asset = $files[(int)($input['index']??-1)] ?? null;
    $path = ConversationAttachment::path($root,(string)($asset['url']??''),$tid,(int)$v['conversation_id']);
    if (!$path) out(false,'Adjunto no disponible.',[],404);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    header('Content-Type: '.(in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)?$mime:'application/octet-stream'));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment');
    readfile($path);
    exit;
}

if ($action === 'profile') {
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 160);
    $email = mb_substr(trim((string) ($input['email'] ?? '')), 0, 190);

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        out(false, 'Ingresa un correo válido.', [], 422);
    }

    $pdo->prepare('UPDATE webchat_visitors SET name=NULLIF(?,\'\'),email=NULLIF(?,\'\'),last_seen_at=NOW() WHERE id=? AND tenant_id=?')
        ->execute([$name, $email, $v['id'], $tid]);

    if (!empty($v['contact_id'])) {
        $contactName = $name !== '' ? $name : 'Visitante web';
        $pdo->prepare('UPDATE contacts SET name=?,email=NULLIF(?,\'\') WHERE id=? AND tenant_id=?')
            ->execute([$contactName, $email, (int) $v['contact_id'], $tid]);
    }

    out(true, 'Perfil actualizado.', [
        'name' => $name,
        'email' => $email
    ]);
}

if ($action === 'close' || $action === 'expire') {
    $expired=$action==='expire';
    $cid=(int)($v['conversation_id']??0);
    if(!$cid){
        if($expired)out(true,'No había una conversación activa para cerrar.',['conversation_id'=>0,'message'=>null,'survey'=>null]);
        out(false,'No hay una conversación activa para finalizar.',[],422);
    }
    if((int)($input['conversation_id']??$cid)!==$cid)out(false,'La conversación activa cambió.',[],409);
    $message=$closeText($expired);
    [$actualStatus,$changed]=nivoCloseConversation($pdo,$tid,$cid,(int)$v['id'],$expired,$message,$surveyEnabled,
        $expired?$closeMinutes*60:null,($experience['persist_profile']??true)===false);
    if(!$actualStatus)out(false,'La conversación ya no está disponible.',[],404);
    if($expired&&!in_array($actualStatus,['resolved','closed'],true))out(false,'El chat sigue activo.',[],409);
    // Closing does not change the visitor identity. Keep the receipt reachable until New Chat.
    out(true,'Chat finalizado.',[
        'conversation_id'=>$cid,'conversation_status'=>$actualStatus,'message'=>$changed?$message:null,
        'survey'=>nivoVisitorSurvey($pdo,$tid,$cid,(int)$v['id'],$surveyEnabled)
    ]);
}

if ($action === 'survey' || $action === 'survey_skip') {
    if(!$surveyEnabled)out(false,'La encuesta no está habilitada.',[],403);
    $cid=(int)($input['conversation_id']??0);
    if($cid<1)out(false,'No fue posible validar esta encuesta.',[],403);
    $skip=$action==='survey_skip';
    $rating=$resolved=$nivoHelpful=$comment=null;
    if(!$skip){
        $rating=filter_var($input['rating']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]);
        $resolved=$input['resolved']??null;
        $nivoHelpful=$input['nivo_helpful']??null;
        if($rating===false||!in_array($resolved,[0,1,'0','1'],true)||!in_array($nivoHelpful,[0,1,'0','1'],true))
            out(false,'Completa las tres preguntas de la encuesta.',[],422);
        $comment=is_string($input['comment']??null)?mb_substr(trim($input['comment']),0,1000):null;
        if($comment==='')$comment=null;
    }
    $write=$pdo->prepare("UPDATE conversation_surveys s
        JOIN webchat_visitors v ON v.tenant_id=s.tenant_id AND v.id=s.visitor_id AND v.conversation_id=s.conversation_id
        JOIN conversations c ON c.tenant_id=s.tenant_id AND c.id=s.conversation_id AND c.contact_id=v.contact_id
        SET s.rating=?,s.resolved=?,s.nivo_helpful=?,s.comment=?,s.responded_at=NOW()
        WHERE s.tenant_id=? AND s.conversation_id=? AND s.visitor_id=? AND s.responded_at IS NULL
          AND v.widget_id=? AND v.visitor_token=? AND c.deleted_at IS NULL AND c.status IN ('closed','resolved')");
    $write->execute([$rating,$resolved,$nivoHelpful,$comment,$tid,$cid,(int)$v['id'],$wid,$v['visitor_token']]);
    $receipt=nivoVisitorSurvey($pdo,$tid,$cid,(int)$v['id'],true);
    if(!$receipt['answered'])out(false,'No fue posible validar esta encuesta.',[],403);
    out(true,$receipt['rating']===null?'Encuesta omitida.':'Gracias por tu opinión.',[
        'conversation_id'=>$cid,'rating'=>$receipt['rating'],'already_answered'=>$write->rowCount()===0,
        'profile_reset'=>$cid===(int)$v['conversation_id']
    ]);
}

if ($action === 'new_chat') {
    $cid = (int) ($v['conversation_id'] ?? 0);
    if ($cid) {
        $q = $pdo->prepare('SELECT status FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
        $q->execute([$cid,$tid]);
        $status = (string) ($q->fetchColumn() ?: '');
        if (!in_array($status,['resolved','closed'],true)) {
            out(false,'Finaliza el chat actual antes de iniciar uno nuevo.',[],409);
        }
    }
    // Una conversación nueva comienza con identidad limpia. La identidad se conserva
    // mientras el chat siga activo (incluyendo recargas), pero después del cierre/encuesta
    // no se reutiliza automáticamente el nombre o correo de la conversación anterior.
    $pdo->prepare('UPDATE webchat_visitors SET conversation_id=NULL,contact_id=NULL,name=NULL,email=NULL,last_seen_at=NOW() WHERE id=? AND tenant_id=?')->execute([$v['id'],$tid]);
    $nextToken = ZynkoVisitorTokens::rotate($pdo, $v);
    out(true,'Nueva conversación lista.',['conversation_id'=>0,'profile_reset'=>true,'visitor_token'=>$nextToken]);
}

if ($action === 'inactivity_nudge') {
    $cid = (int) ($v['conversation_id'] ?? 0);
    $message = trim((string) ($experience['inactivity_message'] ?? ''));

    if ($message === '') {
        $message = '¿Sigues por aquí? Si necesitas algo más, estoy pendiente para ayudarte.';
    }

    if (!$cid) {
        out(true, 'Sin conversación activa.', ['conversation_id'=>0,'message'=>$message,'persisted'=>false]);
    }

    $q = $pdo->prepare('SELECT status FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
    $q->execute([$cid,$tid]);
    $status = (string) ($q->fetchColumn() ?: '');
    if (in_array($status,['resolved','closed'],true)) {
        out(true, 'La conversación ya está cerrada.', ['conversation_id'=>$cid,'message'=>$message,'persisted'=>false]);
    }

    $dup = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND sender_type='bot' AND body=? AND sent_at>=DATE_SUB(NOW(),INTERVAL 2 MINUTE)");
    $dup->execute([$tid,$cid,$message]);
    $persisted = false;
    if ((int)$dup->fetchColumn() === 0) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','bot','inactivity_nudge',?,'sent',NOW())")
                ->execute([$tid,$cid,uuid4(),$message]);
            $nudgeMessageId = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);
            zynkoRealtimePublishMessage($pdo,$tid,$nudgeMessageId,[
                'visitor_id'=>(int)$v['id'],
                'channel'=>'webchat',
                'sender'=>'bot',
                'reason'=>'visitor_inactivity_nudge'
            ]);
            $pdo->commit();
            $persisted = true;
        } catch (Throwable $nudgeError) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $nudgeError;
        }
    }

    out(true, 'Seguimiento de inactividad procesado.', ['conversation_id'=>$cid,'message'=>$message,'persisted'=>$persisted]);
}

if ($action === 'send') {
    $body = trim((string) ($input['body'] ?? ''));
    $hasUploads = !empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name']) && count(array_filter($_FILES['attachments']['name'],static fn($v)=>trim((string)$v)!==''))>0;
    if ($body === '' && !$hasUploads) {
        out(false, 'Escribe un mensaje o adjunta un archivo.', [], 422);
    }

    $maxMessage = max(120, min(3000, (int) ($experience['max_message_length'] ?? 1000)));
    if (mb_strlen($body) > $maxMessage) {
        out(false, 'El mensaje supera el máximo de ' . $maxMessage . ' caracteres.', [], 422);
    }

    $externalMessageId = null;
    $clientMessageId = $input['client_message_id'] ?? null;
    if ($clientMessageId !== null && $v) {
        if (!is_string($clientMessageId) || !preg_match('/^[a-f0-9]{32}$/D',$clientMessageId)) {
            out(false,'Identificador de mensaje inválido.',[],422);
        }
        $visitorId = (int)$v['id'];
        $lockName = 'zynko_webchat_'.$tid.'_'.$visitorId;
        $lock = $pdo->prepare('SELECT GET_LOCK(?,3)');
        $lock->execute([$lockName]);
        if ((int)$lock->fetchColumn() !== 1) {
            out(false,'Otro mensaje se está procesando. Inténtalo nuevamente.',[],409);
        }
        register_shutdown_function(static function () use($pdo,$lockName): void {
            try{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);}catch(Throwable $ignore){}
        });
        $v=ZynkoVisitorTokens::find($pdo,$visitor,$tid,$wid,$siteId,$visitorOrigin,$legacySite);
        if(!$v || !$v['current_token'] || (int)$v['id']!==$visitorId) out(false,'Sesión del visitante inválida.',[],401);
        $externalMessageId='webchat:'.hash('sha256',$wid.'|'.$visitorId.'|'.$clientMessageId);
        $receipt=$pdo->prepare("SELECT m.id,m.conversation_id,m.body,c.status,c.assigned_user_id
            FROM messages m JOIN conversations c ON c.tenant_id=m.tenant_id AND c.id=m.conversation_id
            WHERE m.tenant_id=? AND m.external_message_id=? AND m.direction='in'
            AND c.channel_id=? AND c.deleted_at IS NULL");
        $receipt->execute([$tid,$externalMessageId,(int)$w['channel_id']]);
        if ($saved=$receipt->fetch()) {
            if ((string)$saved['body']!==$body)out(false,'El identificador corresponde a otro mensaje.',[],409);
            $savedConversation=(int)$saved['conversation_id'];
            if ($body!==''&&!$saved['assigned_user_id']&&zynkoPlanAllowsModule($planCtx,'chatbot')) {
                try{
                    require_once $root.'/app/Services/NivoFlowRuntime.php';
                    (new NivoFlowRuntime($pdo,$root))->receive($tid,$savedConversation,(int)$saved['id'],(string)($v['name']??''),$assistantCompany,$visitorId);
                }catch(Throwable $error){
                    error_log('ZYNKO webchat receipt recovery failed: '.get_class($error));
                }
            }
            out(true,'Mensaje recibido.',[
                'conversation_id'=>$savedConversation,
                'messages'=>nivoConversationMessages($pdo,$tid,$savedConversation),
                'flow_menu'=>nivoConversationMenu($pdo,$tid,$savedConversation),
                'conversation_pending'=>$saved['status']==='pending',
                'human_assigned'=>(int)$saved['assigned_user_id']>0,
                'duplicate'=>true,
            ]);
        }
    }

    if ($v) ZynkoVisitorTokens::recoverConversation($pdo, $v, (int)$w['channel_id']);

    $rate = max(2, min(30, (int) ($experience['rate_limit_per_minute'] ?? 12)));
    if ($v) {
        $rateQuery = $pdo->prepare(
            "SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE c.tenant_id=? AND c.id=? AND m.direction='in' AND m.sent_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE)"
        );
        $rateQuery->execute([$tid, (int) ($v['conversation_id'] ?? 0)]);
        if ((int) $rateQuery->fetchColumn() >= $rate) {
            out(false, 'Has enviado varios mensajes muy rápido. Espera unos segundos e inténtalo de nuevo.', [], 429);
        }
    }

    $rawName = mb_substr(trim((string) ($input['name'] ?? ($v['name'] ?? ''))), 0, 160);
    if (mb_strtolower($rawName, 'UTF-8') === 'visitante web') {
        $rawName = '';
    }
    $email = mb_substr(trim((string) ($input['email'] ?? ($v['email'] ?? ''))), 0, 190);

    if (!empty($w['profile_required'])) {
        if (!empty($w['ask_name']) && $rawName === '') {
            out(false, 'Ingresa tu nombre para continuar.', [], 422);
        }
        if (!empty($w['ask_email']) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(false, 'Ingresa un correo válido para continuar.', [], 422);
        }
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        out(false, 'Ingresa un correo válido.', [], 422);
    }

    if (!empty($w['privacy_enabled']) && empty($input['privacy_accepted'])) {
        out(false, 'Debes aceptar el aviso de privacidad para continuar.', [], 422);
    }

    $securityEnv = envc(zynkoEnvFile($root));
    $securityAssessment = nivoSecurityAssessment(
        $pdo,
        $tid,
        $wid,
        (int) ($installation['id'] ?? 0),
        $v ?: null,
        $originHost,
        $body,
        $input,
        $securityEnv,
        $experience
    );

    if (($securityAssessment['verdict'] ?? 'clean') === 'blocked') {
        nivoLogSecurityEvent($pdo, $tid, $v ?: null, 0, $securityAssessment);
        // Nunca responder OK si el servidor no persistió el mensaje. El widget debe saber
        // que el envío falló y conservar el texto para reintentar, en vez de simular entrega.
        out(false, 'No fue posible aceptar este mensaje por protección anti-spam. Espera unos segundos e inténtalo de nuevo.', [
            'conversation_id' => (int) ($v['conversation_id'] ?? 0),
            'security_blocked' => true
        ], 429);
    }

    $contactDisplayName = $rawName !== '' ? $rawName : 'Visitante web';
    $cid = (int) ($v['conversation_id'] ?? 0);
    $media = [];
    $storeWebchatAttachments = static function(int $conversationId) use (&$media,$tid): void {
        if(empty($_FILES['attachments']['name']) || !is_array($_FILES['attachments']['name']))return;
        if(count($_FILES['attachments']['name'])>5)throw new RuntimeException('Puedes adjuntar un máximo de 5 archivos por mensaje.');
        $dir=dirname(__DIR__).'/storage/uploads/chat/'.$tid.'/'.$conversationId;
        if(!is_dir($dir)&&!mkdir($dir,0775,true)&&!is_dir($dir))throw new RuntimeException('No se pudo preparar la carpeta de adjuntos.');
        $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','application/pdf'=>'pdf','text/plain'=>'txt','audio/mpeg'=>'mp3','audio/ogg'=>'ogg','video/mp4'=>'mp4','application/msword'=>'doc','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx','application/vnd.ms-excel'=>'xls','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx'];
        foreach($_FILES['attachments']['name'] as $i=>$original){
            if(trim((string)$original)==='')continue;
            if(($_FILES['attachments']['error'][$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new RuntimeException('No se pudo recibir uno de los archivos adjuntos.');
            $size=(int)($_FILES['attachments']['size'][$i]??0);if($size<=0||$size>10*1024*1024)throw new RuntimeException('Cada adjunto debe pesar entre 1 byte y 10 MB.');
            $tmp=(string)($_FILES['attachments']['tmp_name'][$i]??'');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp)?:'';$ext=$allowed[$mime]??null;
            if(!$ext)throw new RuntimeException('Tipo de archivo no permitido: '.basename((string)$original));
            $fn=bin2hex(random_bytes(12)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.'/'.$fn))throw new RuntimeException('No se pudo guardar uno de los adjuntos.');
            $media[]=['name'=>basename((string)$original),'url'=>'uploads/chat/'.$tid.'/'.$conversationId.'/'.$fn,'mime'=>$mime,'size'=>$size];
        }
    };

    if ($cid) {
        $conversationQuery = $pdo->prepare('SELECT status,archived_at,deleted_at FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
        $conversationQuery->execute([$cid, $tid]);
        $conversation = $conversationQuery->fetch();

        if (!$conversation || !empty($conversation['deleted_at']) || in_array((string) ($conversation['status'] ?? ''), ['resolved', 'closed'], true)) {
            $pdo->prepare('UPDATE webchat_visitors SET conversation_id=NULL WHERE id=?')->execute([$v['id']]);
            $cid = 0;
        } elseif (!empty($conversation['archived_at'])) {
            $pdo->prepare("UPDATE conversations SET archived_at=NULL,status='open' WHERE id=? AND tenant_id=?")
                ->execute([$cid, $tid]);
        }
    }

    $firstMessagePersisted = false;
    $inboundMessageId = 0;
    $visitorId = (int) ($v['id'] ?? 0);

    if (!$cid) {
        $dailyLimit = zynkoPlanLimit($planCtx, 'max_daily_chats');
        $monthlyLimit = zynkoPlanLimit($planCtx, 'max_monthly_chats');

        if ($dailyLimit !== null) {
            $dailyUsed = zynkoPlanDailyChatUsage($pdo, $tid);
            if ($dailyUsed >= $dailyLimit) {
                out(false, 'Este sitio alcanzó el límite diario de chats nuevos. Las conversaciones ya iniciadas pueden continuar normalmente.', [
                    'period' => 'day'
                ], 429);
            }
        }

        if ($monthlyLimit !== null) {
            $monthlyUsed = zynkoPlanMonthlyChatUsage($pdo, $tid);
            if ($monthlyUsed >= $monthlyLimit) {
                out(false, 'Este sitio alcanzó el límite mensual de chats nuevos. Las conversaciones ya iniciadas pueden continuar normalmente.', [
                    'period' => 'month'
                ], 429);
            }
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tid]);
            zynkoPlanRequireChatCapacity($pdo,$tid,zynkoPlanContext($pdo,$tid,false),'webchat');
            $pdo->prepare('INSERT INTO contacts(tenant_id,uuid,name,email) VALUES(?,?,?,?)')
                ->execute([$tid, uuid4(), $contactDisplayName, $email ?: null]);
            $contact = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at) VALUES(?,?,?,?, 'open',NOW())"
            )->execute([$tid, uuid4(), (int) $w['channel_id'], $contact]);
            $cid = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'UPDATE webchat_visitors SET contact_id=?,conversation_id=?,name=NULLIF(?,\'\'),email=NULLIF(?,\'\'),last_seen_at=NOW() WHERE id=?'
            )->execute([$contact, $cid, $rawName, $email, $visitorId]);

            $greetingMessageId = $ensureInitialGreeting($cid);
            $storeWebchatAttachments($cid);

            $pdo->prepare(
                "INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,type,body,media_json,status,sent_at) VALUES(?,?,?,?,'in','contact',?,?,?,'received',NOW())"
            )->execute([$tid, $cid, uuid4(), $externalMessageId, $media?'media':'text', $body!==''?$body:null, $media?json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null]);
            $inboundMessageId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "UPDATE conversations SET unread_count=unread_count+1,last_message_at=NOW(),status='open',archived_at=NULL WHERE id=? AND tenant_id=?"
            )->execute([$cid, $tid]);

            zynkoRealtimePublish(
                $pdo,
                $tid,
                'conversation.created',
                [
                    'conversation_id' => $cid,
                    'visitor_id' => $visitorId,
                    'channel' => 'webchat',
                    'contact_name' => $contactDisplayName
                ],
                'conversation',
                (string) $cid
            );

            if ($greetingMessageId > 0) {
                zynkoRealtimePublishMessage($pdo, $tid, $greetingMessageId, [
                    'visitor_id' => $visitorId,
                    'channel' => 'webchat',
                    'sender' => 'bot'
                ]);
            }

            zynkoRealtimePublishMessage($pdo, $tid, $inboundMessageId, [
                'visitor_id' => $visitorId,
                'channel' => 'webchat',
                'sender' => 'contact'
            ]);
            zynkoRealtimePublish($pdo,$tid,'conversation.updated',[
                'conversation_id'=>$cid,'visitor_id'=>$visitorId,'channel'=>'webchat','reason'=>'inbound_message','message_id'=>$inboundMessageId
            ],'conversation',(string)$cid);

            $pdo->commit();
            $firstMessagePersisted = true;
        } catch (Throwable $creationError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if($creationError instanceof OverflowException)out(false,$creationError->getMessage(),[],429);
            throw $creationError;
        }
    } else {
        $pdo->prepare('UPDATE webchat_visitors SET name=NULLIF(?,\'\'),email=NULLIF(?,\'\'),last_seen_at=NOW() WHERE id=? AND tenant_id=?')
            ->execute([$rawName, $email, $visitorId, $tid]);

        if (!empty($v['contact_id'])) {
            $pdo->prepare('UPDATE contacts SET name=?,email=NULLIF(?,\'\') WHERE id=? AND tenant_id=?')
                ->execute([$contactDisplayName, $email, (int) $v['contact_id'], $tid]);
        }
    }

    if (!$firstMessagePersisted) {
        $storeWebchatAttachments($cid);
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO messages(tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,type,body,media_json,status,sent_at) VALUES(?,?,?,?,'in','contact',?,?,?,'received',NOW())"
            )->execute([$tid, $cid, uuid4(), $externalMessageId, $media?'media':'text', $body!==''?$body:null, $media?json_encode($media,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE):null]);
            $inboundMessageId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "UPDATE conversations SET unread_count=unread_count+1,last_message_at=NOW(),status=IF(status='pending','pending','open'),archived_at=NULL WHERE id=? AND tenant_id=?"
            )->execute([$cid, $tid]);

            zynkoRealtimePublishMessage($pdo, $tid, $inboundMessageId, [
                'visitor_id' => $visitorId,
                'channel' => 'webchat',
                'sender' => 'contact'
            ]);
            zynkoRealtimePublish($pdo,$tid,'conversation.updated',[
                'conversation_id'=>$cid,'visitor_id'=>$visitorId,'channel'=>'webchat','reason'=>'inbound_message','message_id'=>$inboundMessageId
            ],'conversation',(string)$cid);

            $pdo->commit();
        } catch (Throwable $messageError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $messageError;
        }
    }

    if(!empty($media)&&!empty($inboundMessageId)){
        try{
            require_once $root.'/app/Services/NivoMedia.php';
            (new NivoMedia($pdo,$root))->incoming($tid,$cid,$inboundMessageId,$media,$body);
        }catch(Throwable $e){error_log('NIVO web media: '.get_class($e));}
    }
    nivoLogSecurityEvent($pdo, $tid, $v ?: null, $cid, $securityAssessment);

    try {
        require_once $root . '/app/Services/NotificationService.php';
        $recipientQuery = $pdo->prepare(
            "SELECT COALESCE(NULLIF(c.destinatario,''),(SELECT u.email FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND tu.role_code IN ('owner','admin') AND u.status='active' ORDER BY FIELD(tu.role_code,'owner','admin'),u.id LIMIT 1)) recipient FROM correo c WHERE c.tenant_id=? AND c.is_default=1 AND c.estado=1 ORDER BY c.correo_id DESC LIMIT 1"
        );
        $recipientQuery->execute([$tid, $tid]);
        $notifyTo = (string) ($recipientQuery->fetchColumn() ?: '');
        if ($notifyTo !== '') {
            (new NotificationService($pdo, $root))->send(
                $tid,
                'message',
                $notifyTo,
                'Nuevo mensaje · NIVO Web Chat',
                $contactDisplayName . ($body!==''?' escribió: ' . mb_substr($body, 0, 260):' envió '.count($media).' archivo(s) adjunto(s).'),
                ['dedupe_key' => 'conversation:' . $cid, 'conversation_id' => $cid, 'channel' => 'webchat']
            );
        }
    } catch (Throwable $ignore) {
    }

    $attachmentOnly = ($body==='' && !empty($media));
    $statusQuery = $pdo->prepare('SELECT status,assigned_user_id FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
    $statusQuery->execute([$cid, $tid]);
    $conversationState = $statusQuery->fetch() ?: ['status' => 'open', 'assigned_user_id' => null];
    $currentStatus = (string) ($conversationState['status'] ?? 'open');
    $assignedUserId = (int) ($conversationState['assigned_user_id'] ?? 0);
    $handoffAgent = null;

    // Una conversación entregada a un humano nunca debe volver a ser contestada por NIVO.
    // Si estaba en cola, cada nuevo mensaje vuelve a intentar una asignación a un agente disponible.
    $attention=NivoAttention::state($pdo,$tid,$cid);
    $humanOnly = !zynkoPlanAllowsModule($planCtx,'chatbot')||!$attention['allowed'];
    $publishedFlow = null;
    if ($siteOpen && !$humanOnly && !$assignedUserId && !$attachmentOnly) {
        try {
            require_once $root . '/app/Services/NivoFlowRuntime.php';
            $publishedFlow = (new NivoFlowRuntime($pdo,$root))->receive($tid,$cid,$inboundMessageId,$rawName,$assistantCompany,$visitorId,$publicKnowledge,$english);
        } catch (Throwable $error) {
            error_log('ZYNKO published webchat flow failed: '.get_class($error));
            $publishedFlow = ['reply'=>null,'handoff'=>true,'source'=>'nivo:flow-error'];
        }
    }
    $replyOrigin=null;
    if ($publishedFlow !== null) {
        $engine = $publishedFlow;
    } elseif (!$siteOpen && !$assignedUserId) {
        $engine=['reply'=>$currentStatus==='pending'?null:$siteText('Estamos fuera del horario de atención. Su mensaje quedó registrado para el equipo.','We are outside business hours. Your message has been saved for the team.'),
            'handoff'=>true,'source'=>'handoff:site-hours','reason'=>'outside_site_hours'];
    } elseif ($humanOnly && $assignedUserId === 0) {
        $engine = ['enabled'=>false,'reply'=>null,'handoff'=>true,'source'=>'human:plan','sources'=>[],'reason'=>'plan_human_only'];
    } elseif ($assignedUserId > 0) {
        $engine = [
            'reply' => null,
            'handoff' => true,
            'source' => 'handoff:assigned',
            'sources' => [],
            'reason' => 'human_assigned'
        ];
        $agentQuery = $pdo->prepare('SELECT name FROM users WHERE id=? LIMIT 1');
        $agentQuery->execute([$assignedUserId]);
        $agentName = trim((string) ($agentQuery->fetchColumn() ?: 'Agente'));
        $handoffAgent = ['id' => $assignedUserId, 'name' => $agentName];
    } elseif ($currentStatus === 'pending') {
        $handoffAgent = nivoAssignAvailableAgent($pdo, $tid, $cid);
        if ($handoffAgent) {
            $engine = [
                'reply' => null,
                'handoff' => true,
                'source' => 'handoff:assigned',
                'sources' => [],
                'reason' => 'human_assigned'
            ];
            zynkoRealtimePublishSafe(
                $pdo,
                $tid,
                'conversation.assigned',
                ['conversation_id' => $cid, 'visitor_id' => $visitorId, 'agent' => $handoffAgent['name'], 'channel' => 'webchat'],
                'conversation',
                (string) $cid
            );
        } else {
            // Mientras la conversación espera un humano, NIVO puede seguir ayudando con conocimiento aprobado.
            // Esto también recupera conversaciones antiguas que quedaron en pending por el comportamiento previo.
            try {
                $automation = AutomationEngine::evaluate($pdo, $tid, $cid, 'webchat', $body);
                $useRule=$automation&&(!empty($automation['stop'])||!empty($automation['reply']));
                $engine = $useRule ? $automation : NivoEngine::evaluate(
                    $pdo,
                    $tid,
                    $cid,
                    $body,
                    'webchat',
                    $rawName,
                    $assistantCompany,$publicKnowledge,$english
                );
                $replyOrigin=$useRule?'automation':'nivo';
            } catch (Throwable $engineError) {
                error_log('NIVO pending engine failed in webchat: ' . get_class($engineError));
                $engine = [
                    'enabled' => true,
                    'reply' => 'Tu conversación sigue en cola para atención humana. Mientras esperas, puedo seguir intentando ayudarte con el conocimiento aprobado.',
                    'handoff' => true,
                    'source' => 'handoff:pending-recovery',
                    'sources' => [],
                    'confidence' => 'low',
                    'reason' => 'awaiting_human'
                ];
            }
        }
    } else {
        if($attachmentOnly){
            $engine=['enabled'=>true,'reply'=>'Recibí tus archivos adjuntos y quedaron guardados en esta conversación para que puedan revisarse desde la Bandeja. No voy a afirmar que interpreto su contenido automáticamente.','handoff'=>false,'source'=>'webchat:attachments','sources'=>[],'confidence'=>'high','reason'=>'attachments_received'];
        } else try {
            $automation = AutomationEngine::evaluate($pdo, $tid, $cid, 'webchat', $body);
            $useRule=$automation&&(!empty($automation['stop'])||!empty($automation['reply']));
            $engine = $useRule ? $automation : NivoEngine::evaluate(
                $pdo,
                $tid,
                $cid,
                $body,
                'webchat',
                $rawName,
                $assistantCompany,$publicKnowledge,$english
            );
            $replyOrigin=$useRule?'automation':'nivo';
        } catch (Throwable $engineError) {
            error_log('NIVO engine failed in webchat: ' . get_class($engineError));
            $engine = [
                'enabled' => true,
                'reply' => 'Recibí tu mensaje, pero tuve un problema temporal consultando el conocimiento aprobado. La conversación sigue activa; intenta la pregunta una vez más.',
                'handoff' => false,
                'source' => 'engine:recovery',
                'sources' => [],
                'confidence' => 'low',
                'reason' => 'engine_exception'
            ];
        }
    }

    $alreadyHuman = $assignedUserId > 0 || $handoffAgent !== null;

    // Garantía definitiva de respuesta: mientras ningún humano sea dueño de la conversación,
    // cada mensaje entrante debe terminar con respuesta o handoff explícito. Esta protección
    // cubre perfiles deshabilitados por datos heredados, reglas de canal, cooldowns y fallos
    // secundarios sin permitir que el visitante vea su mensaje enviado y quede en silencio.
    if (!$humanOnly && $publishedFlow === null && !$alreadyHuman && trim((string)($engine['reply'] ?? '')) === '' && empty($engine['handoff'])
        && !in_array($engine['reason']??'',['social_silent','duplicate_guard','human_only','human_assigned','cooldown'],true)) {
        $replyOrigin=null;
        $engine['enabled'] = true;
        $engine['reply'] = '¿Podría darme algún detalle más sobre su consulta?';
        $engine['source'] = 'engine:non-silent-fallback';
        $engine['sources'] = $engine['sources'] ?? [];
        $engine['confidence'] = 'low';
        $engine['reason'] = 'non_silent_fallback';
    }

    $reply = $engine['reply'] ?? null;
    $handoff = !empty($engine['handoff']);
    $replySource = $engine['source'] ?? null;
    $replySources = $engine['sources'] ?? [];

    if ($handoff && !$alreadyHuman) {
        $handoffAgent = $siteOpen?nivoAssignAvailableAgent($pdo,$tid,$cid):null;
        if (!$handoffAgent) {
            $pdo->prepare("UPDATE conversations SET status='pending' WHERE id=? AND tenant_id=? AND assigned_user_id IS NULL
                 AND archived_at IS NULL AND deleted_at IS NULL AND status IN ('open','pending')")
                ->execute([$cid, $tid]);
        }

        if ($siteOpen && $publishedFlow === null && trim((string) $reply) === '' && !$humanOnly) {
            $replyOrigin=null;
            $reply = $handoffAgent
                ? $siteText('Te transfiero con ','I’m transferring you to ').$handoffAgent['name'].'.'
                : $siteText('Tu conversación quedó en cola para el próximo agente disponible.','Your conversation is queued for the next available agent.');
            $replySource = $handoffAgent ? 'handoff:assigned' : 'handoff:notice';
        } elseif ($publishedFlow === null && $handoffAgent && !$humanOnly) {
            $reply .= $siteText(' Ya te conecté con ',' You’re now connected to ').$handoffAgent['name'].'.';
        }

        zynkoRealtimePublishSafe(
            $pdo,
            $tid,
            'conversation.assigned',
            ['conversation_id' => $cid, 'visitor_id' => $visitorId, 'agent' => $handoffAgent['name'] ?? null, 'channel' => 'webchat', 'reason'=>$publishedFlow===null?'handoff':'assignment'],
            'conversation',
            (string) $cid
        );
    }

    if ($reply && $publishedFlow === null) {
        $pdo->beginTransaction();
        try {
            $live=NivoAttention::state($pdo,$tid,$cid,true);
            $handoffNotice=$handoff&&!$humanOnly&&!empty($live['can_answer'])
                && (int)($live['assigned']??0)===(int)($handoffAgent['id']??0);
            if((!$live['allowed']&&!$handoffNotice)||$live['paused']||$live['after']>=$inboundMessageId||!NivoAttention::claim($pdo,$tid,$cid,$inboundMessageId)){
                $reply=null;
            }else{
            $pdo->prepare(
                "INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','bot','text',?,'sent',NOW())"
            )->execute([$tid, $cid, uuid4(), $reply]);
            $replyMessageId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')
                ->execute([$cid, $tid]);

            zynkoRealtimePublishMessage($pdo, $tid, $replyMessageId, [
                'visitor_id' => $visitorId,
                'channel' => 'webchat',
                'sender' => 'bot',
                'trace' => ['origin'=>$replyOrigin]
            ]);
            zynkoRealtimePublish($pdo,$tid,'conversation.updated',[
                'conversation_id'=>$cid,'visitor_id'=>$visitorId,'channel'=>'webchat','reason'=>'bot_reply','message_id'=>$replyMessageId
            ],'conversation',(string)$cid);

            if($handoff&&$live['configured'])NivoAttention::hold($pdo,$tid,$cid,'transfer');
            }
            $pdo->commit();
        } catch (Throwable $replyPersistenceError) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $replyPersistenceError;
        }

        if ($handoff) {
            try {
                if (!isset($notifyTo) || $notifyTo === '') {
                    $recipientQuery = $pdo->prepare(
                        "SELECT COALESCE(NULLIF(c.destinatario,''),(SELECT u.email FROM users u JOIN tenant_users tu ON tu.user_id=u.id WHERE tu.tenant_id=? AND tu.role_code IN ('owner','admin') AND u.status='active' ORDER BY u.id LIMIT 1)) FROM correo c WHERE c.tenant_id=? AND c.is_default=1 AND c.estado=1 LIMIT 1"
                    );
                    $recipientQuery->execute([$tid, $tid]);
                    $notifyTo = (string) ($recipientQuery->fetchColumn() ?: '');
                }

                if ($notifyTo !== '') {
                    require_once $root . '/app/Services/NotificationService.php';
                    (new NotificationService($pdo, $root))->send(
                        $tid,
                        'handoff',
                        $notifyTo,
                        'NIVO solicita atención humana',
                        $handoffAgent
                            ? 'NIVO transfirió la conversación de ' . $contactDisplayName . ' a ' . $handoffAgent['name'] . '.'
                            : 'NIVO dejó la conversación de ' . $contactDisplayName . ' en cola para atención humana.',
                        ['dedupe_key' => 'handoff:' . $cid, 'conversation_id' => $cid, 'channel' => 'webchat']
                    );
                }
            } catch (Throwable $ignore) {
            }
        }

    }

    $pendingQuery = $pdo->prepare('SELECT status,assigned_user_id FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');
    $pendingQuery->execute([$cid, $tid]);
    $finalState = $pendingQuery->fetch() ?: [];

    $canonicalMessages = nivoConversationMessages($pdo, $tid, $cid);

    out(true, 'Mensaje recibido.', [
        'conversation_id' => $cid,
        'flow_menu' => nivoConversationMenu($pdo,$tid,(int)$cid),
        'messages' => $canonicalMessages,
        'end_requested' => !empty($publishedFlow['end_requested']),
        'bot_reply' => $reply,
        'handoff' => $handoff,
        'conversation_pending' => (($finalState['status'] ?? '') === 'pending'),
        'human_assigned' => (int)($finalState['assigned_user_id'] ?? 0) > 0,
        'handoff_agent' => $handoffAgent,
        'reply_source' => $replySource,
        'reply_sources' => $replySources
    ]);
}

if ($action === 'messages') {
    $cid = ZynkoVisitorTokens::recoverConversation($pdo, $v, (int)$w['channel_id']);
    $messages = [];
    $conversationStatus = $cid ? 'open' : 'new';
    $survey = null;
    $conversationAssignedUserId = 0;
    $conversationAgentName = '';

    if ($cid) {
        $messages = nivoConversationMessages($pdo, $tid, $cid);
        $statusQuery = $pdo->prepare('SELECT c.status,c.assigned_user_id,u.name agent_name FROM conversations c LEFT JOIN users u ON u.id=c.assigned_user_id WHERE c.id=? AND c.tenant_id=? LIMIT 1');
        $statusQuery->execute([$cid,$tid]);
        $conversationRow = $statusQuery->fetch() ?: [];
        $conversationStatus = (string) ($conversationRow['status'] ?? 'open');
        $conversationAssignedUserId = (int) ($conversationRow['assigned_user_id'] ?? 0);
        $conversationAgentName = trim((string) ($conversationRow['agent_name'] ?? ''));
        $surveyQuery = $pdo->prepare('SELECT conversation_id,rating,responded_at FROM conversation_surveys WHERE tenant_id=? AND conversation_id=? LIMIT 1');
        $surveyQuery->execute([$tid,$cid]);
        if ($surveyRow = $surveyQuery->fetch()) {
            $survey = ['conversation_id'=>(int)$surveyRow['conversation_id'],'requested'=>true,'answered'=>!empty($surveyRow['responded_at']),'rating'=>$surveyRow['rating']!==null?(int)$surveyRow['rating']:null];
        }
    }

    out(true, 'OK', [
        'conversation_id' => $cid,
        'flow_menu' => nivoConversationMenu($pdo,$tid,(int)$cid),
        'conversation_status' => $conversationStatus,
        'conversation_closed' => in_array($conversationStatus,['resolved','closed'],true),
        'conversation_pending' => $conversationStatus === 'pending',
        'human_assigned' => $conversationAssignedUserId > 0,
        'handoff_agent' => $conversationAssignedUserId > 0 ? ['id'=>$conversationAssignedUserId,'name'=>$conversationAgentName ?: 'Agente'] : null,
        'survey' => $surveyEnabled?$survey:null,
        'messages' => $messages
    ]);
}

out(false, 'Acción no válida.', [], 400);
}catch(Throwable $e){if(($origin??'')!=='')ZynkoCors::send($origin,['POST','OPTIONS'],['Content-Type','Accept']);error_log('ZYNKO webchat: '.get_class($e));out(false,'No fue posible procesar el chat.',[],500);}
