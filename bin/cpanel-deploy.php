<?php
declare(strict_types=1);

require_once __DIR__.'/cpanel-release.php';
require_once __DIR__.'/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/DeploymentHealth.php';
require_once __DIR__.'/../app/Support/DeploymentMigrations.php';
require_once __DIR__.'/../app/Support/WebSocketProbe.php';
require_once __DIR__.'/../app/Support/MaintenanceMode.php';
require_once __DIR__.'/cpanel-writer-contract.php';

require_once __DIR__.'/ReleaseMailbox.php';
require_once __DIR__.'/ReleaseOrder.php';

class ZynkoCpanelDeployment
{
    private const KNOWN=['2.31.169'=>'4486a4a','2.31.170'=>'c00b719','2.31.171'=>'7fbb073','2.31.172'=>'eb98c2b'];
    private string $private;
    private string $base;
    private string $config;
    private string $configHash;
    private ZynkoCpanelWriterContract $contract;
    private string $dumpBinary;
    private string $tarBinary;
    private ?string $currentJob=null;
    private string $origin='';
    private ?array $order=null;

    public function acceptRequest(string $sha,string $id,?string $binding): void
    {
        $order=ReleaseOrder::capture($this->private,$this->source,$this->policy,$sha);
        ReleaseOrder::match($order,$binding);
        $this->order=$order+['id'=>$id];
    }

    private function recheckRequest(string $sha): void
    {
        if(!$this->order)return;
        $file=releaseTarget($this->home,'credentials/zynko/deploy.json');
        $policy=json_decode(releaseRead($file),true,32,JSON_THROW_ON_ERROR);
        ReleaseOrder::match(ReleaseOrder::capture($this->private,$this->source,$policy,$sha),$this->order['binding']);
    }

    private function deletionPlans(): string
    {
        return releaseTarget($this->home,'credentials/zynko/deletion-plans');
    }

    public function __construct(private string $source,private string $live,private string $home,private array $env,private array $policy)
    {
        $this->config=zynkoEnvFile($source);
        $this->configHash=is_file($this->config)?hash('sha256',releaseRead($this->config)):'';
        $this->private=releaseTarget($home,'credentials/zynko/releases');
        $this->base=rtrim((string)($env['APP_URL']??''),'/');
        if(!preg_match('~^https://[a-z0-9.-]+(?::[0-9]{1,5})?$~Di',$this->base)||!preg_match('/^[0-9a-f]{64}$/Di',(string)($env['APP_KEY']??'')))throw new DomainException('Configura el APP_URL HTTPS canónico y la clave vigente.');
        if(!is_int($policy['drain_seconds']??null)||$policy['drain_seconds']<15||$policy['drain_seconds']>180||!is_bool($policy['allow_additive']??null))throw new DomainException('Falta la política privada de ventana y SQL.');
        if(!is_dir($this->private)&&!mkdir($this->private,0700))throw new DomainException('No se pudo crear el directorio privado de publicaciones.');
        if(PHP_OS_FAMILY!=='Windows'&&(fileperms($this->private)&0077))throw new DomainException('El registro privado requiere permisos 0700.');
        $this->contract=new ZynkoCpanelWriterContract($this->private,$source,$live,(string)($env['DB_DATABASE']??''));
    }

    public function enroll(int $phpLimit): void
    {
        $lock=fopen(releaseTarget($this->live,'storage/deployment.orchestration.lock'),'c+e');
        if(!$lock)throw new DomainException('No se pudo abrir el bloqueo de publicación.');
        try{
            if(!flock($lock,LOCK_EX|LOCK_NB)||$this->readState('pending')!==null||ZynkoMaintenanceMode::active($this->live)){
                throw new DomainException('El contrato requiere una instalación abierta y sin publicación pendiente.');
            }
            $cron=$this->executable(['/bin/crontab','/usr/bin/crontab'],'crontab de Terminal');
            [$code,$data,$diagnostic,$truncated]=$this->command([$cron,'-l'],10);
            if($code!==0)throw new RuntimeException($this->commandFailure('alta del contrato desde Terminal',$code,$diagnostic));
            if($truncated)throw new DomainException('No se recibió el listado completo en Terminal.');
            $this->contract->enroll($data,$phpLimit,$this->policy['drain_seconds']);
            echo "OK contrato registrado. Espera una ejecución del rescate programado antes de publicar.\n";
        }finally{fclose($lock);}
    }

    public function verifySupervisor(): string
    {
        $lock=fopen(releaseTarget($this->live,'storage/deployment.orchestration.lock'),'c+e');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new DomainException('Publicación ocupada.');
        try{
            if($this->readState('pending')!==null||ZynkoMaintenanceMode::active($this->live))throw new DomainException('La comprobación requiere el sitio abierto.');
            [, $from,,, $active]=$this->identify();
            $this->contract->verify($this->policy['drain_seconds']);
            $detail=$this->wsRequired('status');
            $this->verifySocket(false);
            $this->ready($from,$active['entry']??null,true);
            if((int)$this->database()->query('SELECT 1')->fetchColumn()!==1)throw new DomainException('Base no disponible.');
            return 'Supervisor, HTTPS y WSS verificados. '.$detail;
        }finally{fclose($lock);}
    }

    public function heartbeat(): void { $this->contract->heartbeat(); }

