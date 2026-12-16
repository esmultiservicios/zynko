<?php
declare(strict_types=1);

final class WebchatSite
{
    public static function application(mixed $value): string
    {
        if(!is_string($value)||!preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$value))
            throw new DomainException('Indique un código de aplicación válido.');
        return $value;
    }

    public static function decode(mixed $json): array
    {
        $value=is_string($json)?json_decode($json,true):null;
        return is_array($value)?$value:[];
    }

    public static function domainKey(string $domain): string
    {
        $domain=strtolower(trim($domain));
        $host=str_contains($domain,'://')?(string)parse_url($domain,PHP_URL_HOST):explode('/',$domain,2)[0];
        return str_starts_with($host,'[')?preg_replace('/^(\[[^\]]+\])(?::\d+)?$/','$1',$host):
            (string)preg_replace(['/^www\./','/:\d+$/'],'',$host);
    }

    public static function catalog(PDO $db,int $tenant): array
    {
        $q=$db->prepare('SELECT id,name FROM nivo_solutions WHERE tenant_id=? AND active=1 ORDER BY name,id');
        $q->execute([$tenant]);
        $solutions=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$db->prepare("SELECT id,name,solution_id FROM knowledge_sources WHERE tenant_id=? AND status='ready'
            AND approval_status='approved' AND source_type<>'integration' AND NULLIF(TRIM(content),'') IS NOT NULL ORDER BY name,id");
        $q->execute([$tenant]);
        return [$solutions,$q->fetchAll(PDO::FETCH_ASSOC)];
    }

    public static function validate(PDO $db,int $tenant,string $domain,array $input): array
    {
        $site=[];
        foreach(['welcome_title'=>160,'assistant_subtitle'=>190,'welcome_message'=>500,'launcher_label'=>255] as $field=>$maximum){
            $text=is_string($input[$field]??null)?trim($input[$field]):'';
            if($text!=='')$site[$field]=mb_substr($text,0,$maximum);
        }
        foreach(['position'=>['bottom-right','bottom-left','top-right','top-left'],'display_mode'=>['launcher','open'],
            'language'=>['es','en'],'theme'=>['auto','light','dark'],'survey_enabled'=>['0','1'],'sound_enabled'=>['0','1']] as $field=>$choices){
            $value=$input[$field]??'';
            if($value==='')continue;
            if(!in_array($value,$choices,true))throw new DomainException('La opción del sitio no es válida.');
            $site[$field]=str_ends_with($field,'_enabled')?($value==='1'):$value;
        }
        $color=trim((string)($input['accent_color']??''));
        if($color!==''){
            if(!preg_match('/^#[a-f0-9]{6}$/iD',$color))throw new DomainException('Use un color hexadecimal de seis dígitos.');
            $site['accent_color']=$color;
        }
        $logo=trim((string)($input['logo_url']??''));
        if($logo!==''){
            $url=parse_url($logo);
            if(strlen($logo)>500||!filter_var($logo,FILTER_VALIDATE_URL)||($url['scheme']??'')!=='https'
                ||isset($url['user'])||isset($url['pass'])||self::domainKey((string)($url['host']??''))!==self::domainKey($domain))
                throw new DomainException('El logotipo debe usar HTTPS y el dominio autorizado del sitio.');
            $site['logo_url']=$logo;
        }
        $days=array_values(array_unique(array_map('intval',(array)($input['days']??[]))));
        $start=(string)($input['start']??'');$end=(string)($input['end']??'');
        if($days||$start!==''||$end!==''){
            if(!$days||array_diff($days,range(1,7))||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$start)
                ||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$end)||$start>=$end)
                throw new DomainException('Indique días y un horario válido dentro del mismo día.');
            $site['hours']=['enabled'=>true,'days'=>$days,'start'=>$start,'end'=>$end];
        }
        $solution=(int)($input['solution_id']??0);
        if($solution){
            $q=$db->prepare('SELECT id FROM nivo_solutions WHERE tenant_id=? AND id=? AND active=1');
            $q->execute([$tenant,$solution]);
            if(!$q->fetchColumn())throw new DomainException('El producto no está disponible para esta empresa.');
            $site['solution_id']=$solution;
        }
        $ids=array_values(array_unique(array_map('intval',(array)($input['source_ids']??[]))));
        if($ids){
            if(count($ids)>60||min($ids)<1)throw new DomainException('Seleccione hasta 60 fuentes aprobadas.');
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $q=$db->prepare("SELECT COUNT(*) FROM knowledge_sources WHERE tenant_id=? AND status='ready' AND approval_status='approved'
                AND source_type<>'integration' AND COALESCE(solution_id,0)=? AND id IN ($marks)");
            $q->execute([$tenant,$solution,...$ids]);
            if((int)$q->fetchColumn()!==count($ids))throw new DomainException('Seleccione fuentes aprobadas del producto y empresa actuales.');
        }
        $site['source_ids']=$ids;
        return $site;
    }

    public static function knowledge(PDO $db,int $tenant,array $site): array
    {
        $solution=max(0,(int)($site['solution_id']??0));
        if($solution){
            $q=$db->prepare('SELECT 1 FROM nivo_solutions WHERE id=? AND tenant_id=? AND active=1');
            $q->execute([$solution,$tenant]);
            if(!$q->fetchColumn())return ['solution'=>0,'ids'=>[],'guides'=>false];
        }
        return ['solution'=>$solution,'ids'=>array_slice(array_values(array_filter(array_map('intval',(array)($site['source_ids']??[])))),0,60),
            'guides'=>$solution===0];
    }
}
