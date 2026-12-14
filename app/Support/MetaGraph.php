<?php
function zynkoMetaGraph(array $cfg): Closure
{
    return function(string $path,array $params=[],string $token='',string $method='GET',array $body=[])use($cfg):array{
      $url='https://graph.facebook.com/'.ChannelSecurity::version($cfg,'v27.0').'/'.$path.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
      $headers=$token!==''?['Authorization: Bearer '.$token,'Accept: application/json']:['Accept: application/json'];
      $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers]);
      if($method==='POST')curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode((object)$body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>array_merge($headers,['Content-Type: application/json'])]);
      $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);$j=json_decode(is_string($raw)?$raw:'',true);if($status<200||$status>=300||!is_array($j)||isset($j['error']))throw new RuntimeException('Meta no autorizó la operación (HTTP '.$status.').');return $j;
    };
}