    public function execute(bool $onlyRecovery=false,?string $approved=null,bool $fromCron=true): void
    {
        $started=time();
        if($onlyRecovery&&$fromCron)$this->contract->heartbeat();
        $lock=@fopen(releaseTarget($this->live,'storage/deployment.orchestration.lock'),'c+e');
        if(!$lock)throw new DomainException('No se pudo abrir el bloqueo de publicación.');
        if(!flock($lock,LOCK_EX|LOCK_NB,$busy)){
            fclose($lock);
            if($onlyRecovery&&$busy)return;
            throw new DomainException($busy?'Ya hay una publicación en curso.':'No se pudo verificar el bloqueo de publicación.');
        }
        $writers=[];$job=null;$pending=null;$windowStarted=false;
        try{
            $pending=$this->readState('pending');
            if($pending!==null){
                if($onlyRecovery&&($pending['retry_after']??0)>time())return;
                if(!$onlyRecovery&&($this->policy['diagnose_only']??false))throw new DomainException('Diagnóstico suspendido hasta completar el rescate pendiente.');
                $job=$this->jobPath($pending);
                $this->currentJob=$job;
                $writers=$this->lockWriters($pending['locks']);
                $this->recover($pending);
                if($onlyRecovery)return;
                throw new DomainException('Se recuperó una ventana anterior. Revisa su resultado antes de iniciar una nueva publicación.');
            }
            if($onlyRecovery)return;
            [$sha,$from,$to,$origin,$active]=$this->identify();
            if($this->order&&$this->order['base']!==$origin)throw new DomainException('Cambió la revisión activa.');
            if($approved!==null&&!hash_equals($approved,$sha))throw new DomainException('El HEAD de Staging cambió desde la solicitud.');
            $this->origin=$origin;
            $diagnose=($this->policy['diagnose_only']??false);
            if(!is_bool($diagnose))throw new DomainException('diagnose_only debe ser booleano.');
            $profile=$this->changeProfile($origin,$sha);
            $same=($active['sha']??null)===$sha;
            if(!$diagnose&&$active!==null&&($same||($profile==='private-docs'&&$to===$from))){
                if(ZynkoMaintenanceMode::active($this->live))throw new DomainException('El sitio está en mantenimiento.');
                $this->assertActive($active);
                $manifest=json_decode(releaseRead($this->jobPath($active).'/release.json'),true,512,JSON_THROW_ON_ERROR);
                foreach($manifest['entries'] as $path=>$entry){
                    $target=releaseTarget($this->live,$path);
                    if(releaseFileHash($target)!==$entry['new'])throw new DomainException('El archivo activo difiere del plan verificado: '.$path);
                }
                if($this->order)$this->wsRequired('status');
                $this->ready($to,$active['entry'],$this->order!==null||$active['ws']);
                $this->verifyStaticDelta($manifest['entries']);
                if(!$same){
                    if($this->candidateCommit()!==$sha)throw new DomainException('El candidato cambió durante la verificación.');
                    $this->log($this->jobPath($active),'private_docs_verified',['commit'=>$sha,'previous'=>$origin,'profile'=>$profile]);
                    $active['sha']=$sha;
                    $active['order']=$this->order['id']??null;
                    $active['published_at']=gmdate('c');
                    $this->saveState('active',$active);
                }
                echo "OK $to $sha verificado sin publicar archivos.\n";
                return;
            }
            $db=$this->database();
            $steps=$this->reviewCandidate($db,$sha,$from,$origin);
            $job=$this->private.'/'.gmdate('Ymd-His').'-'.substr($sha,0,12).'-'.bin2hex(random_bytes(3));
            if(!mkdir($job,0700))throw new RuntimeException('Directorio de ventana');
            $this->currentJob=$job;
            $this->log($job,'identified',['from'=>$from,'to'=>$to,'commit'=>$sha,'previous'=>$origin,'profile'=>$profile,'order'=>$this->order['id']??null]);
            $this->contract->verify($this->policy['drain_seconds']);
            $locks=ZynkoCpanelWriterContract::locks();
            if(ZynkoMaintenanceMode::active($this->live))throw new DomainException('La instalación ya está en mantenimiento.');
            $this->verifyHandlers($origin);
            $this->dependencies($job);
            $this->required([PHP_BINARY,$this->source.'/bin/security-preflight.php','--runtime-only'],'preflight de entorno');
            $this->required([PHP_BINARY,$this->live.'/bin/security-preflight.php'],'preflight del sitio actual');
            if(ZynkoDeploymentMigrations::setting($db,'crypto_credentials_v2')!=='1')throw new DomainException('El recifrado histórico requiere una ventana especial.');
            if(version_compare($to,'2.31.188','>=')){
                ZynkoDeploymentMigrations::verifyManualInboxTrace($db);
                $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
                $this->log($job,'inbox_preflight',['result'=>ZynkoDeploymentHealth::inbox($db)]);
            }
            $this->verifyNoLocalBridgeWriter();
            $running=$this->workerChecks($job,$from,$active['entry']??null);
            // Drain the daemon even for code-only releases so it cannot retain old code or touch runtime files.
            $restart=$running;
            $this->publish('prepare',$job,$sha);
            $plan=json_decode(releaseRead($job.'/release.json'),true,512,JSON_THROW_ON_ERROR);
            if($plan['commit']!==$sha)throw new DomainException('Staging cambió mientras se preparaba el candidato.');
            if(disk_free_space($job)<128*1024*1024||disk_free_space($this->live)<128*1024*1024){
                throw new DomainException('No hay espacio de reserva suficiente después de preparar el plan.');
            }
            $delta=count(array_filter($plan['entries'],static fn(array $entry):bool=>$entry['old']!==$entry['new']));
            $this->log($job,'prepared',['files'=>$delta,'migrations'=>array_column($steps,'id'),'restart_ws'=>$restart]);
            $writers=$this->lockWriters($locks);
            $this->contract->verify($this->policy['drain_seconds']);
            if($diagnose){
                $this->log($job,'diagnosed',['duration'=>time()-$started]);
                echo 'Diagnóstico correcto, sin publicación. Registro: '.basename($job).PHP_EOL;
                return;
            }
            if($this->candidateCommit()!==$sha)throw new DomainException('El candidato cambió antes de mantenimiento.');
            $this->recheckRequest($sha);
            $pending=['sha'=>$sha,'job'=>basename($job),'from'=>$from,'to'=>$to,'entry'=>hash_file('sha256',$this->source.'/public/index.php'),
                'previous_entry'=>$active['entry']??null,'previous_db_version'=>ZynkoDeploymentMigrations::setting($db,'app_version'),
                'ws'=>$running,'restart'=>$restart,'locks'=>$locks,'phase'=>'freezing','started'=>$started,'order'=>$this->order['id']??null];
            $this->saveState('pending',$pending);
            $windowStarted=true;
            $this->publish('freeze',$job,$sha);
            $this->maintenanceProgress('stopping');
            foreach(ZynkoCpanelWriterContract::httpEntries() as $path){
                [$status,$body]=$this->http($path);
                if($status!==503||!str_contains($body,'Estamos mejorando tu experiencia'))throw new RuntimeException('mantenimiento HTTP en '.$path);
            }
            $this->log($job,'maintenance_verified');
            if($restart){
                $this->wsRequired('status');
                $this->wsRequired('stop');
            }
            [$socketCode]=$this->ws('status');
            if($socketCode!==3)throw new RuntimeException('No se confirmó WebSocket detenido antes de publicar.');
            $this->maintenanceProgress('draining', $this->policy['drain_seconds']);
            $this->waitForWriters($this->policy['drain_seconds']);
            if(hash_file('sha256',$this->config)!==$this->configHash)throw new RuntimeException('La configuración privada cambió durante la ventana.');
            $this->maintenanceProgress('backup');
            $this->backup($job);
            $this->verifyBackup($job);
            $this->log($job,'backup_verified');
            if($steps){
                $this->log($job,'migrating',['count'=>count($steps)]);
                $this->recheckRequest($sha);
                $checked=$this->reviewCandidate($db,$sha,$from,$origin);
                if($checked!==$steps)throw new DomainException('El plan cambió tras el respaldo.');
                ZynkoDeploymentMigrations::apply($db,$steps,function(array $step,string $phase)use($job,$sha){
                    $this->log($job,'migration',['commit'=>$sha,'id'=>$step['id'],'version'=>$step['version'],
                        'digest'=>$step['digest'],'phase'=>$phase]);
                });
                if(ZynkoDeploymentMigrations::plan($db,$this->source,$this->live,$from,false)!==[])
                    throw new DomainException('Quedan migraciones pendientes.');
            }
            $this->log($job,'schema_verified',['applied'=>array_column($steps,'id')]);
            if($this->candidateCommit()!==$sha)throw new RuntimeException('Staging cambió durante la ventana.');
            $this->recheckRequest($sha);
            $this->maintenanceProgress('publishing');
            $this->publish('publish',$job,$sha);
            $this->maintenanceProgress('verifying');
            $this->publish('verify',$job,$sha);
            $this->required([PHP_BINARY,$this->live.'/bin/security-preflight.php'],'preflight de la publicación');
            if($restart){
                $this->wsRequired('start');
                $this->wsRequired('status');
            }
            if($running)$this->verifySocket(false);
            $this->publish('resume',$job,$sha);
            $this->ready($to,$pending['entry'],$running);
            $this->verifyStaticDelta($plan['entries']);
            $pending['phase']='healthy';
            $this->saveState('pending',$pending);
            $this->finish($pending);
            echo "OK $to $sha publicado y verificado.\n";
        }catch(Throwable $error){
            if($job!==null){try{$this->log($job,'failed',['reason'=>$this->reason($error),'duration'=>time()-$started]);}catch(Throwable){}}
            if($windowStarted&&is_file($this->private.'/pending.json')){
                try{$this->recover($pending);}catch(Throwable $recovery){
                    if(!is_file($this->private.'/pending.json'))throw new DomainException($this->reason($recovery).' Registro: '.basename($job));
                    try{$this->log($job,'recovery_pending',['reason'=>$this->reason($recovery)]);}catch(Throwable){}
                    throw new DomainException('No se pudo confirmar la recuperación. La tarea de rescate reintentará. Registro: '.basename($job));
                }
            }
            throw new DomainException($this->reason($error).($job?' Registro: '.basename($job):''));
        }finally{
            foreach($writers as $writer)fclose($writer);
            fclose($lock);
        }
    }

