<?php
declare(strict_types=1);

final class ZynkoDeploymentHealth
{
    public static function version(string $root): string
    {
        $entry=file_get_contents($root.'/public/index.php');
        if(!is_string($entry)||!preg_match('/^\$releaseVersion=\'([0-9]+\.[0-9]+\.[0-9]+)\';$/m',str_replace("\r\n","\n",$entry),$version)){
            throw new RuntimeException('No se pudo identificar la versión del código.');
        }
        return $version[1];
    }

    public static function signature(string $key,string $time): string
    {
        return hash_hmac('sha256',"zynko/deployment/health/v1\n".$time,hex2bin($key));
    }

    public static function database(array $env): PDO
    {
        return new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT']??3306).';dbname='.$env['DB_DATABASE'].';charset=utf8mb4',
            $env['DB_USERNAME'],(string)($env['DB_PASSWORD']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
    }
}
