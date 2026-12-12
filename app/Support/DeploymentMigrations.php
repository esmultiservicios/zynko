<?php
declare(strict_types=1);

final class ZynkoDeploymentMigrations
{
    public const BASELINE='2.31.169';
    private const KEY='deploy.migration.';

    public static function normalized(string $contents): string
    {
        return rtrim(str_replace("\r\n", "\n", $contents))."\n";
    }

    public static function schemaHash(string $contents): string
    {
        $contents=preg_replace("/(VALUES\\('app_version',')[0-9]+\\.[0-9]+\\.[0-9]+('\\);)/",'${1}install-version${2}',self::normalized($contents));
        return hash('sha256',$contents);
    }

    public static function plan(PDO $db,string $source,string $live,string $activeVersion,bool $authorized): array
    {
        $manifest=json_decode(releaseRead($source.'/database/deployment-migrations.json'),true,512,JSON_THROW_ON_ERROR);
        $oldSql=self::normalized(releaseRead($live.'/database/upgrade-omnichannel.sql'));
        $newSql=self::normalized(releaseRead($source.'/database/upgrade-omnichannel.sql'));
        $oldSchema=self::schemaHash(releaseRead($live.'/database/schema.sql'));
        $newSchema=self::schemaHash(releaseRead($source.'/database/schema.sql'));
        if(version_compare($activeVersion,self::BASELINE,'<')||!is_array($manifest['steps']??null)
            ||($manifest['schema_sha256']??null)!==$newSchema||($manifest['upgrade_sha256']??null)!==hash('sha256',$newSql)){
            throw new DomainException('SQL fuera del manifiesto validado o base anterior a 2.31.169. Requiere revisión antes de abrir mantenimiento.');
        }
        $pending=[];$seen=[];$expectedTail='';$historicalTail='';$newSteps=0;
        foreach($manifest['steps'] as $entry){
            $step=self::definition($entry);
            if(isset($seen[$step['id']]))throw new DomainException('Migración duplicada en el manifiesto.');
            $seen[$step['id']]=true;
            $expectedTail.=$step['sql'];
            $applied=self::setting($db,self::KEY.$step['id']);
            if(str_contains($oldSql,$step['sql']))$historicalTail.=$step['sql'];else ++$newSteps;
            if($applied!==null&&(!hash_equals($applied,$step['digest'])||!self::satisfied($db,$step))){
                throw new DomainException('El registro o la estructura de una migración aplicada cambió.');
            }
            if($applied===null){
                self::satisfied($db,$step); // Reject conflicting definitions before maintenance.
                $pending[]=$step;
            }
        }
        $baseLength=strlen($newSql)-strlen($expectedTail);
        $base=$baseLength>0?substr($newSql,0,$baseLength):'';
        if($base===''||hash('sha256',$base)!==($manifest['baseline_sha256']??null)
            ||$newSql!==$base.$expectedTail||$oldSql!==$base.$historicalTail
            ||($oldSchema!==$newSchema&&$newSteps===0)){
            throw new DomainException('El SQL histórico cambió o el esquema no tiene pasos compatibles declarados.');
        }
        if($pending){
            if(!$authorized)throw new DomainException('Hay migraciones sin autorización aditiva en la política privada de cPanel.');
            $engine=(string)$db->query('SELECT VERSION()')->fetchColumn();
            if(!preg_match('/^10\.11\.([0-9]+)[^ ]*MariaDB/i',$engine,$version)||(int)$version[1]<20){
                throw new DomainException('La migración automática requiere MariaDB 10.11.20 o una revisión posterior de la serie 10.11.');
            }
        }
        return $pending;
    }

