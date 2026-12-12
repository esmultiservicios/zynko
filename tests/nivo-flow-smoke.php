<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Services/NivoFlowGraph.php';

function checkFlow(bool $condition,string $message): void
{
    if(!$condition)throw new RuntimeException($message);
    echo "OK $message\n";
}

$graph=NivoFlowGraph::validate(['nodes'=>[
    ['type'=>'start','id'=>'start','next'=>'ask'],
    ['type'=>'ask','id'=>'ask','text'=>'Hola {{contact}}. ¿Qué necesitas?','variable'=>'intent','next'=>'condition'],
    ['type'=>'condition','id'=>'condition','variable'=>'intent','operator'=>'contains','value'=>'agente','yes'=>'schedule','no'=>'knowledge'],
    ['type'=>'schedule','id'=>'schedule','days'=>'5','timezone'=>'America/Tegucigalpa','from'=>'22:00','to'=>'06:00','yes'=>'handoff','no'=>'closed'],
    ['type'=>'handoff','id'=>'handoff','text'=>'Te transfiero.'],
    ['type'=>'end','id'=>'closed','text'=>'Fuera del horario.'],
    ['type'=>'knowledge','id'=>'knowledge','yes'=>'end','no'=>'handoff'],
    ['type'=>'end','id'=>'end'],
]],true);
$context=['message'=>'Hola','contact'=>'Visitante','company'=>'NIVO','channel'=>'webchat','now'=>new DateTimeImmutable('2026-12-05T06:00:00Z')];
$knowledge=static fn($query)=>str_contains($query,'catálogo')?'Respuesta aprobada':'';
$integration=static fn()=>['state'=>'failed','value'=>''];
$first=NivoFlowGraph::turn($graph,null,[],$context,$knowledge,$integration);
checkFlow($first['state']==='waiting'&&$first['node']==='ask'&&$first['outputs'][0]['text']==='Hola Visitante. ¿Qué necesitas?','pregunta y persistencia del punto de espera');
$second=NivoFlowGraph::turn($graph,$first['node'],$first['variables'],array_replace($context,['message'=>'Un agente']),$knowledge,$integration);
checkFlow($second['state']==='handoff'&&$second['variables']===['intent'=>'Un agente'],'condición y atención humana en un turno nocturno');
$answer=NivoFlowGraph::turn($graph,'ask',[],array_replace($context,['message'=>'catálogo']),$knowledge,$integration);
checkFlow($answer['state']==='completed'&&$answer['outputs'][0]['text']==='Respuesta aprobada','rama de conocimiento y fin explícito');
foreach(['connection','loop'] as $failure){
    $invalid=$graph;
    $invalid['nodes'][0]['next']=$failure==='connection'?'missing':'start';
    try{
        NivoFlowGraph::validate($invalid,true);
        throw new RuntimeException('Se aceptó un flujo inválido');
    }catch(DomainException $error){
        checkFlow(in_array($error->getMessage(),['connection','loop','unreachable'],true),'rechazo de conexión inválida o ciclo inmediato');
    }
}

$integrated=NivoFlowGraph::validate(['nodes'=>[
    ['type'=>'start','id'=>'start','next'=>'api'],
    ['type'=>'integration','id'=>'api','reference'=>'50','text'=>'{{message}}','variable'=>'answer','value'=>'Consulta en curso.','yes'=>'end','no'=>'handoff'],
    ['type'=>'end','id'=>'end','text'=>'Resultado: {{answer}}'],
    ['type'=>'handoff','id'=>'handoff'],
]],true);
$job=static fn($node,$vars,$resume)=>$resume?['state'=>'completed','value'=>'Confirmado']:['state'=>'pending','value'=>''];
$requested=NivoFlowGraph::turn($integrated,null,[],$context,$knowledge,$job);
checkFlow($requested['node']==='api'&&$requested['outputs'][0]['text']==='Consulta en curso.','espera de integración con aviso al visitante');
$result=NivoFlowGraph::turn($integrated,'api',[],$context,$knowledge,$job);
checkFlow($result['state']==='completed'&&$result['outputs'][0]['text']==='Resultado: Confirmado','respuesta de integración vinculada a una variable');
$simulated=NivoFlowGraph::turn($integrated,null,[],$context,$knowledge,$integration);
checkFlow($simulated['state']==='handoff','salida de fallo de integración sin conexión durante simulación');

