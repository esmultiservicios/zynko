<?php
declare(strict_types=1);
require_once __DIR__.'/../Services/IncidentCenter.php';

function zynkoCanViewIncidents(): bool
{
    $user=$_SESSION['user']??[];
    if(!in_array($user['role']??'',['owner','admin','supervisor'],true))return false;
    return isPlatformOwner()||zynkoPlanAllowsModule(zynkoPlanContext(appDb(),(int)$user['tenant_id'],false),'inbox');
}

function zynkoHandleIncidentPost(): void
{
    global $root;
    if(!zynkoCanViewIncidents()||!in_array($_SESSION['user']['role'],['owner','admin'],true)||zynkoIsImpersonating()){
        http_response_code(403);
        exit('No autorizado.');
    }
    $id=0;
    try{
        assertAuthCsrf();
        $tenant=(int)$_SESSION['user']['tenant_id'];
        $db=appDb();
        $center=new IncidentCenter($db,$tenant,zynkoSecurityTimezone($db,$tenant));
        $actor=(int)$_SESSION['user']['id'];
        switch($_POST['action']??''){
            case 'incident_save':$id=$center->save($_POST,$actor);break;
            case 'incident_service_save':$center->saveService($_POST);break;
            case 'incident_link':
                $id=(int)($_POST['incident_id']??0);
                $center->link($id,(int)($_POST['conversation_id']??0),$actor);
                break;
            default:throw new RuntimeException('Acción no disponible.');
        }
        $_SESSION['zynko_incident_notice']='Cambios registrados.';
    }catch(Throwable $error){
        $_SESSION['zynko_incident_notice']=$error instanceof RuntimeException&&!$error instanceof PDOException?$error->getMessage():'No se pudieron guardar los cambios.';
        if($error instanceof PDOException)error_log('ZYNKO: error al guardar una incidencia.');
    }
    header('Location: ?page=incidents'.($id>0?'&id='.$id:''));
    exit;
}
