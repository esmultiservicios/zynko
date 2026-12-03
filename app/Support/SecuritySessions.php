<?php
declare(strict_types=1);

function zynkoSecurityDevice(string $agent,bool $english=false): array
{
    $os=match(true){
        preg_match('/iPad|iPhone|iPod/i',$agent)===1=>'iOS',
        str_contains($agent,'Android')=>'Android',
        str_contains($agent,'Windows')=>'Windows',
        str_contains($agent,'Macintosh')=>'macOS',
        str_contains($agent,'Linux')=>'Linux',
        default=>'Dispositivo no identificado',
    };
    $browser=match(true){
        preg_match('~Edg(?:A|iOS)?/~',$agent)===1=>'Microsoft Edge',
        str_contains($agent,'OPR/')=>'Opera',
        preg_match('~(?:Chrome|CriOS)/~',$agent)===1=>'Google Chrome',
        preg_match('~(?:Firefox|FxiOS)/~',$agent)===1=>'Firefox',
        str_contains($agent,'Safari/')=>'Safari',
        default=>'',
    };
    $type=match(true){
        preg_match('/iPad|Tablet/i',$agent)===1=>$os==='iOS'?'iPad':'Tablet',
        $os==='Android'=>str_contains($agent,'Mobile')?'Teléfono':'Tablet',
        $os==='iOS'=>'Teléfono',
        in_array($os,['Windows','macOS','Linux'],true)=>'Computadora',
        default=>'',
    };
    if($english){
        if($os==='Dispositivo no identificado')$os='Unknown device';
        $type=['Teléfono'=>'Phone','Computadora'=>'Computer'][$type]??$type;
    }
    return compact('os','browser','type');
}

function zynkoSecurityTimezone(PDO $db,int $tenant): DateTimeZone
{
    $query=$db->prepare('SELECT timezone FROM tenants WHERE id=?');
    $query->execute([$tenant]);
    $name=$query->fetchColumn();
    return new DateTimeZone(is_string($name)&&in_array($name,DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true)
        ?$name:'America/Tegucigalpa');
}

function zynkoSecurityLocalTime(int $epoch,DateTimeZone $zone,bool $english): string
{
    $date=(new DateTimeImmutable('@'.$epoch))->setTimezone($zone);
    if($english)return $date->format('M j, Y · H:i:s');
    $months=['ene.','feb.','mar.','abr.','may.','jun.','jul.','ago.','sep.','oct.','nov.','dic.'];
    return $date->format('j').' '.$months[(int)$date->format('n')-1].' '.$date->format('Y · H:i:s');
}

function zynkoSessionLastActive(?int $epoch,DateTimeZone $zone,bool $english): string
{
    if($epoch===null)return $english?'Not recorded':'Sin registro';
    $elapsed=max(0,time()-$epoch);
    if($elapsed<60)return $english?'Now':'Ahora';
    if($elapsed<3600){
        $minutes=intdiv($elapsed,60);
        return $english?($minutes===1?'1 minute ago':$minutes.' minutes ago'):($minutes===1?'Hace 1 minuto':'Hace '.$minutes.' minutos');
    }
    if($elapsed<86400){
        $hours=intdiv($elapsed,3600);
        return $english?($hours===1?'1 hour ago':$hours.' hours ago'):($hours===1?'Hace 1 hora':'Hace '.$hours.' horas');
    }
    return zynkoSecurityLocalTime($epoch,$zone,$english);
}

function zynkoSessionPage(PDO $db,int $user,int $current,bool $english,array $input): array
{
    $search=mb_substr(trim(is_string($input['device_q']??null)?$input['device_q']:''),0,150);
    $requestedSize=is_scalar($input['device_size']??null)?(int)$input['device_size']:5;
    $size=in_array($requestedSize,[5,10,20,50],true)?$requestedSize:5;
    $page=max(1,min(1000000,is_scalar($input['device_page']??null)?(int)$input['device_page']:1));
    $where=' FROM user_sessions WHERE user_id=? AND revoked_at IS NULL AND expires_at>NOW()';
    $fields='SELECT id,ip_address,user_agent,UNIX_TIMESTAMP(created_at) AS started_epoch,last_active_epoch';
    $order=' ORDER BY (id=?) DESC,created_at DESC,id DESC';
    $query=$db->prepare('SELECT COUNT(*),COALESCE(SUM(id<>?),0)'.$where);
    $query->execute([$current,$user]);
    [$active,$others]=array_map('intval',$query->fetch(PDO::FETCH_NUM));
    $decorate=static function(array $row) use($english):array {
        $row['device']=zynkoSecurityDevice((string)$row['user_agent'],$english);
        unset($row['user_agent']);
        $row['last_active_epoch']=$row['last_active_epoch']===null?null:(int)$row['last_active_epoch'];
        return $row;
    };
    $total=$active;
    $rows=[];
    if($search===''){
        $pages=max(1,(int)ceil($total/$size));
        $page=min($page,$pages);
        $query=$db->prepare($fields.$where.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
        $query->execute([$user,$current]);
        $rows=array_map($decorate,$query->fetchAll());
    }else{
        // Filter the same parsed device labels the user sees, keeping only the requested page and final page.
        $query=$db->prepare($fields.$where.$order);
        $query->execute([$user,$current]);
        $total=0;
        $lastPage=[];
        while($record=$query->fetch()){
            $record=$decorate($record);
            if(mb_stripos(implode(' ',$record['device']).' '.$record['ip_address'],$search)===false)continue;
            if($total%$size===0)$lastPage=[];
            if(intdiv($total,$size)+1===$page)$rows[]=$record;
            $lastPage[]=$record;
            $total++;
        }
        $pages=max(1,(int)ceil($total/$size));
        if($page>$pages){$page=$pages;$rows=$lastPage;}
    }
    return compact('search','size','page','pages','total','rows','active','others');
}

function zynkoRecordSessionActivity(PDO $db,int $id,int $user): void
{
    if($id<=0||$user<=0)return;
    $now=time();
    $stamp=$_SESSION['zynko_session_activity_written']??null;
    if(is_array($stamp)&&$stamp[0]===$id&&$stamp[1]>$now-60)return;
    try{
        $query=$db->prepare('UPDATE user_sessions SET last_active_epoch=? WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>NOW() AND (last_active_epoch IS NULL OR last_active_epoch<=?)');
        $query->execute([$now,$id,$user,$now-60]);
        $_SESSION['zynko_session_activity_written']=[$id,$now];
    }catch(PDOException $error){
        $_SESSION['zynko_session_activity_written']=[$id,$now];
        error_log('ZYNKO: no se pudo registrar la actividad de la sesión.');
    }
}
