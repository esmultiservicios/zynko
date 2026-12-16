<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/ZynkoTransport.php';
require_once __DIR__.'/../app/Support/DeploymentHealth.php';
require_once __DIR__.'/../app/Support/InboxAssets.php';
header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
$root=dirname(__DIR__);
try{
    $env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    $time=(string)($_SERVER['HTTP_X_ZYNKO_RELEASE_TIME']??'');
    $signature=(string)($_SERVER['HTTP_X_ZYNKO_RELEASE_SIGNATURE']??'');
    $key=(string)($env['APP_KEY']??'');
    if(!is_array($env)||($_SERVER['REQUEST_METHOD']??'')!=='GET'||!ZynkoTransport::isHttps($_SERVER,$env)
        ||!preg_match('/^[0-9]{10}$/D',$time)||abs(time()-(int)$time)>30||!preg_match('/^[0-9a-f]{64}$/Di',$key)
        ||!hash_equals(ZynkoDeploymentHealth::signature($key,$time),$signature)){
        http_response_code(404);
        exit;
    }
    $db=ZynkoDeploymentHealth::database($env);
    if(!(int)$db->query('SELECT 1')->fetchColumn())throw new RuntimeException('DB');
    $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
    $inbox=ZynkoDeploymentHealth::inbox($db);
    echo json_encode(['version'=>ZynkoDeploymentHealth::version($root),'php'=>PHP_VERSION,
        'entry'=>hash_file('sha256',$root.'/public/index.php'),'inbox'=>$inbox,
        'inbox_assets'=>InboxAssets::version($root)],JSON_THROW_ON_ERROR);
}catch(Throwable $error){
    http_response_code(503);
}
