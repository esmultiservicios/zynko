<?php
declare(strict_types=1);

// Bootstrap and transport boundary of the disposable adapter copies.
$qa=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
$env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if (($env['DB_HOST']??null)!=='127.0.0.1'
    || !preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']??'')) {
    throw new RuntimeException('La prueba requiere base aislada.');
}
$qaRoot=$qa['path'];
$ca=realpath($qaRoot.'/tls.crt');
if (!$ca||!is_file($ca)||!is_int($qa['port'])||$qa['port']<1024) {
    throw new RuntimeException('TLS de QA no disponible.');
}
$db=new mysqli('127.0.0.1',$env['DB_USERNAME'],$env['DB_PASSWORD'],$env['DB_DATABASE'],(int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
define('SECRET_KEY',$qa['cami_key']);
define('SECRET_IV',$qa['cami_iv']);
putenv('CAMI_ENV_FILE');
putenv('CAMI_LAB=qa_adapters');
putenv('CAMI_ZYNKO_ACCOUNTS');
putenv('CAMI_OFFLINE_MODE');
putenv('IZZY_EXTERNAL_API_ENCRYPTION_KEY='.$qa['izzy_key']);
require $qaRoot.'/Izzy.php';
require $qaRoot.'/cami/integraciones.php';
$loseAck=false;
$requests=0;
function qaCurl(CurlHandle $handle,string $url): void
{
    global $qa,$ca,$loseAck,$requests;
    $host=parse_url($url,PHP_URL_HOST);
    if (!in_array($host,['zynko.test','zynkocloud.app'],true)) {
        throw new RuntimeException('Destino QA no autorizado.');
    }
    $options=[
        CURLOPT_CONNECT_TO=>[$host.':443:127.0.0.1:'.$qa['port']],
        CURLOPT_CAINFO=>$ca,
        CURLOPT_PROXY=>'',
    ];
    if ($loseAck&&str_contains($url,'v1%2Fwhatsapp%2Fsend')) {
        // Signal the local proxy without modifying the adapter's Authorization header.
        $options[CURLOPT_USERAGENT]='Zynko-QA-Lose-Ack';
    }
    if (!curl_setopt_array($handle,$options)) throw new RuntimeException('No se pudo fijar TLS de QA.');
    ++$requests;
}

function expectRejected(callable $action,string $prefix): bool
{
    try {
        $action();
        return false;
    } catch (DomainException|InvalidArgumentException $error) {
        if (!str_starts_with($error->getMessage(),$prefix)) throw $error;
        return true;
    }
}

$class=new ReflectionClass(IzzyExternalProviderService::class);
$izzy=$class->newInstanceWithoutConstructor();
$class->getProperty('db')->setValue($izzy,$db);
$izzyKey=function(string $token) use($class,$izzy,$db): void {
    $cipher=$class->getMethod('encrypt')->invoke($izzy,$token);
    $db->execute_query('UPDATE api_external_connections SET token_cifrado=? WHERE id=1',[$cipher]);
};
$camiKey=function(string $token) use($db): void {
    $profile=['instalacion'=>'qa_adapters','empresa'=>2,'servicio'=>'zynko','host'=>'zynko.test'];
    $cipher=camiIntegracionCredencial($profile,$token);
    $db->execute_query("INSERT INTO cami_integracion_perfil(instalacion,empresa,servicio,entorno,host,opciones,credencial,activa,autor)
        VALUES('qa_adapters',2,'zynko','local','zynko.test','{}',?,1,2)
        ON DUPLICATE KEY UPDATE credencial=VALUES(credencial)",[$cipher]);
};
$send=function(string $operation,string $text) use($izzy): array {
    return $izzy->sendWhatsappTest(1,$operation,1,[
        'mode'=>'single','recipients'=>'15555550102','message'=>$text,
        'consent_reference'=>'Autorización sintética QA','consent'=>'1',
    ]);
};
$document=function() use($db,$izzy): array {
    $row=$db->query('SELECT * FROM api_external_connections WHERE id=1')->fetch_assoc();
    return $izzy->dispatchDocument($row,'izzy_qa',1,'factura',10,1,'15555550102','https://example.invalid/qa.pdf');
};
$result=[];
if ($qa['command']==='before') {
    $izzyKey($qa['izzy']);
    $channels=$izzy->whatsappChannels(1);
    if (!$channels['ok']) throw new RuntimeException('IZZY canales: '.$channels['detalle']);
    $izzyKey($qa['cami']);
    $wrongChannel=$izzy->whatsappChannels(1);
    $izzyKey($qa['limited']);
    $missingScope=$izzy->whatsappChannels(1);
    $izzyKey($qa['izzy']);
    $db->query("UPDATE api_external_connections SET url_base='https://zynko.test/api.php' WHERE id=1");
    $before=$requests;
    $localRejected=expectRejected(fn()=>$izzy->whatsappChannels(1),'Conector ZYNKO no autorizado');
    if ($before!==$requests) throw new RuntimeException('IZZY hizo HTTP para un destino rechazado.');
    $db->query("UPDATE api_external_connections SET url_base='https://zynkocloud.app/api.php' WHERE id=1");
    $first=$send($qa['first'],'QA IZZY aceptado');
    if ($first['state']!=='accepted'||$first['http_status']!==202) throw new RuntimeException('IZZY 202 no reconocido: '.$first['detail']);
    $status=$izzy->whatsappTestStatus(1,$qa['first'],$first['messages'][0]['uuid']);
    $loseAck=true;
    $lost=$send($qa['lost'],'QA IZZY acuse incierto');
    $doc=$document();
    $loseAck=false;
    if ($lost['state']!=='pending'||$doc['ok']) throw new RuntimeException('Faltó simular pérdida del acuse al consumidor.');
    $camiKey($qa['cami']);
    $cami=camiZynkoDiagnosticar($db,2);
    putenv('CAMI_OFFLINE_MODE=lan');
    $before=$requests;
    $offline=camiZynkoDiagnosticar($db,2);
    if ($before!==$requests) throw new RuntimeException('CAMI hizo HTTP en modo LAN.');
    putenv('CAMI_OFFLINE_MODE');
    $camiKey($qa['limited']);
    $scope=camiZynkoDiagnosticar($db,2);
    $camiKey($qa['izzy']);
    $foreign=camiZynkoDiagnosticar($db,2);
    $camiKey($qa['cami']);
    $result=['izzy_channel'=>$channels['canal']['canal_id'],
        'izzy_history'=>$izzy->request(1,'v1/whatsapp/history',1)['history']['total'],
        'izzy_status'=>$status['message_status'],'lost_http'=>$lost['http_status'],
        'cami'=>$cami,'scope'=>$scope,'offline'=>$offline,'wrong_profile'=>$foreign,
        'izzy_wrong_channel_detected'=>$wrongChannel['canal']['canal_detectado']??null,
        'izzy_scope_http'=>$missingScope['http_status'],'izzy_local_rejected'=>$localRejected];
} elseif ($qa['command']==='after') {
    $izzyKey($qa['old_izzy']);
    $old=$izzy->request(1,'v1/channels')['http_status'];
    $izzyKey($qa['izzy']);
    $history=$izzy->request(1,'v1/whatsapp/history',1)['history']['total'];
    $row=$db->execute_query('SELECT results_json FROM api_zynko_test_sends WHERE operation_id=?',[$qa['first']])->fetch_assoc();
    $uuid=json_decode($row['results_json'],true,flags:JSON_THROW_ON_ERROR)[0]['uuid'];
    $before=$requests;
    $retry=expectRejected(fn()=>$izzy->sendWhatsappTest(1,$qa['lost'],1,null),'La clave de esta conexión cambió');
    $status=expectRejected(fn()=>$izzy->whatsappTestStatus(1,$qa['first'],$uuid),'El estado requiere la misma API Key');
    $doc=expectRejected($document,'La conexión cambió desde el primer intento');
    $receipt=expectRejected(fn()=>$izzy->request(1,'v1/requests/status'),'Consulta de conexión no admitida');
    if ($before!==$requests) throw new RuntimeException('IZZY hizo HTTP para una operación rechazada por el consumidor.');
    $camiKey($qa['old_cami']);
    $camiOld=camiZynkoDiagnosticar($db,2);
    $camiKey($qa['cami']);
    $result=['izzy_history'=>$history,'izzy_old_http'=>$old,'izzy_retry_blocked'=>$retry,'izzy_status_blocked'=>$status,
        'izzy_doc_blocked'=>$doc,'izzy_receipt_unsupported'=>$receipt,'cami'=>camiZynkoDiagnosticar($db,2),'cami_old'=>$camiOld];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
