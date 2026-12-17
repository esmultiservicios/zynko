<?php

final class ZynkoMetaGraphError extends RuntimeException
{
    public function __construct(private array $details)
    {
        $code=$details['code']??0;
        $http=(int)$details['http'];
        if($http===0){
            parent::__construct('No se recibió una respuesta HTTP de Meta.');
            return;
        }
        parent::__construct('La consulta de Meta falló (HTTP '.$http.($code?' / código '.$code:'').').');
    }

    public function diagnostic(): array
    {
        return $this->details;
    }

    public static function fromResponse(int $http, array $error, #[\SensitiveParameter] array $secrets): self
    {
        $details=['http'=>$http];
        foreach (['code','error_subcode'] as $field) {
            if ((is_int($error[$field]??null)||is_string($error[$field]??null)) && ctype_digit((string)$error[$field])) $details[$field]=(int)$error[$field];
        }
        foreach (['message','error_user_msg'] as $field) {
            if (!is_string($error[$field]??null)) continue;
            $value=html_entity_decode($error[$field],ENT_QUOTES|ENT_HTML5,'UTF-8');
            foreach ($secrets as $secret) {
                if (!is_string($secret)||$secret==='') continue;
                $value=str_replace([$secret,rawurlencode($secret),urlencode($secret)],'[redacted]',$value);
            }
            $value=preg_replace('~https?://[^\s<>"\']+|\bBearer\s+\S+|\b[A-Za-z0-9_-]{32,}\b|\b\d{7,}\b~iu','[redacted]',$value)??'';
            $value=preg_replace('/[\p{C}\s]+/u',' ',strip_tags($value))??'';
            $details[$field]=mb_substr(trim($value),0,500);
        }
        if (is_string($error['fbtrace_id']??null)&&preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$error['fbtrace_id'])
            && !in_array($error['fbtrace_id'],$secrets,true)) $details['fbtrace_id']=$error['fbtrace_id'];
        return new self($details);
    }
}

function zynkoMetaGraph(array $cfg): Closure
{
    return function(string $path,array $params=[],string $token='',string $method='GET',array $body=[])use($cfg):array{
      $url='https://graph.facebook.com/'.ChannelSecurity::version($cfg,'v27.0').'/'.$path.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
      $headers=$token!==''?['Authorization: Bearer '.$token,'Accept: application/json']:['Accept: application/json'];
      $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers]);
      if($method==='POST')curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode((object)$body,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>array_merge($headers,['Content-Type: application/json'])]);
      $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);
      $j=json_decode(is_string($raw)?$raw:'',true);
      $detected=$j['error']??($path==='debug_token'?($j['data']['error']??null):null);
      if($status<200||$status>=300||!is_array($j)||$detected!==null){
          $error=is_array($detected)?$detected:[];
          $secrets=[$token,...explode('|',$token),$params['input_token']??'', $params['appsecret_proof']??'',
              $params['client_secret']??'', $params['code']??'', $cfg['META_APP_SECRET']??''];
          throw ZynkoMetaGraphError::fromResponse($status,$error,$secrets);
      }
      return $j;
    };
}
