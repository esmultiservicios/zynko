<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__),true);
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, 'Error de tarea: '.get_class($error).PHP_EOL);
    exit(1);
});
require_once __DIR__ . '/../app/Support/Environment.php';

$root=dirname(__DIR__);require_once $root.'/app/Services/NivoWebsiteKnowledgeService.php';
$env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
$pdo=new PDO('mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??3306).';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4',$env['DB_USERNAME']??'root',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$svc=new NivoWebsiteKnowledgeService($pdo,$root);
$results=array_map(static fn(array $row): array => ['id'=>(int)$row['id'],'ok'=>(bool)$row['ok']], $svc->syncDue(null,10));
$ok=!in_array(false,array_column($results,'ok'),true);
echo json_encode(['ok'=>$ok,'processed'=>count($results),'results'=>$results],JSON_THROW_ON_ERROR).PHP_EOL;
exit($ok?0:1);
