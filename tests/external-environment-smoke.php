<?php
require_once dirname(__DIR__).'/app/Support/Environment.php';
$root=dirname(__DIR__);
$expected=PHP_OS_FAMILY==='Windows'?(is_file('C:/credentials/zynko/.env')?'C:/credentials/zynko/.env':(is_file('C:/laragon/credentials/zynko/.env')?'C:/laragon/credentials/zynko/.env':'C:/credentials/zynko/.env')):'/home/esmultiservicios/credentials/zynko/.env';
putenv('ZYNKO_ENV_FILE');
if(zynkoEnvFile($root)!==$expected)throw new RuntimeException('default path');
$f=tempnam(sys_get_temp_dir(),'zynko-env-test-');
try {
 file_put_contents($f,"DB_DATABASE=fixture\n");
 putenv('ZYNKO_ENV_FILE='.$f);
 if(parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW)['DB_DATABASE']!=='fixture')throw new RuntimeException('read');
 putenv('ZYNKO_ENV_FILE='.$root.'/.env');
 try {zynkoEnvFile($root);throw new LogicException('internal path accepted');}catch(RuntimeException $e){}
 echo "OK external environment resolution\n";
} finally {putenv('ZYNKO_ENV_FILE');unlink($f);}
