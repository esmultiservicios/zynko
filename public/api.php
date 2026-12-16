<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__));
require_once __DIR__.'/../app/Services/NivoAttention.php';
require_once __DIR__.'/../app/Services/OmniIdentity.php';
require_once __DIR__.'/../app/Support/ZynkoTransport.php';
require_once __DIR__ . '/../app/Support/Environment.php';
require_once __DIR__ . '/../app/Support/WebchatSurvey.php';
require_once __DIR__.'/../app/Support/ApiMessageReceipt.php';
require_once __DIR__.'/../app/Services/IntegrationWebhooks.php';

$root=dirname(__DIR__);require_once $root.'/app/Support/Cors.php';require_once $root.'/app/Support/Realtime.php';require_once $root.'/app/Support/AccessPolicy.php';require_once $root.'/app/Services/NivoEngine.php';require_once $root.'/app/Services/AutomationEngine.php';require_once $root.'/app/Services/ChannelProviderGateway.php';require_once $root.'/app/Support/ChannelSchema.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, nosnippet', true);

$apiCorsOrigin = ZynkoCors::requestOrigin();
ZynkoCors::handleAuthenticatedApiPreflight();
if ($apiCorsOrigin !== '') {
    ZynkoCors::send(
        $apiCorsOrigin,
        ['GET', 'POST', 'OPTIONS'],
        ['Authorization', 'Content-Type', 'Accept', 'Idempotency-Key', 'X-Requested-With']
    );
}

