<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Support/DeploymentWriterGate.php';

final class ZynkoCpanelWriterContract
{
    private const TASKS=['service-monitor','campaign-dispatch','email-inbound-poll','nivo-knowledge-sync','nivo-rag-sync'];
    private const PROOF_MAX_AGE=180;
    private string $file;
    private string $proof;

    public function __construct(private string $private,private string $source,private string $live,private string $database)
    {
        $this->file=releaseTarget($private,'writers.json');
        $this->proof=releaseTarget($private,'recovery-heartbeat.json');
    }

    public static function locks(): array
    {
        $locks=array_map(static fn(string $task): string=>'storage/'.$task.'.lock',self::TASKS);
        $locks[]=ZynkoDeploymentWriterGate::LOCK;
        return $locks;
    }

    public static function httpEntries(): array
    {
        return ['/', '/api.php','/webchat-api.php','/provider-webhook.php','/whatsapp-call-webhook.php','/monitor-agent.php','/channel-media.php','/install.php'];
    }

    // Only the explicit Terminal enrollment calls this. Scheduled execution and Deploy HEAD never read Cron.
    public function enroll(string $cron,int $phpLimit,int $drain): void
    {
        if($phpLimit<1||$phpLimit+5>$drain)throw new DomainException('La espera privada debe superar al límite PHP-FPM confirmado en al menos cinco segundos.');
        $jobs=[];$recovery=0;
        $quote=static fn(string $path):string=>'(?:"'.preg_quote($path,'~').'"|\''.preg_quote($path,'~').'\'|'.preg_quote($path,'~').')';
        $log='/[a-zA-Z0-9_./-]+';
        $redirect='(?:[ \t]*>>?[ \t]*(?:'.$log.'|\''.$log.'\'|"'.$log.'"))?(?:[ \t]+2>&1)?[ \t]*$';
        $flock='(?:'.$quote('/bin/flock').'|'.$quote('/usr/bin/flock').')';
        foreach(preg_split('/\R/',$cron) as $line){
            if(trim($line)===''||str_starts_with(ltrim($line),'#'))continue;
            if(str_contains($line,$this->source)){
                if(!preg_match('~^\s*(?:\*\s+){5}'.$quote('/bin/bash').'\s+'.$quote($this->source.'/bin/cpanel-deploy.sh').'\s+--recover'.$redirect.'~D',$line)){
                    throw new DomainException('Hay una tarea del checkout fuera del rescate autorizado.');
                }
                ++$recovery;
                continue;
            }
            if(!str_contains($line,$this->live))continue;
            $matched=false;
            foreach(self::TASKS as $task){
                $lock=$quote($this->live.'/storage/'.$task.'.lock');
                $script=$quote($this->live.'/bin/'.$task.'.php');
                if(!preg_match('~^\s*(?:[0-9*,/\-]+\s+){5}'.$flock.'\s+-n\s+-o\s+'.$lock.'\s+'.$quote(PHP_BINARY).'\s+'.$script.$redirect.'~D',$line))continue;
                if(isset($jobs[$task]))throw new DomainException('Hay una tarea duplicada de ZYNKO.');
                $jobs[$task]=true;
                $matched=true;
                break;
            }
            if(!$matched)throw new DomainException('Una tarea de ZYNKO no cumple el contrato de escritores.');
        }
        if($recovery!==1||!isset($jobs['service-monitor']))throw new DomainException('Se requiere un Service Monitor con flock -n -o y un solo rescate cada minuto.');
        $contract=$this->binding()+['fpm_limit'=>$phpLimit,'generation'=>bin2hex(random_bytes(16))];
        releaseWrite($this->file,json_encode($contract,JSON_THROW_ON_ERROR));
    }

    public function heartbeat(): void
    {
        if(!is_file($this->file))return;
        $contract=$this->contract();
        releaseWrite($this->proof,json_encode([
            'generation'=>$contract['generation'],'at'=>time(),'locks'=>$this->lockIdentities(),
        ],JSON_THROW_ON_ERROR));
    }

    public function verify(int $drain): void
    {
        $contract=$this->contract();
        if($contract['fpm_limit']+5>$drain)throw new DomainException('La espera privada ya no cubre el límite PHP-FPM del contrato.');
        $proof=$this->privateJson($this->proof,'Falta una ejecución reciente del cron de rescate tras el alta del contrato.');
        if(($proof['generation']??null)!==$contract['generation']||!is_int($proof['at']??null)
            ||$proof['at']>time()||time()-$proof['at']>self::PROOF_MAX_AGE||($proof['locks']??null)!==$this->lockIdentities()){
            throw new DomainException('El cron de rescate no confirmó recientemente los mismos archivos de bloqueo de ZYNKO.');
        }
    }

    private function binding(): array
    {
        return ['version'=>1,'source'=>$this->source,'live'=>$this->live,'database'=>$this->database];
    }

    private function contract(): array
    {
        $data=$this->privateJson($this->file,'Falta habilitar una vez el contrato de escritores desde Terminal de cPanel.');
        foreach($this->binding() as $key=>$value){
            if(($data[$key]??null)!==$value)throw new DomainException('El contrato de escritores pertenece a otro entorno.');
        }
        if(!is_int($data['fpm_limit']??null)||$data['fpm_limit']<1||!preg_match('/^[a-f0-9]{32}$/D',$data['generation']??'')){
            throw new DomainException('Contrato de escritores inválido.');
        }
        return $data;
    }

    private function lockIdentities(): array
    {
        $paths=[...self::locks(),'storage/deployment.orchestration.lock','storage/deployment.lock','storage/websocket.control.lock'];
        $identities=[];
        foreach($paths as $relative){
            $path=releaseTarget($this->live,$relative);
            $handle=@fopen($path,'c+e');
            if(!$handle)throw new DomainException('El cron y el worker necesitan acceso a los archivos de bloqueo de ZYNKO.');
            try{
                $stat=fstat($handle);
                if(!$stat||($stat['mode']&0170000)!==0100000)throw new DomainException('Archivo de bloqueo de ZYNKO inválido.');
                if(PHP_OS_FAMILY!=='Windows'&&($stat['uid']!==posix_geteuid()||($stat['mode']&0022)!==0)){
                    throw new DomainException('Un bloqueo de publicación tiene propietario o permisos inesperados.');
                }
                $identities[$relative]=[$stat['dev'],$stat['ino']];
            }finally{fclose($handle);}
        }
        return $identities;
    }

    private function privateJson(string $path,string $missing): array
    {
        clearstatcache(true,$path);
        if(!is_file($path))throw new DomainException($missing);
        if(PHP_OS_FAMILY!=='Windows'&&((fileperms($path)&0077)!==0||fileowner($path)!==posix_geteuid())){
            throw new DomainException('El contrato y su comprobante requieren archivos privados del propietario de ZYNKO.');
        }
        $value=json_decode(releaseRead($path),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($value))throw new DomainException('Contrato de escritores inválido.');
        return $value;
    }
}
