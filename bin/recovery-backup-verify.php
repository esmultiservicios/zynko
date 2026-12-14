<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'||$argc!==2)exit(2);
$root=dirname(__DIR__);
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/RecoveryBackupEvidence.php';
try {
    $env=parse_ini_file(zynkoEnvFile($root),false,INI_SCANNER_RAW);
    $receipt=(string)($env['ZYNKO_BACKUP_RECEIPT']??'');
    $maxAge=(int)($env['ZYNKO_BACKUP_MAX_AGE_SECONDS']??90000);
    if(basename($receipt)!==ZynkoRecoveryBackupEvidence::RECEIPT||!ZynkoRecoveryBackupEvidence::privatePath($receipt,$root)||$maxAge<1){
        throw new RuntimeException('receipt');
    }
    $verified=ZynkoRecoveryBackupEvidence::verify($argv[1],$root);
    if(time()-$verified['created_at']>$maxAge)throw new RuntimeException('stale');
    $tmp=tempnam(dirname($receipt),'.zynko-backup-');
    if($tmp===false)throw new RuntimeException('receipt');
    try{
        chmod($tmp,0600);
        $data=json_encode($verified,JSON_THROW_ON_ERROR).PHP_EOL;
        if(file_put_contents($tmp,$data,LOCK_EX)!==strlen($data)||!rename($tmp,$receipt))throw new RuntimeException('receipt');
    }finally{
        if(is_file($tmp))unlink($tmp);
    }
    echo "backup=verified\n";
} catch(Throwable $error){
    // Invalidate the previous receipt on a configured verification failure.
    if(isset($receipt)&&basename($receipt)===ZynkoRecoveryBackupEvidence::RECEIPT
        &&ZynkoRecoveryBackupEvidence::privatePath($receipt,$root)&&is_file($receipt))@unlink($receipt);
    fwrite(STDERR,"backup=verification_failed\n");
    exit(1);
}