function out(int $status,bool $ok,string $message,array $data=[],?string $errorCode=null): never {
    http_response_code($status);
    $response=['ok'=>$ok,'message'=>$message,'data'=>$data];
    if(!$ok){
        $codes=[400=>'BAD_REQUEST',401=>'UNAUTHORIZED',403=>'FORBIDDEN',404=>'NOT_FOUND',405=>'METHOD_NOT_ALLOWED',409=>'CONFLICT',413=>'PAYLOAD_TOO_LARGE',422=>'VALIDATION_ERROR',429=>'RATE_LIMITED',500=>'INTERNAL_ERROR'];
        $response['error']=['code'=>$errorCode??($codes[$status]??'REQUEST_FAILED'),'http_status'=>$status];
    }
    echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
function envCfg(string $p): array { $v=@parse_ini_file($p,false,INI_SCANNER_RAW); return is_array($v)?$v:[]; }
function db(): PDO { static $pdo; global $root; if($pdo)return $pdo;$e=envCfg(zynkoEnvFile($root));$dsn='mysql:host='.($e['DB_HOST']??'127.0.0.1').';port='.($e['DB_PORT']??'3306').';dbname='.($e['DB_DATABASE']??'zynko').';charset=utf8mb4';$pdo=new PDO($dsn,$e['DB_USERNAME']??'root',$e['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");return $pdo; }
function uuid4(): string {$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
function bearer(): string {
    // Apache rewrite/CGI/FastCGI may expose Authorization under different names.
    // Never log or include bearer values in responses.
    $candidates = [
        $_SERVER['HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        $_SERVER['Authorization'] ?? '',
    ];
    if (function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $candidates[] = $value;
                break;
            }
        }
    }
    if (function_exists('apache_request_headers')) {
        foreach ((array) apache_request_headers() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) {
                $candidates[] = $value;
                break;
            }
        }
    }
    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || trim($candidate) === '') continue;
        $header = trim($candidate);
        if (!preg_match('/^Bearer[ \t]+([^\s]+)$/iD', $header, $matches)) {
            out(401, false, 'Falta Authorization: Bearer <API_KEY>.');
        }
        return $matches[1];
    }
    out(401, false, 'Falta Authorization: Bearer <API_KEY>.');
}

function auth(bool $functionalProbe=false): array
{
    $key=bearer();
    $prefix=explode('.',$key,2)[0];
    if (!str_starts_with($prefix,'zk_')) out(401,false,'Clave API inválida.');
    $digest=hash('sha256',$key);
    $q=db()->prepare('SELECT * FROM api_keys WHERE key_prefix=? AND key_hash=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW()) LIMIT 1');
    $q->execute([$prefix,$digest]);
    $record=$q->fetch();
    if (!$record || !hash_equals($record['key_hash'],$digest)) out(401,false,'Clave API inválida o revocada.');
    try {
        ZynkoAccessPolicy::enforce(db(),$record);
    } catch (OverflowException $e) {
        out(429,false,$e->getMessage(),[],'RATE_LIMITED');
    } catch (ZynkoApiPolicyException $e) {
        out(403,false,$e->getMessage(),$e->details,$e->errorCode);
    } catch (Throwable $error) {
        error_log('ZYNKO API policy unavailable: '.get_class($error));
        out(503,false,'No se pudo verificar la política de acceso.',[],'API_POLICY_UNAVAILABLE');
    }
    if (!$functionalProbe) db()->prepare('UPDATE api_keys SET last_used_at=NOW() WHERE id=?')->execute([$record['id']]);
    return $record;
}
function hasScope(array $k,string $scope): void {$s=json_decode($k['scopes_json']??'[]',true)?:[];if(!in_array($scope,$s,true))out(403,false,'La clave no tiene el permiso '.$scope.'.',[],'API_SCOPE_REQUIRED');}
function hasAnyScope(array $k,array $scopes): void {$s=json_decode($k['scopes_json']??'[]',true)?:[];foreach($scopes as $scope)if(in_array($scope,$s,true))return;out(403,false,'La clave no tiene ninguno de los permisos requeridos.',[],'API_SCOPE_REQUIRED');}
function body(int $limit = 1024 * 1024): array
{
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) out(413,false,'Solicitud demasiado grande.');
    $raw = file_get_contents('php://input',false,null,0,$limit+1);
    if ($raw === false) out(400,false,'No se pudo leer la solicitud.');
    if (strlen($raw) > $limit) out(413,false,'Solicitud demasiado grande.');
    $json = json_decode($raw,true);
    if (!is_array($json)) out(400,false,'JSON inválido.');
    return $json;
}
function requireApiPlan(int $tenantId): void {
    try {
        $query=db()->prepare('SELECT ts.status, sp.id, sp.active, sp.module_access_json, sp.features_json
            FROM tenant_subscriptions ts LEFT JOIN subscription_plans sp ON sp.id=ts.plan_id
            WHERE ts.tenant_id=? LIMIT 1');
        $query->execute([$tenantId]);
        $plan=$query->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        error_log('ZYNKO API plan lookup failed: '.get_class($error));
        out(503,false,'No se pudo verificar la suscripción. Intente nuevamente.',[],'API_PLAN_LOOKUP_FAILED');
    }

    if (!$plan) out(403,false,'La empresa asociada a esta clave API no tiene un plan asignado. Contacte a ES MULTISERVICIOS para contratar un plan con acceso API.',[],'API_SUBSCRIPTION_REQUIRED');
    if (!in_array($plan['status'],['active','grace','trial'],true)) {
        out(403,false,'La suscripción de la empresa asociada a la API Key no está vigente.',[],'API_SUBSCRIPTION_INACTIVE');
    }
    if ((int)$plan['id']<=0 || (int)$plan['active']!==1) {
        out(403,false,'El plan asignado a la empresa no está activo.',[],'API_PLAN_INACTIVE');
    }

    $modules=zynkoDecodeMap($plan['module_access_json']);
    $features=zynkoDecodeMap($plan['features_json']);
    $apiEnabled=array_key_exists('api',$modules)
        ? (bool)$modules['api']
        : (array_key_exists('api',$features) ? (bool)$features['api'] : in_array('api',$features,true));
    if (!$apiEnabled) out(403,false,'El plan asignado a la empresa no incluye el módulo API.',[],'API_PLAN_REQUIRED');
}
function monthlyChatLimit(int $tid): ?int {$q=db()->prepare('SELECT sp.max_monthly_chats FROM tenant_subscriptions ts JOIN subscription_plans sp ON sp.id=ts.plan_id WHERE ts.tenant_id=? AND ts.status IN ("active","grace","trial") LIMIT 1');$q->execute([$tid]);$v=$q->fetchColumn();if($v===false||$v===null)return null;$n=(int)$v;return $n>0?$n:null;}
function enforceMonthlyChatLimit(int $tid): void {$limit=monthlyChatLimit($tid);if($limit===null)return;try{$q=db()->prepare("SELECT COUNT(*) FROM conversations WHERE tenant_id=? AND api_only=0 AND created_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01') AND created_at<DATE_ADD(LAST_DAY(CURDATE()),INTERVAL 1 DAY)");$q->execute([$tid]);$used=(int)$q->fetchColumn();if($used>=$limit)out(429,false,'La empresa alcanzó el límite de '.number_format($limit).' chats nuevos de este mes.',['limit'=>$limit,'used'=>$used,'period'=>'month']);}catch(Throwable $e){}}
function logReq(int $tid,int $keyId,string $endpoint,string $idem,int $status,array $payload): void {try{db()->prepare('INSERT INTO api_request_logs(tenant_id,api_key_id,endpoint,idempotency_key,http_status,payload_hash,created_at) VALUES(?,?,?,?,?,?,NOW())')->execute([$tid,$keyId,$endpoint,$idem?:null,$status,hash('sha256',json_encode($payload))]);}catch(Throwable $e){}}
function requireActiveWriteCredential(PDO $db, int $tenant, array $credential): void {
    if (ApiIntegration::lockActiveCredential($db,$tenant,$credential)) return;
    $db->rollBack();
    out(401,false,'La clave API cambió, expiró o fue revocada.');
}
function beginMessageWrite(int $tenant, array $credential, int $channel, string $endpoint, string $key, array $payload): ?string {
    if (strlen($key)>190) out(422,false,'Idempotency-Key demasiado extensa.');
    $pdo=db();
    $pdo->beginTransaction();
    requireActiveWriteCredential($pdo,$tenant,$credential);
    [$scope,$replay]=zynkoReserveMessageReceipt($pdo,$tenant,ApiIntegration::id($credential),$channel,$endpoint,$key,$payload);
    if ($replay!==null) {
        $pdo->rollBack();
        [$status,$response]=$replay;
        if ($response===null) out(409,false,'Solicitud en curso, de resultado incierto o incompatible con esta clave. Verifique el historial antes de reintentar.');
        http_response_code($status);
        echo json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }
    return $scope;
}
function nativeModule(int $tenant,string $product,string $moduleName): int {
    $q=db()->prepare("SELECT m.id FROM nivo_solution_modules m JOIN nivo_solutions s ON s.id=m.solution_id AND s.tenant_id=m.tenant_id JOIN tenants t ON t.id=s.tenant_id
        WHERE m.tenant_id=? AND m.active=1 AND s.active=1 AND s.name=? AND m.name=? AND t.status NOT IN ('closed','suspended')");
    $q->execute([$tenant,$product,$moduleName]);
    return (int)$q->fetchColumn();
}
function nativeProcedure(int $tenant,string $product,string $moduleName,string $question,string $topic='',bool $english=false,string $cue=''): array {
    $module=nativeModule($tenant,$product,$moduleName);
    $answer=$module?NivoEngine::approvedKnowledge(db(),$tenant,$question,'',[],$product,$topic,'',true,true,$english,false,$module,$cue):[];
    if(($answer['status']??'')==='retrieval_error')out(503,false,'La base de conocimiento no está disponible.');
    return ['reply'=>($answer['reply']??'')?:($english?'I found no approved guidance for this module.':'No encontré información aprobada suficiente para responder sobre este módulo.'),
        'sources'=>isset($answer['sources'][0]['name'])?[$answer['sources'][0]['name']]:[],
        'topic'=>(string)($answer['topic']??''),'knowledge_status'=>$answer['status']??'no_match'];
}

function billingHelp(int $tid,array $input,string $product,string $moduleName,string $moduleCode, ?array $installation = null): never {
    if(($input['operation']??'')==='authorize')out(200,true,'Ayuda de Facturación autorizada.',
        ['module'=>$moduleCode,'installation_id'=>$installation['id']??null,'survey_questions'=>WebchatSurvey::questions($installation['survey_questions']??null)]);
    $question=is_string($input['question']??null)?trim($input['question']):'';
    $previous=is_string($input['previous_question']??null)?trim($input['previous_question']):'';
    if($question===''||mb_strlen($question)>500||mb_strlen($previous)>500)out(400,false,'Pregunta inválida.');
    require_once __DIR__.'/../app/Services/NivoNativeContinuity.php';
    if($moduleCode==='facturas'&&NivoNativeContinuity::isDocumentLookup($question)){
        out(200,true,'Consulta operativa identificada.',[
            'reply'=>'El folio corresponde a una consulta de Facturas. El sistema de origen debe buscarlo con los permisos de tu sesión.',
            'sources'=>[],'continuation'=>false,'kind'=>'operation','status'=>'consumer_action_required',
        ]);
    }
    $continuation=$previous!==''&&preg_match('/^[¿\s]*(?:ya (?:abr[ií](?: el formulario)?|entr[eé](?: al formulario)?|lo hice)|(?:y )?(?:ahora )?qu[eé] sigue)[.!? ]*$/iu',$question);
    $answer=nativeProcedure($tid,$product,$moduleName,$continuation?$previous:$question,cue:$continuation?'Siguiente paso':'');
    out(200,true,'Consulta de ayuda procesada.',$answer+['continuation'=>(bool)$continuation,'kind'=>'procedure','status'=>'complete']);
}

function nativeManagedRequest(NivoNativeRegistry $registry,array $env,array $input,int $tenant,string $company,string $installation,string $module,bool $discover): never {
    $config=$registry->definition($installation);
    $session=$input['session']??null;
    if(!$config||!is_string($session)||!preg_match('/^[a-f0-9]{32,64}$/D',$session))
        out(403,false,'Instalación o sesión privada inválida.',[],'NATIVE_TURN_DENIED');
    requireApiPlan($tenant);
    $plan=zynkoPlanContext(db(),$tenant,false);
    if(!zynkoPlanAllowsModule($plan,'chatbot')||!zynkoPlanAllowsModule($plan,'integrations'))
        out(403,false,'El plan no permite NIVO privado.',[],'NATIVE_TURN_DENIED');
    $permissions=$input['tool_permissions']??[];
    if(!is_array($permissions)||!array_is_list($permissions)||count($permissions)>100||array_filter($permissions,static fn($value)=>!is_string($value)))
        out(422,false,'Permisos de herramientas inválidos.');
    $english=($input['language']??'')==='en';
    try{
        $access=$registry->authorize($tenant,$installation,$config,$module,$permissions);
        $moduleName=$config['modules'][$module]['name'];
        if($discover){
            require_once __DIR__.'/../app/Services/NivoDocumentationSources.php';
            $source=db()->prepare("SELECT source_ref FROM knowledge_sources WHERE tenant_id=? AND module_id=? AND status='ready'
                AND approval_status='approved' AND NULLIF(TRIM(content),'') IS NOT NULL");
            $source->execute([$tenant,nativeModule($tenant,$config['product'],$moduleName)]);
            $knowledge=false;
            while($row=$source->fetch()){
                if(NivoDocumentationSources::matchesLanguage($row,$english)){$knowledge=true;break;}
            }
            out(200,true,'Capacidades autorizadas.',[
                'application'=>$config['application'],'installation'=>$installation,'module'=>$module,'module_name'=>$moduleName,
                'modes'=>['general','auto','navigate','reset',...($knowledge?['procedure']:[]),...($access['tools']?['operation','result']:[])],
                'tools'=>array_map(static fn(string $tool)=>['code'=>$tool,'permission'=>$config['modules'][$module]['tools'][$tool]],$access['tools']),
                'diagnostic'=>['policy_revision'=>$access['revision'],'knowledge'=>$knowledge?'approved':'missing','owner_api'=>'not_checked'],
            ]);
        }
        $principal=[$tenant,$company,$input['actor'],$installation,$config['application'],$config['product'],$session,$access['id'],$access['revision']];
        $scope=[$principal,$module,$moduleName,$input['permission'],$english?'en':'es'];
        $service=new NivoNativeContinuity($env,$scope,$access['tools'],$principal);
        $result=$service->turn($input,
            static fn(string $question,string $topic,bool $follow)=>nativeProcedure($tenant,$config['product'],$moduleName,$question,$topic,$english,$follow?($english?'Next step':'Siguiente paso'):''),
            static function(string $question)use($english,$input): ?array {
                $reply=NivoEngine::nativeSocialReply($question,$english);
                if($reply!==null)return ['reply'=>$reply];
                if(($input['mode']??'')!=='general')return null;
                return ['reply'=>$english?'I can explain how to use this module or help with an authorized query. Which do you need?':'Puedo orientarle sobre este módulo o ayudarle con una consulta autorizada. ¿Qué necesita?'];
            });
        out(200,true,'Turno procesado.',$result);
    }catch(InvalidArgumentException $error){out(422,false,$error->getMessage());}
    catch(DomainException $error){out(403,false,$error->getMessage(),[],'NATIVE_TURN_SCOPE_DENIED');}
    catch(LogicException $error){out(409,false,$error->getMessage());}
}

try{
 if(!ZynkoTransport::isHttps($_SERVER,envCfg(zynkoEnvFile($root))))out(403,false,'La API exige transporte HTTPS.');
 $method=$_SERVER['REQUEST_METHOD']??'GET';$path=trim($_GET['r']??($_SERVER['PATH_INFO']??''),'/');
 if($method==='POST'&&in_array($path,['v1/native/help','v1/native/turn','v1/native/capabilities'],true)){
  header('Cache-Control: no-store');
  $newTurn=$path!=='v1/native/help';
  $maxBytes=$newTurn?8192:4096;
  $raw=file_get_contents('php://input',false,null,0,$maxBytes+1);
  $system=(string)($_SERVER['HTTP_X_ZYNKO_NATIVE_INSTALLATION']??'');
  $timestamp=(string)($_SERVER['HTTP_X_ZYNKO_NATIVE_TIME']??'');
  $signature=(string)($_SERVER['HTTP_X_ZYNKO_NATIVE_SIGNATURE']??'');
  require_once $root.'/app/Services/NivoNativeRegistry.php';
  $nativeEnv=envCfg(zynkoEnvFile($root));
  $registry=NivoNativeRegistry::entries($nativeEnv);
  $entry=$registry[$system]??null;
  $secret=is_array($entry)?($entry['secret']??''):'';
  if(!is_string($raw)||strlen($raw)>$maxBytes||!is_string($secret)||!preg_match('/^[a-f0-9]{64}$/D',$secret)
      ||!preg_match('/^[0-9]{10}$/D',$timestamp)||abs(time()-(int)$timestamp)>45
      ||($_SERVER['REMOTE_ADDR']??'')!==($entry['ip']??null)
      ||!hash_equals(hash_hmac('sha256',"POST\n".$path."\n".$system."\n".$timestamp."\n".$raw,hex2bin($secret)),$signature)){
   out(403,false,'Instalación nativa sin autorización.',[],'NATIVE_INSTALLATION_DENIED');
  }
  $input=json_decode($raw,true);
  if(!is_array($input))out(400,false,'Solicitud nativa inválida.');
  $nativeProbe=!$newTurn&&($input['operation']??'')==='health';
  $company=is_string($input['company']??null)?$input['company']:'';
  $module=is_string($input['module']??null)?$input['module']:'';
  $tenant=(int)($entry['companies'][$company]??0);
  $moduleName=$entry['modules'][$module]??null;
  if($tenant<1||!is_string($moduleName)||(!$nativeProbe&&(!is_int($input['actor']??null)||$input['actor']<1))
      ||($input['permission']??null)!==$module.':read'){
   out(403,false,'Empresa, usuario o permiso sin autorización nativa.',[],'NATIVE_CONTEXT_DENIED');
  }
  if(($entry['managed']??false)===true){
   if(!$newTurn)out(403,false,'Use el contrato privado de esta instalación.',[],'NATIVE_TURN_DENIED');
   $tenantStatus=db()->prepare("SELECT 1 FROM tenants WHERE id=? AND status IN ('active','trial')");
   $tenantStatus->execute([$tenant]);
   if(!$tenantStatus->fetchColumn())out(403,false,'Empresa sin autorización nativa.',[],'NATIVE_CONTEXT_DENIED');
   nativeManagedRequest(new NivoNativeRegistry(db(),$nativeEnv),$nativeEnv,$input,$tenant,$company,$system,$module,$path==='v1/native/capabilities');
  }
  if($path==='v1/native/capabilities')out(403,false,'Descubrimiento no habilitado.',[],'NATIVE_TURN_DENIED');
  $site=db()->prepare("SELECT i.* FROM webchat_installations i JOIN webchat_widgets w ON w.id=i.widget_id AND w.tenant_id=i.tenant_id JOIN tenants t ON t.id=i.tenant_id WHERE i.tenant_id=? AND i.domain=? AND i.enabled=1 AND w.enabled=1 AND i.application_code='web' AND t.status NOT IN ('closed','suspended') ORDER BY i.id LIMIT 2");
  $site->execute([$tenant,(string)($entry['domain']??'')]);
  $sites=$site->fetchAll();
  if(!$sites)out(403,false,'El sitio oficial no está autorizado en esta empresa.',[],'NATIVE_SITE_DENIED');
  try{
   $linked=db()->prepare("SELECT status FROM tenant_integration_connections WHERE tenant_id=? AND product_code=? AND installation_ref=?");
   $linked->execute([$tenant,$newTurn?(string)($entry['application']??''):'izzy_enterprise',$system]);
   $linkedStatus=$linked->fetchColumn();
   if($linkedStatus!==false&&(!in_array($linkedStatus,['enabled','disabled'],true)||(!$nativeProbe&&$linkedStatus!=='enabled')))
    out(403,false,'El vínculo de esta instalación no está habilitado.',[],'NATIVE_CONNECTION_DISABLED');
  }catch(PDOException $error){
   if(($error->errorInfo[0]??'')!=='42S02')throw $error;
  }
  if($newTurn){
   require_once $root.'/app/Services/NivoNativeContinuity.php';
   requireApiPlan($tenant);
   if(count($sites)!==1||($entry['continuity']??false)!==true||
      !zynkoPlanAllowsModule(zynkoPlanContext(db(),$tenant,false),'chatbot'))
       out(403,false,'Continuidad nativa no autorizada para esta empresa e instalación.',[],'NATIVE_TURN_DENIED');
   $session=$input['session']??null;
   $application=$entry['application']??null;
   $product=$entry['product']??null;
   if(!is_string($session)||!preg_match('/^[a-f0-9]{32,64}$/D',$session)
       ||!is_string($application)||$application===''||!is_string($product)||$product==='')
       out(422,false,'Identifique la aplicación y la sesión conversacional.');
   $rules=$entry['tools'][$module]??[];
   $tools=[];
   foreach(is_array($rules)?$rules:[] as $tool=>$permission){
       if(is_string($tool)&&preg_match(NivoNativeContinuity::TOOLS_PATTERN,$tool)&&is_string($permission)
           &&in_array($permission,(array)($input['tool_permissions']??[]),true))$tools[]=$tool;
   }
   sort($tools);
   $language=($input['language']??'')==='en'?'en':'es';
   $scope=[$tenant,$company,$input['actor'],$system,(int)$sites[0]['id'],$application,$product,$module,$moduleName,$session,$language,$input['permission']];
   try{
    $service=new NivoNativeContinuity(envCfg(zynkoEnvFile($root)),$scope,$tools);
    $answer=$service->turn($input,static fn(string $question,string $topic,bool $follow)=>nativeProcedure($tenant,$product,$moduleName,$question,$topic,$language==='en',$follow?($language==='en'?'Next step':'Siguiente paso'):''));
    out(200,true,'Turno procesado.',$answer);
   }catch(InvalidArgumentException $error){out(422,false,$error->getMessage());}
    catch(DomainException $error){out(403,false,$error->getMessage(),[],'NATIVE_TURN_SCOPE_DENIED');}
    catch(LogicException $error){out(409,false,$error->getMessage());}
  }
  if($nativeProbe){
   if(count($sites)!==1||$module!=='facturas'||strtolower((string)($entry['product']??''))!=='izzy')
    out(403,false,'La instalación no autoriza el sondeo solicitado.',[],'NATIVE_CONTEXT_DENIED');
   $q=db()->prepare("SELECT 1 FROM knowledge_sources k
       JOIN nivo_solution_modules m ON m.id=k.module_id AND m.tenant_id=k.tenant_id AND m.active=1
       JOIN nivo_solutions s ON s.id=m.solution_id AND s.tenant_id=k.tenant_id AND s.active=1
       WHERE k.tenant_id=? AND s.name=? AND m.name=? AND k.status='ready' AND k.approval_status='approved'
         AND NULLIF(TRIM(k.content),'') IS NOT NULL LIMIT 1");
   $q->execute([$tenant,(string)$entry['product'],$moduleName]);
   if(!$q->fetchColumn())out(424,false,'No hay una fuente aprobada y lista para la lectura funcional.',[],'NATIVE_KNOWLEDGE_PENDING');
   out(200,true,'Lectura funcional de ayuda verificada.',['probe'=>'native_help','tenant_id'=>$tenant]);
  }
  billingHelp($tenant,$input,(string)($entry['product']??''),$moduleName,$module,count($sites)===1?$sites[0]:null);
 }
 $key=auth($method==='GET'&&$path==='v1/health/functional');$tid=(int)$key['tenant_id'];$keyChannel=(int)($key['channel_id']??0);
 $apiOnly=(string)($key['delivery_mode']??'inbox')==='independent'||(zynkoPlanContext(db(),$tid,false)['plan_code']??'')==='api_only';
 if($method==='GET'&&($path===''||$path==='v1/health'))out(200,true,'ZYNKO API disponible.',['version'=>'v1','tenant_id'=>$tid,'integration_id'=>ApiIntegration::id($key)]);
 requireApiPlan($tid);
 if(str_starts_with($path,'v1/email/')||($path==='v1/requests/status'&&($_GET['operation']??'')==='v1/email/send')){
  require_once $root.'/app/Services/EmailApi.php';
  header('Cache-Control: no-store');
  $environment=(string)($_GET['environment']??'');
  if(!isset(MailCenter::ENVIRONMENTS[$environment]))out(422,false,'Indique el ambiente de correo.');
  hasScope($key,'email:'.$environment);
  if($keyChannel>0||!zynkoPlanAllowsModule(zynkoPlanContext(db(),$tid,false),'email'))
   out(403,false,'Email API requiere plan de correo y credencial sin canal asignado.');
  $mail=new EmailApi(db(),parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[],$tid,ApiIntegration::id($key),$environment);
  try{
   if($method==='GET'&&$path==='v1/email/identities'){
    hasScope($key,'email:read');
    out(200,true,'Identidades autorizadas.',['identities'=>$mail->identities((string)($_GET['purpose']??''))]);
   }
   if($method==='POST'&&$path==='v1/email/send'){
    hasScope($key,'email:send');
    out(202,true,'Solicitud registrada.',$mail->enqueue(body(2300000),trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??'')),$key));
   }
   if($method==='GET'&&$path==='v1/email/history'){
    hasScope($key,'email:read');
    out(200,true,'Historial de correo.',['requests'=>$mail->history(max(1,(int)($_GET['before']??PHP_INT_MAX)))]);
   }
   if($path==='v1/email/templates'){
    if($method==='GET'){hasScope($key,'email:read');out(200,true,'Plantillas.',['templates'=>$mail->templates()]);}
    if($method==='POST'){hasScope($key,'email:templates');out(201,true,'Versión registrada.',$mail->saveTemplate(body(),$key));}
   }
   $id=(string)($_GET['request_id']??'');
   if($path==='v1/requests/status'&&isset($_SERVER['HTTP_IDEMPOTENCY_KEY'])&&$id==='')
       $id=$mail->receipt(trim((string)$_SERVER['HTTP_IDEMPOTENCY_KEY']));
   if(!preg_match('/^[a-f0-9]{64}$/D',$id))out(422,false,'Identificador de solicitud inválido.');
   if($method==='GET'&&in_array($path,['v1/requests/status','v1/email/status'],true)){
    hasScope($key,'email:read');
    if(!$record=$mail->status($id))out(404,false,'Solicitud no disponible.');
    out(200,true,'Estado de correo.',$record);
   }
   if($method==='POST'&&$path==='v1/email/reconcile'){
    hasScope($key,'email:reconcile');
    out(200,true,'Solicitud conciliada.',$mail->reconcile($id,body(4096),$key));
   }
   out(404,false,'Operación de correo no disponible.');
  }catch(InvalidArgumentException $error){out(422,false,$error->getMessage());}
   catch(DomainException $error){out(403,false,$error->getMessage());}
   catch(LogicException $error){out(409,false,$error->getMessage());}
 }
 if($method==='POST'&&$path==='v1/izzy/billing-help'){
  header('Cache-Control: no-store');
  hasScope($key,'izzy:billing-help:read');
  if(empty($key['expires_at']))out(403,false,'La clave de ayuda requiere vencimiento.');
  billingHelp($tid,body(),'IZZY','Facturación','facturas');
 }
 if($method==='GET'&&$path==='v1/health/functional'){
  header('Cache-Control: no-store');
  hasScope($key,'health:read');
  if(empty($key['expires_at'])||$keyChannel<1)out(403,false,'Usa una clave de salud con canal y vencimiento.');
  $probe=db()->prepare("SELECT c.id FROM channels c JOIN tenants t ON t.id=c.tenant_id
      WHERE c.id=? AND c.tenant_id=? AND c.status='connected' AND t.status NOT IN ('closed','suspended')");
  $probe->execute([$keyChannel,$tid]);
  if(!$probe->fetchColumn())out(403,false,'El canal autorizado para el sondeo no está activo.');
  db()->query('SELECT conversation_id,direction FROM messages WHERE 1=0');
  out(200,true,'Lectura funcional disponible.',['probe'=>'api','tenant_id'=>$tid]);
 }
 if($method==='GET'&&$path==='v1/whatsapp/calls/config'){
  header('Cache-Control: no-store');
  hasScope($key,'whatsapp:calls:config');
  if($keyChannel<1||empty($key['expires_at']))out(403,false,'La consulta requiere una clave con canal y vencimiento.');
  $q=db()->prepare("SELECT c.id,c.uuid,c.type,c.settings_json,c.external_phone_id FROM channels c
      JOIN tenants t ON t.id=c.tenant_id WHERE c.id=? AND c.tenant_id=? AND c.type='whatsapp'
      AND c.status IN ('connected','warning') AND t.status NOT IN ('closed','suspended')");
  $q->execute([$keyChannel,$tid]);$channel=$q->fetch();
  if(!$channel||ChannelSecurity::mode($channel)==='qr_bridge'||ChannelSecurity::asset($channel)===''
      ||(isset($_GET['channel'])&&$_GET['channel']!==$channel['uuid']))out(404,false,'Canal de llamadas no disponible.');
  $profile=ChannelSecurity::callProfile(db(),$tid,$keyChannel);
  if(!$profile)out(404,false,'No hay un perfil activo para el canal de llamadas.');
  out(200,true,'Configuración de llamadas disponible.',[
      'channel'=>$channel['uuid'],
      'nivo'=>['profile_id'=>(int)$profile['id'],'voice'=>(string)($profile['voice_name']??''),'handoff_enabled'=>(bool)$profile['handoff_enabled']]
  ]);
 }
 if($method==='GET'&&$path==='v1/channels'){
  hasAnyScope($key,['channels:read','messages:send','messages:bulk','messages:receive']);$q=db()->prepare('SELECT id,uuid,type,name,display_address,status,created_at FROM channels WHERE tenant_id=?'.($keyChannel>0?' AND id=?':'').' ORDER BY name,id');$q->execute($keyChannel>0?[$tid,$keyChannel]:[$tid]);out(200,true,'Canales disponibles.',['channels'=>$q->fetchAll()]);
 }
 if($method==='GET'&&$path==='v1/messages/status'){
  hasAnyScope($key,['messages:send','messages:bulk']);
  $uuid=(string)($_GET['message_uuid']??'');
  if(!preg_match('/^[a-f0-9-]{36}$/D',$uuid))out(422,false,'message_uuid inválido.');
  $integration=ApiIntegration::id($key);
  $membership=ApiIntegration::keyMembership('h.tenant_id');
  $sql="SELECT m.uuid message_uuid,m.status,o.state queue_state,o.last_error,ch.type channel_type,ch.name channel_name FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id WHERE m.uuid=? AND m.tenant_id=? AND m.direction='out'
    AND EXISTS (SELECT 1 FROM api_message_history h WHERE h.tenant_id=m.tenant_id AND h.message_id=m.id
        AND h.channel_id=ch.id AND h.api_key_id IN ($membership))".($keyChannel>0?' AND ch.id=?':'')." LIMIT 1";
  $q=db()->prepare($sql);$args=[$uuid,$tid,$integration,$integration];if($keyChannel>0)$args[]=$keyChannel;
  $q->execute($args);$record=$q->fetch();
  if(!$record||!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),$record['channel_type']))out(404,false,'Mensaje no disponible para esta clave.');
  out(200,true,'Estado consultado.',$record);
 }
 if($method==='GET'&&$path==='v1/whatsapp/templates'){
  header('Cache-Control: no-store');
  hasScope($key,'whatsapp:templates:read');
  if(!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),'whatsapp'))out(403,false,'El plan no permite WhatsApp.');
  $channel=isset($_GET['channel_id'])?filter_var($_GET['channel_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
  $after=$_GET['after']??'';
  if($channel===false||!is_string($after)||strlen($after)>2048||preg_match('/[[:cntrl:]]/',$after)||($channel===null&&$after!=='')){
   out(422,false,'Indique channel_id y cursor válidos.');
  }
  if($channel!==null&&$keyChannel>0&&$channel!==$keyChannel)out(403,false,'Canal no autorizado para esta clave.');
  $selected=$channel??($keyChannel?:null);
  $q=db()->prepare("SELECT id,uuid,name,type,status,settings_json,external_account_id,token_ciphertext
      FROM channels WHERE tenant_id=? AND type='whatsapp' AND status='connected'".($selected!==null?' AND id=?':'').' ORDER BY name,id');
  $q->execute($selected!==null?[$tid,$selected]:[$tid]);
  $channels=array_values(array_filter($q->fetchAll(),[ChannelProviderGateway::class,'supportsTemplateCatalog']));
  $publicChannels=array_map(static fn(array $row)=>array_intersect_key($row,array_flip(['id','uuid','name','type','status'])),$channels);
  if($channel===null)out(200,true,'Canales habilitados para consultar plantillas.',['channels'=>$publicChannels]);
  if(!$channels)out(404,false,'Canal no disponible para consultar plantillas.');
  try{
   $page=(new ChannelProviderGateway(db(),$root))->templates($channels[0],$after);
  }catch(ChannelDispatchException){
   out(502,false,'No se pudo consultar el catálogo del proveedor.',[],'WHATSAPP_TEMPLATE_CATALOG_UNAVAILABLE');
  }
  $catalog=[];
  foreach($page['templates'] as $template){
   if(($template['status']??'')!=='APPROVED'||!preg_match('/^[0-9]{1,30}$/D',(string)($template['id']??''))
       ||empty($template['name'])||empty($template['language']))continue;
   $components=[];
   foreach($template['components']??[] as $component){
    $item=array_intersect_key($component,array_flip(['type','format','text']));
    if(isset($component['buttons']))$item['buttons']=array_map(static fn(array $button)=>
      array_intersect_key($button,array_flip(['type','text','url','phone_number'])), $component['buttons']);
    $components[]=$item;
   }
   try{
    $positions=ChannelTemplateComponents::bodyParameterPositions($template);
    $supported=count($positions)<=100;
   }catch(InvalidArgumentException){
    $positions=[];
    $supported=false;
   }
   $catalog[]=['id'=>(string)$template['id'],'name'=>$template['name'],'language'=>$template['language'],
     'category'=>$template['category']??null,'status'=>'APPROVED','components'=>$components,
     'send_supported'=>$supported,'template_values'=>$supported?array_map(static fn(int $position)=>
       ['component'=>'BODY','position'=>$position,'type'=>'text','required'=>true,'max_bytes'=>4096],$positions):null];
  }
  out(200,true,'Plantillas aprobadas.',['channel'=>$publicChannels[0],'templates'=>$catalog,'after'=>$page['after']]);
 }
 if($method==='GET'&&$path==='v1/whatsapp/history'){
  hasScope($key,'whatsapp:status');
  if(!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),'whatsapp'))out(403,false,'El plan no permite WhatsApp.');
  $page=max(1,min(100000,(int)($_GET['page']??1)));
  $per=max(1,min(100,(int)($_GET['per_page']??20)));
  $search=mb_substr(trim((string)($_GET['q']??'')),0,80);
  $integration=ApiIntegration::id($key);
  $membership=ApiIntegration::keyMembership('h.tenant_id');
  $where=" WHERE h.tenant_id=? AND h.api_key_id IN ($membership) AND ch.type='whatsapp'";
  $args=[$tid,$integration,$integration];
  if(!empty($key['channel_id'])){$where.=' AND h.channel_id=?';$args[]=(int)$key['channel_id'];}
  if($search!==''){$where.=' AND (h.destination LIKE ? OR m.uuid LIKE ?)';$like='%'.$search.'%';$args[]=$like;$args[]=$like;}
  $join=' FROM api_message_history h JOIN messages m ON m.id=h.message_id AND m.tenant_id=h.tenant_id JOIN channels ch ON ch.id=h.channel_id AND ch.tenant_id=h.tenant_id LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=h.tenant_id';
  $cq=db()->prepare('SELECT COUNT(*)'.$join.$where);$cq->execute($args);$total=(int)$cq->fetchColumn();
  $query=db()->prepare('SELECT h.created_at,h.destination,h.delivery_mode,ch.name channel_name,m.uuid message_uuid,m.body,m.status,o.state queue_state,o.last_error'.$join.$where.' ORDER BY h.id DESC LIMIT '.(int)$per.' OFFSET '.(int)(($page-1)*$per));
  $query->execute($args);
  out(200,true,'Historial de WhatsApp API.',['page'=>$page,'per_page'=>$per,'total'=>$total,'pages'=>max(1,(int)ceil($total/$per)),'messages'=>$query->fetchAll()]);
 }
 if($method==='GET'&&$path==='v1/whatsapp/status'){
  hasScope($key,'whatsapp:status');
  if(!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),'whatsapp'))out(403,false,'El plan no permite WhatsApp.');
  $uuid=(string)($_GET['message_uuid']??'');if(!preg_match('/^[a-f0-9-]{36}$/D',$uuid))out(422,false,'message_uuid inválido.');
  $integration=ApiIntegration::id($key);
  $membership=ApiIntegration::keyMembership('h.tenant_id');
  $sql="SELECT m.uuid message_uuid,m.status,o.state queue_state,o.last_error FROM api_message_history h JOIN messages m ON m.id=h.message_id AND m.tenant_id=h.tenant_id JOIN channels ch ON ch.id=h.channel_id AND ch.tenant_id=h.tenant_id LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id WHERE m.uuid=? AND h.tenant_id=? AND h.api_key_id IN ($membership) AND m.direction='out' AND ch.type='whatsapp'".($keyChannel>0?' AND h.channel_id=?':'')." LIMIT 1";
  $q=db()->prepare($sql);$args=[$uuid,$tid,$integration,$integration];if($keyChannel>0)$args[]=$keyChannel;$q->execute($args);$r=$q->fetch();if(!$r)out(404,false,'Mensaje no encontrado para esta clave API.');out(200,true,'Estado consultado.',$r);
 }
 if($method==='GET'&&$path==='v1/requests/status'){
  header('Cache-Control: no-store');
  $operation=(string)($_GET['operation']??'');
  $scopes=ApiIntegration::STATUS_SCOPES[$operation]??[];
  if(!$scopes)out(422,false,'Operación de integración inválida.');
  hasAnyScope($key,$scopes);
  if($operation==='v1/messages/receive'&&$apiOnly)out(403,false,'Esta clave es exclusiva para envíos independientes.');
  $channel=filter_var($_GET['channel_id']??null,FILTER_VALIDATE_INT);
  $idem=trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??''));
  $batch=in_array($operation,['v1/whatsapp/send','v1/messages/bulk'],true);
  if(!$channel||$channel<1||$idem===''||strlen($idem)>($batch?150:190))out(422,false,'Indique channel_id e Idempotency-Key válidos.');
  if($keyChannel>0&&$channel!==$keyChannel)out(403,false,'Canal no autorizado para esta clave.');
  $pdo=db();
  $q=$pdo->prepare('SELECT type FROM channels WHERE tenant_id=? AND id=?');
  $q->execute([$tid,$channel]);
  $type=$q->fetchColumn();
  if(!$type||($operation==='v1/whatsapp/send'&&$type!=='whatsapp'))out(404,false,'Canal no disponible.');
  if(!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,$tid,false),$type))out(403,false,'Canal no incluido en el plan.');
  $integration=ApiIntegration::id($key);
  $q=$pdo->prepare('SELECT response_json,http_status FROM api_idempotency WHERE tenant_id=? AND idempotency_key=?');
  $q->execute([$tid,ApiIntegration::receiptKey($integration,$channel,$operation,$idem)]);
  $receipt=$q->fetch();
  if(!$receipt)out(404,false,'Solicitud sin registro para esta integración y canal.');
  $entry=json_decode((string)$receipt['response_json'],true,512,JSON_THROW_ON_ERROR);
  $ids=$batch?array_column($entry['data']['messages']??[],'message_id'):(isset($entry['message_id'])?[$entry['message_id']]:[]);
  $messages=[];
  if($ids){
   $placeholders=implode(',',array_fill(0,count($ids),'?'));
   $ownership='';
   $args=[$tid,$channel,...$ids];
   if($operation!=='v1/messages/receive'){
    $membership=ApiIntegration::keyMembership('h.tenant_id');
    $ownership=" AND EXISTS (SELECT 1 FROM api_message_history h WHERE h.tenant_id=m.tenant_id
        AND h.channel_id=c.channel_id AND h.message_id=m.id AND h.api_key_id IN ($membership))";
    array_push($args,$integration,$integration);
   }
   $q=$pdo->prepare("SELECT m.uuid message_uuid,m.status,o.state queue_state FROM messages m
        JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
        LEFT JOIN channel_outbox o ON o.message_id=m.id AND o.tenant_id=m.tenant_id
        WHERE m.tenant_id=? AND c.channel_id=? AND m.id IN ($placeholders)$ownership ORDER BY m.id");
   $q->execute($args);
   $messages=$q->fetchAll();
  }
  if($batch&&(!$ids||count($ids)!==count($messages)))out(404,false,'Solicitud sin registro para esta integración y canal.');
  $acknowledged=$batch||isset($entry['response']);
  out(200,true,'Solicitud consultada.',[
   'operation'=>$operation,'channel_id'=>$channel,'request_id'=>ApiIntegration::requestId(ApiIntegration::receiptKey($integration,$channel,$operation,$idem)),
   'state'=>$acknowledged?'acknowledged':'pending_or_uncertain',
   'original_http_status'=>$acknowledged?(int)$receipt['http_status']:null,'messages'=>$messages,
  ]);
 }
 if($method==='POST'&&$path==='v1/whatsapp/send'){
  hasAnyScope($key,['whatsapp:send','whatsapp:bulk']);$j=body(30*1024*1024);$idem=trim($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');if($idem===''||strlen($idem)>150)out(422,false,'Idempotency-Key obligatorio (máximo 150 caracteres).');
  $channel=filter_var($j['channel_id']??null,FILTER_VALIDATE_INT);if(!$channel||$channel<1)out(422,false,'channel_id inválido.');if($keyChannel>0&&$channel!==$keyChannel)out(403,false,'Esta clave API solo permite el canal seleccionado.');$q=db()->prepare("SELECT * FROM channels WHERE id=? AND tenant_id=? AND type='whatsapp'");$q->execute([$channel,$tid]);$ch=$q->fetch();if(!$ch)out(404,false,'Canal WhatsApp no encontrado.');if($ch['status']!=='connected')out(409,false,'Canal WhatsApp no conectado.');if(!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid),'whatsapp'))out(403,false,'El plan no permite WhatsApp.');
  $raw=$j['to']??null;if(is_string($raw))$raw=[$raw];if(!is_array($raw)||!array_is_list($raw)||count($raw)<1||count($raw)>100)out(422,false,'Indique entre 1 y 100 destinatarios.');$numbers=[];foreach($raw as $number){if(!is_string($number)||!($n=ChannelIdentity::phone($number)))out(422,false,'Número inválido; utilice formato internacional.');$numbers[$n]=$n;}$numbers=array_values($numbers);hasScope($key,count($raw)>1?'whatsapp:bulk':'whatsapp:send');
  if(count($raw)>1&&($j['consent_confirmed']??false)!==true)out(422,false,'Confirme autorización de los destinatarios mediante consent_confirmed=true.');
  if(isset($j['message'])&&!is_string($j['message']))out(422,false,'message debe ser texto.');$text=trim($j['message']??'');if(mb_strlen($text)>4096)out(422,false,'Mensaje demasiado largo.');$structured=null;
  if(isset($j['template_id'])){try{$structured=ChannelStructuredMessage::build($ch,['kind'=>'template','template_id'=>$j['template_id'],'values'=>$j['template_values']??[]]);}catch(InvalidArgumentException $e){out(422,false,$e->getMessage());}}
  $input=$j['attachments']??[];if(!is_array($input)||!array_is_list($input)||count($input)>5)out(422,false,'Máximo cinco adjuntos.');if($structured&&($input||$text!==''))out(422,false,'Envíe la plantilla sin texto ni adjuntos adicionales.');if(!$structured&&$text===''&&!$input)out(422,false,'Incluya mensaje, plantilla o adjunto.');
  $mimeMap=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf','video/mp4'=>'mp4','audio/mpeg'=>'mp3','audio/ogg'=>'ogg','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx'];$files=[];$total=0;
  foreach($input as $a){if(!is_array($a)||!is_string($a['name']??null))out(422,false,'Adjunto inválido.');$name=basename(str_replace('\\','/',$a['name']));if($name===''||strlen($name)>180)out(422,false,'Nombre de adjunto inválido.');
   if(isset($a['url'])){if(isset($a['data_base64']))out(422,false,'Use url o data_base64, no ambas.');$url=$a['url'];$mime=$a['mime']??'';if(ChannelSecurity::mode($ch)==='qr_bridge')out(422,false,'Para QR utilice data_base64 en lugar de URL.');if(!is_string($url)||!is_string($mime)||!isset($mimeMap[$mime])||!ChannelProviderGateway::validPublicMediaUrl($url))out(422,false,'URL HTTPS pública o MIME inválido.');$files[]=['name'=>$name,'url'=>$url,'mime'=>$mime,'remote'=>true];continue;}
   $b64=$a['data_base64']??null;if(!is_string($b64)||strlen($b64)>14*1024*1024)out(422,false,'Adjunto demasiado grande o inválido.');$bytes=base64_decode($b64,true);if($bytes===false||$bytes===''||strlen($bytes)>10*1024*1024)out(422,false,'Adjunto inválido o superior a 10 MB.');$total+=strlen($bytes);if($total>20*1024*1024)out(422,false,'Máximo 20 MB por solicitud.');$mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);if(!isset($mimeMap[$mime]))out(422,false,'Formato de archivo no permitido.');$files[]=['name'=>$name,'bytes'=>$bytes,'mime'=>$mime,'ext'=>$mimeMap[$mime]];
  }
  $p=db();$idemKey=ApiIntegration::receiptKey(ApiIntegration::id($key),$channel,$path,$idem);$payloadHash=hash('sha256',json_encode($j,JSON_THROW_ON_ERROR));$saved=[];$created=[];$results=[];$p->beginTransaction();
  try{ // lock per tenant serializes admission and idempotency, not provider I/O
   requireActiveWriteCredential($p,$tid,$key);$lockedPlan=zynkoPlanContext($p,$tid,false);if(!zynkoPlanAllowsChannel($lockedPlan,'whatsapp'))throw new RuntimeException('Canal no incluido en el plan.');
   $q=$p->prepare('SELECT response_json,http_status FROM api_idempotency WHERE tenant_id=? AND idempotency_key=?');$q->execute([$tid,$idemKey]);if($old=$q->fetch()){$oldData=json_decode($old['response_json'],true);$p->commit();if(($oldData['data']['request_hash']??'')!==$payloadHash)out(409,false,'La clave ya se utilizó con otra solicitud.');http_response_code((int)$old['http_status']);echo $old['response_json'];exit;}
   $media=[];foreach($files as $f){if(!empty($f['remote'])){$media[]=$f;continue;}$rel='uploads/chat/'.$tid.'/api';$dir=$root.'/public/'.$rel;if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('No se pudo crear almacenamiento.');$fn=bin2hex(random_bytes(20)).'.'.$f['ext'];$absolute=$dir.'/'.$fn;$saved[]=$absolute;if(file_put_contents($absolute,$f['bytes'],LOCK_EX)!==strlen($f['bytes']))throw new RuntimeException('No se pudo guardar adjunto.');chmod($absolute,0640);$media[]=['name'=>$f['name'],'url'=>$rel.'/'.$fn,'mime'=>$f['mime']];}
   $limit=monthlyChatLimit($tid);$used=0;if($limit!==null){$q=$p->prepare("SELECT COUNT(*) FROM conversations WHERE tenant_id=? AND api_only=0 AND created_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01') AND created_at<DATE_ADD(LAST_DAY(CURDATE()),INTERVAL 1 DAY)");$q->execute([$tid]);$used=(int)$q->fetchColumn();}
   $gateway=new ChannelProviderGateway($p,$root);foreach($numbers as $to){$to=(string)$to;$q=$p->prepare('SELECT contact_id FROM contact_identities WHERE tenant_id=? AND channel_id=? AND external_id=? LIMIT 1');$q->execute([$tid,$channel,$to]);$contact=(int)$q->fetchColumn();if(!$contact){$q=$p->prepare('SELECT id FROM contacts WHERE tenant_id=? AND phone=? LIMIT 1');$q->execute([$tid,$to]);$contact=(int)$q->fetchColumn();}if(!$contact){$p->prepare('INSERT INTO contacts(tenant_id,uuid,name,phone) VALUES(?,?,?,?)')->execute([$tid,uuid4(),$to,$to]);$contact=(int)$p->lastInsertId();}
    $p->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id)')->execute([$tid,$contact,$channel,$to]);
    $q=$p->prepare("SELECT id FROM conversations WHERE tenant_id=? AND channel_id=? AND contact_id=? AND status IN ('open','pending') AND api_only=? AND archived_at IS NULL AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");$q->execute([$tid,$channel,$contact,$apiOnly?1:0]);$cid=(int)$q->fetchColumn();if(!$cid){if(!$apiOnly){zynkoPlanRequireChatCapacity($p,$tid,$lockedPlan,'whatsapp');if($limit!==null&&$used>=$limit)throw new OverflowException('Límite mensual de conversaciones alcanzado.');$used++;}$p->prepare("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at,api_only) VALUES(?,?,?,?,'open',NOW(),?)")->execute([$tid,uuid4(),$channel,$contact,$apiOnly?1:0]);$cid=(int)$p->lastInsertId();$created[]=$cid;}
    $uuid=uuid4();$msgBody=$structured?ChannelStructuredMessage::body($structured):$text;$p->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,media_json,status,sent_at) VALUES(?,?,?,'out','system',?,?,?,'queued',NOW())")->execute([$tid,$cid,$uuid,$media?'media':'text',$msgBody?:null,$media?json_encode($media,JSON_THROW_ON_ERROR):null]);$mid=(int)$p->lastInsertId();$queuePayload=$structured??['kind'=>'api_send'];$queuePayload['api_destination']=$to;$p->prepare('INSERT INTO channel_structured_outbox(message_id,tenant_id,channel_id,payload_json) VALUES(?,?,?,?)')->execute([$mid,$tid,$channel,json_encode($queuePayload,JSON_THROW_ON_ERROR)]);if(!$gateway->enqueue($tid,$cid,$mid))throw new RuntimeException('No se pudo registrar la cola.');$p->prepare('INSERT INTO api_message_history(tenant_id,api_key_id,channel_id,message_id,destination,delivery_mode) VALUES(?,?,?,?,?,?)')->execute([$tid,(int)$key['id'],$channel,$mid,$to,$apiOnly?'independent':'inbox']);$p->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);IntegrationWebhooks::record($p,$tid,ApiIntegration::id($key),$channel,$mid,$path,$idemKey);$results[]=['to'=>$to,'message_uuid'=>$uuid,'conversation_id'=>$cid,'message_id'=>$mid,'status'=>'queued'];
   }
   $resp=['ok'=>true,'message'=>'Mensajes registrados en cola.','data'=>['request_id'=>ApiIntegration::requestId($idemKey),'request_hash'=>$payloadHash,'count'=>count($results),'messages'=>$results]];$json=json_encode($resp,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$p->prepare('INSERT INTO api_idempotency(tenant_id,idempotency_key,response_json,http_status,created_at) VALUES(?,?,?,?,NOW())')->execute([$tid,$idemKey,$json,202]);$p->commit();
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();foreach($saved as $f)@unlink($f);if($e instanceof OverflowException)out(429,false,$e->getMessage());throw $e;}
  if(!$apiOnly)foreach($created as $cid)zynkoRealtimePublishSafe($p,$tid,'conversation.created',['conversation_id'=>$cid,'channel'=>'whatsapp'],'conversation',(string)$cid);if(!$apiOnly)foreach($results as $r){try{zynkoRealtimePublishMessage($p,$tid,$r['message_id'],['channel'=>'whatsapp','sender'=>'system']);}catch(Throwable $e){}}
  logReq($tid,(int)$key['id'],'v1/whatsapp/send',$idem,202,$j);http_response_code(202);echo $json;exit;
 }

 if($method==='POST'&&$path==='v1/messages/bulk'){
  hasScope($key,'messages:bulk');
  $j=body();$idem=trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??''));
  if($idem===''||strlen($idem)>150)out(422,false,'Idempotency-Key obligatorio (máximo 150 caracteres).');
  $channel=(int)($j['channel_id']??0);
  if($channel<1||($keyChannel>0&&$channel!==$keyChannel))out(403,false,'Canal no autorizado para esta clave.');
  $q=db()->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=?');$q->execute([$channel,$tid]);$ch=$q->fetch();
  if(!$ch)out(404,false,'Canal no encontrado.');
  if(!in_array((string)$ch['type'],['messenger','instagram','telegram','x'],true))out(422,false,'Use v1/whatsapp/send para WhatsApp. Este endpoint es para canales sociales compatibles.');
  if($ch['status']!=='connected')out(409,false,'El canal no está conectado.');
  if(!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid),'whatsapp'===($ch['type']??'')?'whatsapp':(string)$ch['type']))out(403,false,'Canal no incluido en el plan.');
  if(($j['consent_confirmed']??false)!==true)out(422,false,'Confirme el consentimiento de todos los destinatarios.');
  $targets=$j['to']??null;
  if(!is_array($targets)||!array_is_list($targets)||count($targets)<2||count($targets)>100)out(422,false,'Indique entre 2 y 100 destinatarios.');
  $text=trim((string)($j['message']??''));
  if($text===''||mb_strlen($text)>4096)out(422,false,'Indique un texto de máximo 4096 caracteres.');
  $recipients=[];
  foreach($targets as $item){
   if(!is_string($item)||!preg_match('/^[A-Za-z0-9_.:\-]{1,190}$/D',trim($item)))out(422,false,'Identificador de destinatario inválido.');
   $recipient=trim($item);$recipients[$recipient]=$recipient;
  }
  $recipients=array_values($recipients);
  $pdo=db();$idemKey=ApiIntegration::receiptKey(ApiIntegration::id($key),$channel,$path,$idem);
  $payloadHash=hash('sha256',json_encode($j,JSON_THROW_ON_ERROR));$result=[];$created=[];
  $pdo->beginTransaction();
  try{
   requireActiveWriteCredential($pdo,$tid,$key);
   $q=$pdo->prepare('SELECT response_json,http_status FROM api_idempotency WHERE tenant_id=? AND idempotency_key=?');$q->execute([$tid,$idemKey]);
   if($old=$q->fetch()){
    $previous=json_decode((string)$old['response_json'],true)?:[];$pdo->commit();
    if(($previous['data']['request_hash']??'')!==$payloadHash)out(409,false,'La clave ya corresponde a otra solicitud.');
    http_response_code((int)$old['http_status']);echo $old['response_json'];exit;
   }
   $ctx=zynkoPlanContext($pdo,$tid,false);$gateway=new ChannelProviderGateway($pdo,$root);
   foreach($recipients as $destination){
    $q=$pdo->prepare('SELECT contact_id FROM contact_identities WHERE tenant_id=? AND channel_id=? AND external_id=? LIMIT 1');
    $q->execute([$tid,$channel,$destination]);$contactId=(int)$q->fetchColumn();
    if(!$contactId){
     $pdo->prepare('INSERT INTO contacts(tenant_id,uuid,name) VALUES(?,?,?)')->execute([$tid,uuid4(),$destination]);$contactId=(int)$pdo->lastInsertId();
     $pdo->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id)')->execute([$tid,$contactId,$channel,$destination]);
    }
    $q=$pdo->prepare("SELECT id FROM conversations WHERE tenant_id=? AND channel_id=? AND contact_id=? AND api_only=? AND status IN ('open','pending') AND archived_at IS NULL AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");
    $q->execute([$tid,$channel,$contactId,$apiOnly?1:0]);$conversationId=(int)$q->fetchColumn();
    if(!$conversationId){
     if(!$apiOnly)zynkoPlanRequireChatCapacity($pdo,$tid,$ctx,(string)$ch['type']);
     $pdo->prepare("INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at,api_only) VALUES(?,?,?,?,'open',NOW(),?)")->execute([$tid,uuid4(),$channel,$contactId,$apiOnly?1:0]);
     $conversationId=(int)$pdo->lastInsertId();$created[]=$conversationId;
    }
    $uuid=uuid4();
    $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','system','text',?,'queued',NOW())")->execute([$tid,$conversationId,$uuid,$text]);
    $messageId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO channel_structured_outbox(message_id,tenant_id,channel_id,payload_json) VALUES(?,?,?,?)')->execute([$messageId,$tid,$channel,json_encode(['kind'=>'api_send','api_destination'=>$destination],JSON_THROW_ON_ERROR)]);
    if(!$gateway->enqueue($tid,$conversationId,$messageId))throw new RuntimeException('No se pudo registrar el despacho en cola.');
    $pdo->prepare('INSERT INTO api_message_history(tenant_id,api_key_id,channel_id,message_id,destination,delivery_mode) VALUES(?,?,?,?,?,?)')->execute([$tid,(int)$key['id'],$channel,$messageId,$destination,$apiOnly?'independent':'inbox']);
    $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$conversationId,$tid]);
    IntegrationWebhooks::record($pdo,$tid,ApiIntegration::id($key),$channel,$messageId,$path,$idemKey);
    $result[]=['to'=>$destination,'message_uuid'=>$uuid,'message_id'=>$messageId,'status'=>'queued'];
   }
   $reply=['ok'=>true,'message'=>'Mensajes registrados en cola.','data'=>['request_id'=>ApiIntegration::requestId($idemKey),'request_hash'=>$payloadHash,'count'=>count($result),'messages'=>$result]];
   $encoded=json_encode($reply,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $pdo->prepare('INSERT INTO api_idempotency(tenant_id,idempotency_key,response_json,http_status,created_at) VALUES(?,?,?,?,NOW())')->execute([$tid,$idemKey,$encoded,202]);
   $pdo->commit();
  }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
  if(!$apiOnly)foreach($created as $cid)zynkoRealtimePublishSafe($pdo,$tid,'conversation.created',['conversation_id'=>$cid,'channel'=>$ch['type']],'conversation',(string)$cid);
  if(!$apiOnly)foreach($result as $item)zynkoRealtimePublishMessage($pdo,$tid,(int)$item['message_id'],['channel'=>$ch['type'],'sender'=>'system']);
  logReq($tid,(int)$key['id'],'v1/messages/bulk',$idem,202,$j);
  http_response_code(202);echo $encoded;exit;
 }

 if($method==='POST'&&$path==='v1/messages/send'){
  hasScope($key,'messages:send');$j=body();$idem=trim($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');if($apiOnly&&$idem==='')out(422,false,'Idempotency-Key obligatorio para envío independiente.');
  $channel=(int)($j['channel_id']??0);if($keyChannel>0&&$channel!==$keyChannel)out(403,false,'Esta clave API solo permite el canal seleccionado.');if(!is_string($j['to']??null))out(422,false,'to debe ser un número o identificador de texto; para varios números use v1/whatsapp/send.');$to=trim($j['to']);$name=trim((string)($j['contact_name']??$to));$text=trim((string)($j['message']??''));if($channel<1||$to===''||$text==='')out(422,false,'Requiere channel_id, to y message.');$q=db()->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=?');$q->execute([$channel,$tid]);$ch=$q->fetch();if($ch&&!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),(string)$ch['type']))out(403,false,'Canal no incluido en el plan.');if(!$ch)out(404,false,'Canal no encontrado.');if($ch['status']!=='connected')out(409,false,'El canal existe pero aún no está conectado/autorizado con el proveedor.');
  $receipt=beginMessageWrite($tid,$key,$channel,$path,$idem,$j);
  $q=db()->prepare('SELECT contact_id FROM contact_identities WHERE tenant_id=? AND channel_id=? AND external_id=? LIMIT 1');$q->execute([$tid,$channel,$to]);$contact=(int)($q->fetchColumn()?:0);if(!$contact&&$ch['type']==='whatsapp'){$q=db()->prepare('SELECT id FROM contacts WHERE tenant_id=? AND phone=? LIMIT 1');$q->execute([$tid,$to]);$contact=(int)($q->fetchColumn()?:0);}if(!$contact){db()->prepare('INSERT INTO contacts(tenant_id,uuid,name,phone,email) VALUES(?,?,?,?,?)')->execute([$tid,uuid4(),$name,$ch['type']==='whatsapp'?$to:null,$ch['type']==='email'?$to:null]);$contact=(int)db()->lastInsertId();}db()->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id,profile_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),profile_json=VALUES(profile_json)')->execute([$tid,$contact,$channel,$to,json_encode(['name'=>$name],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
  $q=db()->prepare("SELECT id FROM conversations WHERE tenant_id=? AND channel_id=? AND contact_id=? AND status IN ('open','pending') AND api_only=? ORDER BY id DESC LIMIT 1");$q->execute([$tid,$channel,$contact,$apiOnly?1:0]);$cid=(int)($q->fetchColumn()?:0);$newConversation=false;if(!$cid){$cid=zynkoPlanCreateChat(db(),$tid,$channel,$contact,(string)$ch['type'],uuid4(),false,$apiOnly);$newConversation=true;if(!$apiOnly)zynkoRealtimePublish(db(),$tid,'conversation.created',['conversation_id'=>$cid,'channel'=>$ch['type'],'contact_name'=>$name],'conversation',(string)$cid);}
  $uuid=uuid4();db()->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','system','text',?,'queued',NOW())")->execute([$tid,$cid,$uuid,$text]);$messageId=(int)db()->lastInsertId();db()->prepare('INSERT INTO api_message_history(tenant_id,api_key_id,channel_id,message_id,destination,delivery_mode) VALUES(?,?,?,?,?,?)')->execute([$tid,(int)$key['id'],$channel,$messageId,$to,$apiOnly?'independent':'inbox']);db()->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=?')->execute([$cid]);if($receipt!==null){
   db()->prepare("UPDATE api_idempotency SET response_json=JSON_SET(response_json,'$.message_id',?) WHERE tenant_id=? AND idempotency_key=?")->execute([$messageId,$tid,$receipt]);
  }
  IntegrationWebhooks::record(db(),$tid,ApiIntegration::id($key),$channel,$messageId,$path,$receipt);
  if(in_array((string)$ch['type'],['webchat','email'],true))db()->prepare("UPDATE messages SET status='sent' WHERE id=? AND tenant_id=?")->execute([$messageId,$tid]);
  if(!$apiOnly)zynkoRealtimePublishMessage(db(),$tid,$messageId,['channel'=>$ch['type'],'sender'=>'system']);
  db()->commit();
  $dispatch=[true,'Canal interno'];if(!in_array((string)$ch['type'],['webchat','email'],true))$dispatch=(new ChannelProviderGateway(db(),$root))->dispatch($ch,$to,$text,[],$messageId);$resp=['ok'=>$dispatch[0],'message'=>$dispatch[0]?'Mensaje aceptado y despachado por el canal.':'El proveedor rechazó el despacho.','data'=>['request_id'=>ApiIntegration::requestId($receipt),'message_uuid'=>$uuid,'conversation_id'=>$cid,'status'=>$dispatch[2]['delivery_state']??($dispatch[0]?'sent':'failed'),'provider_status'=>$dispatch[2]['delivery_state']??($dispatch[0]?'sent':'failed'),'provider_message'=>$dispatch[1]]];$json=json_encode($resp,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);zynkoFinishMessageReceipt(db(),$tid,$receipt,$resp,202);logReq($tid,(int)$key['id'],'v1/messages/send',$idem,202,$j);http_response_code(202);echo $json;exit;
 }
 if($method==='POST'&&$path==='v1/messages/receive'){
  if($apiOnly)out(403,false,'Esta clave es exclusiva para envíos independientes.');
  hasAnyScope($key,['messages:receive','messages:send']);$j=body();$idem=trim($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');$channel=(int)($j['channel_id']??0);if($keyChannel>0&&$channel!==$keyChannel)out(403,false,'Esta clave API solo permite el canal seleccionado.');$from=trim((string)($j['from']??''));$name=trim((string)($j['contact_name']??$from));$text=trim((string)($j['message']??''));if($channel<1||$from===''||$text==='')out(422,false,'Requiere channel_id, from y message.');$q=db()->prepare('SELECT * FROM channels WHERE id=? AND tenant_id=?');$q->execute([$channel,$tid]);$ch=$q->fetch();if($ch&&!zynkoPlanAllowsChannel(zynkoPlanContext(db(),$tid,false),(string)$ch['type']))out(403,false,'Canal no incluido en el plan.');if(!$ch)out(404,false,'Canal no encontrado.');if($ch['status']!=='connected')out(409,false,'El canal todavía no está conectado/autorizado.');
  $receipt=beginMessageWrite($tid,$key,$channel,$path,$idem,$j);
  $q=db()->prepare('SELECT contact_id FROM contact_identities WHERE tenant_id=? AND channel_id=? AND external_id=? LIMIT 1');$q->execute([$tid,$channel,$from]);$contact=(int)($q->fetchColumn()?:0);if(!$contact&&$ch['type']==='whatsapp'){$q=db()->prepare('SELECT id FROM contacts WHERE tenant_id=? AND phone=? LIMIT 1');$q->execute([$tid,$from]);$contact=(int)($q->fetchColumn()?:0);}if(!$contact){db()->prepare('INSERT INTO contacts(tenant_id,uuid,name,phone,email) VALUES(?,?,?,?,?)')->execute([$tid,uuid4(),$name,$ch['type']==='whatsapp'?$from:null,$ch['type']==='email'?$from:null]);$contact=(int)db()->lastInsertId();}db()->prepare('INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id,profile_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE contact_id=VALUES(contact_id),profile_json=VALUES(profile_json)')->execute([$tid,$contact,$channel,$from,json_encode(['name'=>$name],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
  $q=db()->prepare("SELECT id FROM conversations WHERE tenant_id=? AND channel_id=? AND contact_id=? AND api_only=0 AND status IN ('open','pending') AND archived_at IS NULL AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");$q->execute([$tid,$channel,$contact]);$cid=(int)($q->fetchColumn()?:0);if(!$cid){$cid=zynkoPlanCreateChat(db(),$tid,$channel,$contact,(string)$ch['type'],uuid4());zynkoRealtimePublish(db(),$tid,'conversation.created',['conversation_id'=>$cid,'channel'=>$ch['type'],'contact_name'=>$name],'conversation',(string)$cid);}
  db()->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'in','contact','text',?,'received',NOW())")->execute([$tid,$cid,uuid4(),$text]);$inboundMessageId=(int)db()->lastInsertId();db()->prepare("UPDATE conversations SET unread_count=unread_count+1,last_message_at=NOW(),status=IF(assigned_user_id IS NULL,'open',status),archived_at=NULL WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);zynkoRealtimePublishMessage(db(),$tid,$inboundMessageId,['channel'=>$ch['type'],'sender'=>'contact']);zynkoRealtimePublish(db(),$tid,'conversation.updated',['conversation_id'=>$cid,'channel'=>$ch['type'],'reason'=>'inbound_message','message_id'=>$inboundMessageId],'conversation',(string)$cid);
  if($receipt!==null){
   db()->prepare("UPDATE api_idempotency SET response_json=JSON_SET(response_json,'$.message_id',?) WHERE tenant_id=? AND idempotency_key=?")->execute([$inboundMessageId,$tid,$receipt]);
  }
  IntegrationWebhooks::record(db(),$tid,ApiIntegration::id($key),$channel,$inboundMessageId,$path,$receipt);
  db()->commit();
  $ownership=db()->prepare('SELECT status,assigned_user_id FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');$ownership->execute([$cid,$tid]);$ownerState=$ownership->fetch()?:[];$assignedUserId=(int)($ownerState['assigned_user_id']??0);
  $company=(string)(db()->query('SELECT name FROM tenants WHERE id='.(int)$tid)->fetchColumn()?:'la empresa');
  $flow=null;
  $decision=NivoAttention::state(db(),$tid,$cid);
  if(!$assignedUserId&&$decision['allowed']){
   try{
    require_once $root.'/app/Services/NivoFlowRuntime.php';
    $flow=(new NivoFlowRuntime(db(),$root))->receive($tid,$cid,$inboundMessageId,$name,$company);
   }catch(Throwable $error){
    error_log('ZYNKO published API flow failed: '.get_class($error));
    $flow=['reply'=>null,'handoff'=>true,'source'=>'nivo:flow-error','outputs'=>[]];
   }
  }
  if($flow!==null){$engine=$flow;}
  elseif($assignedUserId>0||!$decision['allowed']){$engine=['reply'=>null,'handoff'=>true,'source'=>'handoff:assigned','sources'=>[],'reason'=>'human_assigned'];}
  else{$automation=AutomationEngine::evaluate(db(),$tid,$cid,(string)$ch['type'],$text);$engine=($automation&&(!empty($automation['stop'])||!empty($automation['reply'])))?$automation:NivoEngine::evaluate(db(),$tid,$cid,$text,(string)$ch['type'],$name,$company);}
  $reply=$engine['reply']??null;$replyDelivery=null;if(!empty($engine['handoff'])&&$assignedUserId===0)db()->prepare("UPDATE conversations SET status='pending' WHERE id=? AND tenant_id=?")->execute([$cid,$tid]);
  if($flow!==null){
   $gateway=new ChannelProviderGateway(db(),$root);
   foreach($flow['outputs'] as $output)$replyDelivery=$gateway->dispatchQueued($tid,$output,$cid);
  }
  if($flow===null&&$reply&&$assignedUserId===0){
   $pdo=db();$pdo->beginTransaction();
   try{
    NivoAttention::lockConversation($pdo,$tid,$cid);
    $live=NivoAttention::state($pdo,$tid,$cid,true);
    if(!$live['allowed']||$live['after']>=$inboundMessageId||!NivoAttention::claim($pdo,$tid,$cid,$inboundMessageId)){
     $reply=null;
    }else{
     if(!empty($engine['handoff'])&&$live['configured']&&$live['policy']['transfer'])NivoAttention::hold($pdo,$tid,$cid,'transfer');
     $pdo->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at) VALUES(?,?,?,'out','bot','text',?,'queued',NOW())")->execute([$tid,$cid,uuid4(),$reply]);
     $replyMessageId=(int)$pdo->lastInsertId();
     $gateway=new ChannelProviderGateway($pdo,$root);
     $gateway->enqueue($tid,$cid,$replyMessageId);
     $pdo->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=? AND tenant_id=?')->execute([$cid,$tid]);
     $origin=($engine['source']??null)==='automation'?'automation':'nivo';
     zynkoRealtimePublishMessage($pdo,$tid,$replyMessageId,['channel'=>$ch['type'],'sender'=>'bot','trace'=>['origin'=>$origin]]);
     zynkoRealtimePublish($pdo,$tid,'conversation.updated',['conversation_id'=>$cid,'reason'=>'bot_reply','message_id'=>$replyMessageId],'conversation',(string)$cid);
    }
    $pdo->commit();
   }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
   if($reply!==null)$replyDelivery=$gateway->dispatchQueued($tid,$replyMessageId,$cid);
  }
  $resp=['ok'=>true,'message'=>'Mensaje recibido por ZYNKO.','data'=>['request_id'=>ApiIntegration::requestId($receipt),'conversation_id'=>$cid,'channel'=>$ch['type'],'nivo'=>['reply'=>$reply,'handoff'=>(bool)($engine['handoff']??false),'source'=>$engine['source']??null,'sources'=>$engine['sources']??[],'reason'=>$engine['reason']??null],'delivery_note'=>$reply?($replyDelivery&&$replyDelivery[0]?'La respuesta de NIVO fue despachada por el canal conectado.':'La respuesta quedó registrada, pero el proveedor reportó un fallo de entrega.'):($assignedUserId>0?'La conversación está bajo atención humana; NIVO no respondió automáticamente.':null)]];$json=json_encode($resp,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);zynkoFinishMessageReceipt(db(),$tid,$receipt,$resp,200);logReq($tid,(int)$key['id'],'v1/messages/receive',$idem,200,$j);http_response_code(200);echo $json;exit;
 }
 if($path==='v1/nivo/flow-jobs'&&in_array($method,['GET','POST'],true)){
  hasScope($key,'nivo:context');
  if($apiOnly||!zynkoPlanAllowsModule(zynkoPlanContext(db(),$tid,false),'chatbot'))out(403,false,'NIVO no está disponible para esta clave.');
  if($method==='GET'){
   $q=db()->prepare("SELECT id,input_text,created_at,conversation_id FROM nivo_flow_jobs WHERE tenant_id=? AND api_key_id=? AND status='pending' AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE) ORDER BY id LIMIT 25");
   $q->execute([$tid,(int)$key['id']]);
   $jobs=[];
   foreach($q->fetchAll(PDO::FETCH_ASSOC) as $job){
    $decision=NivoAttention::state(db(),$tid,(int)$job['conversation_id']);
    if(!$decision['allowed']||!($decision['policy']['flows']??true))continue;
    unset($job['conversation_id']);$jobs[]=$job;
   }
   out(200,true,'Solicitudes disponibles.',['jobs'=>$jobs]);
  }
  $input=body();$id=filter_var($input['id']??0,FILTER_VALIDATE_INT);$status=$input['status']??'';$value=$input['value']??'';
  if(!$id||!in_array($status,['completed','failed'],true)||!is_string($value)||mb_strlen($value)>2000)out(422,false,'Resultado inválido.');
  $q=db()->prepare('SELECT conversation_id FROM nivo_flow_jobs WHERE tenant_id=? AND api_key_id=? AND id=?');
  $q->execute([$tid,(int)$key['id'],$id]);
  $decision=NivoAttention::state(db(),$tid,(int)$q->fetchColumn());
  if(!$decision['allowed']||!($decision['policy']['flows']??true))out(403,false,'Flujo no disponible.');
  $q=db()->prepare("UPDATE nivo_flow_jobs SET status=?,result_text=?,completed_at=NOW() WHERE tenant_id=? AND api_key_id=? AND id=? AND status='pending' AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
  $q->execute([$status,$value,$tid,(int)$key['id'],$id]);
  if(!$q->rowCount()){
   $q=db()->prepare('SELECT status,result_text FROM nivo_flow_jobs WHERE tenant_id=? AND api_key_id=? AND id=?');
   $q->execute([$tid,(int)$key['id'],$id]);$stored=$q->fetch();
   if(!$stored||$stored['status']!==$status||$stored['result_text']!==$value)out(409,false,'Solicitud no disponible para completar.');
  }
  out(200,true,'Resultado guardado.');
 }
 if($method==='POST'&&$path==='v1/nivo/context'){
  hasScope($key,'nivo:context');
  if(!zynkoPlanAllowsModule(zynkoPlanContext(db(),$tid,false),'chatbot'))out(403,false,'El plan no incluye contexto de NIVO.',[],'API_NIVO_PLAN_REQUIRED');
  $svc=new OpenAIProviderService(db(),dirname(__DIR__));
  $aiPolicy=$svc->tenantSettings($tid);
  $origins=$aiPolicy['allowed_origins']??[];
  $origin=trim((string)($_SERVER['HTTP_ORIGIN']??''));
  if ($origin!=='' && $origins && !in_array(rtrim(strtolower($origin),'/'),array_map(static fn($v)=>rtrim(strtolower((string)$v),'/'),$origins),true)) {
      out(403,false,'Este origen no está autorizado para utilizar NIVO IA.');
  }
  $j=body(32768);
  $query=is_string($j['query']??null)?trim($j['query']):'';
  if ($query==='' || mb_strlen($query)>2048) out(422,false,'Requiere una consulta de hasta 2048 caracteres.');
  $words=array_unique(array_filter(preg_split('/\W+/u',mb_strtolower($query)),fn($x)=>mb_strlen($x)>=4));
  $hits=[];foreach(NivoEngine::approvedSourceRows(db(),$tid,100) as $r){$hay=mb_strtolower(($r['name']??'').' '.($r['content']??''));$score=0;foreach($words as $w)if(str_contains($hay,$w))$score++;if($score)$hits[]=['id'=>$r['id'],'name'=>$r['name'],'content'=>mb_substr((string)$r['content'],0,2500),'score'=>$score];}usort($hits,fn($a,$b)=>$b['score']<=>$a['score']);out(200,true,'Contexto autorizado recuperado.',['query'=>$query,'sources'=>array_slice($hits,0,5),'note'=>'Este endpoint recupera conocimiento. La generación con IA se activa al configurar un proveedor/modelo en NIVO.']);
 }
 out(404,false,'Endpoint no encontrado.');
}catch(OverflowException $e){out(429,false,$e->getMessage());}catch(Throwable $e){
    $reference=bin2hex(random_bytes(6));
    $code=$e instanceof PDOException?(string)$e->getCode():'';
    $sqlState=preg_match('/^[A-Z0-9]{5}$/D',$code)?' SQLSTATE '.$code:'';
    error_log('ZYNKO API '.$reference.' '.get_class($e).$sqlState.' '.basename($e->getFile()).':'.$e->getLine());
    out(500,false,'Error interno de ZYNKO API.',['reference'=>$reference]);
}
