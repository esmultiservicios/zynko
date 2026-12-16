<?php
declare(strict_types=1);

require_once __DIR__.'/../Support/ApiIntegration.php';

final class NivoDocumentationSources
{
    public const PREFIX='zynko:approved-guide:';

    /** Scope writes to one explicitly selected active tenant and to publisher-owned source refs. */
    public static function sync(PDO $db,string $uuid): array
    {
        if(!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$uuid))
            throw new InvalidArgumentException('Indique el UUID de una empresa.');
        $q=$db->prepare("SELECT id FROM tenants WHERE uuid=? AND status IN ('active','trial')");
        $q->execute([$uuid]);
        $tenant=(int)$q->fetchColumn();
        if($tenant<1)throw new DomainException('Empresa activa no disponible.');
        $guides=require __DIR__.'/../Views/partials/communication-doc-topics.php';
        $db->beginTransaction();
        try{
            ApiIntegration::lockTenant($db,$tenant);
            $select=$db->prepare('SELECT id,name,content FROM knowledge_sources WHERE tenant_id=? AND source_type=? AND source_ref=?');
            $insert=$db->prepare("INSERT INTO knowledge_sources(tenant_id,name,source_type,source_ref,content,status,approval_status)
                VALUES(?,?,'text',?,?,'ready','approved')");
            $update=$db->prepare('UPDATE knowledge_sources SET name=?,content=? WHERE tenant_id=? AND id=?');
            $changes=['inserted'=>0,'updated'=>0,'unchanged'=>0];
            foreach($guides as $slug=>[, $es,$en,$summaryEs,$summaryEn,,$steps]){
                foreach(['es'=>[$es,$summaryEs,0],'en'=>[$en,$summaryEn,1]] as $language=>[$title,$summary,$column]){
                    $ref=self::PREFIX.$language.':'.$slug;
                    $content=$summary."\n".implode("\n",array_map(
                        static fn(array $step,int $i):string=>($i+1).'. '.$step[$column],$steps,array_keys($steps)));
                    $select->execute([$tenant,'text',$ref]);
                    $rows=$select->fetchAll(PDO::FETCH_ASSOC);
                    if(count($rows)>1)throw new DomainException('Hay fuentes oficiales duplicadas. Revise la empresa antes de aplicar.');
                    $row=$rows[0]??null;
                    if(!$row){$insert->execute([$tenant,$title,$ref,$content]);++$changes['inserted'];}
                    elseif($row['name']!==$title||$row['content']!==$content){$update->execute([$title,$content,$tenant,$row['id']]);++$changes['updated'];}
                    else ++$changes['unchanged'];
                }
            }
            $db->commit();
            return $changes;
        }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }

    public static function matchesLanguage(array $row,bool $english): bool
    {
        $ref=(string)($row['source_ref']??'');
        return !str_starts_with($ref,self::PREFIX)||str_starts_with($ref,self::PREFIX.($english?'en:':'es:'));
    }
}
