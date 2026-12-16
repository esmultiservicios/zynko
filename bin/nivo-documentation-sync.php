<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
if(count($argv)!==3||$argv[1]!=='--apply'){
    fwrite(STDERR,"Uso: php bin/nivo-documentation-sync.php --apply UUID_EMPRESA
");
    exit(2);
}
$root=dirname(__DIR__);
require_once $root.'/app/Support/DeploymentWriterGate.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Services/NivoDocumentationSources.php';
try{
    ZynkoDeploymentWriterGate::enter($root);
    $env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    $result=NivoDocumentationSources::sync(ZynkoDeploymentHealth::database($env),$argv[2]);
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){
    fwrite(STDERR,'No se pudo actualizar el conocimiento de guías oficiales ('.get_class($error).').'.PHP_EOL);
    exit(1);
}
