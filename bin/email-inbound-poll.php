<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';
ZynkoDeploymentWriterGate::enter(dirname(__DIR__),true);
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, 'Error de tarea: '.get_class($error).PHP_EOL);
    exit(1);
});
require_once __DIR__ . '/../app/Support/Environment.php';
$root=dirname(__DIR__);$env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];$dsn='mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4';$pdo=new PDO($dsn,$env['DB_USERNAME']??'root',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);require_once $root.'/app/Services/InboundEmailService.php';$svc=new InboundEmailService($pdo,$root);$rows=$pdo->query("SELECT DISTINCT tenant_id FROM correo WHERE is_default=1 AND inbound_enabled=1 AND inbound_method<>'NONE'")->fetchAll(PDO::FETCH_COLUMN);$errors=0;foreach($rows as $tid){try{$r=$svc->pollTenant((int)$tid);echo '['.date('c').'] tenant='.$tid.' '.($r['ok']?'OK':'ERROR').' processed='.(int)($r['processed']??0).PHP_EOL;if(!$r['ok'])$errors++;}catch(Throwable $e){$errors++;fwrite(STDERR,'tenant='.$tid.' ERROR '.get_class($e).PHP_EOL);}}exit($errors?1:0);
