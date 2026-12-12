<?php
declare(strict_types=1);

final class ZynkoWebSocketRuntime
{
    public static function fingerprint(string $root,array $env): string
    {
        $files=['websocket/server.php','app/Support/Environment.php','app/Support/WebSocketProbe.php',
            'app/Support/ZynkoRealtimeTicket.php','app/Support/ZynkoSecrets.php','app/Support/Plan.php','app/Services/AccountSecurity.php'];
        $config=[];
        foreach(['WS_HOST'=>'127.0.0.1','WS_PORT'=>'8080','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306',
            'DB_DATABASE'=>'zynko','DB_USERNAME'=>'root','DB_PASSWORD'=>'','APP_KEY'=>'','ZYNKO_REALTIME_KEY'=>''] as $key=>$default){
            $config[$key]=(string)($env[$key]??$default);
        }
        $config['WS_HOST']=trim($config['WS_HOST']);
        if($config['WS_HOST']==='localhost')$config['WS_HOST']='127.0.0.1';
        $config['WS_PORT']=(string)(int)$config['WS_PORT'];
        $config['ZYNKO_REALTIME_KEY']=$config['ZYNKO_REALTIME_KEY']?:$config['APP_KEY'];
        $hashes=[];
        foreach($files as $file)$hashes[$file]=is_file($root.'/'.$file)?hash_file('sha256',$root.'/'.$file):null;
        return hash_hmac('sha256',json_encode([$hashes,$config],JSON_THROW_ON_ERROR),$config['APP_KEY']);
    }

    public static function record(string $root,array $env): void
    {
        $path=$root.'/storage/websocket.runtime.json';
        $temp=tempnam(dirname($path),'.ws-runtime-');
        if($temp===false)return;
        try{
            $source=(string)getenv('ZYNKO_WS_SOURCE');
            if(!in_array($source,['panel','monitor'],true))$source='terminal';
            chmod($temp,0600);
            $data=json_encode(['pid'=>getmypid(),'started_at'=>time(),'source'=>$source,'fingerprint'=>self::fingerprint($root,$env)],JSON_THROW_ON_ERROR);
            if(file_put_contents($temp,$data)!==strlen($data)||!rename($temp,$path))throw new RuntimeException('No se pudo guardar el estado WebSocket.');
        } finally {
            if(is_file($temp))unlink($temp);
        }
    }

    public static function read(string $root): array
    {
        $file=$root.'/storage/websocket.runtime.json';
        if(!is_file($file))return [];
        $value=json_decode((string)@file_get_contents($file,false,null,0,2048),true);
        return is_array($value)?$value:[];
    }

    public static function operationPending(string $root): bool
    {
        return self::operation($root)!==null;
    }

    public static function operation(string $root): ?string
    {
        $path=$root.'/storage/websocket.control.lock';
        $lock=is_file($path)?@fopen($path,'rb'):false;
        if(!$lock)return null;
        try{
            if(flock($lock,LOCK_SH|LOCK_NB))return null;
            $operation=trim((string)@file_get_contents($root.'/storage/websocket.operation',false,null,0,16));
            return in_array($operation,['start','stop','restart'],true)?$operation:'pending';
        }finally{fclose($lock);}
    }
}
