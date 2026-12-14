<?php
declare(strict_types=1);
require_once __DIR__.'/RecoveryMode.php';

final class ZynkoDeploymentWriterGate
{
    public const LOCK='storage/deployment.writers.lock';
    private static mixed $handle=null;

    public static function enter(string $root,bool $skipBusy=false): void
    {
        $path=$root.'/'.self::LOCK;
        $handle=is_link($path)?false:@fopen($path,'c+e');
        $busy=0;
        if($handle&&flock($handle,LOCK_SH|LOCK_NB,$busy)){
            self::$handle=$handle;
            clearstatcache(true,$root.'/storage/deployment.maintenance');
            if(!is_file($root.'/storage/deployment.maintenance')&&!ZynkoRecoveryMode::active($root))return;
            $busy=1;
        }
        if(PHP_SAPI==='cli'){
            if(!$busy)fwrite(STDERR,"No se pudo verificar el bloqueo de publicación de ZYNKO.\n");
            if($busy&&!$skipBusy)fwrite(STDERR,"ZYNKO está temporalmente en mantenimiento.\n");
            exit($busy&&$skipBusy?0:2);
        }
        http_response_code(503);
        header('Retry-After: 120');
        header('X-ZYNKO-Error: MAINTENANCE');
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=utf-8');
        exit('ZYNKO está temporalmente en mantenimiento.');
    }
}
