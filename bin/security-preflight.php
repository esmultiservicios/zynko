<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Support/Environment.php';

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
$ok=true;
$check=static function(bool $pass,string $message) use (&$ok):void{
    echo ($pass?'OK ':'ERROR ').$message.PHP_EOL;
    $ok=$ok&&$pass;
};
$check(PHP_VERSION_ID>=80100,'PHP 8.1 o superior');
$check(defined('PASSWORD_ARGON2ID'),'Argon2id disponible');
$check(in_array('aes-256-gcm',openssl_get_cipher_methods(),true),'AES-256-GCM disponible');
$check(extension_loaded('xmlwriter'),'XMLWriter para QR local');
$check(is_file($root.'/vendor/autoload.php'),'dependencias instaladas');
$path=zynkoEnvFile($root);
echo 'Configuración: '.$path.PHP_EOL;
$parsed=@parse_ini_file($path,false,INI_SCANNER_RAW);
$check(is_array($parsed),'archivo externo legible');
$config=is_array($parsed)?$parsed:[];
$check((bool)preg_match('/^[a-f0-9]{64}$/iD',(string)($config['APP_KEY']??'')),'APP_KEY válida');
$check(!empty($config['DB_DATABASE'])&&!empty($config['DB_USERNAME']),'configuración de base de datos presente');
$check((bool)preg_match('/^[a-f0-9]{64}$/iD',(string)($config['ZYNKO_TOTP_KEY']??'')),'clave TOTP configurada fuera de la base de datos');
if(!$ok)exit(1);
try{
    $db=new PDO('mysql:host='.($config['DB_HOST']??'127.0.0.1').';port='.($config['DB_PORT']??'3306').';dbname='.($config['DB_DATABASE']??'zynko').';charset=utf8mb4',$config['DB_USERNAME']??'root',$config['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->query('SELECT 1 FROM account_authenticators LIMIT 1');
    $db->query('SELECT 1 FROM service_incidents LIMIT 1');
    $check(true,'migraciones instaladas');
    $delta=abs(time()-(int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn());
    $check($delta<=2,'reloj PHP/MySQL alineado dentro de dos segundos');
}catch(Throwable $e){$check(false,'base de datos o migraciones no disponibles');}
echo "La comprobación local no certifica sincronización NTP. Verifica la fuente horaria del servidor antes de activar políticas obligatorias.".PHP_EOL;
exit($ok?0:1);
