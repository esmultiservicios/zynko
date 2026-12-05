<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$root=dirname(__DIR__);
require_once $root.'/app/Support/RuntimeRequirements.php';
try{
    $path=zynkoEnvFile($root);
    if(!is_file($path))throw new RuntimeException('Configuración externa no legible.');
    $env=parse_ini_file($path,false,INI_SCANNER_RAW);
    if(!is_array($env))throw new RuntimeException('Configuración externa inválida.');
    $runtimeOnly=in_array('--runtime-only',$argv,true);
    $db=null;
    if(!$runtimeOnly){
        $dsn='mysql:host='.($env['DB_HOST']??'127.0.0.1').';port='.($env['DB_PORT']??3306).';dbname='.($env['DB_DATABASE']??'zynko').';charset=utf8mb4';
        $db=new PDO($dsn,(string)($env['DB_USERNAME']??''),(string)($env['DB_PASSWORD']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    }
    $report=ZynkoRuntimeRequirements::inspect($root,$env,$db,!$runtimeOnly);
    $blocking=false;
    foreach($report['items'] as $item){
        $blocking=$blocking||($item['type']==='required'&&$item['status']==='error');
        echo strtoupper($item['status']).' '.$item['requirement'].' · '.$item['detected'].PHP_EOL;
        if($item['status']!=='ok')echo '  '.$item['action'].PHP_EOL;
    }
    exit($blocking?1:0);
}catch(Throwable $e){
    fwrite(STDERR,'ERROR Preflight: no se pudo comprobar configuración externa, base o dependencias ('.get_class($e).').'.PHP_EOL);
    exit(1);
}