    private function changeProfile(string $origin,string $sha): string
    {
        $paths=explode("\0",rtrim(releaseGit($this->source,'diff','--name-only','--no-renames','-z',$origin,$sha),"\0"));
        $private=['README.md','docs/CPANEL_GIT_DEPLOYMENT.md','docs/WEB01-ZYNKO-2.31.171.md',
            'docs/ZYNKO-2.31.165-r12-continuidad.md','docs/WHATSAPP-COMPARTIDO-MULTIEMPRESA.md'];
        if($paths!==['']&&!array_diff($paths,$private))return 'private-docs';
        foreach($paths as $path){
            if(!preg_match('~^public/.+\.(css|js|png|jpe?g|webp|gif|svg|ico|woff2?)$~Di',$path))return 'full';
        }
        // Shared URLs can be cached and used by PHP and already open tabs.
        return 'static-full';
    }

    private function maintenanceProgress(string $stage,int $seconds=0): void
    {
        if($this->currentJob)$this->log($this->currentJob,'progress',['stage'=>$stage]);
        releaseWrite(releaseTarget($this->live,'public/.zynko-release-status.json'),
            json_encode(['stage'=>$stage,'started'=>time(),'seconds'=>$seconds],JSON_THROW_ON_ERROR),0644);
    }

    protected function identify(): array
    {
        $sha=$this->candidateCommit();
        $from=ZynkoDeploymentHealth::version($this->live);
        $to=ZynkoDeploymentHealth::version($this->source);
        $active=$this->readState('active');
        if(!preg_match('/^[a-f0-9]{40}$/D',$sha)||releaseGit($this->source,'status','--porcelain','--untracked-files=normal')!==''||version_compare($to,$from,'<')){
            throw new DomainException('Staging debe estar limpio y la versión candidata debe ser compatible con la activa.');
        }
        $localConfig=preg_split('/\R/',releaseGit($this->source,'config','--local','--list'));
        $hidden=array_values(array_filter($localConfig,static fn(string $line):bool=>str_starts_with($line,'receive.hiderefs=')));
        if($hidden!==['receive.hiderefs=refs/'])throw new DomainException('Staging debe tener receive.hideRefs=refs/ para impedir publicaciones por push directo.');
        if($active!==null)$this->assertActive($active);
        $origin=$active['sha']??self::KNOWN[$from]??null;
        if($origin===null)throw new DomainException('La versión activa no tiene un origen verificable.');
        $origin=trim(releaseGit($this->source,'rev-parse','--verify',$origin.'^{commit}'));
        if(trim(releaseGit($this->source,'merge-base',$origin,$sha))!==$origin)throw new DomainException('El candidato no desciende de la versión activa.');
        return [$sha,$from,$to,$origin,$active];
    }

    private function reviewCandidate(PDO $db,string $sha,string $from,string $origin): array
    {
        $errors=[];$steps=[];
        try {
            ReleaseDeletions::review($this->source,$this->live,$this->deletionPlans(),$origin,$sha);
        } catch (RuntimeException|DomainException $error) {
            $errors[]=$this->reason($error);
        }
        try {
            $steps=ZynkoDeploymentMigrations::plan($db,$this->source,$this->live,$from,
                $this->order!==null&&($this->policy['cpanel_additive']??false)===true);
            if($steps)ZynkoDeploymentMigrations::checkAppendOnly($this->source,$this->live);
            ReleaseOrder::approveSteps($db,$steps,$this->policy,$this->order);
        } catch (RuntimeException|DomainException $error) {
            $errors[]=$this->reason($error);
        }
        if($errors)throw new DomainException(implode(' | ',$errors));
        if(is_file($this->source.'/app/Support/InboxAssets.php')){
            $this->required([PHP_BINARY,'-r','require $argv[1]."/app/Support/InboxAssets.php"; InboxAssets::hashes($argv[1]);',
                $this->source],'recursos de Bandeja del candidato');
        }
        return $steps;
    }

    public function checkCandidate(string $sha): void
    {
        [$head,$from,,$origin]=$this->identify();
        if($sha!==$head)throw new DomainException('El HEAD de Staging cambió desde la verificación.');
        $this->reviewCandidate($this->database(),$sha,$from,$origin);
        $this->verifyHandlers($origin);
        $this->required([PHP_BINARY,$this->source.'/bin/security-preflight.php','--runtime-only'],'preflight de entorno');
        echo "OK SHA=$sha origen=$origin. Eliminaciones, SQL, handlers y entorno verificados. HTTPS se verifica tras activar.\n";
    }

    protected function candidateCommit(): string { return trim(releaseGit($this->source,'rev-parse','HEAD')); }

    private function assertActive(array $active): void
    {
        if(ZynkoDeploymentHealth::version($this->live)!==$active['to']||hash_file('sha256',$this->live.'/public/index.php')!==$active['entry']){
            throw new DomainException('Los archivos activos difieren del registro de publicación.');
        }
    }

    public function confirmedActive(?string $expected=null): string
    {
        clearstatcache(true);
        if(is_file(releaseTarget($this->private,'pending.json')) || ZynkoMaintenanceMode::active($this->live))
            throw new DomainException('Hay mantenimiento o rescate pendiente.');
        $active=$this->readState('active');
        if(!is_string($active['sha']??null)||!preg_match('/^[a-f0-9]{40}$/D',$active['sha'])
            || !isset($active['entry'],$active['to']))throw new DomainException('No se puede confirmar el SHA activo.');
        $this->assertActive($active);
        if($expected!==null&&!hash_equals($expected,$active['sha']))
            throw new DomainException('El recibo no coincide con el SHA activo '.$active['sha'].'.');
        return $active['sha'];
    }

