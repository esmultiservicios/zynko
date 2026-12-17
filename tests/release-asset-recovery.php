<?php
declare(strict_types=1);

require __DIR__.'/../bin/cpanel-deploy.php';

final class AssetRecoveryQa extends ZynkoCpanelDeployment
{
    public array $paths = [];
    public bool $stale = false;

    public function __construct(private string $site, string $workspace)
    {
        parent::__construct($workspace.'/candidate',$site,$workspace,
            ['APP_URL'=>'https://release.example.invalid','APP_KEY'=>str_repeat('a',64),'DB_DATABASE'=>'release_fixture'],
            ['drain_seconds'=>15,'allow_additive'=>false]);
    }

    public function probe(): void
    {
        $this->ready('2.31.198',str_repeat('e',64),false);
    }

    protected function http(string $path,array $headers=[]): array
    {
        $hashes=array_map(fn($asset)=>hash_file('sha256',$this->site.'/public/'.$asset),$this->paths);
        $version=hash('sha256',implode('',$hashes));
        if($path==='/release-health.php'){
            return [200,json_encode(['version'=>'2.31.198','php'=>'8.5.13','entry'=>str_repeat('e',64),
                'inbox'=>'schema-only','inbox_assets'=>$version],JSON_THROW_ON_ERROR)];
        }
        [$asset,$query]=explode('?',$path,2);
        if($query!=='v='.$version||!in_array(ltrim($asset,'/'),$this->paths,true))return [404,''];
        return [200,$this->stale?'obsolete':releaseRead($this->site.'/public'.$asset)];
    }
}

$root=releasePath(dirname(__DIR__));
$scratch=releaseTarget($root,'storage/tmp/release-asset-recovery-'.bin2hex(random_bytes(8)));
mkdir($scratch,0700);
try {
    mkdir($scratch.'/candidate');
    mkdir($scratch.'/credentials/zynko',0700,true);
    putenv('ZYNKO_ENV_FILE='.$scratch.'/not-installed.env');
    $site=$scratch.'/site';
    $relative='app/Support/InboxAssets.php';
    releaseWrite($site.'/'.$relative,releaseRead($root.'/'.$relative));
    require $root.'/'.$relative;
    $deployment=new AssetRecoveryQa($site,$scratch);
    $deployment->paths=InboxAssets::PATHS;
    foreach($deployment->paths as $asset)releaseWrite($site.'/public/'.$asset,'fixture candidate '.$asset);
    $deployment->probe();
    $deployment->stale=true;
    try {
        $deployment->probe();
        throw new LogicException('Stale asset passed the gate.');
    }catch(RuntimeException $error){
        if(!str_contains($error->getMessage(),'distinto al instalado'))throw $error;
    }
    $deployment->stale=false;
    releaseWrite($site.'/'.$relative,releaseGit($root,'show','763c356:'.$relative));
    $deployment->paths=array_values(array_filter($deployment->paths,static fn($asset)=>!str_contains($asset,'client-directory')));
    foreach($deployment->paths as $asset)releaseWrite($site.'/public/'.$asset,'fixture restored '.$asset);
    $deployment->probe();
    echo "OK candidate assets, stale HTTPS fixture rejected, previous seven assets verified after rollback in the same executor\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scratch,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry){
        if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($scratch);
}
