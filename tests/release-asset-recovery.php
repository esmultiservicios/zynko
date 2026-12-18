<?php
declare(strict_types=1);

require __DIR__.'/../bin/cpanel-deploy.php';

final class AssetRecoveryQa extends ZynkoCpanelDeployment
{
    public array $paths = [];
    public bool $stale = false;
    public array $staleUrls=[];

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

    public function probeDelta(array $entries,string $active='new'): void
    {
        $this->verifyStaticDelta($entries,$active);
    }

    protected function staticDigest(string $path,int $limit): array
    {
        if(in_array($path,$this->staleUrls,true))return [200,hash('sha256','stale')];
        $file=$this->site.'/public'.strtok($path,'?');
        return is_file($file)?[200,hash_file('sha256',$file)]:[404,hash('sha256','')];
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
    $commercial='public/assets/css/commercial.css';
    $delta=[$commercial=>['old'=>hash('sha256','previous commercial'),'new'=>hash('sha256','candidate commercial')]];
    releaseWrite($site.'/'.$commercial,'candidate commercial');
    $deployment->probeDelta($delta);
    clearstatcache(true,$site.'/'.$commercial);
    foreach(['/assets/css/commercial.css','/assets/css/commercial.css?v='.filemtime($site.'/'.$commercial)] as $url){
        $deployment->staleUrls=[$url];
        try {
            $deployment->probeDelta($delta);
            throw new LogicException('Stale commercial asset passed the gate.');
        }catch(RuntimeException $error){
            if(!str_contains($error->getMessage(),$commercial))throw $error;
        }
    }
    $deployment->staleUrls=[];
    releaseWrite($site.'/'.$commercial,'previous commercial');
    $deployment->probeDelta($delta,'old');
    releaseWrite($site.'/'.$relative,releaseGit($root,'show','763c356:'.$relative));
    $deployment->paths=array_values(array_filter($deployment->paths,static fn($asset)=>!preg_match('/client-directory|zynko-fold-panels|zynko-modal-size|zynko-tooltip/',$asset)));
    foreach($deployment->paths as $asset)releaseWrite($site.'/public/'.$asset,'fixture restored '.$asset);
    $deployment->probe();
    echo "OK Inbox bundle, canonical and versioned static delta, stale commercial resource rejection and rollback (simulated HTTPS)\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scratch,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry){
        if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($scratch);
}
