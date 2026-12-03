<?php


$eventGroups=[
    'login'=>['Inicios de sesión','fa-right-to-bracket','teal',['login'=>'Inicio de sesión','remember_login'=>'Restauración de sesión']],
    'password'=>['Contraseña','fa-lock','blue',['security_password'=>'Contraseña actualizada']],
    'totp'=>['Verificación en dos pasos','fa-shield-halved','teal',[
        'second_factor'=>'Verificación en dos pasos','security_begin_setup'=>'Inicio de configuración',
        'security_confirm_setup'=>'Activación de autenticador','security_cancel_setup'=>'Configuración cancelada',
        'security_begin_replace'=>'Inicio de reemplazo','security_disable'=>'Desactivación de 2FA',
    ]],
    'recovery'=>['Códigos de recuperación','fa-key','amber',[
        'recovery_used'=>'Uso de código de recuperación','recovery_required'=>'Restablecimiento del autenticador',
        'security_regenerate'=>'Regeneración de códigos','security_admin_recovery'=>'Recuperación administrativa',
    ]],
    'sessions'=>['Sesiones y dispositivos','fa-laptop','blue',[
        'security_revoke_session'=>'Revocación de sesión','security_revoke_others'=>'Revocación de otras sesiones',
    ]],
    'changes'=>['Cambios de seguridad','fa-user-shield','purple',[
        'security_reauthenticate'=>'Confirmación de identidad','security_policy'=>'Cambio de política',
    ]],
];
if($english){
    $groupTitles=['login'=>'Sign-ins','password'=>'Password','totp'=>'Two-step verification',
        'recovery'=>'Recovery codes','sessions'=>'Devices and sessions','changes'=>'Security changes'];
    $eventTitles=[
        'login'=>'Sign-in','remember_login'=>'Restored session','security_password'=>'Password updated',
        'second_factor'=>'Two-step verification','security_begin_setup'=>'Setup started',
        'security_confirm_setup'=>'Authenticator activated','security_cancel_setup'=>'Setup cancelled',
        'security_begin_replace'=>'Replacement started','security_disable'=>'Two-step verification disabled',
        'recovery_used'=>'Recovery code used','recovery_required'=>'Authenticator reset',
        'security_regenerate'=>'Recovery codes regenerated','security_admin_recovery'=>'Administrative recovery',
        'security_revoke_session'=>'Session revoked','security_revoke_others'=>'Other sessions revoked',
        'security_reauthenticate'=>'Identity confirmed','security_policy'=>'Security policy changed',
    ];
    foreach($eventGroups as $key=>&$group){
        $group[0]=$groupTitles[$key];
        $group[3]=array_intersect_key($eventTitles,$group[3]);
    }
    unset($group);
}
$securityEvents=[];
foreach($eventGroups as [$label,$icon,$tone,$entries]){
    foreach($entries as $event=>$title) $securityEvents[$event]=[$title,$icon,$tone];
}
$alertEvents=['recovery_used','recovery_required','security_confirm_setup','security_disable','security_regenerate','security_password'];

$securityAudit=static function(string $mode) use($db,$uid,$tid,$eventGroups,$securityEvents,$alertEvents,$english,$tr,$sessionZone):array {
    $active=($_GET['security_panel']??'')===$mode;
    $input=static fn(string $name):string=>$active&&is_string($_GET[$name]??null)?trim($_GET[$name]):'';
    $state=['q'=>mb_substr($input('q'),0,100),'kind'=>$input('kind'),'outcome'=>$input('outcome'),
        'from'=>$input('from'),'until'=>$input('until'),'size'=>$input('size'),'advanced'=>$input('advanced')];
    $size=in_array($state['size'],['10','20','50'],true)?(int)$state['size']:10;
    $page=max(1,min(1000000,(int)$input('p')));
    $alertsOnly=$mode==='alertas';
    $groups=$eventGroups;
    if($alertsOnly){
        $groups=array_filter($groups,static fn(array $group):bool=>(bool)array_intersect(array_keys($group[3]),$alertEvents));
    }
    $conditions=['user_id=?','tenant_id=?'];$params=[$uid,$tid];$error='';
    $events=isset($groups[$state['kind']])?array_keys($groups[$state['kind']][3]):null;
    if($alertsOnly) {
        $events=$events===null?$alertEvents:array_values(array_intersect($events,$alertEvents));
        $conditions[]="outcome='success'";
    } elseif(in_array($state['outcome'],['success','failed'],true)){
        $conditions[]='outcome=?';$params[]=$state['outcome'];
    }
    if(!$alertsOnly&&$state['outcome']==='cancelled'){
        $conditions[]="event='security_cancel_setup' AND outcome='success'";
    } elseif(!$alertsOnly&&$state['outcome']==='success') {
        $conditions[]="event<>'security_cancel_setup'";
    }
    if($events){
        $conditions[]='event IN ('.implode(',',array_fill(0,count($events),'?')).')';
        array_push($params,...$events);
    }
    if($state['q']!==''){
        $search='%'.$state['q'].'%';
        $filters=['ip_address LIKE ?','user_agent LIKE ?','event LIKE ?'];
        array_push($params,$search,$search,$search);
        foreach($securityEvents as $event=>[$title]){
            if(mb_stripos($title,$state['q'])!==false){$filters[]='event=?';$params[]=$event;}
        }
        $conditions[]='('.implode(' OR ',$filters).')';
    }
    $dateBounds=[];
    foreach(['from','until'] as $key){
        $date=$state[$key];
        if($date==='')continue;
        $format=str_contains($date,'/')?($english?'m/d/Y':'d/m/Y'):'Y-m-d';
        $parsed=DateTimeImmutable::createFromFormat('!'.$format,$date,$sessionZone);
        if(!$parsed||$parsed->format($format)!==$date||(int)$parsed->format('Y')<1000||(int)$parsed->format('Y')>9998){
            $error=$tr('Indica fechas válidas.','Enter valid dates.');break;
        }
        $conditions[]=$key==='from'?'created_at>=FROM_UNIXTIME(?)':'created_at<FROM_UNIXTIME(?)';
        $dateBounds[$key]=$parsed->format('Y-m-d');
        $params[]=($key==='from'?$parsed:$parsed->modify('+1 day'))->getTimestamp();
    }
    if(!$error&&isset($dateBounds['from'],$dateBounds['until'])&&$dateBounds['from']>$dateBounds['until']){
        $error=$tr('La fecha Desde debe ser anterior o igual a Hasta.','The From date must be on or before the To date.');
    }
    $rows=[];$total=0;$pages=1;
    if(!$error){
        $where=' FROM account_security_events WHERE '.implode(' AND ',$conditions);
        $q=$db->prepare('SELECT COUNT(*)'.$where);$q->execute($params);$total=(int)$q->fetchColumn();
        $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);
        $q=$db->prepare('SELECT event,outcome,ip_address,user_agent,UNIX_TIMESTAMP(created_at) AS event_epoch'.$where.' ORDER BY created_at DESC,id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size));
        $q->execute($params);$rows=$q->fetchAll();
    }
    return compact('state','size','page','pages','rows','total','groups','error');
};

