<?php
declare(strict_types=1);
if(!getenv('ZYNKO_TEST_DSN')){echo 'SKIP define ZYNKO_TEST_DSN para la prueba MySQL aislada.'.PHP_EOL;exit;}
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/app/Support/AccountAuthentication.php';
$db=new PDO(getenv('ZYNKO_TEST_DSN')?:throw new RuntimeException('Define ZYNKO_TEST_DSN para una base aislada.'),getenv('ZYNKO_TEST_DB_USER')?:'root',getenv('ZYNKO_TEST_DB_PASS')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
if (!str_ends_with((string)$db->query('SELECT DATABASE()')->fetchColumn(),'_lab')) throw new RuntimeException('Usa una base de pruebas con sufijo _lab.');
$testKey=str_repeat('a',64);
$svc=new AccountSecurity($db,$testKey);
if (($argv[1]??'')==='verify') {
    echo $svc->verify((int)$argv[2],$argv[3],(int)$argv[4])??'blocked';
    exit;
}
function verifyTest(bool $result,string $what):void {if(!$result)throw new RuntimeException($what);echo "OK $what\n";}
function concurrent(array $command):array {
    $children=[];
    for($i=0;$i<2;$i++){
        $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $children[]=[$process,$pipes];
    }
    $results=[];
    foreach($children as [$process,$pipes]){
        $results[]=trim(stream_get_contents($pipes[1]));
        $error=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException($error);
    }
    sort($results);
    return $results;
}
$user=[substr(bin2hex(random_bytes(24)),0,36),'Usuario de prueba',bin2hex(random_bytes(8)).'@example.invalid',password_hash('Prueba aislada 165',PASSWORD_ARGON2ID)];
$db->prepare("INSERT INTO users(uuid,name,email,password_hash,status) VALUES(?,?,?,?,'active')")->execute($user);
$id=(int)$db->lastInsertId();
$now=1700000010;
$auth=AccountSecurity::authenticator();
$secret=$auth->getSecret();
verifyTest(AccountSecurity::matchingStep('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ','287082',59)===1,'vector TOTP del RFC 6238 a seis dígitos');
$first=$auth->at($now);
verifyTest($svc->enroll($id,$secret,$auth->at($now-120),$now)===null&&!$svc->hasAuthenticator($id),'código vencido no activa 2FA');
$codes=$svc->enroll($id,$secret,$first,$now);
verifyTest(count($codes??[])===10&&$svc->hasAuthenticator($id),'activación y diez códigos');
verifyTest($svc->verify($id,$first,$now)===null,'reutilización del código de activación rechazada');
$future=$auth->at($now+30);
verifyTest(concurrent([PHP_BINARY,__FILE__,'verify',(string)$id,$future,(string)($now+30)])===['blocked','totp'],'solo una validación TOTP concurrente');
verifyTest(concurrent([PHP_BINARY,__FILE__,'verify',(string)$id,$codes[0],(string)$now])===['blocked','recovery'],'solo un consumo de recuperación concurrente');
$next=$svc->regenerate($id,$codes[1],$now);
verifyTest(count($next??[])===10&&$svc->verify($id,$codes[2],$now)===null,'regeneración invalida códigos anteriores');
$encrypted=$svc->encrypt($secret,$id);
$previous=new AccountSecurity($db,bin2hex(random_bytes(32)),$testKey);
verifyTest($previous->decrypt($encrypted,$id)===$secret&&!str_contains($encrypted,$secret),'cifrado y lectura con clave anterior');
try{$svc->decrypt($encrypted,$id+1);throw new LogicException('El secreto se pudo mover a otro usuario');}catch(RuntimeException $expected){}
verifyTest($svc->disable($id,$next[0],$now)&&!$svc->hasAuthenticator($id),'desactivación mediante segundo factor válido');
$identity=bin2hex(random_bytes(12));
verifyTest($svc->allowAttempt('lab',$identity,1,$now)&&!$svc->allowAttempt('lab',$identity,1,$now)&&$svc->allowAttempt('lab',$identity,1,$now+300),'control de intentos por ventana');
$qr=zynkoSecurityQr($secret,'usuario@example.invalid');
verifyTest(str_starts_with($qr,'data:image/svg+xml;base64,')&&str_contains(base64_decode(substr($qr,strlen('data:image/svg+xml;base64,'))),'<svg'),'QR SVG generado localmente');

verifyTest(!$svc->enrollmentPending($id),'desactivar limpia obligación local de MFA');
$codes=$svc->enroll($id,$secret,$first,$now);
$enrolled=$db->prepare('SELECT enrolled_at FROM account_authenticators WHERE user_id=?');
$enrolled->execute([$id]);
$replacement=AccountSecurity::authenticator();
$new=$svc->replaceAuthenticator($id,$replacement->getSecret(),$replacement->at($now),$now,(string)$enrolled->fetchColumn());
verifyTest(count($new??[])===10&&$svc->verify($id,$codes[0],$now)===null,'reemplazo invalida los códigos del autenticador anterior');
$svc->resetForEnrollment($id,1,999,'LAB-CASO-165');
verifyTest(!$svc->hasAuthenticator($id)&&$svc->enrollmentPending($id),'recuperación administrativa exige nueva inscripción');
verifyTest(abs((int)$db->query('SELECT UNIX_TIMESTAMP()')->fetchColumn()-time())<=2,'reloj PHP y MySQL local alineados dentro de dos segundos');
