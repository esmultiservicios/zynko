#!/usr/bin/env php
<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$file=$argv[1]??'';
if(!is_file($file)||!is_readable($file)){fwrite(STDERR,"Configuración del agente no disponible.\n");exit(2);}
if(PHP_OS_FAMILY!=='Windows'&&(fileperms($file)&0077)!==0){fwrite(STDERR,"La configuración debe tener permisos 0600.\n");exit(2);}
$config=json_decode((string)file_get_contents($file),true);
$url=(string)($config['url']??'');
$id=(string)($config['id']??'');
$key=(string)($config['key']??'');
if(!str_starts_with($url,'https://')||!preg_match('/^[a-z0-9_-]{1,64}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$key))exit(2);
$metrics=[];
$disk=(string)($config['disk']??'/');
if(is_dir($disk)){
    $free=disk_free_space($disk);$total=disk_total_space($disk);
    if($free!==false&&$total!==false){$metrics['disk_free_bytes']=(int)$free;$metrics['disk_total_bytes']=(int)$total;}
}
if(is_readable('/proc/meminfo')){
    $info=file_get_contents('/proc/meminfo');
    foreach(['MemAvailable'=>'memory_free_bytes','MemTotal'=>'memory_total_bytes'] as $label=>$name)
        if(preg_match('/^'.$label.':\s+(\d+)\s+kB/m',$info,$match))$metrics[$name]=(int)$match[1]*1024;
}
$cpuSample=static function():?array{
    if(!is_readable('/proc/stat'))return null;
    $handle=fopen('/proc/stat','rb');
    if(!$handle)return null;
    $line=fgets($handle,1024);
    fclose($handle);
    if(!is_string($line)||!preg_match('/^cpu +([0-9 ]+)/',$line,$match))return null;
    $ticks=array_map('intval',preg_split('/ +/',trim($match[1])));
    if(count($ticks)<5)return null;
    return [array_sum(array_slice($ticks,0,8)),$ticks[3]+$ticks[4]];
};
$from=$cpuSample();
if($from!==null){
    usleep(100000);
    $to=$cpuSample();
    if($to!==null&&$to[0]>$from[0]){
        $metrics['cpu_percent']=(int)round(max(0,min(100,100*(1-($to[1]-$from[1])/($to[0]-$from[0])))));
    }
}
$pidFile=(string)($config['service_pid_file']??'');
$expected=(string)($config['service_executable']??'');
if($pidFile!==''&&$expected!==''&&is_dir('/proc/self')){
    $pid=is_readable($pidFile)?trim((string)file_get_contents($pidFile,false,null,0,24)):'';
    $name=ctype_digit($pid)&&$pid!=='0'&&is_link('/proc/'.$pid.'/exe')?@readlink('/proc/'.$pid.'/exe'):false;
    $canonical=realpath($expected);
    $metrics['service_running']=(int)($canonical!==false&&$name!==false&&$canonical===$name);
}
if(is_dir($disk)&&is_executable('/bin/df')&&function_exists('proc_open')){
    require_once __DIR__.'/../app/Support/RuntimeRequirements.php';
    $inodes=ZynkoRuntimeRequirements::probeCommand(['/bin/df','-iP','--',$disk]);
    $rows=preg_split('/\R/',trim($inodes));
    if(isset($rows[1])&&preg_match('/^\S+\s+(\d+)\s+(\d+)\s+(\d+)\s+/',$rows[1],$match)){
        $metrics['inodes_total']=(int)$match[1];
        $metrics['inodes_free']=(int)$match[3];
    }
}
$pingAddress=(string)($config['ping_address']??'');
if(filter_var($pingAddress,FILTER_VALIDATE_IP)&&is_executable('/bin/ping')&&is_executable('/usr/bin/env')){
    require_once __DIR__.'/../app/Support/RuntimeRequirements.php';
    $reply=ZynkoRuntimeRequirements::probeCommand(['/usr/bin/env','LC_ALL=C','/bin/ping','-n','-q','-c','1','-W','1',$pingAddress],512,1500);
    if(preg_match('/\b1 packets? transmitted, ([01]) (?:packets? )?received\b/',$reply,$match)){
        $metrics['icmp_reachable']=(int)$match[1];
    }
}
$backup=(string)($config['backup_marker']??'');
if($backup!==''&&is_file($backup))$metrics['backup_age_seconds']=max(0,time()-filemtime($backup));
$restore=(string)($config['restore_marker']??'');
if($restore!==''&&is_file($restore))$metrics['restore_age_seconds']=max(0,time()-filemtime($restore));
if(!$metrics)exit(2);
$body=json_encode($metrics,JSON_THROW_ON_ERROR);$stamp=(string)time();
$sig=hash_hmac('sha256',"POST\n".$id."\n".$stamp."\n".$body,$key);
$ch=curl_init($url);
curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
    CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_TIMEOUT=>8,CURLOPT_POSTFIELDS=>$body,
    CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Zynko-Agent: '.$id,'X-Zynko-Timestamp: '.$stamp,'X-Zynko-Signature: '.$sig]]);
curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
echo 'ZYNKO agent HTTP '.$status.PHP_EOL;exit($status===200?0:1);
