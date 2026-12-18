<?php
declare(strict_types=1);

/** Context of one cPanel request. Its digest travels inside the existing signed mailbox. */
final class ReleaseOrder
{
    public static function capture(string $dir,string $source,array $policy,string $sha): array
    {
        if(($policy['signed_orders']??false)!==false||file_exists(releaseTarget($dir,'order.json')))
            throw new DomainException('Conciliar la orden anterior antes de usar cPanel.');
        if(($policy['drain_seconds']??null)!==130||($policy['allow_additive']??null)!==false||
            ($policy['diagnose_only']??false)!==false)
            throw new DomainException('Revisa la política privada de WEB01.');
        if(!preg_match('/^[a-f0-9]{40}$/D',$sha)||trim(releaseGit($source,'rev-parse','HEAD'))!==$sha||
           trim(releaseGit($source,'symbolic-ref','HEAD'))!=='refs/heads/main'||
           trim(releaseGit($source,'rev-parse','refs/remotes/origin/main'))!==$sha||
           releaseGit($source,'status','--porcelain','--untracked-files=normal')!=='')
            throw new DomainException('Staging debe estar limpio y sincronizado con origin/main.');
        $origin=trim(releaseGit($source,'remote','get-url','--all','origin'));
        if(!preg_match('~^(?:git@github\.com:|https://github\.com/|ssh://git@github\.com/)esmultiservicios/zynko(?:\.git)?$~iD',$origin))
            throw new DomainException('Origen de ZYNKO no reconocido.');
        $active=json_decode(releaseRead(releaseTarget($dir,'active.json')),true,16,JSON_THROW_ON_ERROR);
        if(!preg_match('/^[a-f0-9]{40}$/D',$active['sha']??''))
            throw new DomainException('No se pudo acreditar la revisión activa.');
        $path='database/deployment-migrations.json';
        $raw=releaseRead(releaseTarget($source,$path));
        if($raw!==releaseGit($source,'show',$sha.':'.$path))
            throw new DomainException('Manifiesto diferente al confirmado en Git.');
        $manifest=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        $binding=hash('sha256',json_encode(['cpanel-v1',$sha,$active['sha'],hash('sha256',$raw),$policy],JSON_THROW_ON_ERROR));
        return ['binding'=>$binding,'base'=>$active['sha'],'steps'=>array_column($manifest['steps'],'id')];
    }

    public static function match(array $order,?string $binding): void
    {
        if($binding===null||!hash_equals($order['binding'],$binding))
            throw new DomainException('El candidato, la base o la política cambiaron tras la solicitud de cPanel.');
    }

    public static function approveSteps(PDO $db,array $steps,array $policy,?array $order): void
    {
        if(!$steps)return;
        $limit=$policy['additive_max_bytes']??0;
        if(!$order||($policy['cpanel_additive']??false)!==true||!is_int($limit)||$limit<1)
            throw new DomainException('Migraciones automáticas deshabilitadas.');
        $size=$db->prepare("SELECT DATA_LENGTH+INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND ENGINE='InnoDB'");
        foreach($steps as $step){
            $size->execute([$step['table']]);
            $bytes=$size->fetchColumn();
            if(!in_array($step['id'],$order['steps'],true)||!is_numeric($bytes)||$bytes>$limit||
                !in_array($step['table'],$policy['additive_tables']??[],true))
                throw new DomainException('Paso fuera del límite aditivo autorizado.');
        }
    }
}
