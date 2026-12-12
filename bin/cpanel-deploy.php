<?php
declare(strict_types=1);

require_once __DIR__.'/cpanel-release.php';
require_once __DIR__.'/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/DeploymentHealth.php';
require_once __DIR__.'/../app/Support/DeploymentMigrations.php';
require_once __DIR__.'/../app/Support/WebSocketRuntime.php';
require_once __DIR__.'/../app/Support/WebSocketProbe.php';
require_once __DIR__.'/../app/Support/MaintenanceMode.php';

class ZynkoCpanelDeployment
{
    private const TASKS=['service-monitor','campaign-dispatch','email-inbound-poll','nivo-knowledge-sync','nivo-rag-sync'];
    private const KNOWN=['2.31.169'=>'4486a4a','2.31.170'=>'c00b719'];
    private string $private;
    private string $base;
    private string $config;
    private string $configHash;
    private array $logs=[];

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
    }

    public function execute(bool $onlyRecovery=false): void
    {
        $started=time();
        $lock=fopen(releaseTarget($this->live,'storage/deployment.orchestration.lock'),'c+e');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){
            if(is_resource($lock))fclose($lock);
            if($onlyRecovery)return;
            throw new DomainException('Ya hay una publicación en curso.');
        }
        $writers=[];$job=null;$pending=null;$windowStarted=false;
        try{
            $pending=$this->readState('pending');
            if($pending!==null){
                $job=$this->jobPath($pending);
                $writers=$this->lockWriters($pending['locks']);
                $this->recover($pending);
                if($onlyRecovery)return;
                throw new DomainException('Se recuperó una ventana anterior. Revisa su resultado antes de iniciar una nueva publicación.');
            }
            if($onlyRecovery)return;
            [$sha,$from,$to,$origin,$active]=$this->identify();
            if(($active['sha']??null)===$sha){
                $this->assertActive($active);
                $manifest=json_decode(releaseRead($this->jobPath($active).'/release.json'),true,512,JSON_THROW_ON_ERROR);
                foreach($manifest['entries'] as $path=>$entry){
                    $target=releaseTarget($this->live,$path);
                    if(!is_file($target)||hash_file('sha256',$target)!==$entry['new'])throw new DomainException('El archivo activo difiere del plan verificado: '.$path);
                }
                $this->ready($to,$active['entry'],$active['ws']);
                echo "OK $to $sha ya está publicado y verificado.\n";
                return;
            }
            $job=$this->private.'/'.gmdate('Ymd-His').'-'.substr($sha,0,12).'-'.bin2hex(random_bytes(3));
            if(!mkdir($job,0700))throw new RuntimeException('Directorio de ventana');
            $this->log($job,'identified',['from'=>$from,'to'=>$to,'commit'=>$sha,'previous'=>$origin]);
            $locks=$this->cronLocks();
            if(ZynkoMaintenanceMode::active($this->live))throw new DomainException('La instalación ya está en mantenimiento.');
            $this->verifyHandlers($origin);
            $this->dependencies($job);
            $this->required([PHP_BINARY,$this->source.'/bin/security-preflight.php','--runtime-only'],'preflight de entorno');
            $this->required([PHP_BINARY,$this->live.'/bin/security-preflight.php'],'preflight del sitio actual');
            $db=$this->database();
            if(ZynkoDeploymentMigrations::setting($db,'crypto_credentials_v2')!=='1')throw new DomainException('El recifrado histórico requiere una ventana especial.');
            $steps=ZynkoDeploymentMigrations::plan($db,$this->source,$this->live,$from,$this->policy['allow_additive']);
            // A missing tool must fail before freeze, even on a code-only release.
            $this->required(['/usr/bin/mariadb-dump','--version'],'mariadb-dump');
            $this->required(['/bin/tar','--version'],'tar');
            [$socketCode]=$this->ws('status');
            $running=$socketCode===0;
            if(!$running&&($socketCode!==3||!is_file($this->live.'/storage/websocket.manual-stop')))throw new DomainException('El estado inicial de WebSocket requiere revisión.');
            $this->ready($from,$active['entry']??null,$running);
            $restart=$running&&($steps||ZynkoWebSocketRuntime::fingerprint($this->source,$this->env)!==ZynkoWebSocketRuntime::fingerprint($this->live,$this->env));
            $this->publish('prepare',$job,$sha);
            $plan=json_decode(releaseRead($job.'/release.json'),true,512,JSON_THROW_ON_ERROR);
            if($plan['commit']!==$sha)throw new DomainException('Staging cambió mientras se preparaba el candidato.');
            if(disk_free_space($job)<128*1024*1024||disk_free_space($this->live)<128*1024*1024){
                throw new DomainException('No hay espacio de reserva suficiente después de preparar el plan.');
            }
            $delta=count(array_filter($plan['entries'],static fn(array $entry):bool=>$entry['old']!==$entry['new']));
            $this->log($job,'prepared',['files'=>$delta,'migrations'=>array_column($steps,'id'),'restart_ws'=>$restart]);
            $writers=$this->lockWriters($locks);
            if($this->cronLocks()!==$locks)throw new DomainException('Los cron de ZYNKO cambiaron durante la preparación.');
            $pending=['sha'=>$sha,'job'=>basename($job),'from'=>$from,'to'=>$to,'entry'=>hash_file('sha256',$this->source.'/public/index.php'),
                'previous_entry'=>$active['entry']??null,'previous_db_version'=>ZynkoDeploymentMigrations::setting($db,'app_version'),
                'ws'=>$running,'restart'=>$restart,'locks'=>$locks,'phase'=>'freezing','started'=>$started];
            $this->saveState('pending',$pending);
            $windowStarted=true;
            $this->publish('freeze',$job,$sha);
            [$status,$body]=$this->http('/');
            if($status!==503||!str_contains($body,'Estamos mejorando tu experiencia'))throw new RuntimeException('mantenimiento HTTP');
            $this->log($job,'maintenance_verified');
            if($restart)$this->wsRequired('stop');
            $this->waitForWriters($this->policy['drain_seconds']);
            if(hash_file('sha256',$this->config)!==$this->configHash)throw new RuntimeException('La configuración privada cambió durante la ventana.');
            $this->backup($job);
            $this->log($job,'backup_verified');
            ZynkoDeploymentMigrations::apply($db,$steps);
            $this->log($job,'schema_verified',['applied'=>array_column($steps,'id')]);
            if($this->candidateCommit()!==$sha)throw new RuntimeException('Staging cambió durante la ventana.');
            $this->publish('publish',$job,$sha);
            $this->publish('verify',$job,$sha);
            $this->required([PHP_BINARY,$this->live.'/bin/security-preflight.php'],'preflight de la publicación');
            if($restart)$this->wsRequired('start');
            if($running)$this->verifySocket(false);
            $this->publish('resume',$job,$sha);
            $this->ready($to,$pending['entry'],$running);
            $pending['phase']='healthy';
            $this->saveState('pending',$pending);
            $this->finish($pending);
            echo "OK $to $sha publicado y verificado.\n";
        }catch(Throwable $error){
            if($job!==null){try{$this->log($job,'failed',['reason'=>$this->reason($error),'duration'=>time()-$started]);}catch(Throwable){}}
            if($windowStarted&&is_file($this->private.'/pending.json')){
                try{$this->recover($pending);}catch(Throwable $recovery){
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
        if(trim(releaseGit($this->source,'diff','--name-only','--diff-filter=D','--no-renames',$origin,$sha,'--','app','bin','database','public','routes','websocket','bridge'))!==''){
            throw new DomainException('La versión contiene eliminaciones de archivos de aplicación que requieren un plan revisado.');
        }
        return [$sha,$from,$to,$origin,$active];
    }

    protected function candidateCommit(): string { return trim(releaseGit($this->source,'rev-parse','HEAD')); }

    private function assertActive(array $active): void
    {
        if(ZynkoDeploymentHealth::version($this->live)!==$active['to']||hash_file('sha256',$this->live.'/public/index.php')!==$active['entry']){
            throw new DomainException('Los archivos activos difieren del registro de publicación.');
        }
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

    protected function cronLocks(): array
    {
        $binary=$this->crontabBinary();
        // Read as the effective account, without relying on shell startup or its PATH.
        $environment=['HOME'=>$this->home,'PATH'=>'/bin:/usr/bin','LC_ALL'=>'C'];
        [$code,$cron,$diagnostic,$truncated]=$this->command([$binary,'-l'],10,null,$environment,$this->home);
        if($code!==0){
            $account=function_exists('posix_getpwuid')&&function_exists('posix_geteuid')?posix_getpwuid(posix_geteuid()):false;
            $shell=match(basename($account['shell']??'')){
                'jailshell'=>'jailshell',
                'noshell'=>'noshell',
                ''=>'desconocido',
                default=>'shell estándar',
            };
            throw new RuntimeException($this->commandFailure('lectura de cron '.$binary,$code,$diagnostic).'. Shell de la cuenta: '.$shell.'.');
        }
        if($truncated)throw new DomainException('No se pudo verificar el crontab completo. No se abrió la ventana.');
        $locks=[];$guard=0;
        foreach(preg_split('/\R/',$cron) as $line){
            if(trim($line)===''||str_starts_with(ltrim($line),'#'))continue;
            if(preg_match('~^\s*(?:\*\s+){5}/bin/bash\s+[\'"]?'.preg_quote($this->source.'/bin/cpanel-deploy.sh','~').'[\'"]?\s+--recover(?:\s|$)~',$line))++$guard;
            if(!str_contains($line,$this->live))continue;
            $task=null;
            foreach(self::TASKS as $name)if(str_contains($line,$this->live.'/bin/'.$name.'.php')){$task=$name;break;}
            if(!$task||isset($locks[$task])||!preg_match('~^\s*(?:[0-9*,/\-]+\s+){5}[\'"]?(?:/usr)?/bin/flock[\'"]?\s+-n\s+-o\s+[\'"]?'.preg_quote($this->live.'/storage/'.$task.'.lock','~').'[\'"]?\s+~',$line)){
                throw new DomainException('Un cron de ZYNKO no usa su bloqueo exclusivo o está duplicado. Revisa solo los cron de esta instalación.');
            }
            $locks[$task]='storage/'.$task.'.lock';
        }
        if($guard!==1||!isset($locks['service-monitor']))throw new DomainException('Se requiere un monitor ZYNKO protegido y una tarea de rescate instalada una sola vez.');
        return array_values($locks);
    }

    protected function crontabBinary(): string
    {
        foreach(['/bin/crontab','/usr/bin/crontab'] as $binary){
            if(is_file($binary)&&is_executable($binary))return $binary;
        }
        throw new DomainException('crontab no está disponible para la cuenta de cPanel en /bin ni /usr/bin.');
    }

    private function lockWriters(array $paths): array
    {
        $handles=[];$deadline=microtime(true)+12;
        foreach($paths as $path){
            $handle=fopen(releaseTarget($this->live,$path),'c+e');
            if(!$handle)throw new DomainException('No se pudo bloquear un cron de ZYNKO.');
            while(!flock($handle,LOCK_EX|LOCK_NB)){
                if(microtime(true)>=$deadline)throw new DomainException('Una tarea de ZYNKO sigue ejecutándose. Intenta publicar después de que termine.');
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
        if(!$matching||($recorded!==$lock&&!($recorded===null&&$sameAsLive))){
            $this->required([PHP_BINARY,$composer,'--working-dir='.$this->source,'install','--no-dev','--no-interaction','--prefer-dist','--no-plugins','--no-scripts'],'instalación Composer',180);
            $this->log($job,'composer_installed');
        }
        $this->required([PHP_BINARY,$composer,'--working-dir='.$this->source,'check-platform-reqs','--no-dev'],'dependencias Composer');
        if(!$this->installedComposerMatchesLock())throw new DomainException('Composer no dejó los paquetes que exige el lock.');
        if($recorded!==$lock)releaseWrite($stamp,$lock."\n");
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

    protected function backup(string $job): void
    {
        $options="[client]\n";
        foreach(['host'=>'DB_HOST','port'=>'DB_PORT','user'=>'DB_USERNAME','password'=>'DB_PASSWORD'] as $name=>$key){
            $value=(string)($this->env[$key]??($name==='port'?'3306':''));
            if(strpbrk($value,"\r\n\0")!==false)throw new DomainException('Configuración de respaldo incompatible.');
            $options.=$name.'="'.addcslashes($value,"\\\"")."\"\n";
        }
        $client=$job.'/db-client.cnf';
        releaseWrite($client,$options);
        $sql=$job.'/database-before.sql';
        try{
            $this->required(['/usr/bin/mariadb-dump','--defaults-extra-file='.$client,'--single-transaction','--quick','--skip-lock-tables','--hex-blob','--routines','--events','--triggers','--databases',(string)$this->env['DB_DATABASE']],'respaldo de base',300,$sql);
        }finally{releaseRemove($client);}
        $stream=fopen($sql,'rb');
        if(!$stream||filesize($sql)<1024)throw new RuntimeException('respaldo SQL incompleto');
        fseek($stream,-min(8192,filesize($sql)),SEEK_END);
        $tail=stream_get_contents($stream);fclose($stream);
        if(!str_contains($tail,'-- Dump completed'))throw new RuntimeException('el respaldo SQL no terminó');
        $persist=array_values(array_filter(['storage','public/uploads','.user.ini','public/.user.ini','bridge/whatsapp-qr/sessions'],fn(string $path):bool=>file_exists($this->live.'/'.$path)));
        $archive=$job.'/persistent-before.tar';
        $this->required(['/bin/tar','-C',$this->live,'-cf',$archive,'--',...$persist],'respaldo de archivos persistentes',300);
        $this->required(['/bin/tar','-tf',$archive],'integridad del respaldo persistente',120);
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

    private function recover(array $state): void
    {
        $job=$this->jobPath($state);
        if($state['phase']==='healthy'){
            $healthy=false;
            try{$this->ready($state['to'],$state['entry'],$state['ws']);$healthy=true;}catch(Throwable){}
            if($healthy){$this->finish($state);return;}
        }
        if(!is_file($job.'/backup.sha256')){
            foreach(['database-before.sql','persistent-before.tar','db-client.cnf'] as $partial)releaseRemove(releaseTarget($job,$partial));
        }
        $plan=json_decode(releaseRead($job.'/release.json'),true,512,JSON_THROW_ON_ERROR);
        if(!in_array($plan['phase'],['prepared','recovered'],true)){
            if($state['restart']&&$plan['phase']!=='frozen'){
                [$code]=$this->ws('status');
                if(in_array($code,[0,4,5],true)){
                    try{$this->wsRequired('stop');}catch(RuntimeException){$this->log($job,'websocket_stop_unconfirmed');}
                }
            }
            if($plan['phase']!=='restored')$this->publish('rollback',$job,$state['sha']);
            $this->publish('verify',$job,$state['sha']);
            $this->publish('resume',$job,$state['sha']);
        }
        // Approved migrations are backward compatible. Never import a backup over later writes.
        try{
            $db=$this->database();
            if($state['previous_db_version']!==null){
                $q=$db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='app_version' AND setting_value=?");
                $q->execute([$state['previous_db_version'],$state['to']]);
            }
            if($state['restart']){
                try{$this->wsRequired('start');}catch(RuntimeException $error){
                    // The site was originally running. Allow its existing monitor to recover it.
                    releaseRemove(releaseTarget($this->live,'storage/websocket.manual-stop'));
                    throw $error;
                }
            }
            $this->ready($state['from'],$state['previous_entry'],$state['ws']);
        }catch(Throwable $error){
            $this->log($job,'reopened_verification_pending',['reason'=>$this->reason($error)]);
            releaseRemove($this->private.'/pending.json');
            throw new DomainException('El sitio anterior fue reabierto. Su salud o WebSocket requiere revisión.');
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
        $this->saveState('active',['sha'=>$state['sha'],'to'=>$state['to'],'entry'=>$state['entry'],'job'=>$state['job'],'ws'=>$state['ws']]);
        releaseRemove($this->private.'/pending.json');
    }

    protected function ready(string $version,?string $entry,bool $socket): void
    {
        for($attempt=0;$attempt<3;++$attempt){
            if($entry!==null){
                $time=(string)time();
                [$code,$body]=$this->http('/release-health.php',['X-Zynko-Release-Time: '.$time,
                    'X-Zynko-Release-Signature: '.ZynkoDeploymentHealth::signature($this->env['APP_KEY'],$time)]);
                $data=json_decode($body,true);
                $webPhp=(string)($data['php']??'');
                $ok=$code===200&&($data['version']??null)===$version&&($data['entry']??null)===$entry
                    &&preg_match('/^8\.5\.[0-9]+$/D',$webPhp)&&version_compare($webPhp,'8.5.13','>=');
            }else{
                [$code]=$this->http('/');
                $ok=$code===200&&ZynkoDeploymentHealth::version($this->live)===$version;
            }
            if($ok){if($socket)$this->verifySocket(true);return;}
            if($attempt<2)sleep(2);
        }
        throw new RuntimeException('verificación PHP, HTTPS o base por el dominio');
    }

    protected function verifySocket(bool $public): void
    {
        if($public){
            $result=ZynkoWebSocketProbe::check('wss://'.substr($this->base,8).'/ws',$this->env['APP_KEY']);
            if(($result['state']??'')!=='authenticated')throw new RuntimeException('handshake autenticado WSS público');
        }else{
            $this->required([PHP_BINARY,$this->live.'/bin/websocket-probe.php'],'handshake WebSocket interno');
        }
    }

    protected function http(string $path,array $headers=[]): array
    {
        $handle=curl_init($this->base.$path);$body='';
        curl_setopt_array($handle,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,
            CURLOPT_HTTPHEADER=>['Cache-Control: no-cache',...$headers],CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body):int{
                if(strlen($body)+strlen($chunk)>2*1024*1024)return 0;
                $body.=$chunk;return strlen($chunk);
            }]);
        $ok=curl_exec($handle);
        return [$ok===false?0:(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE),$body];
    }

    protected function database(): PDO { return ZynkoDeploymentHealth::database($this->env); }
    protected function waitForWriters(int $seconds): void { sleep($seconds); }

    protected function publish(string $phase,string $job,string $sha): void
    {
        $drain=$phase==='rollback'?$this->policy['drain_seconds']:0;
        $this->required([PHP_BINARY,$this->source.'/bin/cpanel-release.php',$phase,$this->live,$job,$sha,(string)$drain],'publicador '.$phase,180+$drain);
    }

    protected function ws(string $action): array { return $this->command(['/bin/bash',$this->live.'/bin/manage-websocket.sh',$action],35); }

    private function wsRequired(string $action): void
    {
        [$code]=$this->ws($action);
        if($code!==0)throw new RuntimeException('operación WebSocket '.$action);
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
            $diagnostic=$this->childDiagnostic((string)stream_get_contents($errors,8192));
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
    $operation=$argv[1]??'--deploy';
    if(!in_array($operation,['--deploy','--recover'],true))throw new DomainException('Operación de despliegue no válida.');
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
    (new ZynkoCpanelDeployment($source,$live,$home,$env,$policy))->execute($operation==='--recover');
}catch(Throwable $error){
    fwrite(STDERR,'ERROR '.(($error instanceof RuntimeException||$error instanceof DomainException)?$error->getMessage():'configuración o publicación no verificable').PHP_EOL);
    exit(1);
}
