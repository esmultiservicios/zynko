<?php
declare(strict_types=1);

require_once __DIR__.'/../Support/ZynkoSecrets.php';

final class NivoNativeContinuity
{
    private const PURPOSE='nivo-native-turn';
    public const TOOLS_PATTERN='/^[a-z][a-z0-9_.-]{0,63}$/D';

    public function __construct(private array $env,private array $scope,private array $tools,private array $principal=[]) {}

    public static function reference(string $question): ?string
    {
        return preg_match('/^(?=[a-z0-9_.\/-]*[0-9])[a-z0-9][a-z0-9_.\/-]{0,79}$/iD',trim($question))
            ?trim($question):null;
    }

    public static function isDocumentLookup(string $question): bool
    {
        return self::reference($question)!==null||preg_match(
            '/\b(?:factura|invoice|documento|document|folio)\s*(?:n(?:[úu]m(?:ero)?\.?|[.º°])?\s*|#\s*)?\d+/iu',$question)===1;
    }

    private function binding(): string
    {
        return hash('sha256',json_encode([$this->scope,$this->tools],JSON_THROW_ON_ERROR));
    }

    private function open(mixed $token): array
    {
        if($token===null)return ['revision'=>0,'topic'=>'','procedure_question'=>'','reference'=>null,'pending'=>null,'tool'=>null,'state'=>'idle'];
        $state=$this->decode($token);
        if(!hash_equals($this->binding(),(string)($state['binding']??'')))
            throw new DomainException('Contexto expirado o ajeno. Inicie un nuevo turno con su sesión actual.');
        return $state;
    }

    private function decode(mixed $token): array
    {
        if(!is_string($token)||strlen($token)>4096||!str_starts_with($token,'enc:v2:'))
            throw new DomainException('Contexto conversacional inválido.');
        $state=json_decode(ZynkoSecrets::open($token,$this->env,self::PURPOSE),true);
        if(!is_array($state)||($state['expires']??0)<=time())
            throw new DomainException('Contexto expirado o ajeno. Inicie un nuevo turno con su sesión actual.');
        return $state;
    }

    private function principalBinding(): string
    {
        return hash('sha256',json_encode($this->principal,JSON_THROW_ON_ERROR));
    }

    private function result(array $state,array $result): array
    {
        $state['revision']++;
        $state['binding']=$this->binding();
        $state['expires']=time()+1200;
        if($this->principal!==[])$state['principal']=$this->principalBinding();
        return $result+['revision'=>$state['revision'],
            'context'=>ZynkoSecrets::seal(json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$this->env,self::PURPOSE)];
    }

    public function turn(array $input,callable $knowledge,?callable $general=null): array
    {
        $mode=$input['mode']??'auto';
        if($mode==='navigate'&&$this->principal!==[]){
            $from=$this->decode($input['context']??null);
            if(!hash_equals($this->principalBinding(),(string)($from['principal']??'')))
                throw new DomainException('La navegación pertenece a otra sesión o instalación.');
            $target=$this->open($input['resume_context']??null);
            return $this->result($target,['kind'=>'navigation','status'=>'ready','pending'=>$target['pending']]);
        }
        $state=$this->open($input['context']??null);
        $question=is_string($input['question']??null)?trim($input['question']):'';
        if((!in_array($mode,['auto','procedure','operation','result','reset'],true)&&!($mode==='general'&&$general!==null))
            ||mb_strlen($question)>500||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$question))
            throw new InvalidArgumentException('Turno conversacional inválido.');
        if($mode==='reset'){
            $empty=$this->open(null);
            $empty['revision']=$state['revision'];
            return $this->result($empty,['kind'=>'closed','status'=>'reset']);
        }
        if($mode==='result'){
            if($state['state']!=='dispatch')throw new LogicException('El contexto no tiene una ejecución pendiente.');
            $outcome=$input['outcome']??null;
            if(!in_array($outcome,['ok','ambiguous','not_found','unavailable','denied'],true))
                throw new InvalidArgumentException('Resultado operativo inválido.');
            $reference=$input['reference']??null;
            if($reference!==null&&(!is_string($reference)||self::reference($reference)===null))
                throw new InvalidArgumentException('Referencia operativa inválida.');
            $state['pending']=$outcome==='ambiguous'?'reference':null;
            $state['state']=$outcome==='ambiguous'?'waiting_input':'complete';
            if($outcome==='ok'&&$reference!==null)$state['reference']=$reference;
            if(in_array($outcome,['not_found','denied','ambiguous'],true))$state['reference']=null;
            return $this->result($state,['kind'=>'operation','status'=>$state['state'],'outcome'=>$outcome,'pending'=>$state['pending']]);
        }
        if($question==='')throw new InvalidArgumentException('Indique la pregunta del turno.');
        if($general!==null&&in_array($mode,['general','auto'],true)){
            $answer=$general($question);
            if($answer!==null||$mode==='general')return $this->result($state,['kind'=>'general','status'=>'complete','answer'=>$answer??[]]);
        }
        if($mode==='procedure'){
            if(self::isDocumentLookup($question))
                return $this->result($state,['kind'=>'operation','status'=>'consumer_action_required']);
            $followUp=$state['procedure_question']!==''&&preg_match(
                '/^[¿\s]*(?:(?:y )?(?:ahora )?qu[eé] sigue|ya lo hice|ya abr[ií](?: el formulario)?|what(?: is|\x27s) next)[.!? ]*$/iu',$question);
            $result=$knowledge($followUp?$state['procedure_question']:$question,$state['topic'],$followUp);
            if(!$followUp)$state['procedure_question']=$question;
            $state['topic']=mb_substr((string)($result['topic']??''),0,120);
            $state['state']='complete';
            $state['pending']=null;
            $state['reference']=null;
            $state['tool']=null;
            return $this->result($state,['kind'=>'procedure','status'=>'complete','answer'=>$result]);
        }
        $reference=self::reference($question);
        if($mode==='auto'&&$state['pending']!=='reference'){
            return $this->result($state,['kind'=>'clarification','status'=>'waiting_input','pending'=>'intent']);
        }
        if($mode==='auto'&&$reference===null){
            return $this->result($state,['kind'=>'clarification','status'=>'waiting_input','pending'=>'reference']);
        }
        $tool=$mode==='operation'?($input['tool']??null):$state['tool'];
        if(!is_string($tool)||!in_array($tool,$this->tools,true))throw new DomainException('Herramienta no autorizada en este módulo.');
        if($mode==='operation'){
            $reference=$input['reference']??$reference;
            if($reference!==null&&(!is_string($reference)||self::reference($reference)===null))
                throw new InvalidArgumentException('Referencia operativa inválida.');
            if($reference===null&&($input['use_last_reference']??false)===true&&$state['tool']===$tool)
                $reference=$state['reference'];
        }
        $state['tool']=$tool;
        $state['topic']='';
        $state['procedure_question']='';
        $state['reference']=$reference;
        $state['pending']=null;
        $state['state']='dispatch';
        return $this->result($state,['kind'=>'operation','status'=>'dispatch','tool'=>$tool,'reference'=>$reference]);
    }
}
