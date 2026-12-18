<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../app/Support/DeploymentMigrations.php';
$root=dirname(__DIR__);
$history=json_decode(file_get_contents($root.'/docs/CHANGELOG.json'),true,512,JSON_THROW_ON_ERROR);
$version=$history[0]['version'];
if(!preg_match('/^\d+\.\d+\.\d+$/D',$version)||version_compare($version,$history[1]['version'],'<='))exit(2);
// Keep the entry literal readable by the previous WEB01 publisher.
$files=['public/index.php'=>"/^\\\$releaseVersion='\\K[0-9.]+(?=';)/m",
        'database/schema.sql'=>"/VALUES\\('app_version','\\K[0-9.]+(?='\\);)/"];
$write=($argv[1]??'')==='--sync';
foreach($files as $name=>$pattern){
    $path="$root/$name";
    $before=file_get_contents($path);
    $after=preg_replace($pattern,$version,$before,-1,$count);
    if($count!==1||!is_string($after))throw new RuntimeException($name);
    if($before!==$after){
        if(!$write)throw new RuntimeException("Versión pendiente en $name");
        if(file_put_contents($path,$after,LOCK_EX)!==strlen($after))throw new RuntimeException($name);
    }
}
$m=json_decode(file_get_contents($root.'/database/deployment-migrations.json'),true,512,JSON_THROW_ON_ERROR);
if(ZynkoDeploymentMigrations::schemaHash(file_get_contents($root.'/database/schema.sql'))!==$m['schema_sha256']||
    hash('sha256',ZynkoDeploymentMigrations::normalized(file_get_contents($root.'/database/upgrade-omnichannel.sql')))!==$m['upgrade_sha256'])
    throw new RuntimeException('Manifiesto SQL desincronizado.');
echo "OK $version\n";