    public static function definition(array $entry): array
    {
        $id=$entry['id']??'';$table=$entry['table']??'';$name=$entry['name']??'';$type=$entry['operation']??'';
        foreach([$id,$table,$name] as $value)if(!is_string($value)||!preg_match('/^[a-z][a-z0-9_]{0,49}$/D',$value))throw new DomainException('Identificador de migración no admitido.');
        if($type==='nullable_column'){
            $columnType=$entry['column_type']??'';
            if(!is_string($columnType)||!preg_match('/^(?:bigint unsigned|int unsigned|tinyint unsigned|datetime|varchar\([1-9][0-9]{0,2}\))$/D',$columnType))throw new DomainException('Tipo de columna no autorizado.');
            $change="ADD COLUMN `$name` $columnType NULL DEFAULT NULL";
            $condition="TABLE_NAME='$table' AND COLUMN_NAME='$name'";
            $dictionary='COLUMNS';
        }elseif($type==='non_unique_index'){
            $columns=$entry['columns']??null;
            if(!is_array($columns)||!array_is_list($columns)||!$columns||count($columns)>4)throw new DomainException('Columnas del índice no válidas.');
            foreach($columns as $column)if(!is_string($column)||!preg_match('/^[a-z][a-z0-9_]{0,49}$/D',$column))throw new DomainException('Columna del índice no válida.');
            if(count(array_unique($columns))!==count($columns))throw new DomainException('El índice tiene columnas duplicadas.');
            $change="ADD INDEX `$name` (`".implode('`,`',$columns)."`)";
            $condition="TABLE_NAME='$table' AND INDEX_NAME='$name'";
            $dictionary='STATISTICS';
        }else throw new DomainException('Operación SQL no compatible con publicación automática.');
        $ddl="ALTER TABLE `$table` $change, ALGORITHM=INPLACE, LOCK=NONE";
        $sql="-- cpanel:$id\nSET @zynko_ddl=IF(EXISTS(SELECT 1 FROM information_schema.$dictionary WHERE TABLE_SCHEMA=DATABASE() AND $condition), 'SELECT 1', '$ddl');\nPREPARE zynko_stmt FROM @zynko_ddl;\nEXECUTE zynko_stmt;\nDEALLOCATE PREPARE zynko_stmt;\n";
        return array_merge($entry,['sql'=>$sql,'ddl'=>$ddl,'digest'=>hash('sha256',$sql)]);
    }

    private static function satisfied(PDO $db,array $step): bool
    {
        $q=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $q->execute([$step['table']]);
        if($q->fetchColumn()!=='InnoDB')throw new DomainException('La migración requiere una tabla InnoDB existente.');
        if($step['operation']==='nullable_column'){
            $q=$db->prepare('SELECT COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $q->execute([$step['table'],$step['name']]);
            $row=$q->fetch(PDO::FETCH_NUM);
            if(!$row)return false;
            $type=preg_replace('/^(bigint|int|tinyint)\([0-9]+\)/','$1',$row[0]);
            if($type===$step['column_type']&&$row[1]==='YES'&&in_array($row[2],[null,'NULL'],true)&&$row[3]==='')return true;
        }else{
            $q=$db->prepare('SELECT COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX');
            $q->execute([$step['table'],$step['name']]);
            $rows=$q->fetchAll(PDO::FETCH_NUM);
            if(!$rows){
                $q=$db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                $q->execute([$step['table']]);
                if(array_diff($step['columns'],$q->fetchAll(PDO::FETCH_COLUMN)))throw new DomainException('El índice depende de columnas que todavía no existen.');
                return false;
            }
            if(array_column($rows,0)===$step['columns']&&!array_filter($rows,static fn(array $row):bool=>(int)$row[1]!==1||$row[2]!==null))return true;
        }
        throw new DomainException('Una columna o índice existente tiene una definición incompatible.');
    }

    public static function apply(PDO $db,array $steps): void
    {
        if(!$steps)return;
        $db->exec('SET SESSION lock_wait_timeout=10');
        foreach($steps as $step){
            if(!self::satisfied($db,$step))$db->exec($step['ddl']);
            if(!self::satisfied($db,$step))throw new RuntimeException('No se confirmó la estructura de la migración.');
            $stmt=$db->prepare('INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES(?,?)');
            $stmt->execute([self::KEY.$step['id'],$step['digest']]);
            if(self::setting($db,self::KEY.$step['id'])!==$step['digest'])throw new RuntimeException('No se confirmó el registro de migración.');
        }
    }

    public static function setting(PDO $db,string $key): ?string
    {
        $q=$db->prepare('SELECT setting_value FROM system_settings WHERE setting_key=?');
        $q->execute([$key]);
        $value=$q->fetchColumn();
        return $value===false?null:(string)$value;
    }
}
