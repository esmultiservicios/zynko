<?php
declare(strict_types=1);
require_once __DIR__.'/../Services/InfrastructureMonitor.php';

function zynkoInfrastructureAllowed():bool
{
    return isPlatformOwner()&&!zynkoIsImpersonating();
}
function zynkoInfrastructureActions():array
{
    return ['monitor_institutional_initialize','monitor_save','monitor_test','monitor_retire','monitor_run','monitor_toggle',
        'monitor_catalog_save','monitor_catalog_toggle','monitor_catalog_retire','monitor_catalog_delete','monitor_catalog_email_test','monitor_email_test'];
}

function zynkoInfrastructureHandle(string $action):never
{
    global $root;
    if(!zynkoInfrastructureAllowed()){http_response_code(403);exit;}
    $tenant=(int)$_SESSION['user']['tenant_id'];
    $owner=(int)$_SESSION['user']['id'];
    $id=max(0,(int)($_POST['monitor_id']??0));
    $json=in_array($action,['monitor_test','monitor_catalog_save','monitor_catalog_toggle','monitor_catalog_retire','monitor_catalog_delete','monitor_catalog_email_test','monitor_email_test'],true)&&($_SERVER['HTTP_ACCEPT']??'')==='application/json';
    try{
        try{assertAuthCsrf();}
        catch(RuntimeException $error){throw new DomainException('monitor_csrf_expired',0,$error);}
        if($action==='monitor_institutional_initialize'&&!isMainOwnerOnly())throw new DomainException('monitor_invalid_owner');
        $db=appDb();
        $monitor=new ZynkoInfrastructureMonitor($db,envConfig(zynkoEnvFile($root)),$tenant,$root);
        $catalogId=(int)($_POST['catalog_id']??0);
        $result=match($action){
            'monitor_institutional_initialize'=>['created'=>$monitor->initializeInstitutionalMonitors($owner)],
            'monitor_save'=>['id'=>$monitor->save($_POST,$owner)],
            'monitor_test'=>$monitor->connectionTest($_POST),
            'monitor_run'=>$monitor->runNow($id),
            'monitor_toggle'=>(function()use($monitor,$id){$monitor->toggle($id);return ['id'=>$id];})(),
            'monitor_catalog_save'=>['catalog_id'=>$monitor->saveCatalog($_POST)],
            'monitor_catalog_toggle'=>(function()use($monitor,$catalogId){
                $monitor->setCatalogEnabled($catalogId,($_POST['enabled']??'')==='1');
                return ['catalog_id'=>$catalogId];
            })(),
            'monitor_catalog_retire'=>(function()use($monitor,$catalogId){$monitor->retireCatalog($catalogId);return ['catalog_id'=>$catalogId];})(),
            'monitor_catalog_delete'=>(function()use($monitor,$catalogId){$monitor->deleteCatalog($catalogId);return ['catalog_id'=>$catalogId];})(),
            'monitor_catalog_email_test'=>zynkoInfrastructureSendTest($db,$root,$tenant,$monitor->catalogEntry($catalogId),$monitor),
            'monitor_email_test'=>zynkoInfrastructureSendTest($db,$root,$tenant),
            'monitor_retire'=>(function()use($monitor,$id){$monitor->retire($id);return ['id'=>$id];})(),
            default=>throw new InvalidArgumentException(),
        };
        zynkoPlatformAudit($db,'infrastructure.'.$action,$tenant,$owner,['created'=>$result['created']??null,'monitor_id'=>$result['id']??$id,'catalog_id'=>$result['catalog_id']??$catalogId,'status'=>$result['state']??'ok']);
        $_SESSION['zynko_monitor_feedback']=['ok'=>true,'result'=>$result,'action'=>$action];
    }catch(DomainException $error){
        $_SESSION['zynko_monitor_feedback']=['ok'=>false,'code'=>$error->getMessage()];
    }catch(Throwable $error){
        error_log('ZYNKO infra administration: '.get_class($error));
        $_SESSION['zynko_monitor_feedback']=['ok'=>false];
    }
    if($json){
        $feedback=$_SESSION['zynko_monitor_feedback'];
        if(!(in_array($action,['monitor_catalog_save','monitor_catalog_toggle','monitor_catalog_retire','monitor_catalog_delete'],true)&&$feedback['ok']&&empty($_POST['catalog_inline'])))unset($_SESSION['zynko_monitor_feedback']);
        http_response_code($feedback['ok']?200:(($feedback['code']??'')==='monitor_csrf_expired'?403:422));
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($feedback,JSON_THROW_ON_ERROR);
        exit;
    }
    $tab=match($action){
        'monitor_catalog_save','monitor_catalog_toggle','monitor_catalog_retire','monitor_catalog_delete','monitor_catalog_email_test'=>'config',
        'monitor_email_test'=>'notifications',
        'monitor_institutional_initialize'=>'config',
        default=>'monitors',
    };
    $query=['page'=>'incidents','monitor_tab'=>$tab];
    if($tab==='config'){
        foreach(['product','category','group'] as $kind){
            $key='catalog_q_'.$kind;
            $query[$key]=mb_substr(is_string($_POST[$key]??null)?$_POST[$key]:'',0,80);
            $key='catalog_p_'.$kind;
            $query[$key]=max(1,min(10000,(int)($_POST[$key]??1)));
        }
    }
    header('Location: ?'.http_build_query($query).'#infrastructure-monitors',true,303);
    exit;
}

