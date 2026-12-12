<?php
declare(strict_types=1);

$root=dirname(__DIR__);
require $root.'/app/Support/ZynkoTransport.php';
require $root.'/app/Support/ZynkoPasswords.php';
require $root.'/app/Support/ZynkoRealtimeTicket.php';
require $root.'/app/Services/NivoWebsiteKnowledgeService.php';

function verifyHardening(bool $condition,string $case): void
{
    if (!$condition) throw new RuntimeException($case);
    echo "OK $case\n";
}

$proxyPeer = ['REMOTE_ADDR'=>'192.0.2.10','HTTP_X_FORWARDED_FOR'=>'203.0.113.9, 198.51.100.10, 192.0.2.11'];
$proxyConfig = ['ZYNKO_VISITOR_PROXY_IPS'=>'192.0.2.10,192.0.2.11'];
verifyHardening(ZynkoTransport::visitorAddress($proxyPeer,[])==='192.0.2.10','Sin proxy autorizado se usa el par HTTP');
verifyHardening(ZynkoTransport::visitorAddress($proxyPeer,$proxyConfig)==='198.51.100.10','La cadena termina en el primer salto no autorizado');
$proxyPeer['HTTP_X_FORWARDED_FOR']='198.51.100.10, invalid';
verifyHardening(ZynkoTransport::visitorAddress($proxyPeer,$proxyConfig)==='192.0.2.10','Una cadena ambigua mantiene el límite del par HTTP');

$env=['APP_KEY'=>bin2hex(random_bytes(32)),'APP_URL'=>'https://example.test/zynko','ZYNKO_TRUSTED_HTTPS_PROXIES'=>'192.0.2.10,2001:db8::1'];
verifyHardening(ZynkoTransport::recoveryBase($env)==='https://example.test/zynko/','Canonical recovery URL');
verifyHardening(!ZynkoTransport::isHttps(['HTTP_ORIGIN'=>'https://example.test','HTTP_X_FORWARDED_PROTO'=>'https','REMOTE_ADDR'=>'192.0.2.4'],$env),'Untrusted proxy and HTTPS Origin cannot authorize transport');
verifyHardening(ZynkoTransport::isHttps(['HTTP_X_FORWARDED_PROTO'=>'https','REMOTE_ADDR'=>'2001:db8::1'],$env),'Trusted IPv6 proxy');
verifyHardening(!ZynkoTransport::isHttps(['HTTP_X_FORWARDED_PROTO'=>'https,http','REMOTE_ADDR'=>'192.0.2.10'],$env),'Ambiguous transport header refused');
verifyHardening(ZynkoTransport::realtimeUrl(['HTTPS'=>'on','HTTP_HOST'=>'different.test'],$env)==='wss://example.test/ws','Secure WebSocket uses configured origin');
verifyHardening(ZynkoTransport::realtimeUrl(['HTTPS'=>'on'],$env+['WS_PUBLIC_URL'=>'ws://example.test/ws'])===null,'HTTPS sessions refuse insecure WebSocket');

$secret=bin2hex(random_bytes(32));
verifyHardening(!str_contains(ZynkoSecrets::redactLogText('Authorization: Bearer '.$secret.' and https://example.test/?token='.$secret),$secret),'Credentials removed from log messages');
$cipher=ZynkoSecrets::seal($secret,$env,'webhook');
verifyHardening(ZynkoSecrets::open($cipher,$env,'webhook')===$secret,'Version 2 credential round trip');
verifyHardening(ZynkoSecrets::open($cipher,$env,'mail')==='','Credential rejected under a different purpose');
$nonce=random_bytes(12);
$tag='';
$old=openssl_encrypt($secret,'aes-256-gcm',hex2bin($env['APP_KEY']),OPENSSL_RAW_DATA,$nonce,$tag);
$v1='enc:v1:'.base64_encode($nonce.$tag.$old);
verifyHardening(ZynkoSecrets::open($v1,$env,'webhook')===$secret,'Version 1 credential compatibility');

$pass='Example password with UTF-8 ñ';
$bcrypt=password_hash($pass,PASSWORD_BCRYPT);
$upgrade=ZynkoPasswords::upgrade($pass,$bcrypt);
verifyHardening($upgrade!==null && str_starts_with($upgrade,'$argon2id$') && password_verify($pass,$upgrade),'Bcrypt is upgraded to Argon2id');
verifyHardening(ZynkoPasswords::upgrade(str_repeat('a',80),password_hash(str_repeat('a',72),PASSWORD_BCRYPT))===null,'Bcrypt truncation semantics are preserved');
$claims=['aud'=>'inbox','tenant_id'=>1,'user_id'=>2,'session_id'=>3];
$ticket=ZynkoRealtimeTicket::issue($env,$claims);
verifyHardening(ZynkoRealtimeTicket::read($env,$ticket)['session_id']===3,'Realtime ticket bound to session');
$tampered=($ticket[0]==='a'?'b':'a').substr($ticket,1);
verifyHardening(ZynkoRealtimeTicket::read($env,$tampered)===null,'Modified ticket rejected');
verifyHardening(ZynkoRealtimeTicket::read($env,ZynkoRealtimeTicket::issue($env,$claims+['exp'=>time()-1]))===null,'Expired ticket rejected');

foreach (['127.0.0.1','10.0.0.1','169.254.169.254','::1','::ffff:127.0.0.1','fc00::1','fe80::1'] as $ip) {
    verifyHardening(ZynkoInfrastructureMonitor::resolvePublicAddress($ip,$env,$root)===null,'Private or special-purpose IP refused: '.$ip);
}
verifyHardening(ZynkoInfrastructureMonitor::resolvePublicAddress('1.1.1.1',$env,$root)==='1.1.1.1','Public IPv4 accepted');
verifyHardening(ZynkoInfrastructureMonitor::resolvePublicAddress('2606:4700:4700::1111',$env,$root)==='2606:4700:4700::1111','Public IPv6 accepted');
$crawler=(new ReflectionClass(NivoWebsiteKnowledgeService::class))->newInstanceWithoutConstructor();
$redirect=new ReflectionMethod(NivoWebsiteKnowledgeService::class,'absoluteUrl');
verifyHardening($redirect->invoke($crawler,'https://example.test/a','http://example.test/b')===null,'HTTPS downgrade refused');
verifyHardening($redirect->invoke($crawler,'https://example.test/a','https://user@example.test/b')===null,'Credential-bearing destination refused');
verifyHardening($redirect->invoke($crawler,'https://example.test/a','/b')==='https://example.test/b','Relative HTTPS redirect resolved');
