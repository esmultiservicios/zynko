<?php
declare(strict_types=1);
require 'app/Support/DeploymentHealth.php';
require 'app/Support/ZynkoSecrets.php';
require 'app/Services/MailCenter.php';

$cfg=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if ($cfg['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$cfg['DB_DATABASE'])) exit(2);
$db=ZynkoDeploymentHealth::database($cfg);
$a=new MailCenter($db,1);
$b=new MailCenter($db,2);
$check=static function(bool $valid):void {if(!$valid)throw new RuntimeException('Falló una comprobación de correo QA.');};
$encrypt=static fn(string $plain)=>ZynkoSecrets::seal($plain,$cfg,'mail');
$a->saveTransport(['name'=>'SMTP QA','method'=>'SMTP','host'=>'smtp.example.invalid','port'=>587,'username'=>'login@example.invalid','secret'=>'smtp-qa'],$encrypt);
$a->saveTransport(['name'=>'Graph QA','method'=>'GRAPH','directory'=>'00000000-0000-0000-0000-000000000001','client'=>'00000000-0000-0000-0000-000000000002','secret'=>'graph-qa'],$encrypt);
$transports=array_column($a->transports(),'correo_id','nombre');
foreach(['SMTP QA'=>'smtp','Graph QA'=>'graph'] as $label=>$method){
    $id=$transports[$label];
    $mailbox=$method.'@example.invalid';
    $a->saveIdentity(['transport'=>$id,'mailbox'=>$mailbox]);
    $probe=static function(array $transport,string $sender) use($method,$mailbox,$cfg,$check):bool{
        $check($sender===$mailbox&&strtolower($transport['metodo_envio'])===$method);
        $check(ZynkoSecrets::open($transport[$method==='smtp'?'password':'client_secret'],$cfg,'mail')===$method.'-qa');
        return true;
    };
    $check($a->verify($id.'|'.$mailbox,$probe));
}
$app=$db->prepare('INSERT INTO api_keys(tenant_id,uuid,name,key_prefix,key_hash,scopes_json) VALUES(1,UUID(),?,?,?,JSON_ARRAY())');
$app->execute(['Aplicación QA','qa-mail',hash('sha256','mail-center-qa')]);
$appId=$db->lastInsertId();
foreach(['SMTP QA'=>'smtp','Graph QA'=>'graph'] as $label=>$method){
    $id=$transports[$label].'|'.$method.'@example.invalid';
    $a->grant(['identity'=>$id,'application'=>$appId,'environment'=>'test','purpose'=>'billing','default'=>1]);
}
$key=$appId.'|test|billing';
$records=$a->records();
$check($records[$transports['SMTP QA'].'|smtp@example.invalid']['grants'][$key]===false);
$check($records[$transports['Graph QA'].'|graph@example.invalid']['grants'][$key]===true);
$check($b->records()===[]&&!isset($b->applications()[$appId]));
try{
    $b->saveIdentity(['transport'=>$transports['SMTP QA'],'mailbox'=>'other@example.invalid']);
    throw new LogicException('El transporte de otra empresa fue aceptado.');
}catch(DomainException){}
$smtpId=$transports['SMTP QA'];
$a->saveTransport(['transport_id'=>$smtpId,'name'=>'SMTP QA','method'=>'SMTP','host'=>'smtp.example.invalid',
    'port'=>587,'username'=>'login@example.invalid','secret'=>'rotated-smtp-qa'],$encrypt);
$updated=$a->records()[$smtpId.'|smtp@example.invalid'];
$check(!$a->verified($updated));
try{
    $a->grant(['identity'=>$smtpId.'|smtp@example.invalid','application'=>$appId,'environment'=>'test','purpose'=>'support']);
    throw new LogicException('Un remitente con credencial cambiada fue autorizado.');
}catch(DomainException){}
echo "OK transportes cifrados, verificación simulada SMTP/Graph, predeterminado único y aislamiento";