    public function status(ReleaseMailbox $queue,string $id,?string $panelSha): int
    {
        [,[$kind,$sha],$code,$detail]=$queue->receipt($id);
        $head=$this->candidateCommit();
        echo "ZYNKO operación=$kind SHA=$sha id=$id recibo=$code HEAD=$head".PHP_EOL;
        if(is_string($detail))echo 'ZYNKO diagnóstico: '.ReleaseMailbox::safeMessage($detail).PHP_EOL;
        foreach(['request','claimed','pending'] as $name){
            if(is_file(releaseTarget($this->private,$name.'.json')))throw new DomainException('Ejecutor ocupado: '.$name.'.');
        }
        $active=$this->confirmedActive();
        echo "ZYNKO activo=$active".PHP_EOL;
        if($panelSha!==null&& !hash_equals($active,$panelSha))throw new DomainException('Last Deployed SHA informado difiere del activo.');
        if($kind!=='deploy')throw new DomainException('Este recibo verifica el supervisor. No acredita publicación.');
        if($code===0&&$sha!==$active)throw new DomainException('El SHA del recibo ya no coincide con el activo.');
        if($code===0&&$sha!==$head)throw new DomainException('El recibo corresponde a otro HEAD de Staging.');
        return $code;
    }

    protected function verifyHandlers(string $origin): void
    {
        foreach(['.htaccess','public/.htaccess'] as $path){
            $previous=releaseGit($this->source,'show',$origin.':'.$path);
            $actual=releaseRead(releaseTarget($this->live,$path));
            if($this->apacheRules($previous)!==$this->apacheRules($actual))throw new DomainException('Hay reglas locales de Apache fuera de los bloques de cPanel: '.$path.'. Requieren revisión antes de publicar.');
        }
    }

    private function apacheRules(string $bytes): string
    {
        // releaseHandler performs the structural validation and rejects unmarked PHP handlers.
        releaseHandler('', $bytes);
        $bytes=preg_replace('/^[ \t]*#[^\r\n]*\bBEGIN\b[^\r\n]*cPanel-generated[^\r\n]*\R.*?^[ \t]*#[^\r\n]*\bEND\b[^\r\n]*cPanel-generated[^\r\n]*(?:\R|$)/msi','',$bytes);
        return trim(str_replace("\r\n","\n",$bytes));
    }

    private function executable(array $paths,string $label): string
    {
        foreach($paths as $binary)if(is_file($binary)&&is_executable($binary))return $binary;
        throw new DomainException($label.' no está disponible para este proceso de cPanel.');
    }

    private function lockWriters(array $paths): array
    {
        $handles=[];$deadline=microtime(true)+12;
        foreach($paths as $path){
            $handle=@fopen(releaseTarget($this->live,$path),'c+e');
            if(!$handle)throw new DomainException('No se pudo abrir un bloqueo de escritores de ZYNKO.');
            while(!flock($handle,LOCK_EX|LOCK_NB,$busy)){
                if(!$busy)throw new DomainException('No se pudo verificar un bloqueo de escritores de ZYNKO.');
                if(microtime(true)>=$deadline)throw new DomainException('Un escritor de ZYNKO sigue activo. Intenta publicar después de que termine.');
                usleep(250000);
            }
            $handles[]=$handle;
        }
        return $handles;
    }

    protected function dependencies(string $job): void
    {
        $composer=releaseTarget($this->home,'bin/composer');
        if(!is_file($composer))throw new DomainException('Composer no está en el binario autorizado de la cuenta.');
        $version=$this->required([PHP_BINARY,$composer,'--version','--no-ansi'],'versión Composer');
        if(!preg_match('/Composer version \d+\.\d+/i',$version))throw new DomainException('Composer no respondió con el PHP del proyecto.');
        $lock=hash('sha256',releaseRead($this->source.'/composer.lock')."\0".releaseRead($this->source.'/composer.json'));
        $stamp=$this->private.'/composer.sha256';
        $recorded=is_file($stamp)?trim(releaseRead($stamp)):null;
        $sameAsLive=hash('sha256',releaseRead($this->live.'/composer.lock')."\0".releaseRead($this->live.'/composer.json'))===$lock;
        $matching=$this->installedComposerMatchesLock();
        if($this->policy['diagnose_only']??false){
            if(!$matching)throw new DomainException('El diagnóstico requiere vendor preparado en Staging.');
        }elseif(!$matching||($recorded!==$lock&&!($recorded===null&&$sameAsLive))){
            $this->required([PHP_BINARY,$composer,'--working-dir='.$this->source,'install','--no-dev','--no-interaction','--prefer-dist','--no-plugins','--no-scripts'],'instalación Composer',180);
            $this->log($job,'composer_installed');
        }
        $this->required([PHP_BINARY,$composer,'--working-dir='.$this->source,'check-platform-reqs','--no-dev'],'dependencias Composer');
        if(!$this->installedComposerMatchesLock())throw new DomainException('Composer no dejó los paquetes que exige el lock.');
        if($recorded!==$lock&&!($this->policy['diagnose_only']??false))releaseWrite($stamp,$lock."\n");
    }

    private function installedComposerMatchesLock(): bool
    {
        $installed=$this->source.'/vendor/composer/installed.json';
        if(!is_file($installed)||!is_file($this->source.'/vendor/autoload.php'))return false;
        $actual=json_decode(releaseRead($installed),true);
        $lock=json_decode(releaseRead($this->source.'/composer.lock'),true);
        if(!isset($actual['packages'],$lock['packages'])||($actual['dev']??true)!==false)return false;
        $versions=static function(array $packages): array {
            $result=[];
            foreach($packages as $package)$result[$package['name']]=[$package['version'],$package['source']['reference']??$package['dist']['reference']??null];
            ksort($result);
            return $result;
        };
        return $versions($actual['packages'])===$versions($lock['packages']);
    }

    protected function verifyBackupTools(string $job): void
    {
        $this->dumpBinary=$this->executable(['/usr/bin/mariadb-dump','/bin/mariadb-dump','/usr/bin/mysqldump','/bin/mysqldump'],'mariadb-dump');
        $this->tarBinary=$this->executable(['/bin/tar','/usr/bin/tar'],'tar');
        $this->dumpDatabase($job,$job.'/schema-check.sql',true);
        $archive=$job.'/tar-check.tar';
        try{
            $this->required([$this->tarBinary,'-C',$this->live,'-cf',$archive,'--','.htaccess'],'prueba de tar',15);
            $this->required([$this->tarBinary,'-tf',$archive],'lectura de tar',15);
        }finally{releaseRemove($archive);}
    }

    private function verifyNoLocalBridgeWriter(): void
    {
        $sessions=$this->live.'/bridge/whatsapp-qr/sessions';
        if(is_link($sessions)||(is_dir($sessions)&&(new FilesystemIterator($sessions))->valid())){
            throw new DomainException('El bridge QR tiene almacenamiento local fuera de la exclusión. Requiere una ventana especial.');
        }
        $url=parse_url((string)($this->env['ZYNKO_QR_BRIDGE_URL']??''));
        $host=strtolower((string)($url['host']??''));
        if(in_array($host,['localhost','127.0.0.1','[::1]'],true)){
            $port=(int)($url['port']??(($url['scheme']??'')==='https'?443:80));
            $connection=@stream_socket_client('tcp://'.$host.':'.$port,$errno,$error,1);
            if($connection){
                fclose($connection);
                throw new DomainException('El bridge QR local responde fuera de la exclusión. Requiere una ventana especial.');
            }
        }
    }