$menuGraph=NivoFlowGraph::validate(['nodes'=>[
    ['type'=>'start','id'=>'start','next'=>'menu'],
    ['type'=>'menu','id'=>'menu','text'=>'Elige un producto','options'=>"Producto A\nProducto B",'variable'=>'product','next'=>'knowledge'],
    ['type'=>'knowledge','id'=>'knowledge','scope'=>'product','result'=>'answer','yes'=>'condition','no'=>'condition'],
    ['type'=>'condition','id'=>'condition','variable'=>'answer','operator'=>'empty','yes'=>'handoff','no'=>'end'],
    ['type'=>'handoff','id'=>'handoff'],
    ['type'=>'end','id'=>'end','text'=>'{{answer}}'],
]],true);
$pending=NivoFlowGraph::turn($menuGraph,null,[],$context,$knowledge,$integration);
checkFlow($pending['node']==='menu'&&str_contains($pending['outputs'][0]['text'],'2. Producto B'),'menú numerado compatible con mensajes de texto');
$invalid=NivoFlowGraph::turn($menuGraph,'menu',[],array_replace($context,['message'=>'5']),$knowledge,$integration);
checkFlow($invalid['state']==='waiting'&&$invalid['variables']===[],'una opción inválida conserva la etapa y las variables');
$scoped=static fn($query,$instructions,$solution)=>$solution==='Producto B'?'Respuesta del producto elegido':'';
$valid=NivoFlowGraph::turn($menuGraph,'menu',[],array_replace($context,['message'=>'producto b']),$scoped,$integration);
checkFlow($valid['variables']['product']==='Producto B'&&$valid['outputs']===[['text'=>'Respuesta del producto elegido']],'consulta por producto, variable de resultado y condición');

$branchGraph=$menuGraph;
$branchGraph['nodes']=[
    ['type'=>'start','id'=>'start','next'=>'menu'],
    ['type'=>'menu','id'=>'menu','text'=>'Selecciona producto','variable'=>'product','options'=>[
        ['label'=>'Producto A','value'=>'a','next'=>'end'],
        ['label'=>'Producto B','value'=>'b','next'=>'handoff'],
    ]],
    ['type'=>'end','id'=>'end','text'=>'Rama {{product}}'],
    ['type'=>'handoff','id'=>'handoff','text'=>'Transfiero {{product}}'],
];
$branchGraph=NivoFlowGraph::validate($branchGraph,true);
$firstBranch=NivoFlowGraph::turn($branchGraph,'menu',[],array_replace($context,['message'=>'1']),$knowledge,$integration);
$secondBranch=NivoFlowGraph::turn($branchGraph,'menu',[],array_replace($context,['message'=>'producto b']),$knowledge,$integration);
checkFlow($firstBranch['state']==='completed'&&$firstBranch['outputs']===[['text'=>'Rama a']],'selección por número ejecuta el destino y guarda el valor interno');
checkFlow($secondBranch['state']==='handoff'&&$secondBranch['variables']['product']==='b','selección por texto ejecuta la otra salida');
$reordered=$branchGraph;
$reordered['nodes'][1]['options']=array_reverse($reordered['nodes'][1]['options']);
checkFlow(NivoFlowGraph::turn($reordered,'menu',[],array_replace($context,['message'=>'1']),$knowledge,$integration)['state']==='handoff','el orden cambia los números y conserva cada conexión');
$badGraph=$branchGraph;
$badGraph['nodes'][1]['options'][1]['value']='Producto A';
try{NivoFlowGraph::validate($badGraph,true);throw new RuntimeException('Selección ambigua aceptada');}
catch(DomainException $error){checkFlow($error->getMessage()==='menu','rechazo de valor interno ambiguo');}
$badGraph=$branchGraph;
$badGraph['nodes'][1]['options'][1]['next']='missing';
try{NivoFlowGraph::validate($badGraph,true);throw new RuntimeException('Destino inválido aceptado');}
catch(DomainException $error){checkFlow($error->getMessage()==='connection','rechazo de destino ausente en una opción');}
$legacyGraph=['instructions'=>'','nodes'=>[
    ['type'=>'start','id'=>'start','text'=>'','next'=>'menu'],
    ['type'=>'menu','id'=>'menu','text'=>'Producto','options'=>"Uno\nDos",'variable'=>'product','next'=>'end'],
    ['type'=>'end','id'=>'end','text'=>'{{product}}'],
]];
checkFlow(NivoFlowGraph::turn($legacyGraph,'menu',[],array_replace($context,['message'=>'2']),$knowledge,$integration)['outputs']===[['text'=>'Dos']],'una versión publicada antigua conserva su salida común');
$chain=NivoFlowGraph::validate(['nodes'=>[
    ['type'=>'start','id'=>'start','next'=>'variable'],
    ['type'=>'variable','id'=>'variable','variable'=>'code','value'=>'SKU-{{message}}','next'=>'condition'],
    ['type'=>'condition','id'=>'condition','variable'=>'code','operator'=>'equals','value'=>'SKU-hola','yes'=>'message','no'=>'end'],
    ['type'=>'message','id'=>'message','text'=>'{{code}}','next'=>'template'],
    ['type'=>'template','id'=>'template','reference'=>'123','text'=>'{{contact}}','next'=>'end'],
    ['type'=>'end','id'=>'end'],
]],true);
$turn=NivoFlowGraph::turn($chain,null,[],array_replace($context,['message'=>'hola']),$knowledge,$integration);
checkFlow($turn['outputs']===[['text'=>'SKU-hola'],['template'=>'123','values'=>[$context['contact']]]],'variable, mensaje y plantilla expanden sus propiedades en secuencia');

