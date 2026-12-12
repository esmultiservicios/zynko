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

$root=dirname(__DIR__);require_once $root.'/app/Services/CampaignDispatcher.php';
$env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];$pdo=new PDO('mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4',$env['DB_USERNAME']??'root',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$q=$pdo->query("SELECT id,tenant_id FROM outbound_campaigns WHERE status IN('scheduled','running') AND (scheduled_at IS NULL OR scheduled_at<=NOW()) ORDER BY id LIMIT 20");foreach($q->fetchAll() as $c){try{$r=CampaignDispatcher::dispatch($pdo,$root,(int)$c['tenant_id'],(int)$c['id'],100);echo 'Campaign '.$c['id'].': '.json_encode($r).PHP_EOL;}catch(Throwable $e){echo 'Campaign '.$c['id'].' error: '.get_class($e).PHP_EOL;}}
