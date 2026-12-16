<?php
declare(strict_types=1);
require __DIR__.'/../bin/cpanel-release.php';
require __DIR__.'/../bin/ReleaseMailbox.php';
function checkResult(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
if (isset($argv[1])) {
    $q=new ReleaseMailbox($argv[1],'test');
    try {exit($q->submit(str_repeat('a',40)));}catch(DomainException){exit(2);}
}
$d=str_replace('\\','/',sys_get_temp_dir()).'/zynko-qa-'.bin2hex(random_bytes(8));
mkdir($d,0700);
try {
    releaseWrite($d.'/executor.key',bin2hex(random_bytes(32)));
    $queue=new ReleaseMailbox($d,'test');
    $run=static function()use($d){
        $p=proc_open([PHP_BINARY,__FILE__,$d],[0=>['pipe','r'],1=>['file',$d.'/qa.log','a'],2=>['file',$d.'/qa.log','a']],$pipes,null,array_merge(getenv(),['PATH'=>$d]));
        fclose($pipes[0]);
        return $p;
    };
    $fail=static function(){throw new LogicException('Unexpected call');};
    foreach(['success','failure','crash','repeat'] as $test){
        $proc=$run();
        for($i=0;$i<150 && !is_file($d.'/request.json');++$i)usleep(30000);
        if(!is_file($d.'/request.json'))throw new RuntimeException(releaseRead($d.'/qa.log'));
        $original=releaseRead($d.'/request.json');
        if($test==='success')checkResult(proc_close($run())===2,'second concurrent worker refused');
        if($test==='crash'){
            rename($d.'/request.json',$d.'/claimed.json');
            releaseWrite($d.'/pending.json','{}');
        }
        $code=$queue->consume(static function($sha)use($test){
            if($test==='crash')throw new LogicException('Replayed job');
            checkResult($sha===str_repeat('a',40),'exact SHA');
            if($test==='failure')throw new DomainException('expected QA failure');
        },static function()use($d){releaseRemove($d.'/pending.json');});
        checkResult($code===match($test){'failure'=>1,'crash'=>75,default=>0} && proc_close($proc)===$code,$test.' terminal result');
        if ($test==='failure') checkResult(str_contains(releaseRead($d.'/qa.log'),'ZYNKO diagnóstico: expected QA failure'),'signed diagnostic reaches cPanel stdout');
        releaseWrite($d.'/request.json',$original);
        try{$queue->consume($fail,$fail);throw new LogicException('Replay');}
        catch(DomainException $e){checkResult(str_contains($e->getMessage(),'procesada'),'nonce rejected');}
    }
    releaseWrite($d.'/request.json',str_replace(str_repeat('a',40),str_repeat('b',40),$original));
    try{$queue->consume($fail,$fail);throw new LogicException('Bad signature');}
    catch(DomainException $e){checkResult(str_contains($e->getMessage(),'Firma'),'tamper refused');}
    checkResult(!str_contains(ReleaseMailbox::diagnostic(new DomainException('Failed /home/account/credentials/.env')), '/home/'),'private path redacted');
    checkResult(!str_contains(ReleaseMailbox::diagnostic(new RuntimeException('secret value')), 'secret value'),'internal exception redacted');
} finally {
    foreach(glob($d.'/*') as $file)unlink($file);
    rmdir($d);
}