require_once dirname(__DIR__).'/app/Services/NivoFlowPresets.php';
$presets=NivoFlowPresets::all('es',true);
$english=NivoFlowPresets::all('en',false);
checkFlow(count($presets)===9&&count($english)===8&&!isset($english['es-services']),'galería ES/EN y plantilla de empresa');
foreach($presets as $key=>$preset){
    $normalized=NivoFlowGraph::validate($preset['graph'],true);
    checkFlow(count($normalized['nodes'])===count($preset['graph']['nodes']),'conexiones válidas en '.$key);
}
$schedule=NivoFlowGraph::validate($presets['outside']['graph'],true);
$hours=['enabled'=>true,'days'=>[1,2,3,4,5,6],'start'=>'08:00','end'=>'17:00','saturday_start'=>'09:00','saturday_end'=>'12:00','special_dates'=>[
    ['date'=>'2026-12-07','type'=>'closed'],
    ['date'=>'2026-12-08','type'=>'open','start'=>'12:00','end'=>'13:00'],
]];
foreach([
    ['2026-12-05T16:00:00Z','handoff'],
    ['2026-12-05T20:00:00Z','waiting'],
    ['2026-12-07T16:00:00Z','waiting'],
    ['2026-12-08T18:00:00Z','handoff'],
] as [$stamp,$expected]){
    $when=NivoFlowGraph::companyTime(new DateTimeImmutable($stamp),'America/Tegucigalpa');
    $outcome=NivoFlowGraph::turn($schedule,null,[],array_replace($context,['now'=>$when,'company_hours'=>$hours,'human_requested'=>true,'has_agent'=>static fn()=>true]),$knowledge,$integration);
    checkFlow($outcome['state']===$expected,'horario local y excepciones en '.$stamp);
}
$noAgent=NivoFlowGraph::turn($schedule,null,[],array_replace($context,[
    'now'=>new DateTimeImmutable('2026-12-05 10:00:00',new DateTimeZone('America/Tegucigalpa')),
    'company_hours'=>$hours,'human_requested'=>true,'has_agent'=>static fn()=>false,
]),$knowledge,$integration);
checkFlow($noAgent['node']==='followup'&&$noAgent['state']==='waiting','sin agentes se ofrece alternativa y continúa la conversación');
$queue=NivoFlowGraph::turn($schedule,'followup',$noAgent['variables'],array_replace($context,['message'=>'leave_request']),$knowledge,$integration);
$queued=NivoFlowGraph::turn($schedule,$queue['node'],$queue['variables'],array_replace($context,['message'=>'Seguimiento de mi solicitud']),$knowledge,$integration);
checkFlow($queued['state']==='handoff'&&$queued['variables']['handoff_reason']==='requested_followup'&&$queued['variables']['followup_request']==='Seguimiento de mi solicitud','el visitante puede dejar una solicitud pendiente sin agentes conectados');

