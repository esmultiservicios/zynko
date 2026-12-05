<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$root=dirname(__DIR__);
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/WebSocketProbe.php';
$environment=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
if(!is_array($environment)){echo "config_unavailable\n";exit(2);}
$host=(string)($environment['WS_HOST']??'127.0.0.1');
$host=match($host){'localhost'=>'127.0.0.1','::1'=>'[::1]',default=>$host};
$port=filter_var($environment['WS_PORT']??8080,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
if(!in_array($host,['127.0.0.1','[::1]'],true)||$port===false){echo "invalid_bind\n";exit(2);}
$result=ZynkoWebSocketProbe::check('ws://'.$host.':'.$port.'/',(string)($environment['APP_KEY']??''));
echo $result['state'].PHP_EOL;
exit($result['state']==='authenticated'?0:1);
