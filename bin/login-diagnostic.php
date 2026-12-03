<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Support/Environment.php';
$step='Configuración externa';
try {
 $path=zynkoEnvFile(dirname(__DIR__));
 $e=@parse_ini_file($path,false,INI_SCANNER_RAW);
 if(!is_array($e)) throw new RuntimeException('No se pudo leer la configuración.');
 echo 'Archivo: '.$path.PHP_EOL;
 echo 'Base configurada: '.($e['DB_DATABASE']??'(ausente)').PHP_EOL;
 $step='Conexión MySQL';
 $db=new PDO('mysql:host='.($e['DB_HOST']??'127.0.0.1').';port='.($e['DB_PORT']??'3306').';dbname='.($e['DB_DATABASE']??'zynko').';charset=utf8mb4',$e['DB_USERNAME']??'root',$e['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 echo 'OK conexión MySQL'.PHP_EOL;
 $queries=[
 'account_auth_attempts'=>'SELECT scope,window_number,attempts FROM account_auth_attempts LIMIT 0',
 'users / tenant_users / tenants'=>"SELECT u.id,u.name,u.email,u.avatar_path,u.password_hash,u.locale,u.mfa_enabled,u.last_login_at,tu.tenant_id,tu.role_code,tu.is_owner,t.name,t.status FROM users u JOIN tenant_users tu ON tu.user_id=u.id JOIN tenants t ON t.id=tu.tenant_id LIMIT 0",
 'account_authenticators'=>'SELECT user_id,secret_envelope,last_step,enrolled_at FROM account_authenticators LIMIT 0',
 'account_security_policies'=>'SELECT tenant_id,required_roles FROM account_security_policies LIMIT 0',
 'user_sessions'=>'SELECT id,user_id,token_hash,remember_me,ip_address,user_agent,expires_at,revoked_at,created_at FROM user_sessions LIMIT 0',
 'account_recovery_codes'=>'SELECT user_id,digest,consumed_at FROM account_recovery_codes LIMIT 0',
 'account_security_events'=>'SELECT user_id,tenant_id,event,outcome,ip_address,user_agent FROM account_security_events LIMIT 0',
 'account_security_recoveries'=>'SELECT user_id,tenant_id,actor_id,case_reference FROM account_security_recoveries LIMIT 0',
 'service_incidents'=>'SELECT id FROM service_incidents LIMIT 0'];
 $failed=false;
 foreach($queries as $name=>$sql){try{$db->query($sql);echo 'OK '.$name.PHP_EOL;}catch(PDOException $ex){$failed=true;echo 'ERROR '.$name.' | '.$ex->getMessage().PHP_EOL;}}
 exit($failed?1:0);
} catch(Throwable $ex){echo 'ERROR '.$step.' | '.$ex->getMessage().PHP_EOL;exit(1);}
