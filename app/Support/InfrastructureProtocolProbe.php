<?php
declare(strict_types=1);

final class InfrastructureProtocolProbe
{
    public const PORTS = [
        'ssh'=>22, 'ftp'=>21, 'ftps'=>990, 'ftps_explicit'=>21, 'smtp'=>25, 'smtp_starttls'=>587, 'smtps'=>465,
        'imap'=>143, 'imaps'=>993, 'pop3'=>110, 'pop3s'=>995, 'mysql'=>3306, 'sqlserver'=>1433, 'redis'=>6379,
    ];

    public static function check(string $type,string $host,string $ip,int $port,int $timeout):array
    {
        $deadline=hrtime(true)+$timeout*1000000;
        $implicitTls=in_array($type,['ftps','smtps','imaps','pop3s'],true);
        $context=stream_context_create(['ssl'=>[
            'peer_name'=>$host,'verify_peer'=>true,'verify_peer_name'=>true,
        ]]);
        $address=(str_contains($ip,':')?'['.$ip.']':$ip).':'.$port;
        $socket=@stream_socket_client('tcp://'.$address,$errno,$error,$timeout/1000,STREAM_CLIENT_CONNECT,$context);
        if(!$socket)return ['down','tcp_unreachable'];
        try {
            stream_set_blocking($socket,false);
            if($implicitTls&&!self::enableTls($socket,$deadline))return ['down','tls_unverified'];
            if($type==='sqlserver')return self::checkTds($socket,$deadline);
            $buffer='';
            $expected=match($type){
                'ssh'=>'/(?:^|\n)SSH-2\.0-[^\r\n]+\r?\n/D',
                'ftp','ftps','ftps_explicit','smtp','smtp_starttls','smtps'=>'/(?:^|\n)220 [^\r\n]*\r?\n/D',
                'imap','imaps'=>'/^\* OK\b[^\r\n]*\r?\n/Di',
                'pop3','pop3s'=>'/^\+OK\b[^\r\n]*\r?\n/Di',
                'mysql'=>'/^.{4}\x0a[^\x00]+\x00/sD',
                'redis'=>'/^(?:\+PONG|-NOAUTH[^\r\n]*)\r?\n/D',
            };
            if($type==='redis'&&!self::write($socket,"*1\r\n\$4\r\nPING\r\n"))return ['down','transport'];
            if(!self::readUntil($socket,$expected,$deadline,$buffer)){
                return ['down',hrtime(true)>=$deadline?'timeout':'protocol_unexpected'];
            }
            if($type==='redis'&&str_starts_with($buffer,'-NOAUTH'))return ['unknown','protocol_auth_required'];
            if($type==='ftps_explicit'){
                if(!self::write($socket,"AUTH TLS\r\n")||
                    !self::readUntil($socket,'/(?:^|\n)234 [^\r\n]*\r?\n/D',$deadline,$buffer)||
                    !self::enableTls($socket,$deadline))return ['down','tls_unverified'];
            }
            $check=match($type){
                'ftp','ftps','ftps_explicit'=>["SYST\r\n",'/(?:^|\n)215 [^\r\n]*\r?\n/D'],
                'smtp','smtps','smtp_starttls'=>["EHLO zynko-monitor\r\n",'/(?:^|\n)250 [^\r\n]*\r?\n/D'],
                'imap','imaps'=>["a001 CAPABILITY\r\n",'/(?:^|\n)a001 OK\b[^\r\n]*\r?\n/Di'],
                'pop3','pop3s'=>["CAPA\r\n",'/^\+OK\b.*\r?\n\.\r?\n/sDi'],
                default=>null,
            };
            if($check&&(!self::write($socket,$check[0])||!self::readUntil($socket,$check[1],$deadline,$buffer))){
                return ['down',hrtime(true)>=$deadline?'timeout':'protocol_unexpected'];
            }
            if($type==='smtp_starttls'){
                if(!preg_match('/(?:^|\n)250[- ]STARTTLS\b/i',$buffer)||
                    !self::write($socket,"STARTTLS\r\n")||
                    !self::readUntil($socket,$expected,$deadline,$buffer)||
                    !self::enableTls($socket,$deadline)){
                    return ['down','tls_unverified'];
                }
                if(!self::write($socket,$check[0])||!self::readUntil($socket,$check[1],$deadline,$buffer)){
                    return ['down',hrtime(true)>=$deadline?'timeout':'protocol_unexpected'];
                }
            }
            return ['up',$type.'_verified'];
        } finally {
            fclose($socket);
        }
    }

