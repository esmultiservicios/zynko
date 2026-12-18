<?php
declare(strict_types=1);
require 'bin/cpanel-deploy.php';

[$script,$home,$sha,$mode]=$argv;
if(!preg_match('/^zynko-panel-[\w-]+$/D',basename($home))||
   realpath(dirname($home))!==realpath(sys_get_temp_dir())||is_link($home))exit(4);
$source=releaseTarget($home,'stage');
$dir=releaseTarget($home,'credentials/zynko/releases');
$live=releaseTarget($home,'live');
putenv('ZYNKO_ENV_FILE='.$home.'/missing.env');
$policy=['drain_seconds'=>130,'allow_additive'=>false];
if($mode==='policy')$policy['cpanel_additive']=true;
$deployment=new ZynkoCpanelDeployment($source,$live,$home,['APP_URL'=>'https://release.invalid',
    'APP_KEY'=>str_repeat('a',64),'DB_DATABASE'=>'synthetic'],$policy);

function rejectPolicy(callable $test):void
{
    try{$test();}catch(DomainException){return;}
    throw new LogicException('Unexpected grant');
}

if($mode==='setup'){
    $key=bin2hex(random_bytes(32));
    releaseWrite($dir.'/executor.key',$key);
    $entry=releaseRead($source.'/public/index.php');
    releaseWrite($live.'/public/index.php',$entry);
    releaseWrite($dir.'/active.json',json_encode(['sha'=>$sha,'to'=>ZynkoDeploymentHealth::version($live),
        'entry'=>hash('sha256',$entry)]));
    $order=ReleaseOrder::capture($dir,$source,$policy,$sha);
    $queue=new ReleaseMailbox($dir,'synthetic');
    $id=bin2hex(random_bytes(16));
    $file=$dir.'/receipt-'.$id.'.json';
    $legacy=['result',['deploy',$sha,$id,time()],0,null];
    $mac=hash_hmac('sha256',json_encode(['synthetic',$legacy]),$key);
    releaseWrite($file,json_encode([$legacy,$mac]));
    if($queue->receipt($id)!==$legacy)exit(7);
    $legacy[1][]=$order['binding'];
    releaseWrite($file,json_encode([$legacy,$mac]));
    rejectPolicy(fn()=>$queue->receipt($id));
    releaseRemove($file);
    echo "OK historical receipt accepted, unsigned binding rejected\n";
    rejectPolicy(fn()=>ReleaseOrder::match($order,null));
    rejectPolicy(fn()=>ReleaseOrder::capture($dir,$source,['signed_orders'=>true]+$policy,$sha));
    $db=new class extends PDO {
        public function __construct(){}
        public function prepare(string $query,array $options=[]):PDOStatement|false
        {
            return new class extends PDOStatement {
                public function execute(?array $params=null):bool{return true;}
                public function fetchColumn(int $column=0):mixed{return 1024;}
            };
        }
    };
    $steps=[['id'=>'qa_column','table'=>'qa_table']];
    $order['steps']=['qa_column'];
    $limits=['additive_tables'=>['qa_table'],'additive_max_bytes'=>2048];
    $allowed=['cpanel_additive'=>true]+$limits;
    ReleaseOrder::approveSteps($db,[],$policy,null);
    ReleaseOrder::approveSteps($db,$steps,$allowed,$order);
    rejectPolicy(fn()=>ReleaseOrder::approveSteps($db,$steps,$policy,$order));
    rejectPolicy(fn()=>ReleaseOrder::approveSteps($db,$steps,['signed_additive'=>true]+$limits,$order));
    rejectPolicy(fn()=>ReleaseOrder::approveSteps($db,$steps,$allowed,['steps'=>[]]));
    rejectPolicy(fn()=>ReleaseOrder::approveSteps($db,$steps,['additive_max_bytes'=>1]+$allowed,$order));
    rejectPolicy(fn()=>ReleaseOrder::approveSteps($db,$steps,['additive_tables'=>[]]+$allowed,$order));
    echo "OK no console order required, SQL default off, ID, scope and size limits\n";
    exit;
}

$queue=new ReleaseMailbox($dir,'synthetic');
if($mode==='submit'){
    $order=ReleaseOrder::capture($dir,$source,$policy,$sha);
    exit($queue->submit($sha,$deployment->confirmedActive(...),binding:$order['binding']));
}
if($mode==='status')exit($deployment->status($queue,releaseRead($dir.'/qa-id'),$sha));
$fail=static function(){throw new LogicException('Unexpected verify or recovery');};
$result=$queue->consume(function($candidate,$id,$binding)use($deployment,$dir,$mode){
    $deployment->acceptRequest($candidate,$id,$binding);
    if($mode!=='success')throw new LogicException('Unexpected admission');
    // End at admission. The existing live state is only read, no activation.
    $deployment->confirmedActive($candidate);
    releaseWrite($dir.'/qa-id',$id);
},$fail,$fail);
if($mode==='success'?$result!==0:$result!==1)exit(5);
if($mode!=='success'){
    $receipts=glob($dir.'/receipt-*.json');
    foreach($receipts as $receipt){
        $record=$queue->receipt(substr(basename($receipt),8,32));
        if(($record[3]??null)==='Error interno del ejecutor. Consulta su registro privado.')exit(6);
    }
}
