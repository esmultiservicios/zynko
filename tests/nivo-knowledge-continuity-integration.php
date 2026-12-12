<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Support/Language.php';
require_once __DIR__.'/../app/Services/NivoFlowCatalog.php';
require_once __DIR__.'/../app/Services/NivoFlowPresets.php';

$dsn=getenv('ZYNKO_TEST_DSN');
if(!$dsn){
    echo "SKIP Define ZYNKO_TEST_DSN para una base aislada.\n";
    exit;
}
$db=new PDO($dsn,getenv('ZYNKO_TEST_DB_USER')?:'root',getenv('ZYNKO_TEST_DB_PASS')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
]);
if(!str_ends_with((string)$db->query('SELECT DATABASE()')->fetchColumn(),'_lab'))throw new RuntimeException('Se requiere una base aislada.');
$_SESSION['lang']='es';
$check=static function(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "OK $label\n";
};

$db->beginTransaction();
try{
    $db->exec("INSERT INTO tenants(uuid,name,slug,status) VALUES(UUID(),'ES MULTISERVICIOS',UUID(),'active')");
    $tenant=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO bot_profiles(tenant_id,knowledge_enabled) VALUES(?,1)')->execute([$tenant]);
    $db->prepare("INSERT INTO nivo_solutions(tenant_id,name,code,description) VALUES(?,'IZZY','izzy','Ficha de prueba sobre facturación de IZZY.')")->execute([$tenant]);
    $izzy=(int)$db->lastInsertId();
    $source=$db->prepare("INSERT INTO knowledge_sources(tenant_id,name,source_type,content,status,approval_status) VALUES(?,?,'text',?,'ready',?)");
    $source->execute([$tenant,'Manual de facturación','El trámite se realiza en el portal. Para consultas contacte a NIVO.','approved']);
    $source->execute([$tenant,'NIVO','NIVO es la fuente pendiente de revisión.','pending']);
    $catalog=new NivoFlowCatalog($db,$tenant);
    $presets=NivoFlowPresets::all('es',true);

    foreach(['general','es-services'] as $preset){
        $graph=NivoFlowGraph::validate($presets[$preset]['graph'],true);
        $run=static fn(?array $turn,string $input)=>$catalog->simulateTurn($graph,'webchat',$input,$turn['node']??null,$turn['variables']??[]);
        $turn=$run(null,'Hola');
        $check($turn['node']==='main'&&count($turn['outputs'][0]['options'])>2,"$preset muestra el menú inicial");
        $turn=$run($turn,$turn['outputs'][0]['options'][0]['value']);
        $turn=$run($turn,'IZZY');
        $check($turn['variables']['knowledge_topic']==='IZZY'&&$turn['knowledge'][0]['status']==='answered',"$preset consulta la ficha activa de IZZY");
        $follow=$run($turn,'¿Qué funcionalidades tiene?');
        $check($follow['variables']['knowledge_topic']==='IZZY'&&$follow['knowledge'][0]['sources'][0]['name']==='IZZY',"$preset conserva el producto en una pregunta de seguimiento");
        $specific=$run($turn,'¿Cómo funciona el reconocimiento biométrico en IZZY?');
        $check($specific['knowledge'][0]['sources']===[],"$preset no usa una ficha genérica para una función desconocida");
        $turn=$run($turn,'¿Qué es ES MULTISERVICIOS?');
        $check($turn['variables']['knowledge_topic']==='ES MULTISERVICIOS'&&$turn['knowledge'][0]['sources'][0]['type']==='company',"$preset cambia al tema explícito de la empresa");
        $turn=$run($turn,'¿Qué es NIVO?');
        $check($turn['variables']['knowledge_topic']==='NIVO'&&$turn['knowledge'][0]['sources']===[]
            &&str_contains($turn['outputs'][0]['text'],'No encontré información autorizada')&&$turn['state']==='waiting',
            "$preset comunica la falta de una fuente aprobada sobre NIVO y mantiene la sesión");
        $check($run($turn,'¿Cómo funciona?')['knowledge'][0]['sources']===[],"$preset el seguimiento sin fuente no vuelve a IZZY");
        $check($run($turn,'finish')['state']==='completed',"$preset conserva el destino del botón Finalizar");
    }

    $source->execute([$tenant,'Ficha de NIVO','NIVO es el tema de esta ficha aprobada de prueba.','approved']);
    $result=NivoEngine::approvedKnowledge($db,$tenant,'¿Qué es NIVO?','ES MULTISERVICIOS',[],null,'IZZY');
    $check($result['status']==='answered'&&$result['sources'][0]['name']==='Ficha de NIVO'&&$result['provider']==='not_called',
        'La definición usa una fuente pertinente y aprobada del mismo tenant');
    $graph=NivoFlowGraph::validate($presets['general']['graph'],true);
    $run=static fn(?array $turn,string $input)=>$catalog->simulateTurn($graph,'webchat',$input,$turn['node']??null,$turn['variables']??[]);
    $start=$run(null,'Hola');
    $productPrompt=$run($start,$start['outputs'][0]['options'][0]['value']);
    $definition=$run($productPrompt,'¿Qué es IZZY?');
    $check($definition['knowledge'][0]['topic']==='IZZY', 'la opción de productos del menú principal lleva la pregunta a conocimiento');
    $noGuide=$run($definition,'¿Y cómo funciona?');
    $check($noGuide['knowledge'][0]['query']==='¿Y cómo funciona?'&&$noGuide['knowledge'][0]['topic']==='IZZY'
        &&$noGuide['knowledge'][0]['sources']===[]&&str_contains($noGuide['outputs'][0]['text'],'función'), 'sin guía operativa pide una función concreta y conserva IZZY');
    $source->execute([$tenant,'Funcionamiento de IZZY QA','IZZY funciona con un catálogo de prueba y una pantalla de facturación ficticia.','approved']);
    $db->prepare('UPDATE knowledge_sources SET solution_id=? WHERE id=? AND tenant_id=?')->execute([$izzy,(int)$db->lastInsertId(),$tenant]);
    $source->execute([$tenant,'Ficha ZYNKO QA','ZYNKO es el producto ficticio de atención omnicanal de esta prueba.','approved']);
    foreach([[$definition,'¿Y cómo funciona?'],[$run($definition,'question'),'¿Y cómo funciona?'],[$definition,'¿Cómo funciona IZZY?']] as [$turn,$query]){
        $answer=$run($turn,$query);
        $check($answer['knowledge'][0]['query']===$query&&($answer['knowledge'][0]['sources'][0]['name']??'')==='Funcionamiento de IZZY QA',
            'la consulta efectiva recupera la guía operativa de IZZY con o sin el botón');
    }
    $changed=$run($answer,'¿Qué es ZYNKO?');
    $check($changed['knowledge'][0]['topic']==='ZYNKO'&&$changed['knowledge'][0]['sources'][0]['name']==='Ficha ZYNKO QA',
        'una pregunta explícita cambia a la fuente de ZYNKO');
}finally{
    $db->rollBack();
}