    public static function checkSftp(string $host,string $ip,int $port,int $timeout,array $target,array $environment):array
    {
        if(!function_exists('curl_version')||!defined('CURLOPT_SSH_KNOWNHOSTS')||!in_array('sftp',curl_version()['protocols']??[],true)){
            return ['unknown','sftp_dependency'];
        }
        $knownHosts=(string)($target['known_hosts']??'');
        $reference=(string)($target['credential_env']??'');
        $user=(string)($target['username']??'');
        $path=(string)($target['path']??'/');
        if(!is_file($knownHosts)||!is_readable($knownHosts)||$user===''||
            !preg_match('/^ZYNKO_MONITOR_SFTP_[A-Z0-9_]+$/D',$reference)||
            empty($environment[$reference])||!str_starts_with($path,'/')||preg_match('/[[:cntrl:]?#]/',$path)){
            return ['pending','sftp_configuration'];
        }
        $urlHost=str_contains($host,':')?'['.$host.']':$host;
        $pinnedIp=str_contains($ip,':')?'['.$ip.']':$ip;
        $urlPath=implode('/',array_map('rawurlencode',explode('/',rtrim($path,'/')))).'/';
        $curl=curl_init('sftp://'.$urlHost.':'.$port.$urlPath);
        curl_setopt_array($curl,[
            CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_SFTP,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_RESOLVE=>[$urlHost.':'.$port.':'.$pinnedIp],
            CURLOPT_SSH_KNOWNHOSTS=>$knownHosts,CURLOPT_SSH_AUTH_TYPES=>CURLSSH_AUTH_PASSWORD,
            CURLOPT_USERNAME=>$user,CURLOPT_PASSWORD=>(string)$environment[$reference],
            CURLOPT_DIRLISTONLY=>true,CURLOPT_CONNECTTIMEOUT_MS=>$timeout,CURLOPT_TIMEOUT_MS=>$timeout,
            CURLOPT_WRITEFUNCTION=>static function($curl,string $chunk):int{
                static $bytes=0;
                $bytes+=strlen($chunk);
                return $bytes<=65536?strlen($chunk):0;
            },
        ]);
        $ok=curl_exec($curl);
        $error=curl_errno($curl);
        curl_close($curl);
        if($ok===true&&$error===0)return ['up','sftp_verified'];
        return match($error){
            28=>['down','timeout'],
            51,60=>['down','sftp_host_key'],
            67=>['unknown','protocol_auth_required'],
            default=>['down','protocol_unexpected'],
        };
    }

    private static function write($socket,string $command):bool
    {
        return @fwrite($socket,$command)===strlen($command);
    }

    private static function checkTds($socket,int $deadline):array
    {
        // MS-TDS PRELOGIN, with VERSION and ENCRYPTION options. Stop before LOGIN7.
        $options=pack('CnnCnnC',0,11,6,1,17,1,255).pack('NnC',0x0F000000,0,0);
        $packet=pack('CCnnCC',0x12,1,8+strlen($options),0,1,0).$options;
        if(!self::write($socket,$packet))return ['down','transport'];
        $buffer='';
        $complete=static function(string $bytes):bool{
            if(strlen($bytes)<8)return false;
            $length=unpack('n',substr($bytes,2,2))[1];
            return $length<8||strlen($bytes)>=$length;
        };
        if(!self::readUntil($socket,$complete,$deadline,$buffer))return ['down',hrtime(true)>=$deadline?'timeout':'protocol_unexpected'];
        $size=unpack('n',substr($buffer,2,2))[1];
        if($size<19||ord($buffer[0])!==0x04)return ['down','protocol_unexpected'];
        $body=substr($buffer,8,$size-8);
        if(ord($body[0])!==0)return ['down','protocol_unexpected'];
        [$offset,$length]=array_values(unpack('n2',substr($body,1,4)));
        if($length!==6||$offset<6||$offset+$length>strlen($body))return ['down','protocol_unexpected'];
        return ['up','sqlserver_verified'];
    }

    private static function readUntil($socket,string|Closure $match,int $deadline,string &$buffer):bool
    {
        $buffer='';
        while(strlen($buffer)<8192&&self::readable($socket,$deadline)){
            $chunk=fread($socket,min(1024,8192-strlen($buffer)));
            if($chunk===false||($chunk===''&&feof($socket)))return false;
            $buffer.=$chunk;
            if(is_string($match)?preg_match($match,$buffer):$match($buffer))return true;
        }
        return false;
    }

    private static function readable($socket,int $deadline):bool
    {
        $remaining=max(0,(int)(($deadline-hrtime(true))/1000));
        if(!$remaining)return false;
        $read=[$socket];$write=$except=null;
        return @stream_select($read,$write,$except,intdiv($remaining,1000000),$remaining%1000000)===1;
    }

    private static function enableTls($socket,int $deadline):bool
    {
        do {
            $ready=@stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if($ready!==0)return $ready===true;
        }while(self::readable($socket,$deadline));
        return false;
    }
}
