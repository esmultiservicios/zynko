<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
require_once $root.'/app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter($root);
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/MaintenanceMode.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Services/NivoMedia.php';
if(!is_file($root.'/storage/installed.lock'))exit(2);
if(ZynkoMaintenanceMode::active($root))exit;
try{
    $db=ZynkoDeploymentHealth::database(parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW));
    $worker=new NivoMedia($db,$root);
    $until=time()+45;
    do{
        $state=$worker->work();
        echo $state,PHP_EOL;
    }while(!in_array($state,['idle','busy'],true)&&time()<$until);
}catch(Throwable $e){fwrite(STDERR,'NIVO media: '.get_class($e).PHP_EOL);exit(1);}
