<?php
declare(strict_types=1);

final class ZynkoDeploymentMigrations
{
    public const BASELINE='2.31.169';
    private const KEY='deploy.migration.';
    private const COEXISTENCE_SECTION="\n-- WhatsApp Coexistence import queue. Payloads are sealed before acknowledgement.\n";
    private const COEXISTENCE_END="-- End WhatsApp Coexistence import queue.\n";

    private const INBOX_SECTION="\n-- Inbox message trace v1.\n";
    private const INBOX_END="-- End Inbox message trace v1.\n";

    public static function normalized(string $contents): string
    {
        return rtrim(str_replace("\r\n", "\n", $contents))."\n";
    }

    public static function schemaHash(string $contents): string
    {
        $contents=preg_replace("/(VALUES\\('app_version',')[0-9]+\\.[0-9]+\\.[0-9]+('\\);)/",'${1}install-version${2}',self::normalized($contents));
        return hash('sha256',$contents);
    }

    /** Signed ordinary releases cannot reclassify a manual block as an approved migration. */
    public static function checkAppendOnly(string $source,string $live): void
    {
        $read=static fn(string $root):array=>json_decode(releaseRead($root.'/database/deployment-migrations.json'),true,32,JSON_THROW_ON_ERROR);
        $before=$read($live);
        $after=$read($source);
        $keys=['schema_sha256'=>true,'upgrade_sha256'=>true,'steps'=>true];
        if(($before['format']??null)!==2||array_diff_key($before,$keys)!==array_diff_key($after,$keys)||
            array_slice($after['steps'],0,count($before['steps']))!==$before['steps'])
            throw new DomainException('Cambió un bloque manual o el historial de la entrega.');
        $sql=self::normalized(releaseRead($live.'/database/upgrade-omnichannel.sql'));
        $added=array_slice($after['steps'],count($before['steps']));
        $schema=self::normalized(releaseRead($live.'/database/schema.sql'));
        foreach($added as $entry){
            $step=self::definition($entry);
            $sql.=$step['sql'];
            $schema.=$step['ddl'].";\n";
        }
        if($sql!==self::normalized(releaseRead($source.'/database/upgrade-omnichannel.sql'))||
            self::schemaHash($schema)!==$after['schema_sha256']||
            self::schemaHash(releaseRead($source.'/database/schema.sql'))!==$after['schema_sha256'])
            throw new DomainException('Se requiere correspondencia entre pasos nuevos y esquema.');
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
        // Format 2 keeps every previously shipped byte ahead of the generated suffix.
        $suffix=($manifest['format']??1)===2;
        if(!is_array($manifest['steps'])||!array_is_list($manifest['steps'])||!in_array($manifest['format']??1,[1,2],true))
            throw new DomainException('Formato de migraciones no admitido.');
        $oldPath=$live.'/database/deployment-migrations.json';
        $old=is_file($oldPath)?json_decode(releaseRead($oldPath),true,512,JSON_THROW_ON_ERROR):[];
        $prior=$old['steps']??[];
        if(($old['format']??1)===2&&!$suffix || array_slice($manifest['steps'],0,count($prior))!==$prior)
            throw new DomainException('Cambió el historial de migraciones.');
        if(!$suffix&&count($manifest['steps'])>count($prior))throw new DomainException('Las altas requieren manifiesto de formato 2.');
        $pending=[];$seen=[];$expectedTail='';$historicalTail='';$newSteps=0;
        $columns=[];$targets=[];$last=self::BASELINE;
        $candidate=$suffix&&$manifest['steps']?ZynkoDeploymentHealth::version($source):null;
        foreach($manifest['steps'] as $entry){
            $step=self::definition($entry);
            if(isset($seen[$step['id']]))throw new DomainException('Migración duplicada en el manifiesto.');
            $target=$step['table'].'.'.$step['operation'].'.'.$step['name'];
            if(isset($targets[$target]))throw new DomainException('Dos pasos gestionan la misma estructura.');
            $targets[$target]=true;
            if($suffix){
                $version=$entry['version']??'';
                if(!preg_match('/^\d+\.\d+\.\d+$/D',$version)||version_compare($version,$last,'<')||
                    version_compare($version,$candidate,'>')||($entry['digest']??null)!==$step['digest'])
                    throw new DomainException('Versión u huella del paso incorrecta.');
                $last=$version;
                $dependencies=$entry['depends']??[];
                if(!is_array($dependencies)||!array_is_list($dependencies)||array_diff($dependencies,array_keys($seen)))
                    throw new DomainException('Dependencias fuera de orden.');
            }
            $seen[$step['id']]=true;
            $expectedTail.=$step['sql'];
            $applied=self::setting($db,self::KEY.$step['id']);
            if(str_contains($oldSql,$step['sql']))$historicalTail.=$step['sql'];else ++$newSteps;
            if($applied!==null&&(!hash_equals($applied,$step['digest'])||!self::satisfied($db,$step))){
                throw new DomainException('El registro o la estructura de una migración aplicada cambió.');
            }
            if($applied===null){
                $step['reconcile']=self::satisfied($db,$step,$columns[$step['table']]??[]);
                $pending[]=$step;
            }
            if($step['operation']==='nullable_column')$columns[$step['table']][$step['name']]=$step['id'];
        }
        if($suffix){
            if(!str_ends_with($newSql,$expectedTail)||!str_ends_with($oldSql,$historicalTail))
                throw new DomainException('Los pasos automáticos deben cerrar el SQL oficial en orden.');
            $newSql=substr($newSql,0,strlen($newSql)-strlen($expectedTail));
            $oldSql=substr($oldSql,0,strlen($oldSql)-strlen($historicalTail));
            $expectedTail=$historicalTail='';
        }
        if(isset($manifest['manual_coexistence_sha256'])){
            $start=strpos($newSql,self::COEXISTENCE_SECTION);
            $end=$start===false?false:strpos($newSql,self::COEXISTENCE_END,$start);
            if($end===false)throw new DomainException('Falta el delta manual de Coexistence.');
            $manual=substr($newSql,$start,$end-$start+strlen(self::COEXISTENCE_END));
            if(hash('sha256',$manual)!==$manifest['manual_coexistence_sha256']){
                throw new DomainException('El delta manual de Coexistence cambió.');
            }
            self::verifyManualCoexistence($db);
            $expectedTail=$manual.$expectedTail;
            if(str_contains($oldSql,$manual))$historicalTail=$manual.$historicalTail;
            else ++$newSteps;
        }
        if(isset($manifest['manual_inbox_trace_sha256'])){
            $start=strpos($newSql,self::INBOX_SECTION);
            $end=$start===false?false:strpos($newSql,self::INBOX_END,$start);
            if($end===false)throw new DomainException('Falta el delta manual de Bandeja.');
            $manual=substr($newSql,$start,$end-$start+strlen(self::INBOX_END));
            if(hash('sha256',$manual)!==$manifest['manual_inbox_trace_sha256'])throw new DomainException('El delta manual de Bandeja cambió.');
            self::verifyManualInboxTrace($db);
            $expectedTail.=$manual;
            if(str_contains($oldSql,$manual))$historicalTail.=$manual;
            else ++$newSteps;
        }
        if(isset($manifest['manual_attention_sha256'])){
            $start=strpos($newSql,"\n-- v2.31.192 · Only conversation holds.");
            $mediaStart=strpos($newSql,"\n-- NIVO media jobs.");
            $manual=$start===false?'':substr($newSql,$start,$mediaStart===false?null:$mediaStart-$start);
            if(!$manual||hash('sha256',$manual)!==$manifest['manual_attention_sha256'])throw new DomainException('Cambió el delta manual de atención.');
            self::verifyAttention($db);
            $expectedTail.=$manual;
            if(str_contains($oldSql,$manual))$historicalTail.=$manual;
            else ++$newSteps;
        }
        if(isset($manifest['manual_media_sha256'])){
            $followStart=strpos($newSql,"\n-- v2.31.196 followup delivery");
            $media=$mediaStart===false?'':substr($newSql,$mediaStart,$followStart===false?null:$followStart-$mediaStart);
            if(!$media||hash('sha256',$media)!==$manifest['manual_media_sha256'])throw new DomainException('Cambió el delta multimedia.');
            $expectedTail.=$media;
            if(str_contains($oldSql,$media))$historicalTail.=$media;
            else ++$newSteps;
        }
        if(isset($manifest['manual_followup_sha256'])){
            $commercialStart=strpos($newSql,"\n-- v2.31.198 followup commercial context");
            $tail=$followStart===false?'':substr($newSql,$followStart,$commercialStart===false?null:$commercialStart-$followStart);
            if(!$tail||hash('sha256',$tail)!==$manifest['manual_followup_sha256'])throw new DomainException('Cambió el delta de seguimiento.');
            self::verifyFollowups($db);
            $expectedTail.=$tail;
            if(str_contains($oldSql,$tail))$historicalTail.=$tail;
            else ++$newSteps;
        }
        if(isset($manifest['manual_followup_context_sha256'])){
            $threadsStart=strpos($newSql,"\n-- v2.31.198 Threads public interactions.");
            $commercial=$commercialStart===false?'':substr($newSql,$commercialStart,$threadsStart===false?null:$threadsStart-$commercialStart);
            if(!$commercial||hash('sha256',$commercial)!==$manifest['manual_followup_context_sha256']){
                throw new DomainException('Cambió el delta de contexto comercial.');
            }
            self::verifyFollowupContext($db);
            $expectedTail.=$commercial;
            if(str_contains($oldSql,$commercial))$historicalTail.=$commercial;
            else ++$newSteps;
        }
        if(isset($manifest['manual_threads_sha256'])){
            $threadsStart=strpos($newSql,"\n-- v2.31.198 Threads public interactions.");
            $integrationStart=strpos($newSql,"\n-- v2.31.198 API integration identity.");
            $threads=$threadsStart===false?'':substr($newSql,$threadsStart,$integrationStart===false?null:$integrationStart-$threadsStart);
            if(!$threads||hash('sha256',$threads)!==$manifest['manual_threads_sha256'])throw new DomainException('Cambió el delta manual de Threads.');
            self::verifyThreads($db);
            $expectedTail.=$threads;
            if(str_contains($oldSql,$threads))$historicalTail.=$threads;
            else ++$newSteps;
        }
        if(isset($manifest['manual_api_integration_sha256'])){
            $start=strpos($newSql,"\n-- v2.31.198 API integration identity.");
            $eventsStart=strpos($newSql,"\n-- Authenticated integration events.");
            $manual=$start===false?'':substr($newSql,$start,$eventsStart===false?null:$eventsStart-$start);
            if(!$manual||hash('sha256',$manual)!==$manifest['manual_api_integration_sha256']){
                throw new DomainException('Cambió el delta de identidad de integración API.');
            }
            self::verifyApiIntegration($db);
            $expectedTail.=$manual;
            if(str_contains($oldSql,$manual))$historicalTail.=$manual;
            else ++$newSteps;
        }
        if(isset($manifest['manual_integration_events_sha256'])){
            $start=strpos($newSql,"\n-- Authenticated integration events.");
            $emailStart=strpos($newSql,"\n\n-- Email API queue and immutable templates.");
            $manual=$start===false?'':substr($newSql,$start,$emailStart===false?null:$emailStart-$start+1);
            if(!$manual||hash('sha256',$manual)!==$manifest['manual_integration_events_sha256']){
                throw new DomainException('Cambió el delta de eventos autenticados.');
            }
            self::verifyIntegrationEvents($db);
            $expectedTail.=$manual;
            if(str_contains($oldSql,$manual))$historicalTail.=$manual;
            else ++$newSteps;
        }
        if(isset($manifest['manual_email_api_sha256'])){
            $start=strpos($newSql,"\n\n-- Email API queue and immutable templates.");
            $webchatStart=strpos($newSql,"\n-- NIVO Web Chat Universal.");
            $manual=$start===false?'':substr($newSql,$start+1,$webchatStart===false?null:$webchatStart-$start-1);
            if(!$manual||hash('sha256',$manual)!==$manifest['manual_email_api_sha256'])
                throw new DomainException('Cambió el delta de Email API.');
            $db->query('SELECT request_id,state,expires_at FROM email_api_requests WHERE 1=0');
            $db->query('SELECT template_key,version FROM email_api_templates WHERE 1=0');
            $db->query('SELECT request_row_id,state FROM email_api_events WHERE 1=0');
            $expectedTail.=$manual;
            if(str_contains($oldSql,$manual))$historicalTail.=$manual;
            else ++$newSteps;
        }
        $commercialStart=strpos($newSql,"\n-- Cliente 360 y agenda comercial");
        $otpStart=strpos($newSql,"\n-- Account authentication by WhatsApp.");
        $composerStart=strpos($newSql,"\n-- Inbox composer attachment receipts.");
        $viewsStart=strpos($newSql,"\n-- Inbox saved classifications.");
        $recentSections=[
            ['manual_webchat_universal_sha256',$webchatStart??false,$commercialStart,[
                'SELECT application_code,profile_json FROM webchat_installations WHERE 1=0',
                'SELECT installation_id FROM webchat_visitors WHERE 1=0',
            ]],
            ['manual_client_directory_sha256',$commercialStart,$otpStart,[
                'SELECT commercial_revision,commercial_request_key,commercial_archived_at FROM contacts WHERE 1=0',
                'SELECT contact_id,scheduled_zone,request_key,replaces_id FROM conversation_followups WHERE 1=0',
                'SELECT contact_id,solution_id FROM commercial_interests WHERE 1=0',
                'SELECT contact_id,responsible_id,state,revision FROM commercial_opportunities WHERE 1=0',
            ]],
            ['manual_whatsapp_2fa_sha256',$otpStart,$composerStart,[
                'SELECT tenant_id,user_id,preferred,phone_envelope FROM account_whatsapp_methods WHERE 1=0',
                'SELECT binding_hash,nonce,digest,target_envelope,expires_at,resend_after,attempts,state FROM account_whatsapp_challenges WHERE 1=0',
            ]],
            ['manual_inbox_composer_sha256',$composerStart,$viewsStart,[
                'SELECT attachment_index FROM channel_message_receipts WHERE 1=0',
            ]],
            ['manual_inbox_views_sha256',$viewsStart,false,[
                'SELECT id,tenant_id,owner_id,team_id,name,visibility,filters,position FROM inbox_saved_views WHERE 1=0',
                'SELECT inbox_stage FROM contact_categories WHERE 1=0',
            ]],
        ];
        $missing=[];
        foreach($recentSections as [$key,$start,$end,$checks]){
            if(!isset($manifest[$key]))continue;
            $section=$start===false?'':substr($newSql,$start,$end===false?null:$end-$start);
            if(!$section||!hash_equals($manifest[$key],hash('sha256',$section)))
                throw new DomainException('La huella del bloque SQL manual no coincide: '.$key.'.');
            foreach($checks as $check){
                try{
                    $db->query($check);
                }catch(PDOException $error){
                    if(!in_array((string)$error->getCode(),['42S02','42S22'],true))throw $error;
                    $missing[$key]=true;
                }
            }
            $expectedTail.=$section;
            if(str_contains($oldSql,$section))$historicalTail.=$section;
            else ++$newSteps;
        }
        $baseLength=strlen($newSql)-strlen($expectedTail);
        $base=$baseLength>0?substr($newSql,0,$baseLength):'';
        if($base===''||hash('sha256',$base)!==($manifest['baseline_sha256']??null)
            ||$newSql!==$base.$expectedTail||$oldSql!==$base.$historicalTail
            ||($oldSchema!==$newSchema&&$newSteps===0)){
            throw new DomainException('El SQL histórico cambió o el esquema no tiene pasos compatibles declarados.');
        }
        if($missing){
            $labels=array_map(static fn(string $key):string=>$key==='manual_inbox_views_sha256'
                ? 'Inbox saved classifications (inbox_saved_views, contact_categories.inbox_stage)' : $key,array_keys($missing));
            throw new DomainException('Aplica primero el bloque manual de database/upgrade-omnichannel.sql: '.implode(', ',$labels).'.');
        }
        if(isset($manifest['manual_inbox_views_sha256'])){
            $index=$db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')
                FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inbox_saved_views'
                AND INDEX_NAME='idx_inbox_saved_scope'")->fetchColumn();
            $relations=$db->query("SELECT GROUP_CONCAT(CONCAT(k.COLUMN_NAME, ':', k.REFERENCED_TABLE_NAME, '.', k.REFERENCED_COLUMN_NAME)
                ORDER BY k.COLUMN_NAME SEPARATOR ',') FROM information_schema.KEY_COLUMN_USAGE k
                JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA
                AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
                WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME='inbox_saved_views'
                AND k.REFERENCED_TABLE_SCHEMA=DATABASE() AND r.DELETE_RULE='CASCADE'")->fetchColumn();
            if($index!=='tenant_id,position,id'||$relations!=='owner_id:users.id,team_id:teams.id,tenant_id:tenants.id'){
                throw new DomainException('Inbox saved classifications: índice o relaciones de inbox_saved_views no coinciden con el SQL oficial.');
            }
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

    public static function verifyIntegrationEvents(PDO $db): void
    {
        $db->query('SELECT message_id,receipt_key,recorded_at FROM integration_event_sources LIMIT 0');
        $db->query('SELECT integration_id,channel_id,starts_at FROM outgoing_webhook_bindings LIMIT 0');
        $db->query('SELECT event_id,state,available_at,last_result FROM outgoing_webhook_deliveries LIMIT 0');
        $index=$db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
              AND TABLE_NAME='outgoing_webhook_deliveries' AND INDEX_NAME='uq_webhook_event' AND NON_UNIQUE=0")->fetchColumn();
        if($index!=='webhook_id,event_id')throw new DomainException('Falta el índice de idempotencia de eventos.');
    }

    public static function verifyApiIntegration(PDO $db): void
    {
        $db->query('SELECT integration_id FROM api_keys LIMIT 0');
        $index=$db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='api_keys' AND INDEX_NAME='idx_api_keys_integration'")->fetchColumn();
        if($index!=='tenant_id,integration_id,id')throw new DomainException('Verifique el índice de identidad de integración API.');
    }

    public static function verifyThreads(PDO $db): void
    {
        $db->query('SELECT tenant_id,channel_id,provider_id,root_id,message_id,replies_cursor,checked_utc FROM threads_items LIMIT 0');
        $db->query('SELECT tenant_id,channel_id,request_id,state,provider_id FROM threads_publications LIMIT 0');
        $db->query('SELECT confirmation,completed_utc FROM threads_data_requests LIMIT 0');
        $keys=$db->query("SELECT TABLE_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('threads_items','threads_publications','threads_data_requests') AND INDEX_NAME='PRIMARY'
            GROUP BY TABLE_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
        if(($keys['threads_items']??'')!=='channel_id,provider_id'||($keys['threads_publications']??'')!=='channel_id,request_id'
            ||($keys['threads_data_requests']??'')!=='confirmation')throw new DomainException('Verifique las claves de idempotencia del delta Threads.');
    }

    public static function verifyFollowupContext(PDO $db): void
    {
        $db->query('SELECT commercial_context FROM conversation_followups LIMIT 0');
    }

    public static function verifyFollowups(PDO $db): void
    {
        $db->query('SELECT followup_id,tenant_id,user_id,due_utc,medium,state,updated_utc FROM conversation_followup_delivery LIMIT 0');
    }

    public static function verifyAttention(PDO $db): void
    {
        $db->query('SELECT tenant_id,message_id,asset_index,asset_hash,requested_by,mode,tasks,state,stage,result_cipher,created_at,updated_at FROM nivo_media_jobs LIMIT 0');
        if($db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='nivo_media_jobs' AND INDEX_NAME='PRIMARY'")->fetchColumn()!=='tenant_id,message_id,asset_index')
            throw new DomainException('Verifique la clave primaria del delta multimedia.');
        $valid=$db->query("SELECT COUNT(*) FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA=DATABASE()
            AND t.TABLE_NAME='nivo_attention_state' AND t.ENGINE='InnoDB'
            AND (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=t.TABLE_NAME AND INDEX_NAME='PRIMARY')='tenant_id,conversation_id'
            AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=t.TABLE_NAME AND
                ((COLUMN_NAME IN ('tenant_id','conversation_id','after_message_id') AND COLUMN_TYPE LIKE 'bigint%unsigned' AND IS_NULLABLE='NO')
                OR (COLUMN_NAME='reason' AND COLUMN_TYPE='varchar(20)' AND IS_NULLABLE='NO')
                OR (COLUMN_NAME='until_utc' AND DATA_TYPE='datetime' AND IS_NULLABLE='YES')))=5
            AND EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                ON r.CONSTRAINT_SCHEMA=k.TABLE_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME
                WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=t.TABLE_NAME AND k.COLUMN_NAME='conversation_id'
                AND k.REFERENCED_TABLE_NAME='conversations' AND k.REFERENCED_COLUMN_NAME='id' AND r.DELETE_RULE='CASCADE')")->fetchColumn();
        $events=$db->query("SELECT COUNT(*) FROM information_schema.TABLES t
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME='nivo_attention_events' AND t.ENGINE='InnoDB'
            AND (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=t.TABLE_NAME AND INDEX_NAME='PRIMARY')='tenant_id,message_id'
            AND EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                ON r.CONSTRAINT_SCHEMA=k.TABLE_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME
                WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=t.TABLE_NAME AND k.COLUMN_NAME='message_id'
                AND k.REFERENCED_TABLE_NAME='messages' AND k.REFERENCED_COLUMN_NAME='id' AND r.DELETE_RULE='CASCADE')")->fetchColumn();
        $indexes=$db->query("SELECT INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND SUB_PART IS NULL
            AND ((TABLE_NAME='messages' AND INDEX_NAME='idx_inbox_rank') OR (TABLE_NAME='conversations' AND INDEX_NAME='idx_inbox_scope'))
            GROUP BY INDEX_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
        if(!$valid||!$events||
            ($indexes['idx_inbox_rank']??null)!=='tenant_id,conversation_id,sent_at,type'||
            ($indexes['idx_inbox_scope']??null)!=='tenant_id,api_only,deleted_at,archived_at,id,status,channel_id,contact_id,last_message_at,created_at')throw new DomainException('Aplique y verifique el bloque manual v2.31.192 de database/upgrade-omnichannel.sql antes de publicar.');
    }

    public static function verifyManualCoexistence(PDO $db): void
    {
        $query=$db->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND (TABLE_NAME='meta_coexistence_inbox' OR (TABLE_NAME='messages'
                 AND COLUMN_NAME IN ('meta_coexistence_changed_at','meta_coexistence_revoked')))");
        $cols=[];
        foreach($query->fetchAll(PDO::FETCH_NUM) as [$table,$name,$type,$nullable,$default]){
            $cols[$table][$name]=[preg_replace('/^(bigint|tinyint|int)\([0-9]+\)/','$1',$type),$nullable,(string)$default];
        }
        $needed=[
            'id'=>'bigint unsigned','tenant_id'=>'bigint unsigned','channel_id'=>'bigint unsigned',
            'account_id'=>'varchar(30)','phone_id'=>'varchar(30)','topic'=>'varchar(32)','event_key'=>'char(64)',
            'payload_ciphertext'=>'mediumtext','state'=>"enum('queued','done','blocked')",
            'attempts'=>'tinyint unsigned','event_offset'=>'int unsigned','available_at'=>'datetime',
        ];
        foreach($needed as $name=>$type){
            $column=$cols['meta_coexistence_inbox'][$name]??[];
            if(($column[0]??null)!==$type||($column[1]??null)!==($name==='payload_ciphertext'?'YES':'NO')){
                throw new DomainException('Aplica y verifica primero el delta manual de Coexistence.');
            }
        }
        if(($cols['messages']['meta_coexistence_changed_at']??[])!==['bigint unsigned','NO','0']
            ||($cols['messages']['meta_coexistence_revoked']??[])!==['tinyint','NO','0']){
            throw new DomainException('Las columnas de revisión de mensajes no coinciden con el SQL oficial.');
        }
        $indexes=$db->query("SELECT INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX),MAX(NON_UNIQUE)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='meta_coexistence_inbox'
            GROUP BY INDEX_NAME")->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_NUM);
        if(($indexes['uq_coexistence_event'][0]??'')!=='tenant_id,channel_id,event_key'
            ||(int)($indexes['uq_coexistence_event'][1]??1)!==0
            ||($indexes['idx_coexistence_ready'][0]??'')!=='state,available_at,id'
            ||($indexes['PRIMARY'][0]??'')!=='id'){
            throw new DomainException('Los índices de la cola de Coexistence no coinciden con el SQL oficial.');
        }
        $relation=$db->query("SELECT r.DELETE_RULE,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME
            FROM information_schema.REFERENTIAL_CONSTRAINTS r JOIN information_schema.KEY_COLUMN_USAGE k
              ON k.CONSTRAINT_SCHEMA=r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME=r.CONSTRAINT_NAME AND k.TABLE_NAME=r.TABLE_NAME
            WHERE r.CONSTRAINT_SCHEMA=DATABASE() AND r.TABLE_NAME='meta_coexistence_inbox'
            AND r.CONSTRAINT_NAME='fk_coexistence_inbox_channel' AND k.COLUMN_NAME='channel_id'")->fetch(PDO::FETCH_NUM);
        if($relation!==['CASCADE','channels','id']){
            throw new DomainException('La relación entre la cola y el canal no coincide con el SQL oficial.');
        }
    }

    public static function verifyManualInboxTrace(PDO $db): void
    {
        $tables=[
            'inbox_message_trace'=>['tenant_id,message_id','fk_inbox_trace_message',
                'tenant_id,message_id,sent_utc,origin,source_name,template_name,historical,quoted_provider_id,inbound_name'],
            'inbox_message_stars'=>['tenant_id,user_id,message_id','fk_inbox_star_message','tenant_id,user_id,message_id'],
            'inbox_message_delivery'=>['tenant_id,message_id,status','fk_inbox_delivery_message','tenant_id,message_id,status,observed_utc'],
        ];
        $columns=$db->prepare('SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $key=$db->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY'");
        $fk=$db->prepare("SELECT r.DELETE_RULE,k.COLUMN_NAME,k.REFERENCED_COLUMN_NAME
            FROM information_schema.REFERENTIAL_CONSTRAINTS r JOIN information_schema.KEY_COLUMN_USAGE k
               ON k.CONSTRAINT_SCHEMA=r.CONSTRAINT_SCHEMA AND k.TABLE_NAME=r.TABLE_NAME AND k.CONSTRAINT_NAME=r.CONSTRAINT_NAME
            WHERE r.CONSTRAINT_SCHEMA=DATABASE() AND r.TABLE_NAME=? AND r.CONSTRAINT_NAME=? AND r.REFERENCED_TABLE_NAME='messages'");
        foreach($tables as $table=>[$primary,$constraint,$expected]){
            $columns->execute([$table]);$key->execute([$table]);$fk->execute([$table,$constraint]);
            if($columns->fetchColumn()!==$expected||$key->fetchColumn()!==$primary||$fk->fetch(PDO::FETCH_NUM)!==['CASCADE','message_id','id']){
                throw new DomainException('Aplica y verifica el delta manual de Bandeja antes de publicar.');
            }
        }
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

    private static function satisfied(PDO $db,array $step,array $planned=[]): bool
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
                foreach(array_diff($step['columns'],$q->fetchAll(PDO::FETCH_COLUMN)) as $column){
                    if(!isset($planned[$column])||!in_array($planned[$column],$step['depends']??[],true))
                        throw new DomainException('El índice depende de columnas que todavía no existen.');
                }
                return false;
            }
            if(array_column($rows,0)===$step['columns']&&!array_filter($rows,static fn(array $row):bool=>(int)$row[1]!==1||$row[2]!==null))return true;
        }
        throw new DomainException('Una columna o índice existente tiene una definición incompatible.');
    }

    public static function apply(PDO $db,array $steps,?callable $audit=null): void
    {
        if(!$steps)return;
        if($db->inTransaction())throw new DomainException('DDL dentro de una transacción.');
        $lock='zynko.migrate.'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,40);
        if((int)$db->query("SELECT GET_LOCK('$lock',0)")->fetchColumn()!==1)throw new DomainException('Migración ocupada.');
        try{
            self::executeLocked($db,$steps,$audit);
        }finally{$db->query("SELECT RELEASE_LOCK('$lock')");}
    }

    private static function executeLocked(PDO $db,array $steps,?callable $audit): void
    {
        $db->exec('SET SESSION lock_wait_timeout=10');
        foreach($steps as $step){
            $canonical=self::definition($step);
            if($canonical['digest']!==$step['digest']||$canonical['ddl']!==$step['ddl'])throw new DomainException('Plan de migración alterado.');
            $registered=self::setting($db,self::KEY.$step['id']);
            $exists=self::satisfied($db,$step);
            if($registered!==null){
                if(!$exists||$registered!==$step['digest'])throw new DomainException('El estado del paso cambió.');
                continue;
            }
            if($audit)$audit($step,$exists?'reconcile':'executing');
            if(!$exists)$db->exec($canonical['ddl']);
            if(!self::satisfied($db,$step))throw new RuntimeException('No se confirmó la estructura de la migración.');
            $stmt=$db->prepare('INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES(?,?)');
            $stmt->execute([self::KEY.$step['id'],$step['digest']]);
            if(self::setting($db,self::KEY.$step['id'])!==$step['digest'])throw new RuntimeException('No se confirmó el registro de migración.');
            if($audit)$audit($step,'verified');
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
