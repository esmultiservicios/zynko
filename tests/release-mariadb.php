<?php
declare(strict_types=1);
require 'bin/cpanel-deploy.php';
use ZynkoDeploymentMigrations as M;
$envFile=zynkoEnvFile(getcwd());
$work=dirname($envFile);
$env=parse_ini_file($envFile,false,INI_SCANNER_RAW);
if(!preg_match('/^zynko_lab_[0-9a-f]{12}$/D',$env['DB_DATABASE'])||$env['DB_HOST']!=='127.0.0.1'||!str_starts_with(basename($work),'zynko-mdb-'))exit(2);
$db=ZynkoDeploymentHealth::database($env);
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($work.'/data'))exit(2);
function ensureQa(bool $ok,string $label): void{
    if(!$ok)throw new RuntimeException($label);
    echo "OK $label\n";
}
function refuseQa(callable $test,string $label): void{
    try{$test();}catch(DomainException){ensureQa(true,$label);return;}
    throw new RuntimeException($label);
}
$old=$work.'/previous';
$backup=new class extends ZynkoCpanelDeployment{
    public function __construct(){}
    public function verify(string $dir):void{$this->verifyBackup($dir);}
};
$sums=[];
foreach(['database-before.sql','persistent-before.tar','env-before','release-before.json'] as $file){
    file_put_contents($work.'/'.$file,'QA');
    $sums[]=hash('sha256','QA').'  '.$file;
}
file_put_contents($work.'/backup.sha256',implode("\n",$sums)."\n");
$backup->verify($work);
file_put_contents($work.'/database-before.sql','changed');
refuseQa(fn()=>$backup->verify($work),'backup corruption');
$from='2.31.198';
ensureQa(M::plan($db,getcwd(),$old,$from,false)===[],'zero pending');
M::apply(new class extends PDO{public function __construct(){}},[]);
$src=$work.'/candidate';
mkdir($src.'/database',0700,true);
mkdir($src.'/public');
copy('public/index.php',$src.'/public/index.php');
$manifest=json_decode(file_get_contents('database/deployment-migrations.json'),true);
$column=['id'=>'qa_column','operation'=>'nullable_column','table'=>'tenants','name'=>'qa_field','column_type'=>'int unsigned'];
$index=['id'=>'qa_index','operation'=>'non_unique_index','table'=>'tenants','name'=>'qa_idx','columns'=>['qa_field'],'depends'=>['qa_column']];
foreach([$column,$index] as $entry){
    $step=M::definition($entry);
    $manifest['steps'][]=$entry+['version'=>ZynkoDeploymentHealth::version($src),'digest'=>$step['digest']];
}
$build=static function(array $m)use($src){
    $sql=M::normalized(file_get_contents('database/upgrade-omnichannel.sql'));
    $schema=M::normalized(file_get_contents('database/schema.sql'));
    foreach($m['steps'] as $entry){
        $sql.=M::definition($entry)['sql'];
        $schema.=M::definition($entry)['ddl'].";\n";
    }
    $m['schema_sha256']=M::schemaHash($schema);
    $m['upgrade_sha256']=hash('sha256',$sql);
    file_put_contents($src.'/database/schema.sql',$schema);
    file_put_contents($src.'/database/upgrade-omnichannel.sql',$sql);
    file_put_contents($src.'/database/deployment-migrations.json',json_encode($m));
};
$plan=fn(bool $allow=true)=>M::plan($db,$src,$old,$from,$allow);
refuseQa(fn()=>M::definition(['operation'=>'drop_column']+$column),'destructive rejected');
$bad=$manifest;
$bad['steps']=array_reverse($bad['steps']);
$build($bad);
refuseQa($plan,'dependency order');
$build($manifest);
refuseQa(fn()=>$plan(false),'disabled policy');
$steps=$plan();
ensureQa(count($steps)===2,'pending column then index');
M::checkAppendOnly($src,getcwd());
file_put_contents($src.'/database/schema.sql',"DROP TABLE tenants;\n",FILE_APPEND);
refuseQa(fn()=>M::checkAppendOnly($src,getcwd()),'unrelated schema change');
$build($manifest);
M::checkAppendOnly(getcwd(),getcwd());
$approval=['steps'=>array_column($steps,'id')];
$policy=['cpanel_additive'=>true,'additive_tables'=>['tenants'],'additive_max_bytes'=>10485760];
ReleaseOrder::approveSteps($db,$steps,$policy,$approval);
refuseQa(fn()=>ReleaseOrder::approveSteps($db,$steps,$policy,null),'no grant');
refuseQa(fn()=>ReleaseOrder::approveSteps($db,$steps,['additive_max_bytes'=>1]+$policy,$approval),'size budget');
refuseQa(fn()=>ReleaseOrder::approveSteps($db,$steps,['additive_tables'=>[]]+$policy,$approval),'table scope');
refuseQa(fn()=>ReleaseOrder::approveSteps($db,$steps,$policy,['steps'=>['qa_column']]),'incomplete grant');
$bad=$manifest;
$bad['manual_inbox_views_sha256']=str_repeat('0',64);
$build($bad);
refuseQa(fn()=>M::checkAppendOnly($src,getcwd()),'manual block change');
$build($manifest);
$stale=$steps;
$stale[0]['ddl']='SELECT 1';
refuseQa(fn()=>M::apply($db,$stale),'altered DDL');
$peer=ZynkoDeploymentHealth::database($env);
$lock='zynko.migrate.'.substr(hash('sha256',$env['DB_DATABASE']),0,40);
$peer->query("SELECT GET_LOCK('$lock',0)");
refuseQa(fn()=>M::apply($db,$steps),'concurrent execution');
$peer=null;
$db->exec($steps[0]['ddl']); // crash after implicit commit and before registration
$retry=$plan();
ensureQa($retry[0]['reconcile']&&!$retry[1]['reconcile'],'partial DDL recognized');
$events=[];
M::apply($db,$retry,static function($s,$state)use(&$events){$events[]=$state;});
ensureQa($events===['reconcile','verified','executing','verified'],'only missing DDL executed');
M::apply($db,$steps,static function(){throw new RuntimeException('duplicate');});
ensureQa($plan(false)===[]&&M::plan($db,$src,$src,ZynkoDeploymentHealth::version($src),false)===[],'applied + repeat');
$db->exec("UPDATE system_settings SET setting_value='invalid' WHERE setting_key='deploy.migration.qa_index'");
refuseQa($plan,'journal divergence');
$db->exec("UPDATE system_settings SET setting_value='".$steps[1]['digest']."' WHERE setting_key='deploy.migration.qa_index'");
$db->exec("ALTER TABLE tenants DROP INDEX qa_idx");
refuseQa($plan,'missing registered index');

require_once 'app/Support/Language.php';
require_once 'app/Services/NivoEngine.php';
require_once 'app/Services/NivoDocumentationSources.php';
$uuid=$db->query('SELECT uuid FROM tenants')->fetchColumn();
NivoDocumentationSources::sync($db,$uuid);
foreach([['Versión y disponibilidad del servicio','¿Cómo funciona?',false],['Service version and availability','Tell me more',true]] as [$question,$follow,$en]){
    $ask=fn($q,$previous='',$tenant=1,$allowed=true)=>NivoEngine::approvedKnowledge($db,$tenant,$q,'QA',['min_confidence'=>'medium'],previousTopic:$previous,allowed:$allowed,english:$en);
    $a=$ask($question);
    ensureQa(($a['sources'][0]['name']??null)===$question&&($ask($follow,$a['topic'])['sources'][0]['name']??null)===$question,'NIVO '.$question);
    ensureQa($ask($question,tenant:2)['sources']===[]&&$ask($question,allowed:false)['status']==='forbidden','NIVO tenant and access');
}
