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
