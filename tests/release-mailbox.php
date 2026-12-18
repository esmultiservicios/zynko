<?php
declare(strict_types=1);
require __DIR__.'/../bin/cpanel-deploy.php';
final class MailboxDeployment extends ZynkoCpanelDeployment {
    public bool $restored=false;
    public int $dbChecks=0;
    protected function candidateCommit(): string {return str_repeat('a',40);}
    protected function database(): PDO {
        ++$this->dbChecks;
        return new class extends PDO { public function __construct(){} };
    }
    protected function ws(string $action): array {
        if($action!=='start')throw new LogicException('Unexpected daemon command');
        return $this->restored?[0,'running']:[5,'supervisor-mismatch'];
    }
    protected function ready(string $version,?string $entry,bool $socket): void {
        if($entry!=='previous')throw new LogicException('Wrong restored entry');
    }
    protected function verifyStaticDelta(array $entries,string $active='new'): void {
        if($active!=='old')throw new LogicException('Wrong recovery delta');
    }
}
function deploymentFixture(string $d): MailboxDeployment {
    putenv('ZYNKO_ENV_FILE='.$d.'/missing.env');
    return new MailboxDeployment($d.'/candidate',$d,$d,['APP_URL'=>'https://release.example.invalid','APP_KEY'=>str_repeat('a',64)],
        ['drain_seconds'=>130,'allow_additive'=>false]);
}
function checkResult(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
if (isset($argv[1])) {
    $q=new ReleaseMailbox($argv[1].'/credentials/zynko/releases','test');
    try {exit($q->submit(str_repeat('a',40),deploymentFixture($argv[1])->confirmedActive(...),$argv[2]));}catch(DomainException){exit(2);}
}
$work=releasePath(dirname(__DIR__)).'/storage/tmp/mailbox-'.bin2hex(random_bytes(8));
$d=$work.'/credentials/zynko/releases';
mkdir($d,0700,true);
mkdir($work.'/candidate',0700);
mkdir($work.'/storage',0700);
try {
    $deployment=deploymentFixture($work);
    $entry="<?php\n\$releaseVersion='2.31.198';\n";
    releaseWrite($work.'/public/index.php',$entry);
    $sha=str_repeat('a',40);
    $active=static fn(string $sha)=>releaseWrite($d.'/active.json',json_encode(['sha'=>$sha,'entry'=>hash('sha256',$entry),'to'=>'2.31.198']));
    $active($sha);
    releaseWrite($d.'/executor.key',bin2hex(random_bytes(32)));
    $queue=new ReleaseMailbox($d,'test');
    $run=static function($operation='deploy')use($work,$d){
        $p=proc_open([PHP_BINARY,__FILE__,$work,$operation],[0=>['pipe','r'],1=>['file',$d.'/qa.log','a'],2=>['file',$d.'/qa.log','a']],$pipes,null,array_merge(getenv(),['PATH'=>$d]));
        fclose($pipes[0]);
        return $p;
    };
    $fail=static function(){throw new LogicException('Unexpected call');};
    foreach(['success','failure','crash','repeat','verify','mismatch'] as $test){
        if($test==='mismatch')$active(str_repeat('b',40));
        $proc=$run($test==='verify'?'verify':'deploy');
        for($i=0;$i<150 && !is_file($d.'/request.json');++$i)usleep(30000);
        if(!is_file($d.'/request.json'))throw new RuntimeException(releaseRead($d.'/qa.log'));
        $original=releaseRead($d.'/request.json');
        $id=json_decode($original,true)[0][2];
        if($test==='success')checkResult(proc_close($run())===2,'second concurrent worker refused');
        if($test==='crash'){
            rename($d.'/request.json',$d.'/claimed.json');
            releaseWrite($d.'/pending.json','{}');
        }
        $code=$queue->consume(static function($sha)use($test){
            if(in_array($test,['verify','crash'],true))throw new LogicException('Unexpected publication');
            checkResult($sha===str_repeat('a',40),'exact SHA');
            if($test==='failure')throw new DomainException(ZynkoCpanelDeployment::websocketDiagnostic(
                "CHECK tcp=open owned=1 signal=allowed probe=authenticated\nCONFLICT supervisor-mismatch reason=main-pid pid=23 main=87\nPRIVATE\n",'sin stderr'));
        },static function()use($d){releaseRemove($d.'/pending.json');},$test==='verify'?fn()=>'supervisor OK':$fail);
        $exit=proc_close($proc);
        checkResult($code===match($test){'failure'=>1,'crash'=>75,default=>0} && $exit===($test==='mismatch'?2:$code),$test.' terminal result');
        if ($test==='failure') checkResult(str_contains(releaseRead($d.'/qa.log'),'reason:main-pid pid:23 main:87')&&!str_contains(releaseRead($d.'/qa.log'),'PRIVATE'),'signed diagnostic reaches cPanel stdout');
        try {
            $result=$deployment->status($queue,$id,$test==='mismatch'?null:$sha);
            checkResult(!in_array($test,['verify','mismatch'],true)&&$result===$code,'receipt matches result');
        } catch(DomainException $e) {
            checkResult(in_array($test,['verify','mismatch'],true),'verification or stale active cannot confirm deployment');
        }
        if($test==='success'){
            try{$queue->submit($sha,static fn()=>null,'deploy',$id);throw new LogicException('Repeated order accepted');}
            catch(DomainException $e){checkResult(str_contains($e->getMessage(),'procesada'),'duplicate order refused before enqueue');}
            releaseWrite($d.'/pending.json','{}');
            try{$deployment->confirmedActive($sha);throw new LogicException('Pending accepted');}
            catch(DomainException $e){checkResult(str_contains($e->getMessage(),'rescate'),'outstanding rescue blocks success');}
            releaseRemove($d.'/pending.json');
            releaseWrite($work.'/public/index.php',$entry."// other\n");
            try{$deployment->confirmedActive($sha);throw new LogicException('Wrong entry accepted');}
            catch(DomainException $e){checkResult(str_contains($e->getMessage(),'difieren'),'drift in live PHP entry refused');}
            releaseWrite($work.'/public/index.php',$entry);
            try{$deployment->status($queue,$id,str_repeat('c',40));throw new LogicException('panel');}
            catch(DomainException $e){checkResult(str_contains($e->getMessage(),'Last Deployed'),'wrong panel SHA detected');}
            $receipt=$d.'/receipt-'.$id.'.json';
            $bytes=releaseRead($receipt);
            releaseWrite($receipt,str_replace($sha,str_repeat('d',40),$bytes));
            try{$queue->receipt($id);throw new LogicException('tamper');}
            catch(DomainException $e){checkResult(str_contains($e->getMessage(),'Firma'),'receipt tamper refused');}
            releaseWrite($receipt,$bytes);
        }
        releaseWrite($d.'/request.json',$original);
        try{$queue->consume($fail,$fail,$fail);throw new LogicException('Replay');}
        catch(DomainException $e){checkResult(str_contains($e->getMessage(),'procesada'),'nonce rejected');}
    }
    releaseWrite($d.'/request.json',str_replace(str_repeat('a',40),str_repeat('b',40),$original));
    try{$queue->consume($fail,$fail,$fail);throw new LogicException('Bad signature');}
    catch(DomainException $e){checkResult(str_contains($e->getMessage(),'Firma'),'tamper refused');}
    checkResult(!str_contains(ReleaseMailbox::diagnostic(new DomainException('Failed /home/account/credentials/.env')), '/home/'),'private path redacted');
    checkResult(!str_contains(ReleaseMailbox::diagnostic(new RuntimeException('secret value')), 'secret value'),'internal exception redacted');
    releaseWrite($d.'/job/release.json',json_encode(['phase'=>'recovered','entries'=>[]]));
    releaseWrite($d.'/pending.json',json_encode(['phase'=>'healthy','job'=>'job','locks'=>[],'entry'=>'candidate',
        'previous_entry'=>'previous','ws'=>true,'from'=>'2.31.198','to'=>'2.31.198','previous_db_version'=>null,'started'=>time()]));
    try{$deployment->execute(true,null,false);throw new LogicException('Recovery accepted');}
    catch(DomainException $e){
        $pending=json_decode(releaseRead($d.'/pending.json'),true);
        checkResult($pending['phase']==='reopened'&&$pending['retry_after']>time(),'restored code with unverified socket remains pending');
    }
    $pending['retry_after']=0;
    releaseWrite($d.'/pending.json',json_encode($pending));
    $deployment->restored=true;
    $deployment->execute(true,null,false);
    checkResult(!is_file($d.'/pending.json')&&$deployment->dbChecks===1&&$deployment->confirmedActive()===str_repeat('b',40),
        'recovery checks previous entry and delta without replaying database step or advancing active SHA');
} finally {
    if(is_dir($d.'/job')){
        foreach(glob($d.'/job/*') as $file)unlink($file);
        rmdir($d.'/job');
    }
    if(is_file($work.'/storage/deployment.orchestration.lock'))unlink($work.'/storage/deployment.orchestration.lock');
    rmdir($work.'/storage');
    foreach(glob($d.'/*') as $file)unlink($file);
    rmdir($d);
    if(is_file($work.'/public/index.php'))unlink($work.'/public/index.php');
    foreach(['/credentials/zynko','/credentials','/public','/candidate',''] as $dir)if(is_dir($work.$dir))rmdir($work.$dir);
}
