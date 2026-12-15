<?php
declare(strict_types=1);

if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$root=dirname(__DIR__);
require_once $root.'/app/Support/DeploymentWriterGate.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Services/ThreadsConnector.php';
ZynkoDeploymentWriterGate::enter($root,true);
$env=@parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)?:[];
if (!ThreadsApi::ready($env)) {echo "Threads sin configuración.\n";exit(0);}
try {
    $db=ZynkoDeploymentHealth::database($env);
    if ((int)$db->query("SELECT GET_LOCK('zynko_threads_worker',0)")->fetchColumn()!==1) exit(0);
    $connector=new ThreadsConnector($db,$env);
    $rows=$db->query("SELECT id,tenant_id FROM channels WHERE type='threads' AND status='connected'
        AND (last_event_at IS NULL OR last_event_at<DATE_SUB(NOW(),INTERVAL 5 MINUTE))
        AND COALESCE(JSON_EXTRACT(settings_json,'$.threads_retry_at')+0,0)<UNIX_TIMESTAMP()
        ORDER BY last_event_at,id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    $synced=0;$failed=0;$processed=0;
    foreach ($rows as $channel) {
        try {
            $processed+=$connector->sync((int)$channel['tenant_id'],(int)$channel['id']);$synced++;
        } catch (Throwable $error) {
            if ($error->getCode()===409) continue;
            $failed++;
            $db->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,'$.threads_retry_at',UNIX_TIMESTAMP()+300)
                WHERE tenant_id=? AND id=? AND type='threads'")->execute([$channel['tenant_id'],$channel['id']]);
        }
    }
    echo "threads_sincronizados=$synced elementos=$processed errores=$failed\n";
    exit($failed?1:0);
} catch (Throwable $error) {
    fwrite(STDERR,'Threads no pudo iniciar la sincronización. '.get_class($error).PHP_EOL);
    exit(1);
}