    private function dumpDatabase(string $job,string $sql,bool $schemaOnly): void
    {
        $options="[client]\n";
        foreach(['host'=>'DB_HOST','port'=>'DB_PORT','user'=>'DB_USERNAME','password'=>'DB_PASSWORD'] as $name=>$key){
            $value=(string)($this->env[$key]??($name==='port'?'3306':''));
            if(strpbrk($value,"\r\n\0")!==false)throw new DomainException('Configuración de respaldo incompatible.');
            $options.=$name.'="'.addcslashes($value,"\\\"")."\"\n";
        }
        $client=$job.'/db-client.cnf';
        releaseWrite($client,$options);
        try{
            $options=['--single-transaction','--quick','--skip-lock-tables','--hex-blob','--routines','--events','--triggers'];
            if($schemaOnly)$options[]='--no-data';
            $this->required([$this->dumpBinary,'--defaults-extra-file='.$client,...$options,'--databases',(string)$this->env['DB_DATABASE']],
                $schemaOnly?'prueba de respaldo de esquema':'respaldo de base',$schemaOnly?45:300,$sql);
            $stream=fopen($sql,'rb');
            if(!$stream)throw new RuntimeException('No se pudo abrir el respaldo SQL.');
            try{
                $size=fstat($stream)['size'];
                if($size<1024||fseek($stream,-min(8192,$size),SEEK_END)!==0||!str_contains((string)stream_get_contents($stream),'-- Dump completed')){
                    throw new RuntimeException('El respaldo SQL no terminó.');
                }
            }finally{fclose($stream);}
        }finally{
            releaseRemove($client);
            if($schemaOnly)releaseRemove($sql);
        }
    }

    protected function backup(string $job): void
    {
        $sql=$job.'/database-before.sql';
        $this->dumpDatabase($job,$sql,false);
        $persist=array_values(array_filter(['storage','public/uploads','.user.ini','public/.user.ini','bridge/whatsapp-qr/sessions'],fn(string $path):bool=>file_exists($this->live.'/'.$path)));
        $archive=$job.'/persistent-before.tar';
        $this->required([$this->tarBinary,'-C',$this->live,'-cf',$archive,'--',...$persist],'respaldo de archivos persistentes',300);
        $this->required([$this->tarBinary,'-tf',$archive],'integridad del respaldo persistente',120);
        releaseWrite($job.'/env-before',releaseRead($this->config));
        releaseWrite($job.'/release-before.json',releaseRead($job.'/release.json'));
        $sums=[];
        foreach([$sql,$archive,$job.'/env-before',$job.'/release-before.json'] as $file){
            $sum=hash_file('sha256',$file);
            if(!is_string($sum))throw new RuntimeException('hash del respaldo');
            $sums[]= $sum.'  '.basename($file);
        }
        releaseWrite($job.'/backup.sha256',implode("\n",$sums)."\n");
    }

    protected function verifyBackup(string $job): void
    {
        $expected=[];
        foreach(['database-before.sql','persistent-before.tar','env-before','release-before.json'] as $name){
            $path=releaseTarget($job,$name);
            if(!is_file($path)||!filesize($path)||!($digest=hash_file('sha256',$path)))
                throw new DomainException('Respaldo incompleto.');
            $expected[]=$digest.'  '.$name;
        }
        if(!hash_equals(implode("\n",$expected)."\n",releaseRead(releaseTarget($job,'backup.sha256'))))
            throw new DomainException('La huella del respaldo cambió.');
    }

    private function recover(array $state): void
    {
        $job=$this->jobPath($state);
        $plan=json_decode(releaseRead($job.'/release.json'),true,512,JSON_THROW_ON_ERROR);
        if($state['phase']==='healthy'&&$plan['phase']==='resumed'){
            $healthy=false;
            try{
                $this->ready($state['to'],$state['entry'],$state['ws']);
                $this->verifyStaticDelta($plan['entries']);
                $healthy=true;
            }catch(Throwable){}
            if($healthy){$this->finish($state);return;}
        }
        if(!is_file($job.'/backup.sha256')){
            foreach(['database-before.sql','persistent-before.tar','db-client.cnf'] as $partial)releaseRemove(releaseTarget($job,$partial));
        }
        if(!in_array($plan['phase'],['prepared','recovered'],true)){
            if(!in_array($plan['phase'],['frozen','restored'],true)){
                [$code]=$this->ws('status');
                if(in_array($code,[0,4],true)){
                    $this->wsRequired('stop');
                    [$code]=$this->ws('status');
                }
                if($code!==3)throw new RuntimeException('La recuperación espera un WebSocket detenido y verificable.');
            }
            if($plan['phase']!=='restored')$this->publish('rollback',$job,$state['sha']);
            $this->publish('verify',$job,$state['sha']);
            $this->publish('resume',$job,$state['sha']);
        }
        // Approved migrations are backward compatible. Never import a backup over later writes.
        try{
            if($state['phase']!=='reopened'){
                $db=$this->database();
                if($state['previous_db_version']!==null&&$state['previous_db_version']!==$state['to']){
                    $q=$db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='app_version' AND setting_value=?");
                    $q->execute([$state['previous_db_version'],$state['to']]);
                }
                $state['phase']='reopened';
                $this->saveState('pending',$state);
            }
            if($state['ws'])$this->wsRequired('start');
            $this->ready($state['from'],$state['previous_entry'],$state['ws']);
            $this->verifyStaticDelta($plan['entries'],'old');
        }catch(Throwable $error){
            if(!isset($state['retry_after']))$this->log($job,'reopened_verification_pending',['reason'=>$this->reason($error)]);
            $state['retry_after']=time()+60;
            $this->saveState('pending',$state);
            throw new DomainException('El sitio anterior fue reabierto. Falta confirmar su salud y WebSocket.');
        }
        $this->log($job,'recovered',['duration'=>time()-$state['started']]);
        releaseRemove($this->private.'/pending.json');
    }

    private function finish(array $state): void
    {
        $job=$this->jobPath($state);
        $db=$this->database();
        if($state['previous_db_version']!==null&&version_compare($state['previous_db_version'],$state['to'],'<')){
            $q=$db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='app_version' AND setting_value=?");
            $q->execute([$state['to'],$state['previous_db_version']]);
        }
        $this->log($job,'published',['duration'=>time()-$state['started']]);
        $this->saveState('active',['sha'=>$state['sha'],'to'=>$state['to'],'entry'=>$state['entry'],'job'=>$state['job'],'ws'=>$state['ws'],
            'order'=>$state['order']??null,'published_at'=>gmdate('c')]);
        releaseRemove($this->private.'/pending.json');
    }