foreach(['es','en'] as $language){
    foreach(NivoFlowPresets::all($language,true) as $key=>$preset){
        $graph=NivoFlowGraph::validate($preset['graph'],true);
        if($key==='blank')continue;
        $answer=static fn(string $query,string $instructions,?string $product):string=>$product==='izzy'?'Fuente IZZY aprobada':($query==='approved-question'?'Fuente aprobada':'');
        $run=static fn(?array $previous,string $input)=>NivoFlowGraph::turn($graph,$previous['node']??null,$previous['variables']??[],
            array_replace($context,['message'=>$input,'simulation'=>true]),$answer,$integration);
        $turn=$run(null,'Hello');
        if($key==='general'){
            checkFlow(!empty($turn['outputs'][0]['selection_required'])&&$run($turn,'products')['node']==='main',"$language menú principal exige una opción");
            $turn=$run($turn,'1');
        }
        if($key==='es-services')$turn=$run($turn,'products');
        $turn=$run($turn,$key==='es-services'?'Quiero información de IZZY':'approved-question');
        checkFlow($turn['state']==='waiting'&&$turn['outputs'][0]['text']===($key==='es-services'?'Fuente IZZY aprobada':'Fuente aprobada'),"$language $key consulta y continúa");
        $turn=$run($turn,$key==='es-services'?'pricing':'approved-question');
        checkFlow($turn['state']==='waiting'&&$turn['outputs'][0]['text']===($key==='es-services'?'Fuente IZZY aprobada':'Fuente aprobada'),"$language $key seguimiento");
        checkFlow($run($turn,'finish')['state']==='completed',"$language $key finalización explícita");
    }
}

$direct=NivoFlowGraph::validate(NivoFlowPresets::all('es',true)['es-services']['graph'],true);
$asked='¿Qué funcionalidades tiene IZZY?';
$evidence=static fn($query,$instructions,$product,$topic)=>[
    'reply'=>'','query'=>$query,'status'=>'retrieval_error','sources'=>[],'consulted'=>0,'matches'=>0,'provider'=>'not_called',
];
$diagnostic=NivoFlowGraph::turn($direct,null,[],array_replace($context,['message'=>$asked,'simulation'=>true]),$evidence,$integration);
checkFlow($diagnostic['knowledge'][0]['query']===$asked&&$diagnostic['knowledge'][0]['status']==='retrieval_error'
    &&str_contains($diagnostic['outputs'][0]['text'],'temporalmente'),'consulta inicial y diagnóstico de fallo de recuperación');
$menuContext=array_replace($context,['message'=>$asked,'simulation'=>true]);
$scopedQuestion=NivoFlowGraph::turn($direct,'products',[],$menuContext,$evidence,$integration);
checkFlow($scopedQuestion['knowledge'][0]['query']===$asked&&$scopedQuestion['variables']['product']==='izzy',
    'el menú conserva la frase del visitante al identificar un producto');

foreach(['required','free','equivalent'] as $mode){
    $menuGraph=NivoFlowGraph::validate(['nodes'=>[
        ['type'=>'start','id'=>'start','next'=>'main'],
        ['type'=>'menu','id'=>'main','text'=>'Seleccione','variable'=>'intent','menuMode'=>$mode,'fallback'=>'free',
            'options'=>[['label'=>'Soporte técnico','value'=>'support','next'=>'support'],['label'=>'Ventas','value'=>'sales','next'=>'sales']]],
        ['type'=>'end','id'=>'support','text'=>'Ruta de soporte'],
        ['type'=>'end','id'=>'sales','text'=>'Ruta de ventas'],
        ['type'=>'end','id'=>'free','text'=>'Pregunta libre'],
    ]],true);
    $turn=static fn(string $message)=>NivoFlowGraph::turn($menuGraph,'main',[],
        array_replace($context,['message'=>$message,'simulation'=>true]),$knowledge,$integration);
    checkFlow($turn('1')['outputs'][0]['text']==='Ruta de soporte',"$mode acepta el índice de la opción");
    checkFlow(($turn('¿Cómo hago una consulta?')['outputs'][0]['text']==='Pregunta libre')===($mode==='free'),
        "$mode deriva una pregunta solo si admite texto libre");
    checkFlow(($turn('soporte tecnico')['outputs'][0]['text']==='Ruta de soporte')===($mode==='equivalent'),
        "$mode acepta una etiqueta equivalente sin acentos solo cuando se configuró");
    if($mode==='free'){
        checkFlow($turn('Muchas gracias')['state']==='waiting','un agradecimiento conserva el menú');
        $farewell=$turn('Gracias, hasta luego');
        checkFlow($farewell['state']==='completed'&&!empty($farewell['end_requested']),'una despedida explícita solicita finalizar');
    }
}
