<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$host=(string)($argv[1]??'');
if(!preg_match('/^[a-z0-9][a-z0-9.-]{0,251}[a-z0-9]$/iD',$host))exit(2);
// The monitor validates every address and pins the selected address before connecting.
$records=@dns_get_record($host,DNS_A|DNS_AAAA);
$addresses=[];
foreach($records?:[] as $record){
    $address=$record['ip']??$record['ipv6']??null;
    if(is_string($address)&&filter_var($address,FILTER_VALIDATE_IP))$addresses[$address]=true;
    if(count($addresses)>64)exit(2);
}
echo json_encode(array_keys($addresses),JSON_THROW_ON_ERROR);
