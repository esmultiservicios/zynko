<?php
declare(strict_types=1);
require 'app/Support/DeploymentHealth.php';
require 'app/Support/Language.php';
require 'app/Services/NivoEngine.php';
require 'app/Services/NivoDocumentationSources.php';

$env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
if($env['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']))exit(2);
$db=ZynkoDeploymentHealth::database($env);
$first=NivoDocumentationSources::sync($db,'db3ff951-e88a-4631-a664-0321dfa24982');
$again=NivoDocumentationSources::sync($db,'db3ff951-e88a-4631-a664-0321dfa24982');
$check=static function(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "OK $label\n";
};
$expected=count(require 'app/Views/partials/communication-doc-topics.php')*2;
$check($first['inserted']===$expected&&$again['unchanged']===$expected,'fuentes bilingües reejecutables');
$ask=static fn(string $question, int $tenant=1, bool $english=false,string $previous='',bool $allowed=true)=>NivoEngine::approvedKnowledge(
    $db,$tenant,$question,'ES MULTISERVICIOS',['min_confidence'=>'medium'],previousTopic:$previous,allowed:$allowed,english:$english);
if(in_array('--handoff-summary',$argv,true)){
    foreach([
        ['¿Cómo oculto el resumen rápido para transferencia?',false,'Resumen rápido para transferencia','¿Cómo funciona?'],
        ['How do I hide the quick handoff summary?',true,'Quick handoff summary','Tell me more'],
        ['¿Cómo abro las opciones de Cliente 360°?',false,'Opciones de Cliente 360°','¿Cómo funciona?'],
        ['How do I open Client 360° options?',true,'Client 360° options','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'fuente aprobada '.$title);
        $check(($ask($followQuestion,english:$english,previous:$answer['topic'])['sources'][0]['name']??null)===$title,'seguimiento '.$title);
        $check($ask($question,tenant:2,english:$english)['sources']===[],'fuente aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','fuente exige autorización');
    }
    exit(0);
}
if(in_array('--service-monitor',$argv,true)){
    foreach([
        ['¿Cómo diagnostico cURL 28 en la sonda API ZYNKO de Service Monitor?',false,'Sonda API ZYNKO y Service Monitor','¿Cómo funciona?'],
        ['How do I troubleshoot cURL 28 with the ZYNKO API probe and Service Monitor?',true,'ZYNKO API probe and Service Monitor','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de monitoreo '.($english?'EN':'ES'));
        $next=$ask($followQuestion,english:$english,previous:$answer['topic']);
        $check(($next['sources'][0]['name']??null)===$title,'seguimiento de monitoreo '.json_encode([$answer['topic'],$next['status'],$next['sources'][0]['name']??null],JSON_UNESCAPED_UNICODE));
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía exige autorización');
    }
    exit(0);
}
if(in_array('--premium-layout',$argv,true)){
    foreach([
        ['¿Cómo valido WhatsApp Coexistencia y reviso el error de Meta y Graph?',false,'Validar WhatsApp Coexistencia','¿Cómo funciona?'],
        ['How do I verify WhatsApp Coexistence and review the Meta Graph error?',true,'Verify WhatsApp Coexistence','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de diagnóstico '.($english?'EN':'ES'));
        $check(($ask($followQuestion,english:$english,previous:$answer['topic'])['sources'][0]['name']??null)===$title,'seguimiento de diagnóstico');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía exige autorización');
    }
    exit(0);
}
if(in_array('--inbox-views',$argv,true)){
    foreach([
        ['¿Cómo expandir, restaurar y cerrar ventanas?',false,'Expandir, restaurar y cerrar ventanas','¿Cómo funciona?'],
        ['How do I expand, restore and close windows?',true,'Expand, restore and close windows','Tell me more'],
        ['¿Cómo creo bandejas personalizadas y configuro sus clasificaciones?',false,'Clasificaciones y bandejas personalizadas','¿Cómo funciona?'],
        ['How do I create custom views and configure Inbox classifications?',true,'Inbox classifications and custom views','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de clasificaciones '.($english?'EN':'ES'));
        $check(($ask($followQuestion,english:$english,previous:$answer['topic'])['sources'][0]['name']??null)===$title,'seguimiento de clasificaciones');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía exige autorización');
    }
    exit(0);
}
if(in_array('--premium-finish',$argv,true)){
    foreach([
        ['¿Cómo uso las vistas Detalle y Miniaturas?',false,'Vistas Detalle y Miniaturas','¿Cómo funciona?'],
        ['How do I use Detail and Thumbnail views?',true,'Detail and Thumbnail views','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de vistas de registros '.($english?'EN':'ES'));
        $check(($ask($followQuestion,english:$english,previous:$answer['topic'])['sources'][0]['name']??null)===$title,'seguimiento de vistas de registros');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía exige autorización');
    }
    exit(0);
}
if(in_array('--inline-composer',$argv,true)){
    foreach([
        ['¿Cómo recupero adjuntos PDF y notas de voz al recargar el editor omnicanal?',false,'Editor omnicanal, archivos y notas de voz','¿Cómo funciona?'],
        ['How can I recover PDF files and voice notes after reloading the omnichannel composer?',true,'Omnichannel composer, files and voice notes','Tell me more'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía del editor '.($english?'EN':'ES'));
        $follow=$ask($followQuestion,english:$english,previous:$answer['topic']);
        $check(($follow['sources'][0]['name']??null)===$title,'seguimiento de la guía del editor');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía del editor aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía del editor exige autorización');
    }
    exit(0);
}
if(in_array('--two-factor',$argv,true)){
    foreach([
        ['¿Cómo configuro la verificación en dos pasos y el método preferido de mi cuenta?',false,'Verificación en dos pasos y WhatsApp','¿Cómo funciona?'],
        ['How do I configure two-step verification and the preferred method for my account?',true,'Two-step verification and WhatsApp','How does it work?'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de 2FA '.($english?'EN':'ES'));
        $follow=$ask($followQuestion,english:$english,previous:$answer['topic']);
        $check(($follow['sources'][0]['name']??null)===$title,'seguimiento de la guía de 2FA');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía de 2FA aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía de 2FA exige autorización');
    }
    exit(0);
}
if(in_array('--clients',$argv,true)){
    foreach([
        ['¿Dónde registro clientes y oportunidades en Cliente 360°?',false,'Clientes, oportunidades y seguimientos','¿Cómo funciona?'],
        ['Where do I create opportunities and schedule follow-ups in Client 360°?',true,'Clients, opportunities and follow-ups','How does it work?'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de Clientes '.($english?'EN':'ES'));
        $follow=$ask($followQuestion,english:$english,previous:$answer['topic']);
        $check(($follow['sources'][0]['name']??null)===$title,'seguimiento de la guía de Clientes');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía de Clientes aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía de Clientes exige autorización');
    }
    exit(0);
}
if(in_array('--webchat',$argv,true)){
    foreach([
        ['¿Dónde autorizo el dominio y las fuentes de conocimiento público de NIVO Web Chat?',false,'NIVO Web Chat: sitios y conocimiento público','¿Cómo funciona?'],
        ['Where do I authorize domains and public knowledge for NIVO Web Chat?',true,'NIVO Web Chat: sites and public knowledge','How does it work?'],
    ] as [$question,$english,$title,$followQuestion]){
        $answer=$ask($question,english:$english);
        $check(($answer['sources'][0]['name']??null)===$title,'guía de Web Chat '.($english?'EN':'ES'));
        $follow=$ask($followQuestion,english:$english,previous:$answer['topic']);
        $check(($follow['sources'][0]['name']??null)===$title,'seguimiento de la guía');
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía aislada por empresa');
        $check($ask($question,english:$english,allowed:false)['status']==='forbidden','guía protegida al quitar el permiso');
    }
    exit(0);
}
if(in_array('--universal',$argv,true)){
    foreach([
        ['¿Dónde autorizo las herramientas de lectura de NIVO privado por instalación?',false,'NIVO privado: aplicaciones y herramientas'],
        ['Where do I authorize Private NIVO read tools per installation?',true,'Private NIVO: applications and tools'],
    ] as [$question,$english,$title]){
        $answer=$ask($question,english:$english);
        $check($answer['status']==='answered'&&($answer['sources'][0]['name']??null)===$title,'guía de NIVO privado '.($english?'EN':'ES'));
        $check($ask($question,tenant:2,english:$english)['sources']===[],'guía limitada a la empresa autorizada');
    }
    exit(0);
}
if(in_array('--continuity',$argv,true)){
    foreach([
        ['¿Qué hago si NIVO solicita un folio completo después de encontrar varias coincidencias?',false,'Continuidad de NIVO IA'],
        ['What do I do if NIVO asks for a full reference after finding multiple matches?',true,'NIVO AI conversation continuity'],
    ] as [$question,$english,$title]){
        $answer=$ask($question,english:$english);
        $check($answer['status']==='answered'&&($answer['sources'][0]['name']??null)===$title,'guía aprobada de continuidad '.($english?'EN':'ES'));
        $check($ask($question,tenant:2,english:$english)['sources']===[],'continuidad limitada a la empresa autorizada');
    }
    exit(0);
}
$es=$ask('¿Dónde configuro las identidades para Email API?');
$check($es['status']==='answered'&&str_contains($es['reply'],'Comunicaciones')&&$es['provider']==='not_called','guía española responde desde el motor local');
$en=$ask('Where are the sender identities for Email API?',english:true);
$check($en['status']==='answered'&&str_contains($en['reply'],'Communications')&&$en['provider']==='not_called','English approved guide');
$follow=$ask('¿Cómo funciona?',previous:$es['topic']);
$check($follow['status']==='answered'&&$follow['topic']===$es['topic']&&$follow['sources'][0]['name']===$es['sources'][0]['name'],'seguimiento conserva el tema de identidades');
$check($ask('¿Dónde configuro las identidades para Email API?',tenant:2)['sources']===[],'la empresa ajena no hereda las fuentes');
$check($ask('¿Dónde configuro las identidades para Email API?',allowed:false)['status']==='forbidden','motor sin autorización no recupera guías');
$db->exec("UPDATE knowledge_sources SET approval_status='pending' WHERE tenant_id=1 AND source_ref='zynko:approved-guide:es:email-identidades'");
$again=NivoDocumentationSources::sync($db,'db3ff951-e88a-4631-a664-0321dfa24982');
$check($again['unchanged']===$expected&&(int)$db->query("SELECT COUNT(*) FROM knowledge_sources WHERE tenant_id=1 AND source_ref='zynko:approved-guide:es:email-identidades' AND approval_status='pending'")->fetchColumn()===1,'reemisión conserva decisión editorial');
