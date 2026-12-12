<?php
declare(strict_types=1);

require_once __DIR__.'/NivoConversationIntelligence.php';
require_once __DIR__.'/NivoEngine.php';
require_once __DIR__.'/ChannelStructuredMessage.php';
require_once __DIR__.'/../Support/Plan.php';

final class NivoFlowGraph
{
    public const PORTS = [
        'start'=>['next'], 'message'=>['next'], 'ask'=>['next'], 'menu'=>[], 'variable'=>['next'],
        'condition'=>['yes','no'], 'schedule'=>['yes','no'], 'knowledge'=>['yes','no'],
        'template'=>['next'], 'integration'=>['yes','no'], 'handoff'=>[], 'end'=>[],
    ];

    public static function initial(): array
    {
        return ['instructions'=>'','dailyLimit'=>500,'nodes'=>[
            ['id'=>'start','type'=>'start','x'=>24,'y'=>48,'next'=>'end'],
            ['id'=>'end','type'=>'end','x'=>260,'y'=>48],
        ]];
    }

    public static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function companyTime(DateTimeImmutable $now,string $timezone): DateTimeImmutable
    {
        try{return $now->setTimezone(new DateTimeZone($timezone));}
        catch(Exception){return $now;}
    }

    public static function validate(array $input, bool $strict): array
    {
        $items=$input['nodes']??null;
        if(!is_array($items)||count($items)>60)throw new DomainException('graph');
        $nodes=[];
        foreach($items as $raw){
            if(!is_array($raw))throw new DomainException('graph');
            $id=self::string($raw,'id',36);
            $type=self::string($raw,'type',20);
            if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,35}$/D',$id)||isset($nodes[$id])||!isset(self::PORTS[$type]))throw new DomainException('node');
            if(($id==='start')!==($type==='start'))throw new DomainException('start');
            $node=['id'=>$id,'type'=>$type,'x'=>max(0,min(2180,(int)($raw['x']??0))),'y'=>max(0,min(1600,(int)($raw['y']??0)))];
            foreach(self::PORTS[$type] as $port)$node[$port]=self::string($raw,$port,36);
            foreach(['label'=>100,'text'=>2000,'variable'=>32,'value'=>500,'operator'=>12,'from'=>5,'to'=>5,'days'=>20,'timezone'=>64,'reference'=>30,'scope'=>32,'result'=>32] as $field=>$limit){
                $node[$field]=self::string($raw,$field,$limit);
            }
            if($type==='integration')$node['managedOperation']=self::string($raw,'managedOperation',40);
            if($type==='menu'){
                $node['options']=self::normalizeMenu($raw);
                $mode=self::string($raw,'menuMode',16);
                if(in_array($mode,['required','free','equivalent'],true))$node['menuMode']=$mode;
            }
            if($type==='menu'||$type==='start'){
                foreach($type==='menu'?['fallback']:['handoff','query'] as $port)$node[$port]=self::string($raw,$port,36);
            }
            if($type==='schedule')$node['scheduleMode']=in_array($raw['scheduleMode']??'', ['company','agents'],true)?$raw['scheduleMode']:'custom';
            if($type==='knowledge')$node['context']=self::string($raw,'context',120);
            if($strict)self::validateNode($node);
            $nodes[$id]=$node;
        }
        if(!isset($nodes['start']))throw new DomainException('start');
        if($strict){
            $seen=[];$remaining=['start'];
            while($remaining){
                $id=array_pop($remaining);
                if(isset($seen[$id]))continue;
                if(!isset($nodes[$id]))throw new DomainException('connection');
                $seen[$id]=true;
                foreach(self::targets($nodes[$id]) as $target)$remaining[]=$target;
            }
            if(count($seen)!==count($nodes))throw new DomainException('unreachable');
            $complete=[];
            $visit=static function(string $id,array $trail=[])use(&$visit,&$complete,$nodes):void{
                if(isset($trail[$id]))throw new DomainException('loop');
                if(isset($complete[$id]))return;
                $trail[$id]=true;
                if(!in_array($nodes[$id]['type'],['ask','menu','integration'],true)){
                    foreach(self::targets($nodes[$id]) as $target)$visit($target,$trail);
                }
                $complete[$id]=true;
            };
            foreach(array_keys($nodes) as $id)$visit($id);
        }
        return ['instructions'=>self::string($input,'instructions',1500),'dailyLimit'=>max(1,min(100000,(int)($input['dailyLimit']??500))),'nodes'=>array_values($nodes)];
    }

    private static function validateNode(array $node): void
    {
        $type=$node['type'];
        if(in_array($type,['message','ask','menu'],true)&&$node['text']==='')throw new DomainException('text');
        if(in_array($type,['ask','menu','variable','condition','integration'],true)&&!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,31}$/D',$node['variable']))throw new DomainException('variable');
        if(in_array($type,['ask','menu','variable','integration'],true)&&in_array($node['variable'],['message','contact','company','channel'],true))throw new DomainException('variable');
        if($type==='menu'){
            if(count($node['options'])<2)throw new DomainException('menu');
            if(($node['menuMode']??'')==='free'&&$node['fallback']==='')throw new DomainException('connection');
            $used=[];
            foreach($node['options'] as $index=>$option){
                foreach(['label','value'] as $key){
                    $token=($node['menuMode']??'')==='equivalent'
                        ?self::equivalentMenuText($option[$key]):mb_strtolower($option[$key]);
                    if($token===''||ctype_digit($token)||(isset($used[$token])&&$used[$token]!==$index))throw new DomainException('menu');
                    $used[$token]=$index;
                }
            }
        }
        if($type==='knowledge'){
            foreach(['scope','result'] as $field){
                $value=$node[$field];
                if($value!==''&&(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,31}$/D',$value)||($field==='result'&&in_array($value,['message','contact','company','channel'],true))))throw new DomainException('variable');
            }
        }
        if($type==='condition'&&!in_array($node['operator'],['equals','contains','empty'],true))throw new DomainException('condition');
        if($type==='schedule'&&($node['scheduleMode']??'custom')==='custom'){
            foreach(['from','to'] as $field){
                if(!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$node[$field]))throw new DomainException('schedule');
            }
            if(!in_array($node['timezone'],DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true)||!preg_match('/^[1-7](?:,[1-7])*$/D',$node['days']))throw new DomainException('schedule');
        }
        if(in_array($type,['template','integration'],true)&&!preg_match('/^[1-9][0-9]{0,29}$/D',$node['reference']))throw new DomainException('reference');
        if($type==='integration'&&$node['managedOperation']!==''&&$node['managedOperation']!=='izzy:billing-help:read')throw new DomainException('integrationKey');
    }

    private static function string(array $source,string $key,int $max): string
    {
        $value=$source[$key]??'';
        if(!is_string($value)||mb_strlen($value)>$max)throw new DomainException('length');
        return trim($value);
    }

    private static function normalizeMenu(array $node): array
    {
        $raw=$node['options']??[];
        if(is_string($raw)){
            $legacy=self::string($node,'options',700);
            $next=self::string($node,'next',36);
            $raw=[];
            foreach(preg_split('/\R/u',$legacy)?:[] as $label){
                $label=trim($label);
                if($label!=='')$raw[]=['label'=>$label,'value'=>$label,'next'=>$next];
            }
        }
        if(!is_array($raw)||count($raw)>9)throw new DomainException('menu');
        $options=[];
        foreach($raw as $option){
            if(!is_array($option))throw new DomainException('menu');
            $options[]=['label'=>self::string($option,'label',70),'value'=>self::string($option,'value',70),'next'=>self::string($option,'next',36)];
        }
        return $options;
    }

    private static function menuOptions(array $node): array
    {
        // Published versions remain immutable, including the old line-based menus.
        return is_array($node['options']??null)?$node['options']:self::normalizeMenu($node);
    }

    private static function targets(array $node): array
    {
        $targets=$node['type']==='menu'?array_column(self::menuOptions($node),'next'):
            array_map(static fn($port)=>$node[$port],self::PORTS[$node['type']]);
        foreach(['fallback','handoff','query'] as $port)if(!empty($node[$port]))$targets[]=$node[$port];
        return $targets;
    }

    private static function menuText(array $node,array $vars): string
    {
        $lines=[self::render($node['text'],$vars)];
        foreach(self::menuOptions($node) as $index=>$option)$lines[]=($index+1).'. '.$option['label'];
        return implode("\n",$lines);
    }

    public static function menuControls(array $node): array
    {
        $required=($node['menuMode']??'')==='required';
        $options=[];
        foreach(self::menuOptions($node) as $index=>$choice)
            $options[]=['label'=>$choice['label'],'value'=>$required?(string)($index+1):$choice['value']];
        return ['selection_required'=>$required,'options'=>$options];
    }

    private static function equivalentMenuText(string $value): string
    {
        $value=strtr(mb_strtolower(trim($value)),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']);
        return preg_replace('/\s+/u',' ',$value)??$value;
    }

    private static function menuOutput(array $node,array $vars,array $context): array
    {
        if(empty($context['simulation'])){
            $interactiveWeb=($context['channel']??'')==='webchat'&&!empty($node['menuMode']);
            return ['text'=>$interactiveWeb?self::render($node['text'],$vars):self::menuText($node,$vars)];
        }
        return ['text'=>self::render($node['text'],$vars)]+self::menuControls($node);
    }

    public static function render(string $text,array $vars): string
    {
        return mb_substr(preg_replace_callback('/{{\s*([a-zA-Z][a-zA-Z0-9_]{0,31})\s*}}/',static fn($m)=>(string)($vars[$m[1]]??''),$text)??'',0,4000);
    }

    private static function set(array &$vars,string $key,string $value): void
    {
        if(!isset($vars[$key])&&count($vars)>=64)throw new DomainException('variables');
        $vars[$key]=mb_substr($value,0,2000);
    }

    public static function turn(array $graph,?string $waiting,array $vars,array $context,callable $knowledge,callable $integration): array
    {
        $nodes=array_column($graph['nodes'],null,'id');
        $saved=$vars;
        $vars['message']=mb_substr($context['message'],0,2000);
        $vars['contact']=$context['contact'];
        $vars['company']=$context['company'];
        $vars['channel']=$context['channel'];
        $selectionQuery='';
        $nodeId='start';$outputs=[];$trace=[];$decisions=[];$knowledgeTrace=[];$state='completed';
        $handoff=$nodes['start']['handoff']??'';
        if($waiting!==null&&($nodes[$waiting]['menuMode']??'')!=='required'
            &&preg_match('/^\s*[¡!]?(?:(?:muchas )?gracias[,\s]+)?(?:adi[oó]s|hasta luego|finalizar (?:el )?chat|goodbye|bye|end (?:the )?chat)[.!\s]*$/iu',$vars['message'])){
            return ['node'=>null,'state'=>'completed','variables'=>$saved,
                'outputs'=>[['text'=>!empty($context['english'])?'Goodbye. Thank you for visiting.':'Hasta luego. Gracias por su visita.']],
                'trace'=>[$waiting],'end_requested'=>true];
        }
        if($waiting!==null&&isset($nodes[$waiting])&&($nodes[$waiting]['menuMode']??'')!=='required'
            &&preg_match('/^\s*[¡!]?(?:muchas gracias|gracias|thank you|thanks)[.!¡!\s]*$/iu',$vars['message'])){
            $outputs=[['text'=>!empty($context['english'])?'You’re welcome. I’m here if you need anything else.':'Con gusto. Si necesita algo más, estoy aquí para ayudarle.']];
            if($nodes[$waiting]['type']==='menu')$outputs[]=self::menuOutput($nodes[$waiting],$vars,$context);
            return ['node'=>$waiting,'state'=>'waiting','variables'=>$saved,'outputs'=>$outputs,'trace'=>[$waiting]];
        }
        if($handoff!==''&&!empty($context['human_requested'])&&($nodes[$waiting??'']['menuMode']??'')!=='required'){
            self::set($vars,'handoff_reason','visitor_request');
            $nodeId=$handoff;
        }elseif($waiting!==null){
            $node=$nodes[$waiting];
            if($node['type']==='integration'){
                $answer=$integration($node,$vars,true);
                if($answer['state']==='pending')return ['node'=>$waiting,'state'=>'waiting','variables'=>$saved,'outputs'=>[],'trace'=>[$waiting]];
                self::set($vars,$node['variable'],$answer['value']);
                $branch=$answer['state']==='completed'?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
            }elseif($node['type']==='menu'){
                $options=self::menuOptions($node);
                $input=trim($vars['message']);
                $mode=$node['menuMode']??'';
                $option=ctype_digit($input)?($options[(int)$input-1]??null):null;
                if($mode!=='required'&&!ctype_digit($input)){
                    $token=mb_strtolower($input);
                    foreach($options as $choice){
                        if($mode==='equivalent'?self::equivalentMenuText($input)===self::equivalentMenuText($choice['label'])||self::equivalentMenuText($input)===self::equivalentMenuText($choice['value']):
                            $token===mb_strtolower($choice['label'])||$token===mb_strtolower($choice['value'])){$option=$choice;break;}
                    }
                }
                $fallback=in_array($mode,['required','equivalent'],true)?'':($node['fallback']??'');
                // A typed question uses the free-text branch even when it mentions a menu option.
                // Exact labels, values and interactive selections still use their configured edges.
                $asksQuestion=preg_match('/[¿?]|^(?:qu[eé]|c[oó]mo|cu[aá]l(?:es)?|d[oó]nde|cu[aá]ndo|por\s+qu[eé]|what|how|which|where|when|why)\b/iu',$input)===1;
                if($mode===''&&$option===null&&$fallback!==''&&!ctype_digit($input)){
                    $matching=array_filter($options,static fn(array $choice):bool=>
                        mb_strtolower($choice['label'])===mb_strtolower($choice['value'])
                        &&(!$asksQuestion||(($nodes[$choice['next']]['type']??'')==='knowledge'
                            &&($nodes[$choice['next']]['scope']??'')===$node['variable']))
                        &&preg_match('/(?<![\p{L}\p{N}_-])'.preg_quote($choice['value'],'/').'(?![\p{L}\p{N}_-])/iu',$input)===1);
                    if(count($matching)===1)$option=reset($matching);
                }
                if($option===null&&($fallback===''||ctype_digit($input))){
                    return ['node'=>$waiting,'state'=>'waiting','variables'=>$saved,'outputs'=>[self::menuOutput($node,$vars,$context)],'trace'=>[$waiting]];
                }
                self::set($vars,$option!==null?$node['variable']:'question',$option['value']??$input);
                if($option!==null)$selectionQuery=$mode!==''||ctype_digit($input)||mb_strtolower($input)===mb_strtolower($option['value'])?$option['label']:$input;
                $nodeId=$option['next']??$fallback;
            }else{
                self::set($vars,$node['variable'],$vars['message']);
                $nodeId=$node['next'];
            }
        }elseif(!empty($nodes['start']['query'])&&preg_match('/[\p{L}\p{N}]/u',$vars['message'])
            &&!preg_match('/^\s*(?:hola|hello|hi|hey|buen[oa]s?\s+(?:días|dias|tardes|noches)|buen\s+día|good\s+(?:morning|afternoon|evening))[\s!.¡👋]*$/iu',$vars['message'])){
            self::set($vars,'question',$vars['message']);
            $trace[]='start';$nodeId=$nodes['start']['query'];
        }
        for($i=0;$i<60;$i++){
            $node=$nodes[$nodeId];$trace[]=$nodeId;
            $type=$node['type'];
            $text=self::render($node['text'],$vars+['selection_query'=>$selectionQuery]);
            if($type==='end'||$type==='handoff'){
                if($text!=='')$outputs[]=['text'=>$text];
                $state=$type==='handoff'?'handoff':'completed';
                $nodeId=null;
                break;
            }
            if($type==='menu'){
                $outputs[]=self::menuOutput($node,$vars,$context);
                $state='waiting';
                break;
            }
            if($type==='message'||$type==='ask'){
                if($text!=='')$outputs[]=['text'=>$text];
                if($type==='ask'){$state='waiting';break;}
            }
            if($type==='variable'){
                self::set($vars,$node['variable'],self::render($node['value'],$vars));
            }
            if($type==='template'){
                $values=trim($node['text'])===''?[]:preg_split('/\R/u',$node['text']);
                $outputs[]=['template'=>$node['reference'],'values'=>array_map(fn($x)=>self::render($x,$vars),$values)];
            }
            if($type==='integration'){
                $answer=$integration($node,$vars,false);
                if($answer['state']==='pending'){
                    $notice=self::render($node['value'],$vars);
                    if($notice!=='')$outputs[]=['text'=>$notice];
                    $state='waiting';break;
                }
                self::set($vars,$node['variable'],$answer['value']);
                $branch=$answer['state']==='completed'?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
                continue;
            }
            if($type==='condition'){
                $actual=mb_strtolower((string)($vars[$node['variable']]??''));
                $expected=mb_strtolower(self::render($node['value'],$vars));
                $matches=match($node['operator']){'equals'=>$actual===$expected,'contains'=>$expected!==''&&str_contains($actual,$expected),'empty'=>$actual===''};
                $branch=$matches?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
                continue;
            }
            if($type==='schedule'){
                if(($node['scheduleMode']??'custom')==='agents'){
                    $branch=!empty($context['has_agent'])&&($context['has_agent'])()?'yes':'no';
                    $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                    $nodeId=$node[$branch];
                    continue;
                }
                if(($node['scheduleMode']??'custom')==='company'){
                    $inHours=NivoEngine::inBusinessHours($context['company_hours']??[],$context['now']);
                    $branch=$inHours?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
                    continue;
                }
                $now=$context['now']->setTimezone(new DateTimeZone($node['timezone']));
                $clock=$now->format('H:i');
                $overnight=$node['from']>$node['to'];
                $day=$overnight&&$clock<$node['to']?$now->modify('-1 day')->format('N'):$now->format('N');
                $inRange=$overnight?($clock>=$node['from']||$clock<$node['to']):($clock>=$node['from']&&$clock<$node['to']);
                $branch=$inRange&&in_array($day,explode(',',$node['days']),true)?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
                continue;
            }
            if($type==='knowledge'){
                $scope=$node['scope']??'';
                $solution=$scope!==''?(string)($vars[$scope]??''):null;
                $hint=self::render($node['context']??'',$vars);
                $query=$text?:$vars['message'];
                $evidence=$solution===''?['reply'=>'','status'=>'unknown_scope','query'=>$query,'sources'=>[],'consulted'=>0,'matches'=>0,'provider'=>'not_called']:
                    $knowledge($query,$graph['instructions'].' '.$hint,$solution,$vars['knowledge_topic']??'');
                $answer=is_array($evidence)?$evidence['reply']:$evidence;
                if(is_array($evidence)){
                    if(!empty($evidence['topic']))self::set($vars,'knowledge_topic',$evidence['topic']);
                    if(in_array($evidence['status'],['retrieval_error','provider_error'],true)){
                        $outputs[]=['text'=>!empty($context['english'])
                            ?'The knowledge service is temporarily unavailable.'
                            :'El servicio de conocimiento está temporalmente indisponible.'];
                    }
                    unset($evidence['reply']);
                    $knowledgeTrace[]=['node'=>$nodeId]+$evidence;
                }
                $result=$node['result']??'';
                if($result!=='')self::set($vars,$result,$answer);
                elseif($answer!=='')$outputs[]=['text'=>$answer];
                $branch=$answer!==''?'yes':'no';
                $decisions[]=['node'=>$nodeId,'branch'=>$branch];
                $nodeId=$node[$branch];
                continue;
            }
            $nodeId=$node['next'];
        }
        if($nodeId!==null&&$state!=='waiting'){$state='handoff';$nodeId=null;}
        unset($vars['message'],$vars['contact'],$vars['company'],$vars['channel']);
        return ['node'=>$nodeId,'state'=>$state,'variables'=>$vars,'outputs'=>$outputs,'trace'=>$trace,'decisions'=>$decisions,'knowledge'=>$knowledgeTrace];
    }
}
