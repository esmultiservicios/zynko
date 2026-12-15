<?php
declare(strict_types=1);

require_once __DIR__.'/DeploymentWriterGate.php';
require_once __DIR__.'/DeploymentHealth.php';
require_once __DIR__.'/Environment.php';
require_once __DIR__.'/../Services/ThreadsConnector.php';

function zynkoThreadsResponse(int $status,array $data): never
{
    http_response_code($status);
    header('Cache-Control: no-store, private');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    exit;
}

function zynkoThreadsCallback(string $mode): never
{
    $root=dirname(__DIR__,2);
    ZynkoDeploymentWriterGate::enter($root);
    header('Referrer-Policy: no-referrer');
    $env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
    if (!ThreadsApi::ready($env)) zynkoThreadsResponse(503,['ok'=>false]);
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    try {
        $secret=(string)($env['THREADS_CALLBACK_SECRET']??$env['THREADS_APP_SECRET']);
        if ($mode==='webhook') {
            $verify=(string)($env['THREADS_WEBHOOK_VERIFY_TOKEN']??'');
            if ($method==='GET') {
                $challenge=(string)($_GET['hub_challenge']??'');
                if ($verify==='' || ($_GET['hub_mode']??'')!=='subscribe' ||
                    !hash_equals($verify,(string)($_GET['hub_verify_token']??'')) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$challenge))
                    zynkoThreadsResponse(403,['ok'=>false]);
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                exit($challenge);
            }
            if ($method!=='POST') zynkoThreadsResponse(405,['ok'=>false]);
            $raw=file_get_contents('php://input',false,null,0,65537)?:'';
            if (strlen($raw)>65536) zynkoThreadsResponse(413,['ok'=>false]);
            if ($secret==='' || !ChannelSecurity::verifiesMeta($raw,(string)($_SERVER['HTTP_X_HUB_SIGNATURE_256']??''),$secret))
                zynkoThreadsResponse(403,['ok'=>false]);
            $data=json_decode($raw,true,64,JSON_BIGINT_AS_STRING);
            if (!is_array($data)) zynkoThreadsResponse(400,['ok'=>false]);
            $connector=new ThreadsConnector(ZynkoDeploymentHealth::database($env),$env);
            zynkoThreadsResponse(200,['ok'=>true,'processed'=>$connector->webhook($data)]);
        }
        if ($mode==='delete' && $method==='GET') {
            $connector=new ThreadsConnector(ZynkoDeploymentHealth::database($env),$env);
            $complete=$connector->deletionComplete((string)($_GET['confirmation']??''));
            http_response_code($complete?200:404);
            header('Cache-Control: no-store, private');
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Threads · ZYNKO</title><main><h1>Solicitud de eliminación</h1><p>'
                .($complete?'Se completó la eliminación de los datos activos de la integración Threads.':'No se encontró una confirmación válida.')
                .'</p></main></html>';
            exit;
        }
        if ($method!=='POST') zynkoThreadsResponse(405,['ok'=>false]);
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>16384) zynkoThreadsResponse(413,['ok'=>false]);
        $signed=$_POST['signed_request']??null;
        $data=is_string($signed)?ThreadsApi::verifyCallback($signed,$secret):null;
        if (!$data) zynkoThreadsResponse(403,['ok'=>false]);
        $connector=new ThreadsConnector(ZynkoDeploymentHealth::database($env),$env);
        $confirmation=$connector->lifecycle($data,$mode==='delete');
        if ($mode==='uninstall') zynkoThreadsResponse(200,['ok'=>true]);
        zynkoThreadsResponse(200,['url'=>ThreadsApi::base($env).'/threads-delete.php?confirmation='.$confirmation,'confirmation_code'=>$confirmation]);
    } catch (Throwable $error) {
        error_log('ZYNKO Threads callback '.get_class($error).' at '.basename($error->getFile()).':'.$error->getLine()
            .($error instanceof PDOException?' SQLSTATE '.$error->getCode().' driver '.(int)($error->errorInfo[1]??0):''));
        zynkoThreadsResponse(503,['ok'=>false]);
    }
}
