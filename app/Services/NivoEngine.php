<?php
declare(strict_types=1);
require_once __DIR__.'/NivoAttention.php';
require_once __DIR__.'/OmniIdentity.php';
require_once dirname(__DIR__).'/Support/Plan.php';
require_once __DIR__.'/OpenAIProviderService.php';
require_once __DIR__.'/NivoConversationIntelligence.php';

final class NivoEngine
{
    private static function norm(string $s): string
    {
        $s=mb_strtolower(trim($s),'UTF-8');
        $s=strtr($s,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
        return preg_replace('/\s+/u',' ',$s) ?: '';
    }


    /** Normalización tolerante a abreviaturas y errores frecuentes sin alterar el texto original. */
    private static function intentNorm(string $s): string
    {
        $n=self::norm($s);
        $n=preg_replace('/\bpara\s+q\b/u','para que',$n)??$n;
        $n=preg_replace('/\bq\s+es\b/u','que es',$n)??$n;
        $n=preg_replace('/\bq\s+(?:ase|hase|ace)\b/u','que hace',$n)??$n;
        $aliases=[
            '/\b(?:watsap|whatsap|whasap|wasap|guasap|watsapp)\b/u'=>'whatsapp',
            '/\b(?:imventario|inbentario|inventaryo|inventaro)\b/u'=>'inventario',
            '/\b(?:restauramte|restorante|restaurantee)\b/u'=>'restaurante',
            '/\b(?:facturasion|faturacion)\b/u'=>'facturacion',
        ];
        foreach($aliases as $pattern=>$replacement)$n=preg_replace($pattern,$replacement,$n)??$n;
        return trim($n);
    }


    /** Respuestas directas para intenciones comerciales/operativas frecuentes. */
    /** Evita transferencias por mencionar palabras como “persona” dentro de una pregunta informativa. */
    private static function explicitHandoffRequested(string $message,array $keywords): bool
    {
        $n=self::intentNorm($message);
        if(preg_match('/\b(quiero|necesito|deseo|puedes|podrias|quiero que|necesito que)\s+(hablar|comunicarme|contactar|pasar|transferir|conectar)\w*\s+(con\s+)?(un[ao]?\s+)?(persona|humano|agente|asesor|representante)\b/u',$n))return true;
        if(preg_match('/\b(pasame|transfiereme|conectame|comunícame|comunicarme)\s+(con\s+)?(un[ao]?\s+)?(persona|humano|agente|asesor|representante)\b/u',$n))return true;
        if(preg_match('/\b(hablar con un humano|hablar con una persona|hablar con un agente|atencion humana|asesor humano|quiero hablar con alguien|necesito hablar con alguien|quiero que me atienda alguien|me puede atender alguien|me comunicas con alguien|hablar con un encargado|hablar con alguien del equipo)\b/u',$n))return true;
        // Si el mensaje es muy corto y consiste prácticamente en la palabra de handoff, también cuenta.
        foreach($keywords as $kw){if($kw!==''&&preg_match('/^(quiero\s+)?'.preg_quote($kw,'/').'$/u',$n))return true;}
        return false;
    }

    private static function words(string $s): array
    {
        $stop=['que','como','para','por','con','una','uno','unos','unas','del','las','los','este','esta','esto','esa','ese','soy','eres','es','son','hay','muy','mas','pero','porque','donde','cuando','puedo','puede','quiero','quiere','necesito','me','mi','tu','su','de','la','el','y','o','a','en','un'];
        return array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u',self::norm($s)) ?: [],
            fn($x)=>mb_strlen($x)>=3&&!in_array($x,$stop,true)
        )));
    }

    private static function expandedWords(string $s): array
    {
        // Recuperación léxica neutral: no expande hacia productos de un tenant específico.
        return self::words($s);
    }

    private static function knowledgeTerms(string $text): string
    {
        return preg_replace('/\b(funcionamiento|funcionar)\b/u','funciona',self::norm($text))??self::norm($text);
    }


    private static function recentConversationTopic(PDO $pdo,int $tenantId,int $conversationId): string
    {
        if($conversationId<=0)return '';
        try{
            $solutions=self::tenantSolutions($pdo,$tenantId);
            $topics=[];foreach($solutions as $solution){$name=trim((string)($solution['name']??''));if($name!=='')$topics[self::norm($name)]=$name;}
            // Los módulos propios de la plataforma pueden dar continuidad sin depender de productos del tenant.
            $topics['nivo web chat']='NIVO Web Chat';$topics['nivo ia']='NIVO IA';
            $q=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND meta_coexistence_revoked=0 AND body IS NOT NULL ORDER BY id DESC LIMIT 12");
            $q->execute([$tenantId,$conversationId]);
            foreach($q->fetchAll() as $row){$body=self::norm((string)($row['body']??''));foreach($topics as $needle=>$label){if($needle!==''&&str_contains($body,$needle))return self::norm($label);}}
        }catch(Throwable $ignore){}
        return '';
    }

    /** Classify standalone social turns, leaving mixed questions to the ordinary context flow. */
    private static function socialTurn(string $message): ?string
    {
        $text=trim(preg_replace('/[\pP\pS\pM]+/u',' ',self::norm($message))??'');
        $text=preg_replace('/\s+/u',' ',$text)??$text;
        $address='(?: (?:amigo|amiga|amiguito|amiguita|estimado|estimada|bro|mate|friend|equipo|team))?';
        $patterns=[
            'greeting'=>'(?:hola|buenas|buenos dias|buen dia|buenas tardes|buenas noches|hey|hello|hi|good morning|good afternoon)',
            'thanks'=>'(?:(?:muchas |mil )?gracias(?: por (?:todo|la ayuda|su ayuda|tu ayuda|la informacion))?|thanks(?: a lot| for your help)?|thank you(?: very much| for your help)?)',
            'farewell'=>'(?:adios|hasta luego|nos vemos|feliz dia|que tenga un buen dia|bye|goodbye|see you|have a good day)',
            'pleasure'=>'(?:(?:es )?un gusto(?: conocerte| conocerle| saludarte| saludarle)?|mucho gusto|el gusto es mio|encantad[oa]|nice to meet you|pleased to meet you)',
            'acknowledgement'=>'(?:ok(?:ay)?|entendido|entendida|de acuerdo|perfecto|excelente|comprendido|got it|understood|sounds good)',
        ];
        foreach($patterns as $kind=>$pattern){
            if(preg_match('/^'.$pattern.$address.'$/uD',$text))return $kind;
        }
        return null;
    }

    private static function lastReplyWasHuman(PDO $pdo,int $tenantId,int $conversationId):bool
    {
        if($conversationId<=0)return false;
        $q=$pdo->prepare("SELECT m.sender_type,t.origin FROM messages m
            LEFT JOIN inbox_message_trace t ON t.tenant_id=m.tenant_id AND t.message_id=m.id
            WHERE m.tenant_id=? AND m.conversation_id=? AND m.direction='out' AND m.meta_coexistence_revoked=0
            AND m.status NOT IN ('failed','queued','retrying') ORDER BY m.id DESC LIMIT 1");
        $q->execute([$tenantId,$conversationId]);
        $row=$q->fetch();
        return (bool)$row&&($row['sender_type']==='user'||in_array($row['origin'],['whatsapp_business','messenger_echo','instagram_echo'],true));
    }

    public static function nativeSocialReply(string $message, bool $english): ?string
    {
        return self::socialReply(self::socialTurn($message),$english);
    }

    private static function socialReply(?string $kind,bool $english): ?string
    {
        return match($kind){
            'greeting'=>$english?'Hello. How can I help?':'Hola. ¿En qué puedo ayudarle?',
            'thanks'=>$english?'You’re welcome.':'Con gusto.',
            'farewell'=>$english?'Have a good day.':'Que tenga un buen día.',
            'pleasure'=>$english?'Nice to meet you too.':'El gusto es mío.',
            'acknowledgement'=>$english?'Understood.':'Entendido.',
            default=>null,
        };
    }

    private static function isGenericFollowUp(string $norm): bool
    {
        return (bool)preg_match('/\b(explicame|explica|cuentame|dime|detallame|ampliame|quiero saber|mas informacion|más informacion)?\s*(las|sus)?\s*(funciones|funcionalidades|caracteristicas|características|beneficios|como funciona|cómo funciona|como me ayuda|cómo me ayuda|para mi negocio|en mi negocio)\b/u',$norm);
    }

    private static function knowledgeScore(string $query,string $name,string $content,array $words): int
    {
        $q=self::knowledgeTerms($query);$n=self::knowledgeTerms($name);$c=self::knowledgeTerms($content);$score=0;
        if($q!==''&&$n!==''&&($n===$q||str_contains($n,$q)||str_contains($q,$n)))$score+=7;
        foreach($words as $word){if(mb_strpos($n,$word)!==false)$score+=4;if(mb_strpos($c,$word)!==false)$score+=1;}
        if(count($words)>=2){$phrase=implode(' ',$words);if($phrase!==''&&mb_strpos($c,$phrase)!==false)$score+=4;}
        return $score;
    }

    private static function relevantExcerpt(string $content,array $words,int $limit): string
    {
        $parts=preg_split('/\n{2,}|(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ])/u',trim($content))?:[];$ranked=[];
        foreach($parts as $idx=>$part){$part=trim($part);if($part==='')continue;$hay=self::knowledgeTerms($part);$score=0;foreach($words as $w)if(mb_strpos($hay,$w)!==false)$score++;$ranked[]=['text'=>$part,'score'=>$score,'idx'=>$idx];}
        usort($ranked,fn($a,$b)=>$b['score']<=>$a['score'] ?: $a['idx']<=>$b['idx']);$picked=[];$len=0;
        foreach($ranked as $r){if($r['score']<=0&&$picked)continue;$t=$r['text'];if($len+mb_strlen($t)>$limit&&$picked)continue;$picked[]=$t;$len+=mb_strlen($t)+2;if($len>=$limit||count($picked)>=3)break;}
        if(!$picked)$picked=[trim($content)];$reply=implode("

",$picked);return mb_strlen($reply)>$limit?mb_substr($reply,0,$limit).'…':$reply;
    }


    private static function captureLearningQuestion(PDO $pdo,int $tenantId,int $conversationId,string $channelType,string $question,?string $sourceHint=null): void
    {
        $question=trim($question);
        if($question==='')return;
        $normalized=mb_substr(self::norm($question),0,1200);
        try {
            $q=$pdo->prepare("SELECT id,occurrences,suggested_answer FROM nivo_learning_queue WHERE tenant_id=? AND normalized_question=? AND status IN ('pending','review') ORDER BY id DESC LIMIT 1");
            $q->execute([$tenantId,$normalized]);
            $pending=$q->fetch(PDO::FETCH_ASSOC);
            $suggestion=null;
            $source=$sourceHint;
            // Retry blank drafts after several new occurrences so refreshed sources can help.
            $canSuggest=!$pending || (trim((string)$pending['suggested_answer'])==='' && (int)$pending['occurrences']%5===0);
            if($sourceHint==='low-confidence' && $canSuggest){
                $words=self::words($question);
                if(count($words)>=2){
                    $top=self::rankedKnowledge($pdo,$tenantId,$question,$words,1)[0]??null;
                    if($top&&(int)($top['_score']??0)>=2){
                        $excerpt=trim(self::relevantExcerpt((string)($top['content']??''),$words,450));
                        if($excerpt!==''){
                            $suggestion=mb_substr($excerpt,0,450);
                            $source='Borrador para revisión: '.mb_substr((string)($top['name']??'Fuente aprobada'),0,350);
                        }
                    }
                }
            }
            if($pending){
                $pdo->prepare("UPDATE nivo_learning_queue SET occurrences=occurrences+1,last_seen_at=NOW(),conversation_id=?,channel_type=?,source_hint=CASE WHEN NULLIF(TRIM(suggested_answer),'') IS NULL THEN COALESCE(?,source_hint) ELSE source_hint END,suggested_answer=CASE WHEN NULLIF(TRIM(suggested_answer),'') IS NULL THEN ? ELSE suggested_answer END WHERE id=? AND tenant_id=? AND status IN ('pending','review')")
                    ->execute([$conversationId?:null,$channelType,$source,$suggestion,(int)$pending['id'],$tenantId]);
            }else{
                $pdo->prepare("INSERT INTO nivo_learning_queue(tenant_id,conversation_id,channel_type,question,normalized_question,suggested_answer,source_hint,status) VALUES(?,?,?,?,?,?,?,'pending')")
                    ->execute([$tenantId,$conversationId?:null,$channelType,mb_substr($question,0,1200),$normalized,$suggestion,$source]);
            }
        } catch (Throwable $ignore) {
        }
    }

    private static function contextualSearchText(PDO $pdo,int $tenantId,int $conversationId,string $message): string
    {
        if($conversationId<=0)return $message;
        try{
            $q=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in' AND body IS NOT NULL ORDER BY id DESC LIMIT 6");
            $q->execute([$tenantId,$conversationId]);
            $history=array_reverse(array_values(array_filter(array_map('trim',array_column($q->fetchAll(PDO::FETCH_ASSOC),'body')))));
            if($history){
                $history[]=$message;
                return implode("\n",$history);
            }
        }catch(Throwable $ignore){}
        return $message;
    }

    /** Stream approved sources so large documents do not accumulate in the PDO result buffer. */
    public static function approvedSourceRows(PDO $pdo,int $tenantId,int $maximum,?int $solutionId=null,?int $moduleId=null,?array $publicSite=null): Generator
    {
        $criteria=($solutionId===null?'':' AND solution_id=?').($moduleId===null?'':' AND module_id=?');
        $params=[$tenantId];
        if ($solutionId!==null) $params[]=$solutionId;
        if ($moduleId!==null) $params[]=$moduleId;
        if($publicSite!==null){
            $ids=$publicSite['ids'];
            $allowed=[];
            $criteria.=" AND source_type<>'integration' AND COALESCE(solution_id,0)=?";
            $params[]=$publicSite['solution'];
            if($ids){$allowed[]='id IN ('.implode(',',array_fill(0,count($ids),'?')).')';array_push($params,...$ids);}
            if($publicSite['guides'])$allowed[]="source_ref LIKE 'zynko:approved-guide:%'";
            $criteria.=' AND ('.($allowed?implode(' OR ',$allowed):'1=0').')';
        }
        $mysql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        if ($mysql) {
            $attribute=defined('Pdo\\Mysql::ATTR_USE_BUFFERED_QUERY') ? constant('Pdo\\Mysql::ATTR_USE_BUFFERED_QUERY') : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
            $buffered=$pdo->getAttribute($attribute);
            $pdo->setAttribute($attribute,false);
        }
        try {
            $q=$pdo->prepare("SELECT id,name,source_type,source_ref,content,updated_at FROM knowledge_sources WHERE tenant_id=? AND status='ready' AND approval_status='approved' AND LENGTH(TRIM(content))>0".$criteria." ORDER BY updated_at DESC,id DESC LIMIT ".max(1,min(500,$maximum)));
            $q->execute($params);
            while ($row=$q->fetch(PDO::FETCH_ASSOC)) yield $row;
        } finally {
            if (isset($q)) $q->closeCursor();
            if ($mysql) $pdo->setAttribute($attribute,$buffered);
        }
    }

    private static function rankedKnowledge(PDO $pdo,int $tenantId,string $query,array $words,int $limit=3,?int $solutionId=null,?array &$scan=null,?callable $eligible=null,string $contextTopic='',?int $moduleId=null,?array $publicSite=null): array
    {
        try {
            $limit=max(1,min(5,$limit));
            if ($scan!==null) $scan['consulted']=0;
            $topicWords=self::expandedWords($contextTopic);
            $ranked=[];
            foreach(self::approvedSourceRows($pdo,$tenantId,500,$solutionId,$moduleId,$publicSite) as $r){
                if ($scan!==null) $scan['consulted']++;
                if($eligible!==null&&!$eligible($r))continue;
                $score=self::knowledgeScore($query,(string)($r['name']??''),(string)($r['content']??''),$words);
                if($score<=0)continue;
                $ts=strtotime((string)($r['updated_at']??'')); if($ts && $ts>=time()-2592000)$score+=1;
                $r['_score']=$score;
                // Rank by the inherited topic without treating the topic alone as evidence.
                $r['_rank']=$score+($topicWords?min(7,self::knowledgeScore($contextTopic,(string)$r['name'],'',$topicWords)):0);
                if (count($ranked)===$limit && $r['_rank']<=end($ranked)['_rank']) continue;
                $fingerprint=hash('sha256',self::norm(mb_substr((string)$r['content'],0,1200)));
                if (isset($ranked[$fingerprint]) && $ranked[$fingerprint]['_rank'] >= $r['_rank']) continue;
                unset($ranked[$fingerprint]);
                $ranked[$fingerprint]=$r;
                uasort($ranked,fn($a,$b)=>$b['_rank']<=>$a['_rank']);
                if (count($ranked)>$limit) array_pop($ranked);
            }
            return array_values($ranked);
        } catch (PDOException $error) {
            if($scan!==null)$scan['error']='retrieval_error';
            // Una instalación heredada nunca debe dejar a NIVO mudo por una consulta de conocimiento.
            return [];
        }
    }


    private static function tenantSolutions(PDO $pdo, int $tenantId,bool $strict=false): array
    {
        try {
            $query = $pdo->prepare(
                "SELECT id,name,code,description FROM nivo_solutions WHERE tenant_id=? AND active=1 ORDER BY name"
            );
            $query->execute([$tenantId]);
            return $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $error) {
            if($strict)throw $error;
            return [];
        }
    }

    /** Read-only knowledge route shared by NIVO and the visual flow engine. */
    public static function approvedKnowledge(
        PDO $pdo,int $tenantId,string $message,string $companyName,array $settings,
        ?string $scope=null,string $previousTopic='',string $instructions='',bool $enabled=true,
        bool $allowed=true,bool $english=false,bool $entityOnly=false,?int $moduleId=null,string $continuationCue='',?array $publicSite=null
    ): array {
        $result=['reply'=>'','status'=>'no_match','query'=>$message,'sources'=>[],'consulted'=>0,'matches'=>0,
            'topic'=>'','engine'=>'local','provider'=>'not_called'];
        if(!$allowed)return array_replace($result,['status'=>'forbidden']);
        if(!$enabled)return array_replace($result,['status'=>'disabled']);
        $message=trim($message);
        $norm=self::intentNorm($message);
        $companyMentioned=self::norm($companyName)!==''&&str_contains($norm,self::norm($companyName));
        $definition=(bool)preg_match('/\b(que es|quien es|que hace|para que sirve|what is|who is|about)\b/u',$norm);
        $subject=self::knowledgeSubject($message);
        $listing=(bool)preg_match('/\b(que|cuales|what|which)\b.{0,40}\b(productos|servicios|soluciones|products|services|solutions)\b.{0,48}\b(ofrece\w*|tienen|disponibles|offer\w*|available|provide\w*)\b/u',$norm);
        $followUp=self::isGenericFollowUp($norm)||(bool)preg_match('/\b(features|capabilities|advantages|benefits|how does it work|tell me more)\b/u',$norm);
        $catalogOverview=(bool)preg_match('/^[¿¡\s]*(?:que (?:funciones|funcionalidades|caracteristicas) (?:tiene|ofrece)|what (?:features|capabilities) does it (?:have|offer))[?!.\s]*$/u',$norm);
        try{
            $solutions=self::tenantSolutions($pdo,$tenantId,true);
            if($publicSite!==null)$solutions=array_values(array_filter($solutions,static fn(array $item)=>(int)$item['id']===$publicSite['solution']));
            $matches=[];
            foreach($solutions as $solution){
                foreach([$solution['name'],$solution['code']] as $alias){
                    $alias=self::norm((string)$alias);
                    if($alias!==''&&preg_match('/(?<![\p{L}\p{N}])'.preg_quote($alias,'/').'(?![\p{L}\p{N}])/u',$norm)){
                        $matches[$solution['id']]=$solution;
                    }
                }
            }
            if($entityOnly&&!($definition||$listing||$followUp||$companyMentioned||$matches))return $result;
            $selected=self::resolveKnowledgeSolution($solutions,(string)$scope);
            if($scope!==null&&!$selected)return array_replace($result,['status'=>'unknown_scope']);
            if($selected&&$matches&&!isset($matches[$selected['id']]))return array_replace($result,['status'=>'scope_conflict']);
            $explicit=count($matches)===1?reset($matches):null;
            $inheritsTopic=$followUp&&$subject===''&&!$companyMentioned&&!$listing&&!$matches;
            $selected=$selected?:($explicit?:($inheritsTopic?self::resolveKnowledgeSolution($solutions,$previousTopic):null));
            $topic=$selected['name']??'';
            $result['topic']=$topic!==''?$topic:(($companyMentioned||$listing)?$companyName:($subject!==''?$subject:($inheritsTopic?$previousTopic:'')));
            $bareEntity=$selected&&in_array($norm,[self::norm((string)$selected['name']),self::norm((string)$selected['code'])],true);
            $overview=$bareEntity||($explicit&&($definition||preg_match('/\b(informacion|information|info|conocer|learn)\b/u',$norm))
                &&!preg_match('/\b(precios?|planes?|costos?|pricing|rates?|features|funcionalidades|soporte|support|compatibilidad)\b/u',$norm));
            $words=self::expandedWords(self::knowledgeTerms($message));
            $words=array_values(array_diff($words,['tiene','tener','what','which','does','with','tell','about','more','hace','sirve','hacen','ofrece','ofrecen']));
            if($selected&&!$overview){
                $generic=array_diff($words,self::expandedWords($topic.' '.$selected['code']));
                if($generic)$words=array_values($generic);
            }
            $scopeId=$selected?(int)$selected['id']:null;
            // An explicit definition needs a source about the named entity. A passing mention
            // in another product's documentation does not establish the new topic.
            $sourceSubject=$selected?'':($subject!==''?$subject:($inheritsTopic?$previousTopic:''));
            require_once __DIR__.'/NivoDocumentationSources.php';
            $eligible=static fn(array $row):bool=>NivoDocumentationSources::matchesLanguage($row,$english)
                &&($sourceSubject===''||self::sourceDescribes($row,$sourceSubject));
            $scan=['consulted'=>0];
            $contextTopic=$inheritsTopic?$result['topic']:'';
            $ranked=$words?self::rankedKnowledge($pdo,$tenantId,implode(' ',$words),$words,3,$scopeId,$scan,$eligible,$contextTopic,$moduleId,$publicSite):[];
            if($inheritsTopic&&!$selected&&$previousTopic!==''&&$moduleId===null&&$publicSite===null){
                $topicWords=self::expandedWords(self::knowledgeTerms($previousTopic));
                if($topicWords){
                    $guideOnly=static fn(array $row):bool=>str_starts_with((string)$row['source_ref'],NivoDocumentationSources::PREFIX)
                        &&NivoDocumentationSources::matchesLanguage($row,$english)
                        &&self::norm((string)$row['name'])===self::norm($previousTopic);
                    $guide=self::rankedKnowledge($pdo,$tenantId,$previousTopic,$topicWords,1,null,$scan,$guideOnly);
                    if($guide){$ranked=$guide;$words=$topicWords;}
                }
            }
            if(isset($scan['error']))return array_replace($result,['status'=>'retrieval_error']);
            $result['consulted']=$scan['consulted'];
            $minimum=match($settings['min_confidence']??'medium'){'high'=>7,'low'=>1,default=>min(4,max(1,count($words)))};
            $hints=self::expandedWords($instructions);
            $ranked=array_values(array_filter($ranked,static function(array $row)use($minimum,$words):bool{
                if($row['_score']<$minimum)return false;
                $text=self::knowledgeTerms($row['name'].' '.strip_tags((string)$row['content']));
                foreach($words as $word){
                    if(preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word,'/').'(?![\p{L}\p{N}])/u',$text))return true;
                }
                return false;
            }));
            if(count($ranked)>1&&$hints){
                usort($ranked,static function(array $a,array $b)use($hints):int{
                    $bias=static fn(array $row):int=>min(3,count(array_intersect($hints,self::expandedWords((string)$row['name']))));
                    return ($b['_score']*4+$bias($b))<=>($a['_score']*4+$bias($a));
                });
            }
            $result['matches']=count($ranked);
            if($ranked){
                $best=$ranked[0];
                $limit=max(260,min(1200,(int)($settings['max_response_length']??700)));
                if($continuationCue!==''){
                    $content=strip_tags(preg_replace('~<br\s*/?>|</(?:p|div|li)>~i',"\n",(string)$best['content']));
                    $pattern='/^\h*'.preg_quote($continuationCue,'/').'\h*:\h*(.+)$/imu';
                    if(!preg_match($pattern,$content,$step))return $result;
                    $reply=mb_substr(trim($step[1]),0,$limit);
                }else{
                    $reply=self::relevantExcerpt(strip_tags((string)$best['content']),$words,$limit);
                }
                $approvedGuide=str_starts_with((string)$best['source_ref'],NivoDocumentationSources::PREFIX);
                $answerTopic=$approvedGuide&&($result['topic']===''||($scope===null&&$subject===''))?$best['name']:$result['topic'];
                if($reply!=='')return array_replace($result,[
                    'topic'=>$answerTopic,
                    'reply'=>$reply,'status'=>'answered','source'=>'knowledge-entity:'.$best['name'],
                    'sources'=>array_map(static fn(array $row):array=>['id'=>(int)$row['id'],'name'=>mb_substr((string)$row['name'],0,180),'type'=>'knowledge'], $ranked),
                ]);
            }
            if($moduleId!==null||$publicSite!==null)return $result;
            $describesProduct=$selected&&($overview||$followUp);
            $description=trim((string)($selected['description']??''));
            if($describesProduct&&$description!==''){
                // An overview can use the catalog summary. Specific follow-ups need supporting text.
                $operationOnly=$words===['funciona'];
                $detail=$overview||$catalogOverview||($operationOnly
                    ? preg_match('/\bfunciona\b/u',self::knowledgeTerms($description))
                    : self::knowledgeScore(implode(' ',$words),'',$description,$words)>=1);
                if($detail)return array_replace($result,['reply'=>mb_substr(strip_tags($description),0,1200),'status'=>'answered','matches'=>1,
                    'source'=>'solution:'.$topic,'sources'=>[['id'=>(int)$selected['id'],'name'=>$topic,'type'=>'solution']]]);
            }
            if(!$selected&&(($companyMentioned&&$definition)||$listing)){
                $names=array_column($solutions,'name');
                if($listing&&!$names)return array_replace($result,['status'=>'unconfigured']);
                $reply=$companyMentioned&&$definition
                    ?($english?$companyName.' is the company that operates this assistant.':$companyName.' es la empresa que administra este asistente.')
                    :'';
                if($names)$reply.=($reply!==''?' ':'').($english?'Registered solutions: ':'Soluciones registradas: ').implode(', ',$names).'.';
                $sources=array_map(static fn(array $solution):array=>[
                    'id'=>(int)$solution['id'],'name'=>(string)$solution['name'],'type'=>'solution',
                ],$solutions);
                if($companyMentioned)array_unshift($sources,['id'=>$tenantId,'name'=>$companyName,'type'=>'company']);
                return array_replace($result,['reply'=>$reply,'status'=>'answered','matches'=>count($sources),'source'=>'tenant:identity','sources'=>$sources]);
            }
            if(!$result['consulted'])$result['status']=$scopeId!==null?'scope_without_sources':($solutions?'catalog_without_match':'unconfigured');
            return $result;
        }catch(PDOException $error){
            return array_replace($result,['status'=>'retrieval_error']);
        }
    }

    private static function knowledgeSubject(string $message): string
    {
        $patterns='qu[eé]\s+(?:es|hace)|qui[eé]n\s+es|para\s+qu[eé]\s+sirve|what\s+is|who\s+is|about'
            .'|c[oó]mo\s+funciona|qu[eé]\s+(?:funciones|funcionalidades|caracter[ií]sticas|beneficios|servicios)\s+(?:tiene|ofrece)';
        if(!preg_match('/^[¿¡\s]*(?:y\s+|and\s+)?(?:'.$patterns.')\s+(?:(?:el|la|los|las|the)\s+)?([^?!.,;\r\n]{1,120})[?!.\s]*$/iu',$message,$named))return '';
        $subject=trim($named[1]);
        return in_array(self::norm($subject),['esto','eso','ello','it','this','that'],true)?'':$subject;
    }

    private static function sourceDescribes(array $row,string $subject): bool
    {
        $entity=preg_quote(self::norm($subject),'/');
        $title=self::intentNorm((string)$row['name']);
        if(preg_match('/^(?:(?:acerca de|que es|ficha de|guia de|about|what is) )?'.$entity.'(?: ia| ai| web chat)?$/u',$title))return true;
        $parts=preg_split('/[.!?\r\n]+/u',strip_tags((string)$row['content']))?:[];
        foreach($parts as $part){
            if(preg_match('/^(?:(?:el|la|the) )?'.$entity.'(?: ia| ai| web chat)? (?:es|son|ofrece|permite|proporciona|is|provides|offers|lets)\b/u',self::intentNorm($part)))return true;
        }
        return false;
    }

    private static function resolveKnowledgeSolution(array $solutions,string $name): ?array
    {
        $needle=self::norm($name);
        if($needle==='')return null;
        $names=[];
        foreach($solutions as $solution){
            if(self::norm((string)$solution['code'])===$needle)return $solution;
            if(self::norm((string)$solution['name'])===$needle)$names[]=$solution;
        }
        return count($names)===1?$names[0]:null;
    }

    private static function entityIntentReply(
        PDO $pdo,int $tenantId,string $message,string $companyName,array $settings,bool $english=false
    ): ?array {
        $result=self::approvedKnowledge($pdo,$tenantId,$message,$companyName,$settings,english:$english,entityOnly:true);
        if($result['status']!=='answered')return null;
        return ['reply'=>$result['reply'],'source'=>$result['source'],'sources'=>array_column($result['sources'],'name'),'confidence'=>'high'];
    }

    private static function consecutiveUnknownCount(PDO $pdo, int $tenantId, int $conversationId): int
    {
        if ($conversationId <= 0) {
            return 0;
        }

        try {
            $query = $pdo->prepare(
                "SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' ORDER BY id DESC LIMIT 12"
            );
            $query->execute([$tenantId, $conversationId]);
            $count = 0;
            foreach ($query->fetchAll() as $row) {
                $body = self::norm((string) ($row['body'] ?? ''));
                $isUnknown = str_contains($body, 'no tengo informacion')
                    || str_contains($body, 'todavia no tengo suficiente')
                    || str_contains($body, 'enough approved information');

                if (!$isUnknown) {
                    break;
                }
                $count++;
            }
            return $count;
        } catch (Throwable $ignore) {
            return 0;
        }
    }

    public static function flowRequiresHuman(string $message,array $policy,array $settings,array $hours,?DateTimeImmutable $now=null,bool $checkVisitorRequest=true): bool
    {
        if(mb_strlen($message)>max(200,min(10000,(int)($policy['max_input_chars']??3000))))return true;
        if(!empty($policy['business_hours_only'])&&!self::inBusinessHours($hours,$now))return true;
        $normalized=self::norm($message);
        foreach(preg_split('/[,\n]+/u',(string)($policy['blocked_keywords']??''))?:[] as $entry){
            $word=self::norm($entry);
            if($word!==''&&str_contains($normalized,$word))return true;
        }
        return $checkVisitorRequest&&self::flowHumanRequested($message,$settings);
    }

    public static function flowHumanRequested(string $message,array $settings): bool
    {
        $keywords=array_filter(array_map([self::class,'norm'],explode(',',(string)($settings['handoff_keywords']??'agente, asesor, persona, humano, representante'))));
        return self::explicitHandoffRequested($message,$keywords)
            ||preg_match('/^(?:human assistance|speak to an agent|talk to (?:a human|an agent))[.!]?$/i',trim($message))===1
            ||preg_match('/\b(?:i (?:want|need) to|(?:could|can) i) (?:talk|speak) (?:to|with) (?:a human|an agent|an advisor)\b/i',$message)===1;
    }

    public static function evaluate(PDO $pdo,int $tenantId,int $conversationId,string $message,string $channelType,string $contactName,string $companyName,?array $publicSite=null,?bool $siteEnglish=null): array
    {
        $result=['enabled'=>false,'reply'=>null,'handoff'=>false,'source'=>null,'sources'=>[],'confidence'=>'none','channel'=>$channelType,'reason'=>'inactive'];
        $plan=zynkoPlanContext($pdo,$tenantId,false);
        if(!zynkoPlanAllowsModule($plan,'chatbot')){ $result['handoff']=true;$result['reason']='plan_human_only';return $result; }
        try{
            $q=$pdo->prepare('SELECT enabled,name,mode,fallback_message,handoff_rules_json,business_hours_json,knowledge_enabled,channel_policy_json FROM bot_profiles WHERE tenant_id=? LIMIT 1');
            $q->execute([$tenantId]);$bot=$q->fetch();
            if(!$bot||(int)$bot['enabled']!==1)return $result;
            $result['enabled']=true;
            $settings=json_decode($bot['handoff_rules_json']??'{}',true)?:[];
            $policy=json_decode($bot['channel_policy_json']??'{}',true)?:[];
            $state=$conversationId>0?NivoAttention::state($pdo,$tenantId,$conversationId):null;
            if($state&&(!$state['allowed']||!$state['bot']))return array_replace($result,['reason'=>'human_only','enabled'=>false]);
            $attention=$state['policy']??[];
            if($attention){
                $policy['_attention']=$attention;
                $policy['_company']=$companyName;
                $policy['_open']=$state['open'];
                $policy['topic_continuity']=$attention['context'];
                $policy['duplicate_guard']=true;
                $policy['business_hours_only']=false;
            }
            $contactName=OmniIdentity::personal($contactName);
            $allowed=$policy['channels']??['webchat','whatsapp','messenger','instagram','telegram','email','api'];
            if(!in_array($channelType,$allowed,true)){ $result['reason']='channel_disabled'; return $result; }

            $maxInput=max(200,min(10000,(int)($policy['max_input_chars']??3000)));
            if(mb_strlen($message)>$maxInput){
                $result['reason']='input_too_long';$result['handoff']=true;
                $result['reply']='Tu mensaje es muy extenso para procesarlo de forma segura en una sola consulta. Por favor resúmelo o permite que una persona continúe contigo.';
                return $result;
            }
            $hours=json_decode($bot['business_hours_json']??'{}',true)?:[];
            if(!empty($policy['business_hours_only'])&&!self::inBusinessHours($hours)){
                $result['reason']='outside_business_hours';$result['handoff']=true;
                $result['reply']=trim((string)($hours['outside_message']??''))?:'En este momento estamos fuera del horario de atención.';
                return $result;
            }
            $blocked=array_values(array_filter(array_map([self::class,'norm'],preg_split('/[,\n]+/u',(string)($policy['blocked_keywords']??'')))));
            $normMessage=self::norm($message);
            foreach($blocked as $word){if($word!==''&&mb_strpos($normMessage,$word)!==false){$result['reason']='blocked_keyword';$result['handoff']=true;$result['reply']='Por seguridad no puedo procesar ese contenido automáticamente. Una persona puede continuar contigo.';return $result;}}

            if(!empty($policy['pause_when_assigned'])){
                $q=$pdo->prepare('SELECT assigned_user_id FROM conversations WHERE id=? AND tenant_id=? LIMIT 1');$q->execute([$conversationId,$tenantId]);
                if((int)($q->fetchColumn()?:0)>0){$result['reason']='human_assigned';return $result;}
            }

            $max=max(0,min(10000,(int)($policy['max_auto_replies']??0)));
            if($max>0){
                $q=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot'");$q->execute([$tenantId,$conversationId]);
                if((int)$q->fetchColumn()>=$max){
                    $result['reason']='max_auto_replies';
                    $result['handoff']=true;
                    $result['reply']='Esta conversación alcanzó el límite operativo configurado. Puedes iniciar un nuevo chat o pedir que una persona continúe contigo.';
                    return $result;
                }
            }

            $cool=max(0,min(30,(int)($policy['cooldown_seconds']??1)));
            // El visitante nunca debe quedar sin respuesta por escribir apenas termina NIVO.
            // En Web Chat procesamos cada mensaje normalmente; el rate limit ya protege contra abuso.
            if($cool>0&&$channelType!=='webchat'){$q=$pdo->prepare("SELECT sent_at FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' ORDER BY id DESC LIMIT 1");$q->execute([$tenantId,$conversationId]);$last=$q->fetchColumn();if($last&&time()-strtotime((string)$last)<$cool){$result['reason']='cooldown';return $result;}}

            $norm=(!array_key_exists('typo_tolerance',$policy)||!empty($policy['typo_tolerance']))?self::intentNorm($message):self::norm($message);$displayName=trim($contactName);if($displayName===''||in_array(self::norm($displayName),['visitante','visitante web'],true))$displayName='';$personalized=!array_key_exists('personalized_greeting',$policy)||!empty($policy['personalized_greeting']);
            $english=($policy['language_auto']??true)&&(bool)preg_match('/\b(hello|hi|what|how|where|when|help|please|thanks|thank you)\b/i',$message);
            if(!$english&&($policy['language_auto']??true)&&($policy['topic_continuity']??true)&&!preg_match('/[¿¡]|\b(hola|buenas|como|que|necesito|deseo|quiero|donde|por|gracias|para|cuanto)\b/u',$norm)){
                $q=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in' AND meta_coexistence_revoked=0 ORDER BY id DESC LIMIT 5");
                $q->execute([$tenantId,$conversationId]);
                foreach($q->fetchAll(PDO::FETCH_COLUMN) as $prior){
                    if(preg_match('/\b(hello|hi|what|how|which|please|thanks|where|when)\b/i',(string)$prior)){$english=true;break;}
                    if(preg_match('/[¿¡]|\b(hola|buenas|necesito|quiero|gracias)\b/iu',(string)$prior))break;
                }
            }
            if($siteEnglish!==null)$english=$siteEnglish;
            if($english&&$attention){
                $attention['welcome_text']=$attention['welcome_en']??'';
                $attention['away_text']=$attention['away_en']??'';
                $policy['_attention']=$attention;
            }
            $social=self::socialTurn($message);
            if($social&&$social!=='greeting'){
                if($social==='acknowledgement'||self::lastReplyWasHuman($pdo,$tenantId,$conversationId)){
                    $result['reason']='social_silent';
                    return $result;
                }
                $socialEnglish=$siteEnglish??(bool)preg_match('/^(?:thanks|thank you|bye|goodbye|see you|have a good day|nice to meet you|pleased to meet you)\b/iu',trim($message));
                $reply=self::socialReply($social,$socialEnglish);
                return self::finish($pdo,$tenantId,$conversationId,array_replace($policy,['duplicate_guard'=>true]),$result,$reply,'social:'.$social,'high',false,'',$socialEnglish);
            }
            $contextTopic=(!array_key_exists('topic_continuity',$policy)||!empty($policy['topic_continuity']))?self::recentConversationTopic($pdo,$tenantId,$conversationId):'';
            $genericFollowUp=self::isGenericFollowUp($norm);
            $effectiveNorm=$norm;
            if($genericFollowUp&&$contextTopic!==''&&!str_contains($effectiveNorm,$contextTopic))$effectiveNorm=trim($effectiveNorm.' '.$contextTopic);
            // V2.31.130: las respuestas comerciales ya no dependen de productos hardcodeados.
            // El orquestador multiempresa se ejecuta después de reglas explícitas del tenant.
            $isGreeting=$social==='greeting';
            $isCapabilities=(bool)preg_match('/\b(que sabes hacer|que puedes hacer|en que puedes ayudar|como me puedes ayudar|tus funciones|tus capacidades|para que sirves|en que te especializas|cual es tu especialidad|cuales son tus especialidades|que haces|que puedes responder|que temas manejas|que temas conoces|como funcionas|que puedes explicarme)\b/u',$norm);
            $isIdentity=(bool)preg_match('/\b(quien eres|quien sos|que eres|eres un bot|eres una ia|eres ia|como te llamas|cual es tu nombre|quien es nivo|que es nivo)\b/u',$norm);
            if($isIdentity){
                $reply=$english
                  ? 'I’m NIVO, the virtual assistant for '.$companyName.'. I can answer using approved information, guide you through services and solutions, and hand the conversation to a person when needed.'
                  : 'Soy NIVO, el asistente virtual de '.$companyName.'. Puedo responder usando información aprobada, orientarte sobre servicios y soluciones, y transferirte con una persona cuando sea necesario.';
                return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,'identity','high',false,$displayName,$english);
            }

            if($isCapabilities){
                $solutions=$publicSite===null?self::tenantSolutions($pdo,$tenantId):[];
                $solutionNames=array_values(array_filter(array_map(
                    static fn(array $row): string => trim((string)($row['name']??'')),
                    $solutions
                )));
                $family=$solutionNames?implode(', ',$solutionNames):($english?'products and services':'productos y servicios');
                $reply=$english
                  ? 'I can help with questions about '.$companyName.' and its services ('.$family.'). Which one interests you?'
                  : 'Puedo orientarle sobre '.$companyName.' y sus servicios ('.$family.'). ¿Cuál le interesa?';
                return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,'capabilities','high',false,$displayName,$english);
            }

            if($isGreeting){
                $q=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='in'");
                $q->execute([$tenantId,$conversationId]);
                $inboundCount=(int)$q->fetchColumn();
                if($inboundCount<=1&&($attention['welcome']??true)){
                    if(!empty($attention['welcome_text']))return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$attention['welcome_text'],'greeting','high',false,$displayName,$english);
                    if($english)$reply='Hello'.($personalized&&$displayName!==''?', '.$displayName:'').'! 👋 I’m NIVO, the virtual assistant for '.$companyName.'. How can I help you today?';
                    else $reply='¡Hola'.($personalized&&$displayName!==''?', '.$displayName:'').'! 👋 Soy NIVO, el asistente virtual de '.$companyName.'. ¿En qué puedo ayudarte hoy?';
                }else{
                    $reply=$english?'How can I help?':'¿En qué puedo ayudarle?';
                }
                return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,'greeting','high',false,$displayName,$english);
            }

            $handoffWords=array_values(array_filter(array_map([self::class,'norm'],explode(',',(string)($settings['handoff_keywords']??'agente, asesor, persona, humano, representante')))));
            if(self::explicitHandoffRequested($message,$handoffWords)){
                $requested=$attention['transfer']??true;
                $reply=$requested?($english?'I received your request for human assistance.':'Recibí su solicitud de atención humana.')
                    :($english?'Human transfer is unavailable right now.':'La transferencia humana no está disponible en este momento.');
                return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,'handoff','high',$requested,$displayName,$english);
            }

            if($publicSite===null&&$conversationId>0&&preg_match('/\b(error|falla|fallo|problema|caido|caida|interrupcion|outage|down|issue|no funciona|no puedo)\b/u',$norm)){
                try{
                    require_once __DIR__.'/IncidentCenter.php';
                    $incident=(new IncidentCenter($pdo,$tenantId))->customerReply($conversationId,$message);
                    if($incident!==null){
                        return array_replace($result,['reply'=>$incident['message'],'source'=>'incident:'.$incident['id'],'confidence'=>'high','reason'=>'known_incident']);
                    }
                }catch(Throwable $error){
                    // The ordinary response flow continues if incident storage is unavailable.
                    error_log('ZYNKO: no se pudo consultar el estado de incidencias para NIVO.');
                }
            }

            $mentionsWebChat=str_contains($effectiveNorm,'nivo web chat')||str_contains($effectiveNorm,'web chat');
            $mentionsNivoAi=str_contains($effectiveNorm,'nivo ia')||str_contains($effectiveNorm,'nivo ai');
            if($mentionsWebChat&&$mentionsNivoAi){
                $reply=$english
                    ? 'NIVO Web Chat is the web channel that receives visitor messages, preserves the full conversation and synchronizes it with the omnichannel inbox. NIVO AI works inside that same conversation using approved rules, synchronized web sources and tenant knowledge to answer in real time, learn through supervised review and hand off to a human when needed.'
                    : 'NIVO Web Chat es el canal web que recibe los mensajes del visitante, conserva la conversación completa y la sincroniza con la Bandeja omnicanal. NIVO IA trabaja dentro de esa misma conversación usando reglas aprobadas, fuentes web sincronizadas y conocimiento del tenant para responder en tiempo real, aprender mediante revisión supervisada y transferir a una persona cuando se necesita.';
                return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,'platform:nivo-combined','high',false,$displayName,$english);
            }

            // En modo híbrido el orquestador conversacional es la ruta primaria: debe entender el turno
            // completo antes de aplicar reglas por palabras. Las reglas quedan como fallback controlado.
            if($publicSite===null&&($attention['ai']??true)&&($bot['mode']??'hybrid')==='hybrid')try{
                $brain=(new NivoConversationIntelligence($pdo,dirname(__DIR__,2)))->turn($tenantId,$conversationId,$channelType,$message,$contactName,$companyName,$attention['context']??true,$attention['knowledge']??true);
                if($brain&&trim((string)($brain['reply']??''))!==''){
                    $handoff=!empty($brain['handoff']);
                    $confidence=(string)($brain['confidence']??'ai');
                    $result['sources']=[];
                    return self::finish($pdo,$tenantId,$conversationId,$policy,$result,(string)$brain['reply'],(string)($brain['_source']??'nivo:conversation-orchestrator'),$confidence,$handoff,$displayName,$english);
                }
            }catch(Throwable $error){error_log('NIVO: fallo en proveedor conversacional · '.get_class($error));}

            $rq=$pdo->prepare('SELECT name,keywords,response FROM nivo_rules WHERE tenant_id=? AND active=1 ORDER BY priority,id');$rq->execute([$tenantId]);
            foreach($rq->fetchAll() as $r){foreach(array_filter(array_map([self::class,'norm'],explode(',',(string)$r['keywords']))) as $kw){if($kw!==''&&mb_strpos($effectiveNorm,$kw)!==false)return self::finish($pdo,$tenantId,$conversationId,$policy,$result,(string)$r['response'],'rule:'.($r['name']??''),'high',false,$displayName,$english);}}

            $entityReply = $publicSite===null&&(empty($attention)||$attention['knowledge']) ? self::entityIntentReply($pdo, $tenantId, $effectiveNorm, $companyName, $settings,$english) : null;
            if ($entityReply !== null) {
                $result['sources'] = $entityReply['sources'] ?? [];
                return self::finish(
                    $pdo,
                    $tenantId,
                    $conversationId,
                    $policy,
                    $result,
                    (string) $entityReply['reply'],
                    (string) $entityReply['source'],
                    (string) $entityReply['confidence'],
                    false,
                    $displayName,
                    $english
                );
            }

            // Si el orquestador externo no está disponible, continuamos con conocimiento local del tenant.

            if(($attention['knowledge']??true)&&($publicSite===null||!empty($bot['knowledge_enabled']))){
                $searchText=empty($attention)||$attention['context']?self::contextualSearchText($pdo,$tenantId,$conversationId,$message):$message;
                $words=self::expandedWords($searchText);
                require_once __DIR__.'/NivoDocumentationSources.php';
                $ranked=self::rankedKnowledge($pdo,$tenantId,$searchText,$words,3,eligible:static fn(array $row):bool=>NivoDocumentationSources::matchesLanguage($row,$english),publicSite:$publicSite);
                $min=$settings['min_confidence']??'medium';$required=$min==='high'?7:($min==='low'?2:4);if(!array_key_exists('strict_source_relevance',$policy)||!empty($policy['strict_source_relevance']))$required=max($required,4);
                $best=$ranked[0]??null;$score=(int)($best['_score']??0);
                if($best&&$score>=$required){
                    $limit=max(180,min(1500,(int)($settings['max_response_length']??700)));
                    $chunks=[];$sources=[];$used=0;
                    foreach($ranked as $r){
                        if((int)($r['_score']??0)<max(2,$required-1))continue;
                        $chunk=self::relevantExcerpt((string)$r['content'],$words,max(180,(int)floor($limit/max(1,min(3,count($ranked))))));
                        if($chunk===''||$used+mb_strlen($chunk)>$limit)continue;
                        $chunks[]=$chunk;$used+=mb_strlen($chunk)+2;
                        $label=(string)($r['name']??'Fuente');
                        if(($r['source_type']??'')==='url'&&str_contains((string)($r['source_ref']??''),'|')){
                            $parts=explode('|',(string)$r['source_ref'],2);$label.=' · '.($parts[1]??'');
                        }
                        $sources[]=$label;
                    }
                    // Fallback local seguro: nunca volcar varios fragmentos o slogans concatenados al cliente.
                    $reply=self::relevantExcerpt((string)$best['content'],$words,min($limit,620));
                    $parts=preg_split('/(?:\r?\n){2,}|(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÑ¿])/u',trim($reply))?:[];$clean=[];$seen=[];
                    foreach($parts as $part){$part=trim(preg_replace('/\s+/u',' ',$part)??$part);if($part===''||mb_strlen($part)<18)continue;$key=self::norm($part);if(isset($seen[$key]))continue;$seen[$key]=1;$clean[]=$part;if(count($clean)>=2)break;}
                    if($clean)$reply=implode(' ',$clean);
                    $en=preg_match_all('/\b(the|and|with|this|your|from|our|you|are|can)\b/i',$reply);
                    $es=preg_match_all('/\b(el|la|los|las|de|para|con|puede|una|su|que)\b/i',$reply);
                    if(($english&&$es>=3&&$es>$en)||(!$english&&$en>=3&&$en>$es))
                        return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$english?'Which product or process should I explain?':'¿Sobre qué producto o proceso necesita orientación?','clarify','low',false,'',$english);
                    $tone=$settings['tone']??'professional';if($tone==='friendly'&&$reply!==''&&!str_starts_with(self::norm($reply),'con gusto'))$reply='Con gusto. '.$reply;elseif($tone==='concise'&&mb_strlen($reply)>420)$reply=mb_substr($reply,0,420).'…';
                    $result['sources']=$sources;
                    $source='knowledge:'.implode(' | ',array_slice($sources,0,3));
                    return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$reply,$source,$score>=9?'high':'medium',false,$displayName,$english);
                }
            }

            // Sin respuestas comerciales hardcodeadas: el conocimiento del tenant es la fuente de verdad.
            // El modo híbrido ya fue atendido por el orquestador conversacional al inicio del flujo.

            self::captureLearningQuestion($pdo,$tenantId,$conversationId,$channelType,$message,'low-confidence');
            $fallback=trim((string)($bot['fallback_message']??''));
            if($fallback==='')$fallback=$english?'Could you clarify which part you need help with?':'¿Podría precisar qué aspecto de su consulta necesita resolver?';
            if(!$attention&&!empty($policy['identity_enabled'])&&!str_contains(self::norm($fallback),'nivo')){
                $q=$pdo->prepare("SELECT COUNT(*) FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot'");
                $q->execute([$tenantId,$conversationId]);
                if((int)$q->fetchColumn()===0)$fallback=($english?'I’m NIVO, the virtual assistant for '.$companyName.'. ':'Soy NIVO, el asistente virtual de '.$companyName.'. ').$fallback;
            }
            $configuredUnknownBefore = (int) ($policy['unknown_before_handoff'] ?? 3);
            $unknownBefore = max(3, min(10, $configuredUnknownBefore));
            $consecutiveUnknown = self::consecutiveUnknownCount($pdo, $tenantId, $conversationId);
            $handoff = ($attention['transfer']??true) && !empty($settings['auto_handoff'])
                && ($consecutiveUnknown + 1 >= $unknownBefore);

            return self::finish($pdo,$tenantId,$conversationId,$policy,$result,$fallback,'fallback','low',$handoff,$displayName,$english);
        }catch(Throwable $e){
            $result['enabled']=true;
            $result['reason']='engine_error';
            $english=(bool)preg_match('/\b(hello|hi|what|how|where|when|help|please|thanks)\b/i',$message);
            $result['reply']=$english
                ? 'I’m sorry, I can’t answer that right now. Please try again later.'
                : 'Lo siento, ahora mismo no puedo responder a su consulta. Inténtelo más tarde.';
            $result['source']='engine:recovery';
            $result['confidence']='low';
            $result['handoff']=false;
            return $result;
        }
    }

    private static function finish(PDO $pdo,int $tenantId,int $conversationId,array $policy,array $result,string $reply,string $source,string $confidence,bool $handoff,string $contactName='',bool $english=false): array
    {
        $p=$policy['_attention']??[];
        if($p){
            $handoff=$handoff&&$p['transfer'];
            $q=$pdo->prepare("SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id JOIN conversations current_c ON current_c.contact_id=c.contact_id AND current_c.tenant_id=c.tenant_id AND current_c.channel_id=c.channel_id WHERE current_c.tenant_id=? AND current_c.id=? AND m.direction='in'");
            $q->execute([$tenantId,$conversationId]);
            $first=(int)$q->fetchColumn()<=1;
            if($first){
                $prior=$pdo->prepare("SELECT 1 FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' LIMIT 1");
                $prior->execute([$tenantId,$conversationId]);
                $first=!$prior->fetchColumn();
            }
            if($source==='greeting'&&!$first)$reply=$english?'How can I help?':'¿En qué puedo ayudarle?';
            if($first&&$p['welcome']&&$source!=='greeting'&&!str_starts_with($source,'social:')&&!preg_match('/^(?:¡?hola|hello|hi\b|soy nivo|i.m nivo)/iu',$reply)){
                $intro=$p['welcome_text']?:($english?'Welcome to '.$policy['_company'].'! I’m NIVO.':'¡Bienvenido a '.$policy['_company'].'! Soy NIVO.');
                $reply=$intro.' '.$reply;
            }
            if(!$policy['_open']&&$first&&$p['away_text']!==''&&!str_starts_with($source,'social:'))$reply=$p['away_text'].' '.$reply;
        }
        if(!str_starts_with($source,'social:')&&preg_match('/\b(?:transferir[ée]|te transfiero|le transfiero|(?:te|le|lo|la) comunicar(?:[ée]|[ií]a)|(?:voy a|vamos a) comunicar(?:le|te|lo|la)|dej[eé].{0,28}en cola|solicitud queda pendiente|hand (?:you|this conversation) over|transfer you)\b/iu',$reply)){
            // Transfer status is issued by the channel after persisting the handoff.
            $reply=$handoff?($english?'I received your request for human assistance.':'Recibí su solicitud de atención humana.')
                :($english?'Could you clarify what you need help with?':'¿Podría precisar en qué necesita ayuda?');
        }
        if(!str_starts_with($source,'social:')&&!empty($policy['direct_answer_mode']))$reply=preg_replace('/^(Con gusto|Claro|Por supuesto)\.\s*/u','',$reply)??$reply;
        if(!str_starts_with($source,'social:')&&!empty($policy['avoid_repeat_intro'])&&$conversationId>0){try{$q=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' ORDER BY id DESC LIMIT 1");$q->execute([$tenantId,$conversationId]);$last=trim((string)($q->fetchColumn()?:''));$firstCurrent=trim((string)(preg_split('/(?<=[.!?])\s+/u',$reply,2)[0]??''));$firstLast=trim((string)(preg_split('/(?<=[.!?])\s+/u',$last,2)[0]??''));if($firstCurrent!==''&&$firstLast!==''&&self::norm($firstCurrent)===self::norm($firstLast)){$reply=trim(mb_substr($reply,mb_strlen($firstCurrent)));}}catch(Throwable $ignore){}}
        if(!empty($policy['duplicate_guard'])){$q=$pdo->prepare("SELECT body FROM messages WHERE tenant_id=? AND conversation_id=? AND direction='out' AND sender_type='bot' ORDER BY id DESC LIMIT 1");$q->execute([$tenantId,$conversationId]);$last=trim((string)($q->fetchColumn()?:''));if($last!==''&&self::norm($last)===self::norm($reply)){$result['reason']='duplicate_guard';return $result;}}
        if(!empty($policy['safe_links_only'])){$reply=preg_replace('/(?:javascript|data):\s*[^\s]+/iu','[enlace bloqueado]',$reply)??$reply;}
        if(!empty($policy['sensitive_data_guard'])){$reply=preg_replace('/\b(?:\d[ -]*?){13,19}\b/u','[dato protegido]',$reply)??$reply;}
        if(preg_match('/\[(?:dato protegido|enlace bloqueado|redacted|protected data)\]/iu',$reply))
            $reply=$english?'Please rephrase your question without sensitive information.':'¿Podría reformular la consulta sin incluir información sensible?';
        $result['reply']=$reply;$result['source']=$source;$result['confidence']=$confidence;$result['handoff']=$handoff;$result['reason']='reply';return $result;
    }

    public static function inBusinessHours(array $hours,?DateTimeImmutable $now=null): bool
    {
        if(empty($hours['enabled']))return true;$now??=new DateTimeImmutable('now');$day=(int)$now->format('N');$hm=$now->format('H:i');$days=array_map('intval',$hours['days']??[]);$start=$day===6?($hours['saturday_start']??($hours['start']??'08:00')):($hours['start']??'08:00');$end=$day===6?($hours['saturday_end']??($hours['end']??'17:00')):($hours['end']??'17:00');$ok=in_array($day,$days,true)&&$hm>=$start&&$hm<=$end;$today=$now->format('Y-m-d');foreach(($hours['special_dates']??[]) as $special){if(($special['date']??'')!==$today)continue;if(($special['type']??'closed')==='closed')return false;$ss=$special['start']??'';$se=$special['end']??'';return $ss!==''&&$se!==''&&$hm>=$ss&&$hm<=$se;}return $ok;
    }
}
