<?php
declare(strict_types=1);

final class ZynkoWebSocketProbe
{
    public static function signature(string $key, string $challenge, int $time): string
    {
        return hash_hmac('sha256', "zynko-ws-health-v1\n".$time."\n".$challenge, hex2bin($key));
    }

    public static function verify(string $request,string $challenge,string $key): bool
    {
        return preg_match('/^[a-f0-9]{64}$/iD',$key)===1
            && preg_match('/^X-Zynko-Health: (\d{10})\.([a-f0-9]{64})\r?$/mi',$request,$parts)===1
            && abs(time()-(int)$parts[1])<=15
            && hash_equals(self::signature($key,$challenge,(int)$parts[1]),$parts[2]);
    }

    public static function check(string $url,string $appKey,?string $pin=null): array
    {
        $u=parse_url($url);
        if(!is_array($u)||!in_array($u['scheme']??'',['ws','wss'],true)||empty($u['host'])
            ||isset($u['user'])||isset($u['pass'])||isset($u['query'])||isset($u['fragment'])){
            return ['state'=>'invalid','http'=>0];
        }
        if(!function_exists('curl_init'))return ['state'=>'unavailable','http'=>0];
        $challenge=base64_encode(random_bytes(16));
        $time=time();
        $headers=['Connection: Upgrade','Upgrade: websocket','Sec-WebSocket-Version: 13','Sec-WebSocket-Key: '.$challenge];
        $authenticated=preg_match('/^[a-f0-9]{64}$/iD',$appKey)===1;
        if($authenticated)$headers[]='X-Zynko-Health: '.$time.'.'.self::signature($appKey,$challenge,$time);
        $accept='';
        $ch=curl_init(preg_replace('/^ws/','http',$url));
        curl_setopt_array($ch,[
            CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>2200,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_PROXY=>'',CURLOPT_WRITEFUNCTION=>static fn($ch,string $chunk):int=>strlen($chunk),
            CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$accept):int{
                if(stripos($line,'Sec-WebSocket-Accept:')===0)$accept=trim(substr($line,strlen('Sec-WebSocket-Accept:')));
                return strlen($line);
            },
        ]);
        if($pin!==null){
            $port=(int)($u['port']??($u['scheme']==='wss'?443:80));
            curl_setopt($ch,CURLOPT_RESOLVE,[$u['host'].':'.$port.':'.(str_contains($pin,':')?'['.$pin.']':$pin)]);
        }
        curl_exec($ch);
        $errno=curl_errno($ch);
        $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        curl_close($ch);
        $expected=base64_encode(sha1($challenge.'258EAFA5-E914-47DA-95CA-C5AB0DC85B11',true));
        $state=match(true){
            $status===101&&$authenticated&&hash_equals($expected,$accept)=>'authenticated',
            $status===101=>'invalid_upgrade',
            $status===401=>'auth_required',
            $status===403=>'forbidden',
            $status===404=>'not_found',
            in_array($status,[502,503],true)=>'upstream',
            $status>0=>'unexpected_http',
            $errno===6=>'dns',
            in_array($errno,[35,51,58,60,77,83,90,91],true)=>'tls',
            $errno===28=>'timeout',
            default=>'unreachable',
        };
        return ['state'=>$state,'http'=>$status];
    }

    public static function detail(array $check): string
    {
        return match($check['state']){
            'authenticated'=>'Handshake 101 autenticado; la respuesta valida el desafío WebSocket.',
            'auth_required'=>'HTTP 401: la ruta responde, pero no se confirmó un handshake autenticado. Comprueba la clave existente y la versión del daemon.',
            'forbidden'=>'HTTP 403: revisa EA4-418 y el include SSL de VirtualHost para /ws.',
            'not_found'=>'HTTP 404: comprueba que el VirtualHost público enrute /ws.',
            'upstream'=>'HTTP '.$check['http'].': el proxy no llega al destino. Revisa el loopback y el puerto configurado.',
            'invalid_upgrade'=>'El upgrade 101 no devolvió la firma WebSocket esperada.',
            'dns'=>'El servidor no pudo resolver el nombre del endpoint.',
            'tls'=>'Falló la validación TLS del certificado o de su cadena.',
            'timeout'=>'El servicio no respondió antes del tiempo límite.',
            'unreachable'=>'Conexión rechazada o inaccesible.',
            'invalid'=>'La URL WebSocket configurada no es válida.',
            'unavailable'=>'La extensión cURL no está disponible.',
            default=>'HTTP '.$check['http'].': la ruta respondió sin un handshake WebSocket válido.',
        };
    }
}