    protected function ready(string $version,?string $entry,bool $socket): void
    {
        $requiresInbox=version_compare($version,'2.31.188','>=');
        $inboxVerified=false;
        if($requiresInbox&&$entry===null)throw new RuntimeException('falta la huella para verificar Bandeja por HTTPS');
        for($attempt=0;$attempt<3;++$attempt){
            if($entry!==null){
                $time=(string)time();
                [$code,$body]=$this->http('/release-health.php',['X-Zynko-Release-Time: '.$time,
                    'X-Zynko-Release-Signature: '.ZynkoDeploymentHealth::signature($this->env['APP_KEY'],$time)]);
                $data=json_decode($body,true);
                $webPhp=(string)($data['php']??'');
                $inboxVerified=in_array($data['inbox']??null,['message-read','schema-only'],true);
                $ok=$code===200&&($data['version']??null)===$version&&($data['entry']??null)===$entry
                    &&preg_match('/^8\.5\.[0-9]+$/D',$webPhp)&&version_compare($webPhp,'8.5.13','>=')
                    &&(!$requiresInbox||$inboxVerified);
            }else{
                [$code]=$this->http('/');
                $ok=$code===200&&ZynkoDeploymentHealth::version($this->live)===$version;
            }
            if($ok){
                $assetHelper=$this->live.'/app/Support/InboxAssets.php';
                if(is_file($assetHelper)){
                    // A failed release can restore a different helper at the same path.
                    // Read each installed revision in an isolated process, free of PHP class and static state.
                    $inventory=$this->required([PHP_BINARY,'-r',
                        'require $argv[1]."/app/Support/InboxAssets.php"; echo json_encode([InboxAssets::version($argv[1]),InboxAssets::hashes($argv[1])], JSON_THROW_ON_ERROR);',
                        $this->live],'inventario instalado de Bandeja');
                    [$versionHash,$hashes]=json_decode($inventory,true,512,JSON_THROW_ON_ERROR);
                    if(($data['inbox_assets']??null)!==$versionHash)
                        throw new RuntimeException('La sonda HTTPS de PHP no confirma el conjunto instalado de Bandeja.');
                    foreach($hashes as $path=>$hash){
                        [$status,$bytes]=$this->http('/'.$path.'?v='.$versionHash);
                        if($status!==200||!hash_equals($hash,hash('sha256',$bytes)))
                            throw new RuntimeException('El dominio sirve un recurso de Bandeja distinto al instalado: '.$path);
                    }
                }
                if($socket)$this->verifySocket(true);
                return;
            }
            if($attempt<2)sleep(2);
        }
        if($requiresInbox&&!$inboxVerified)throw new RuntimeException('no se confirmó la lectura funcional de Bandeja por HTTPS');
        throw new RuntimeException('verificación PHP, HTTPS o base por el dominio');
    }

    protected function verifySocket(bool $public): void
    {
        if($public){
            $result=ZynkoWebSocketProbe::check('wss://'.substr($this->base,8).'/ws',$this->env['APP_KEY']);
            if(($result['state']??'')!=='authenticated')throw new RuntimeException('WSS público: '.$result['state'].' HTTP '.$result['http']);
        }else{
            $this->required([PHP_BINARY,$this->live.'/bin/websocket-probe.php'],'handshake WebSocket interno');
        }
    }

    protected function http(string $path,array $headers=[]): array
    {
        $body='';
        $status=$this->requestHttps($path,$headers,static function($ch,string $chunk)use(&$body):int{
            if(strlen($body)+strlen($chunk)>2*1024*1024)return 0;
            $body.=$chunk;
            return strlen($chunk);
        });
        return [$status,$body];
    }

    protected function verifyStaticDelta(array $entries,string $active='new'): void
    {
        $other=$active==='new'?'old':'new';
        foreach($entries as $path=>$entry){
            if($entry['old']===$entry['new']
                ||!preg_match('~^public/(?!uploads/|storage/)(?:[^.][^/]*/)*[^.][^/]*\.(?:css|js|mjs|json|webmanifest|html|svg|png|jpe?g|webp|avif|gif|ico|woff2?|ttf|otf|eot|ogg|mp3|mp4|wav|webm)$~Di',$path))continue;
            $target=releaseTarget($this->live,$path);
            clearstatcache(true,$target);
            $url='/'.implode('/',array_map('rawurlencode',explode('/',substr($path,7))));
            $expected=$entry[$active];
            if($expected===null){
                [$status,$hash]=$this->staticDigest($url,2*1024*1024);
                if(!in_array($status,[200,403,404,410],true)||($status===200&&hash_equals($entry[$other],$hash))){
                    throw new RuntimeException('HTTPS no confirma el retiro del recurso: '.$path.' (HTTP '.$status.').');
                }
                continue;
            }
            $mtime=filemtime($target);
            $size=filesize($target);
            if($mtime===false||$size===false)throw new RuntimeException('No se pudo verificar el recurso publicado: '.$path);
            foreach([$url=>'canónica',$url.'?v='.$mtime=>'versionada'] as $variant=>$label){
                [$status,$hash]=$this->staticDigest($variant,max($size,4096));
                if($status!==200||!hash_equals($expected,$hash)){
                    throw new RuntimeException('HTTPS sirve un recurso distinto a la revisión activa ('.$label.', HTTP '.$status.'): '.$path);
                }
            }
        }
    }

    protected function staticDigest(string $path,int $limit): array
    {
        $hash=hash_init('sha256');
        $received=0;
        $status=$this->requestHttps($path,['Accept-Encoding: identity'],static function($ch,string $chunk)use($hash,$limit,&$received):int{
            $size=strlen($chunk);
            $received+=$size;
            if($received>$limit)return 0;
            hash_update($hash,$chunk);
            return $size;
        });
        return [$status,hash_final($hash)];
    }

    private function requestHttps(string $path,array $headers,callable $receive): int
    {
        $handle=curl_init($this->base.$path);
        curl_setopt_array($handle,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,
            CURLOPT_HTTPHEADER=>['Cache-Control: no-cache',...$headers],CURLOPT_WRITEFUNCTION=>$receive]);
        $ok=curl_exec($handle);
        return $ok===false?0:(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
    }

    protected function database(): PDO { return ZynkoDeploymentHealth::database($this->env); }
    protected function waitForWriters(int $seconds): void { sleep($seconds); }

    protected function publish(string $phase,string $job,string $sha): void
    {
        $drain=$phase==='rollback'?$this->policy['drain_seconds']:0;
        $arguments=[PHP_BINARY,$this->source.'/bin/cpanel-release.php',$phase,$this->live,$job,$sha,(string)$drain];
        if($phase==='prepare')array_push($arguments,$this->origin,$this->deletionPlans());
        $this->required($arguments,'publicador '.$phase,180+$drain);
    }