function zynkoInfrastructureSendTest(PDO $db,string $root,int $tenant,?array $group=null,?ZynkoInfrastructureMonitor $monitor=null):array
{
    $to=trim((string)($_POST['recipient']??''));
    if(!filter_var($to,FILTER_VALIDATE_EMAIL))throw new DomainException('invalid_recipients');
    if($group&&(($group['kind']??'')!=='group'||empty($group['enabled'])||
        !in_array(strtolower($to),$monitor->catalogRecipients($group),true)))throw new DomainException('invalid_group_test_recipient');
    if(time()-(int)($_SESSION['zynko_monitor_mail_test_at']??0)<30)throw new DomainException('mail_rate');
    $lock='zynko_test_mail_'.substr(hash('sha256',$tenant.':'.strtolower($to)),0,44);
    $guard=$db->prepare('SELECT GET_LOCK(?,0)');
    $guard->execute([$lock]);
    if((int)$guard->fetchColumn()!==1)throw new DomainException('mail_rate');
    try{
        $recent=$db->prepare("SELECT 1 FROM notification_log WHERE tenant_id=? AND recipient=?
            AND created_at>=NOW()-INTERVAL 30 SECOND
            AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.event'))='infrastructure_monitor_test' LIMIT 1");
        $recent->execute([$tenant,strtolower($to)]);
        if($recent->fetchColumn())throw new DomainException('mail_rate');
        $_SESSION['zynko_monitor_mail_test_at']=time();
        require_once $root.'/app/Services/NotificationService.php';
        $english=zynkoLanguage()==='en';
        $result=(new NotificationService($db,$root))->sendAdministrativeEvent($tenant,$to,
            $english?'Monitoring email test':'Prueba de correo de monitoreo',
            $english?'ZYNKO sent this message from the Monitoring Center.':'ZYNKO envió este mensaje desde el Centro de monitoreo.',
            ['page'=>'incidents','event'=>'infrastructure_monitor_test','catalog_id'=>$group['id']??null]);
        if(empty($result['success']))throw new DomainException('mail_failed');
        return ['state'=>'accepted'];
    }finally{
        $release=$db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }
}


function zynkoMonitorDimensions(array $input):array
{
    $dimensions=[];
    foreach(['server','environment'] as $kind)
        $dimensions[$kind]=is_string($input[$kind]??null)?mb_substr(trim($input[$kind]),0,80):'';
    return $dimensions;
}

function zynkoInfrastructureExport(string $format):never
{
    global $root;
    if(!zynkoInfrastructureAllowed()){http_response_code(403);exit;}
    if(!in_array($format,['excel','pdf'],true)){http_response_code(400);exit;}
    require_once __DIR__.'/InfrastructureExport.php';
    $tenant=(int)$_SESSION['user']['tenant_id'];
    $monitor=new ZynkoInfrastructureMonitor(appDb(),envConfig(zynkoEnvFile($root)),$tenant,$root);
    $state=is_string($_GET['monitor_state']??null)?$_GET['monitor_state']:'';
    $search=is_string($_GET['monitor_search']??null)?mb_substr(trim($_GET['monitor_search']),0,80):'';
    $catalog=max(0,(int)($_GET['monitor_catalog']??0));
    $rows=$monitor->exportRows($state,$search,$catalog,zynkoMonitorDimensions($_GET));
    $english=zynkoLanguage()==='en';
    $labels=$english?['Product','Service','Server','Environment','Status','Latency','Last check (UTC)']
        :['Producto','Servicio','Servidor','Ambiente','Estado','Latencia','Última revisión (UTC)'];
    $statuses=$english?['up'=>'Operational','down'=>'Down','degraded'=>'Degraded','maintenance'=>'Maintenance','pending'=>'Pending','inactive'=>'Inactive','unknown'=>'Unknown']
        :['up'=>'Operativo','down'=>'Caído','degraded'=>'Degradado','maintenance'=>'Mantenimiento','pending'=>'Pendiente','inactive'=>'Inactivo','unknown'=>'Sin confirmar'];
    foreach($rows as &$row){
        $row[4]=$statuses[$row[4]]??$row[4];
        if($row[5]!=='')$row[5].=' ms';
    }
    unset($row);
    zynkoPlatformAudit(appDb(),'infrastructure.monitor_export',$tenant,null,['format'=>$format,'rows'=>count($rows)]);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    if($format==='excel'){
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="zynko-monitoring.xml"');
        echo ZynkoInfrastructureExport::excel($labels,$rows);
    }else{
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="zynko-monitoring.pdf"');
        echo ZynkoInfrastructureExport::pdf($english?'ZYNKO Monitoring':'ZYNKO Monitoreo',$labels,$rows);
    }
    exit;
}
