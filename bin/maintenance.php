<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
$root=dirname(__DIR__);
require_once $root.'/app/Support/MaintenanceMode.php';
$operation=$argv[1]??'status';
if (!in_array($operation,['status','on','off'],true)) { fwrite(STDERR,"Uso: php bin/maintenance.php status|on|off\n"); exit(2); }
try {
    if ($operation!=='status') ZynkoMaintenanceMode::setAdministrative($root,$operation==='on');
    printf("administrative=%s deployment=%s\n",is_file($root.'/storage/administrative.maintenance')?'active':'inactive',
        is_file($root.'/storage/deployment.maintenance')?'active':'inactive');
} catch (RuntimeException $error) {
    fwrite(STDERR,$error->getMessage().PHP_EOL);
    exit(1);
}