    private function workerChecks(string $job,string $version,?string $entry): bool
    {
        $errors=[];
        $running=false;
        $checks=[
            'backup'=>fn()=>$this->verifyBackupTools($job),
            'https'=>fn()=>$this->ready($version,$entry,false),
            'filesystem'=>function()use($job){
                foreach(['','public','storage','bin','app','database','vendor'] as $dir){
                    $path=$dir===''?$this->live:releaseTarget($this->live,$dir);
                    $probe=$path.'/.zynko-release-'.bin2hex(random_bytes(12));
                    $stream=@fopen($probe,'xe');
                    if(!$stream)throw new DomainException('Directorio de publicación no escribible: /'.$dir);
                    fclose($stream);
                    releaseRemove($probe);
                }
                foreach(['storage','public/uploads'] as $dir){
                    $path=releaseTarget($this->live,$dir);
                    if(!is_dir($path))continue;
                    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS)) as $file){
                        if($file->isLink()||!$file->isFile())continue;
                        $stream=@fopen($file->getPathname(),'rb');
                        if(!$stream)throw new DomainException('Archivo persistente no legible en '.$dir);
                        fclose($stream);
                    }
                }
                $test=$job.'/atomic-check';
                try{releaseWrite($test,'a');releaseWrite($test,'b');}
                finally{releaseRemove($test);}
            },
            'daemon'=>function()use(&$running){
                [$code,$detail]=$this->ws('status');
                $running=$code===0;
                if(!$running&&($this->order!==null||$code!==3||!is_file($this->live.'/storage/websocket.manual-stop'))){
                    throw new DomainException("WebSocket status ($code) ".$detail);
                }
            },
            'internal'=>fn()=>$this->verifySocket(false),
            'wss'=>fn()=>$this->verifySocket(true),
        ];
        foreach($checks as $name=>$check){
            if(in_array($name,['internal','wss'],true)&&!$running&&!isset($errors['daemon']))continue;
            try{
                $check();
                $this->log($job,'worker_check',['check'=>$name,'ok'=>true]);
            }catch(Throwable $error){
                $errors[$name]=$error instanceof UnexpectedValueException?'Directorio persistente no accesible':$this->reason($error);
                $this->log($job,'worker_check',['check'=>$name,'ok'=>false,'reason'=>$errors[$name]]);
            }
        }
        if($errors)throw new DomainException(implode(' | ',$errors));
        return $running;
    }

    protected function ws(string $action): array
    {
        [$code,$output,$diagnostic]=$this->command(['/bin/bash',$this->source.'/bin/manage-websocket.sh',$action,'--cpanel-deployment'],35);
        $detail=self::websocketDiagnostic($output,$diagnostic);
        if($this->currentJob)$this->log($this->currentJob,'websocket',['action'=>$action,'code'=>$code,'detail'=>$detail]);
        return [$code,$detail];
    }

    public static function websocketDiagnostic(string $output,string $diagnostic): string
    {
        // Only project known protocol fields. Raw process output stays private.
        preg_match_all('/^(?:CHECK tcp=(?:open|closed) owned=\d+ signal=(?:allowed|denied|unverified) probe=[a-z_]+$|CHECK runtime=refresh$|RUNNING pid=\d+|STOPPED|BROKEN|CONFLICT [a-z-]+(?: reason=[a-z-]+ pid=\d+ main=\d+)?|BUSY|ERROR [a-z-]+)/m',$output,$matches);
        return str_replace('=',':',implode(' ',[...array_slice($matches[0],-5),$diagnostic]));
    }

    private function wsRequired(string $action): string
    {
        [$code,$detail]=$this->ws($action);
        if($code!==0)throw new DomainException("WebSocket $action ($code) ".$detail);
        return $detail;
    }

    protected function command(array $args,int $timeout,?string $output=null,?array $environment=null,?string $cwd=null): array
    {
        $out=$output!==null?fopen($output,'wb'):tmpfile();
        $errors=tmpfile();
        try{
            if(!$out||!$errors)throw new RuntimeException('no se pudo preparar la salida privada');
            // Regular files keep a full stderr pipe from blocking the child. Never log raw subprocess output.
            $process=@proc_open($args,[0=>['pipe','r'],1=>$out,2=>$errors],$pipes,$cwd??$this->source,$environment,['bypass_shell'=>true]);
            if(!is_resource($process))return [127,'','no se pudo iniciar el ejecutable',false];
            fclose($pipes[0]);
            $deadline=hrtime(true)+$timeout*1_000_000_000;
            $timedOut=false;
            do{
                $status=proc_get_status($process);
                if(!$status['running'])break;
                if(hrtime(true)>=$deadline){
                    $timedOut=true;
                    proc_terminate($process,9);
                    break;
                }
                usleep(100000);
            }while(true);
            $closeCode=proc_close($process);
            $code=$status['exitcode']>=0?$status['exitcode']:$closeCode;
            rewind($errors);
            $stderr=(string)stream_get_contents($errors,8192);
            $diagnostic=$this->childDiagnostic($stderr);
            if(($args[1]??null)===$this->source.'/bin/cpanel-release.php' && preg_match('/^ERROR (.+)\R?$/D',$stderr,$detail)){
                $diagnostic=ReleaseMailbox::safeMessage($detail[1]);
            }
            if($timedOut){
                $code=124;
                $diagnostic='tiempo de espera agotado';
            }elseif($status['signaled']){
                $code=128+(int)$status['termsig'];
                $diagnostic='el proceso terminó por señal '.(int)$status['termsig'];
            }elseif($code<0){
                $code=125;
                $diagnostic='PHP no pudo confirmar el código de salida';
            }
            if($output===null)rewind($out);
            $result=$output===null?(string)stream_get_contents($out,262145):'';
            return [$code,substr($result,0,262144),$diagnostic,strlen($result)>262144];
        }finally{
            if(is_resource($out))fclose($out);
            if(is_resource($errors))fclose($errors);
        }
    }

    private function childDiagnostic(string $stderr): string
    {
        if(trim($stderr)==='')return 'sin stderr';
        return match(true){
            (bool)preg_match('/no crontab for\b/i',$stderr)=>'la cuenta no tiene crontab',
            (bool)preg_match('/pam\b|authentication failure/i',$stderr)=>'autenticación del sistema rechazada',
            (bool)preg_match('/permission denied|operation not permitted|access denied|not allowed/i',$stderr)=>'acceso rechazado por el ejecutable',
            (bool)preg_match('/file not found|no such file|not found/i',$stderr)=>'archivo o ejecutable no disponible en el entorno',
            default=>'el ejecutable escribió en stderr',
        };
    }

    private function commandFailure(string $label,int $code,string $diagnostic): string
    {
        return $label.' (estado '.$code.': '.$diagnostic.')';
    }

    private function required(array $args,string $label,int $timeout=45,?string $output=null): string
    {
        [$code,$text,$diagnostic]=$this->command($args,$timeout,$output);
        if($code!==0)throw new RuntimeException($this->commandFailure($label,$code,$diagnostic));
        return $text;
    }

    private function readState(string $name): ?array
    {
        $file=releaseTarget($this->private,$name.'.json');
        return is_file($file)?json_decode(releaseRead($file),true,512,JSON_THROW_ON_ERROR):null;
    }

    private function saveState(string $name,array $state): void
    {
        releaseWrite(releaseTarget($this->private,$name.'.json'),json_encode($state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
    }

    private function jobPath(array $state): string { return releaseTarget($this->private,$state['job']); }

    private function log(string $job,string $event,array $details=[]): void
    {
        $row=json_encode(['at'=>gmdate('c'),'event'=>$event]+$details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(file_put_contents($job.'/events.jsonl',$row."\n",FILE_APPEND|LOCK_EX)===false)throw new RuntimeException('registro privado de publicación');
    }

    private function reason(Throwable $error): string
    {
        if($error instanceof PDOException)return 'La operación de base devolvió un error (SQLSTATE '.$error->getCode().').';
        if($error instanceof RuntimeException||$error instanceof DomainException)return $error->getMessage();
        return 'No se completó la operación ('.get_class($error).').';
    }
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;

try{
    $operation=$argv[1]??'';
    if(!in_array($operation,['--deploy','--recover','--enroll-writers','--consume','--check-executor','--check-candidate','--check-supervisor','--status'],true))throw new DomainException('Operación de despliegue no válida.');
    if(PHP_OS_FAMILY!=='Linux'||!function_exists('posix_geteuid')||posix_geteuid()===0)throw new DomainException('Ejecuta desde la cuenta cPanel de ZYNKO, sin root.');
    if(PHP_VERSION_ID<80513||PHP_VERSION_ID>=80600||realpath(PHP_BINARY)!==realpath('/opt/cpanel/ea-php85/root/usr/bin/php'))throw new DomainException('WEB01 requiere el PHP 8.5 autorizado de EasyApache.');
    $home=releasePath((string)getenv('HOME'));
    $source=releasePath($home.'/repositories/zynko');
    $live=releasePath($home.'/public_html/zynkocloud.app');
    if($source!==releasePath(dirname(__DIR__))||fileowner($source)!==posix_geteuid()||fileowner($live)!==posix_geteuid())throw new DomainException('El checkout y el sitio deben pertenecer a esta cuenta de cPanel.');
    $config=zynkoEnvFile($source);
    $policyPath=releaseTarget($home,'credentials/zynko/deploy.json');
    if($config!==$home.'/credentials/zynko/.env'||!is_file($policyPath)||(fileperms($policyPath)&0077)||fileowner($policyPath)!==posix_geteuid())throw new DomainException('Falta la configuración privada inicial de despliegue (deploy.json, permisos 0600).');
    $env=parse_ini_file($config,false,INI_SCANNER_RAW);
    if(!is_array($env)||rtrim((string)($env['APP_URL']??''),'/')!=='https://zynkocloud.app'||!preg_match('/^[A-Za-z0-9_]+$/D',$env['DB_DATABASE']??''))throw new DomainException('La configuración privada no corresponde a ZYNKO en WEB01.');
    $policy=json_decode(releaseRead($policyPath),true,512,JSON_THROW_ON_ERROR);
    if($operation==='--status'&&!is_dir($home.'/credentials/zynko/releases'))throw new DomainException('Registro privado no disponible.');
    $deployment=new ZynkoCpanelDeployment($source,$live,$home,$env,$policy);
    if($operation==='--enroll-writers'){
        $limit=filter_var($argv[2]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>175]]);
        if($limit===false||($argv[3]??null)!=='--confirm-exclusive-writers'){
            throw new DomainException('Confirma el límite PHP-FPM y el inventario de escritores según la guía de WEB01.');
        }
        $deployment->enroll($limit);
    }elseif($operation==='--recover'){
        // Preserve the enrolled Cron and its independent lock proof.
        if(is_file($home.'/credentials/zynko/releases/executor.key'))$deployment->heartbeat();
        else $deployment->execute(true);
    }else{
        $dir=$home.'/credentials/zynko/releases';
        $queue=new ReleaseMailbox($dir,'zynko:'.$source.':'.$live);
        $authorizedHead=static function()use($source):string{
            $head=trim(releaseGit($source,'rev-parse','HEAD'));
            if(trim(releaseGit($source,'symbolic-ref','HEAD'))!=='refs/heads/main'
                ||trim(releaseGit($source,'rev-parse','refs/remotes/origin/main'))!==$head){
                throw new DomainException('Se requiere main sincronizado con origin/main.');
            }
            return $head;
        };
        if($operation==='--status')exit($deployment->status($queue,$argv[2]??'',$argv[3]??null));
        if(in_array($operation,['--deploy','--check-supervisor'],true)){
            if(releaseGit($source,'status','--porcelain','--untracked-files=normal')!=='')throw new DomainException('Staging contiene cambios locales.');
            $head=$authorizedHead();
            $order=ReleaseOrder::capture($dir,$source,$policy,$head);
            exit($queue->submit($head,static function(string $sha)use($deployment,$authorizedHead){
                $deployment->confirmedActive($sha);
                if($authorizedHead()!==$sha)throw new DomainException('HEAD cambió durante la publicación. Verifica el recibo.');
            },$operation==='--deploy'?'deploy':'verify',binding:$order['binding']));
        }
        if($operation==='--check-candidate'){
            $deployment->checkCandidate($authorizedHead());
            exit(0);
        }
        if($operation==='--check-executor'){
            $authorizedHead();
            (new ZynkoCpanelWriterContract($dir,$source,$live,$env['DB_DATABASE']))->verify($policy['drain_seconds']);
            if($policy['drain_seconds']!==130||$policy['allow_additive']!==false||($policy['diagnose_only']??false))throw new DomainException('Revisa la política privada de WEB01.');
            echo "OK contrato, política y clave del ejecutor\n";
            exit(0);
        }
        if(!preg_match('~/zynko-release[.]service$~m',releaseRead('/proc/self/cgroup')))throw new DomainException('Se requiere la unidad dedicada de publicación.');
        $check=releaseTarget($dir,'check-supervisor');
        if(is_file($check)&&!is_file($dir.'/pending.json')&&!is_file($dir.'/claimed.json')&&!is_file($dir.'/request.json')){
            $authorizedHead();
            $deployment->verifySupervisor();
            releaseRemove($check);
            exit(0);
        }
        exit($queue->consume(function(string $sha,string $id,?string $binding)use($deployment,$live,$policy,$authorizedHead){
            $deployment->acceptRequest($sha,$id,$binding);
            if(!hash_equals($sha,$authorizedHead()))throw new DomainException('El SHA solicitado ya no es el candidato autorizado.');
            if(!is_file($live.'/storage/websocket.systemd'))throw new DomainException('Supervisor de ZYNKO no habilitado.');
            $deployment->execute(false,$sha);
            if($policy['diagnose_only']??false)throw new DomainException('Solo diagnóstico. No se publicó.');
            $deployment->confirmedActive($sha);
        },fn()=>$deployment->execute(true,null,false),function(string $sha,string $id,?string $binding)use($deployment,$authorizedHead,$live,$policy){
            $deployment->acceptRequest($sha,$id,$binding);
            if($authorizedHead()!==$sha||!is_file($live.'/storage/websocket.systemd'))throw new DomainException('Candidato o supervisor inválido.');
            if($policy['drain_seconds']!==130||$policy['allow_additive']!==false||($policy['diagnose_only']??false))throw new DomainException('Revisa la política privada de WEB01.');
            $deployment->checkCandidate($sha);
            return $deployment->verifySupervisor();
        }));
    }
}catch(Throwable $error){
    $diagnostic=ReleaseMailbox::diagnostic($error);
    fwrite(($operation??null)==='--deploy'?STDOUT:STDERR,'ERROR '.$diagnostic.PHP_EOL);
    exit(1);
}
