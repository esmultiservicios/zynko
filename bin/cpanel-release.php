<?php
declare(strict_types=1);

// File publication primitives used by the cPanel orchestrator and recovery.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
require_once __DIR__.'/ReleaseDeletions.php';

function releasePath(string $path): string
{
    $resolved = realpath($path);
    if ($resolved === false || !is_dir($resolved) || is_link($path)) {
        throw new RuntimeException('Se requiere un directorio real existente.');
    }
    return rtrim(str_replace('\\', '/', $resolved), '/');
}

function releaseInside(string $path, string $root): bool
{
    if (PHP_OS_FAMILY === 'Windows') { $path = strtolower($path); $root = strtolower($root); }
    return $path === $root || str_starts_with($path, $root.'/');
}

function releaseTarget(string $root, string $relative): string
{
    if (!preg_match('~^[A-Za-z0-9_.@/-]+$~D', $relative) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $relative)) {
        throw new RuntimeException('Ruta candidata no admitida.');
    }
    $path = $root;
    foreach (explode('/', $relative) as $part) {
        $path .= '/'.$part;
        if (is_link($path)) throw new RuntimeException('Enlace no admitido en '.$relative);
    }
    return $path;
}

function releaseWrite(string $path, string $bytes, int $mode = 0600, int $directoryMode = 0700): void
{
    $parent = dirname($path);
    if (!is_dir($parent)) {
        $previousMask=umask(0777 & ~$directoryMode);
        try {
            if (!mkdir($parent,$directoryMode,true)) throw new RuntimeException('No se pudo crear el directorio.');
        } finally {
            umask($previousMask);
        }
    }
    $tmp = $parent.'/.zynko-release-'.bin2hex(random_bytes(12));
    try {
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes) || !chmod($tmp, $mode) || !rename($tmp, $path)) {
            throw new RuntimeException('No se pudo publicar '.basename($path));
        }
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
}

function releaseRead(string $path): string
{
    $bytes = is_file($path) ? file_get_contents($path) : false;
    if ($bytes === false) throw new RuntimeException('Archivo requerido no legible: '.basename($path));
    return $bytes;
}

function releaseGit(string $root, string ...$args): string
{
    return releaseGitRun($root, [0], ...$args);
}

function releaseFileHash(string $path): ?string
{
    clearstatcache(true, $path);
    if (!is_link($path) && !file_exists($path)) return null;
    if (is_link($path) || !is_file($path) || ($hash = hash_file('sha256', $path)) === false) {
        throw new RuntimeException('No se pudo verificar un archivo regular: '.basename($path));
    }
    return $hash;
}

function releaseGitRun(string $root, array $accepted, string ...$args): string
{
    $git='git';
    if(PHP_OS_FAMILY==='Linux'){
        $git='';
        foreach(['/usr/bin/git','/bin/git','/usr/local/cpanel/3rdparty/bin/git'] as $path){
            if(is_file($path)&&is_executable($path)){$git=$path;break;}
        }
        if($git==='')throw new RuntimeException('Git no disponible para este proceso de cPanel.');
    }
    $out=tmpfile();
    $errors=tmpfile();
    try{
        if(!$out||!$errors)throw new RuntimeException('No se pudo preparar la salida privada de Git.');
        $process=@proc_open([$git,'-c','core.fsmonitor=false','-C',$root,...$args],[0=>['pipe','r'],1=>$out,2=>$errors],$io,$root,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Git no disponible.');
        fclose($io[0]);
        $deadline=hrtime(true)+90_000_000_000;
        do{
            $status=proc_get_status($process);
            if(!$status['running'])break;
            if(hrtime(true)>=$deadline){
                proc_terminate($process,9);
                proc_close($process);
                throw new RuntimeException('Git excedió el tiempo de verificación.');
            }
            usleep(50000);
        }while(true);
        $closed=proc_close($process);
        $code=$status['exitcode']>=0?$status['exitcode']:$closed;
        if(!in_array($code,$accepted,true)||$status['signaled'])throw new RuntimeException('No se pudo verificar Git (estado '.$code.').');
        rewind($out);
        $result=stream_get_contents($out);
        if($result===false)throw new RuntimeException('No se pudo leer la salida de Git.');
        return $result;
    }finally{
        if(is_resource($out))fclose($out);
        if(is_resource($errors))fclose($errors);
    }
}

function releaseHandler(string $candidate, string $original): string
{
    $markers = preg_match_all('/^#.*(?:BEGIN|END).*cPanel-generated.*$/mi', $original);
    preg_match_all('/^[ \t]*#[^\r\n]*\bBEGIN\b[^\r\n]*cPanel-generated[^\r\n]*\R.*?^[ \t]*#[^\r\n]*\bEND\b[^\r\n]*cPanel-generated[^\r\n]*(?:\R|$)/msi', $original, $blocks);
    if ($markers !== 2*count($blocks[0]) || (preg_match('/^[ \t]*(?:AddHandler|SetHandler|AddType)\b.*(?:php|lsapi)/mi', $original) && !$blocks[0])) {
        throw new RuntimeException('Handler PHP local sin bloque cPanel verificable. Revisa .htaccess.');
    }
    $outside = str_replace($blocks[0], '', $original);
    if (preg_match('/^[ \t]*(?:AddHandler|SetHandler|AddType)\b.*(?:php|lsapi)/mi', $outside)) {
        throw new RuntimeException('Handler PHP adicional fuera de los bloques cPanel.');
    }
    if (preg_match('/^#.*cPanel-generated/mi', $candidate)) throw new RuntimeException('El candidato debe usar .htaccess sin bloques propios del hosting.');
    return rtrim($candidate)."\n".($blocks[0] ? "\n".implode("\n", $blocks[0]) : '');
}

function releaseGate(string $live,bool $public=false): string
{
    if (strpbrk($live, "\r\n\"%\\") !== false) throw new RuntimeException('DocumentRoot no apto para la regla de mantenimiento.');
    $prefix=$public?'':'public/';
    $aliases=$public?'':"RewriteRule ^assets/img/favicon\\.svg$ public/assets/img/favicon.svg [END]\n".
        "RewriteCond \"$live/storage/deployment.maintenance\" -f\nRewriteRule ^\\.zynko-release-status\\.json$ public/.zynko-release-status.json [L]\n";
    return "# ZYNKO RELEASE MAINTENANCE\nRewriteEngine On\nRewriteCond %{ENV:REDIRECT_STATUS} =503\nRewriteRule ^$prefix\\.zynko-release-maintenance\\.html$ - [END]\n".
      $aliases."RewriteRule ^{$prefix}assets/img/favicon\\.svg$ - [END]\nRewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$\nRewriteCond \"$live/storage/deployment.maintenance\" -f\nRewriteRule ^$prefix\\.zynko-release-status\\.json$ - [L]\nRewriteCond \"$live/storage/deployment.maintenance\" -f\nRewriteRule ^ - [R=503,END]\nRewriteRule ^(?:public/)?\\.zynko-release-maintenance\\.html$ - [F,END]\n# END ZYNKO RELEASE MAINTENANCE\n";
}

function releaseRemove(string $path): void
{
    if (is_file($path) && !unlink($path)) throw new RuntimeException('No se pudo retirar un archivo del candidato.');
}

function releaseErrorDocument(): string
{
    return "\nErrorDocument 503 /public/.zynko-release-maintenance.html\n<IfModule mod_headers.c>\n".
        "<Files .zynko-release-maintenance.html>\nHeader always set Retry-After \"15\"\nHeader always set Cache-Control \"no-store\"\n</Files>\n".
        "<Files .zynko-release-status.json>\nHeader always set Cache-Control \"no-store\"\n</Files>\n</IfModule>\n";
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;

try {
    [$command, $liveInput, $jobInput, $approved, $drainInput, $origin, $plans] = array_pad(array_slice($argv, 1), 7, '');
    if (!in_array($command, ['prepare','freeze','publish','verify','resume','rollback'], true) || $liveInput === '' || $jobInput === '') {
        throw new RuntimeException('Uso: cpanel-release.php FASE DOCUMENTROOT DIRECTORIO_PRIVADO SHA [DRENAJE [SHA_ACTIVO DIRECTORIO_PLANES]]');
    }
    $source = releasePath(dirname(__DIR__));
    $drain=$drainInput===''?0:filter_var($drainInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>180]]);
    if($drain===false)throw new RuntimeException('Espera de recuperación no válida.');
    $live = releasePath($liveInput);
    $job = releasePath($jobInput);
    foreach ([[$live,$source],[$live,$job],[$source,$job]] as [$first,$second]) {
        if (releaseInside($first,$second) || releaseInside($second,$first)) throw new RuntimeException('Checkout, sitio y respaldo deben estar separados.');
    }
    if (preg_match('~(?:^|/)(?:public_html|wwwroot)(?:/|$)~i', $job)) throw new RuntimeException('El respaldo debe quedar fuera de directorios publicados.');
    if (PHP_OS_FAMILY !== 'Windows' && (fileperms($job) & 0077)) throw new RuntimeException('El directorio privado requiere permisos 0700.');
    if (!is_dir(releaseTarget($live,'storage')) || !is_file(releaseTarget($live,'.htaccess')) || !is_file(releaseTarget($live,'public/.htaccess'))) {
        throw new RuntimeException('El DocumentRoot debe corresponder a una instalación existente.');
    }
    $lockPath = releaseTarget($live, 'storage/deployment.lock');
    $lock = fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Hay otra operación de publicación.');
    $statePath = releaseTarget($job, 'release.json');
    $maintenance = releaseTarget($live, 'storage/deployment.maintenance');
    $maintenancePage = releaseTarget($live, 'public/.zynko-release-maintenance.html');
    $gate = releaseGate($live);
    $gates=['.htaccess'=>$gate,'public/.htaccess'=>releaseGate($live,true)];
    $errorDocument=releaseErrorDocument();

    if ($command === 'prepare') {
        if (is_file($statePath) || is_file($maintenance)) throw new RuntimeException('Usa un directorio de respaldo nuevo y un sitio sin ventana activa.');
        $commit = trim(releaseGit($source, 'rev-parse', 'HEAD'));
        if ($commit !== $approved) throw new DomainException('El HEAD cambió antes de preparar la publicación.');
        if (releaseGit($source, 'status', '--porcelain', '--untracked-files=normal') !== '') throw new RuntimeException('El checkout candidato debe estar limpio.');
        foreach (explode("\0",releaseGit($source,'ls-files','-v','-z')) as $tracked) {
            if ($tracked!=='' && $tracked[0]!=='H') throw new RuntimeException('El checkout tiene archivos excluidos o con estado especial.');
        }
        $deletions = ReleaseDeletions::review($source, $live, $plans, $origin, $commit);
        ReleaseDeletions::verifyComposer($source, $deletions);
        $paths = array_filter(explode("\0", releaseGit($source,'ls-files','-z')), static fn(string $path): bool =>
            preg_match('~^(?:app/|bin/|database/|docs/|public/|routes/|websocket/|bridge/whatsapp-qr/|index\.php$|\.htaccess$|composer\.(?:json|lock)$|README\.md$|robots\.txt$|sitemap\.xml$)~D', $path)
            && !preg_match('~(?:^|/)(?:\.env[^/]*|\.user\.ini|php\.ini|uploads|logs|sessions|node_modules|storage|\.git)(?:/|$)~i', $path));
        foreach (['.htaccess','public/.htaccess','public/maintenance.html','composer.lock','database/upgrade-omnichannel.sql'] as $required) {
            if (!in_array($required, $paths, true)) throw new RuntimeException('Falta un archivo requerido del candidato.');
        }
        releaseRead(releaseTarget($source,'vendor/autoload.php'));
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/vendor', FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile() || $file->isLink()) throw new RuntimeException('Árbol vendor no admitido.');
            $paths[] = substr(str_replace('\\','/',$file->getPathname()),strlen($source)+1);
        }
        $entries = [];
        foreach (array_unique($paths) as $path) {
            $before = releaseTarget($live,$path);
            $bytes = releaseRead(releaseTarget($source,$path));
            $original = is_file($before) ? releaseRead($before) : null;
            if (in_array($path,['.htaccess','public/.htaccess'],true)) $bytes = releaseHandler($bytes,$original??'');
            if ($original === $bytes && !isset($gates[$path]) && $path!=='public/maintenance.html') continue;
            $entries[$path] = ['old'=>$original===null?null:hash('sha256',$original), 'new'=>hash('sha256',$bytes),
                'mode'=>$original===null?0644:(fileperms($before)&0777)];
            releaseWrite(releaseTarget($job,'candidate/'.$path),$bytes);
            if ($original!==null) releaseWrite(releaseTarget($job,'before/'.$path),$original);
        }
        foreach ($deletions as $path=>$hash) {
            $target = releaseTarget($live,$path);
            $original = releaseRead($target);
            $mode = fileperms($target);
            if ($mode===false || hash('sha256',$original) !== $hash) throw new DomainException('El archivo a retirar cambió durante la preparación: '.$path);
            $entries[$path] = ['old'=>$hash,'new'=>null,'mode'=>$mode&0777];
            releaseWrite(releaseTarget($job,'before/'.$path),$original);
        }
        $state = ['live'=>$live,'commit'=>$commit,'origin'=>$origin,'phase'=>'prepared','entries'=>$entries];
    } else {
        $state = json_decode(releaseRead($statePath),true,512,JSON_THROW_ON_ERROR);
        if ($state['live'] !== $live || !hash_equals($state['commit'],$approved)) throw new RuntimeException('Confirma el commit completo del plan aprobado.');
        $entries = $state['entries'];
        $phase = $state['phase'];
        $rootTarget = releaseTarget($live,'.htaccess');
        $hasMarker=is_file($maintenance);
        if ($hasMarker && !hash_equals($state['commit'],releaseRead($maintenance))) {
            throw new RuntimeException('Hay una ventana de otra versión en el sitio.');
        }
        if ($command === 'freeze') {
            if (!in_array($phase,['prepared','resumed'],true) || $hasMarker) throw new RuntimeException('Fase de mantenimiento inválida.');
            if (is_file($maintenancePage)) throw new RuntimeException('Ya existe la página temporal de otra ventana.');
            $revision=$phase==='prepared'?'old':'new';
            $which=$phase==='prepared'?'before':'candidate';
            foreach ($entries as $path=>$entry) {
                $target=releaseTarget($live,$path);
                if (releaseFileHash($target) !== $entry[$revision]) throw new RuntimeException('El sitio cambió desde el plan: '.$path);
            }
            // Save the phase first so an interrupted freeze can be rolled back.
            $state['phase']=$phase==='prepared'?'frozen':'refrozen';
            releaseWrite($statePath,json_encode($state,JSON_THROW_ON_ERROR));
            $page=releaseRead(releaseTarget($job,'candidate/public/maintenance.html'));
            if (hash('sha256',$page)!==$entries['public/maintenance.html']['new']) throw new RuntimeException('La página de mantenimiento cambió desde la preparación.');
            releaseWrite($maintenancePage,$page,0644);
            foreach($gates as $path=>$prefix){
                releaseWrite(releaseTarget($live,$path),$prefix.releaseRead(releaseTarget($job,$which.'/'.$path)).$errorDocument,$entries[$path]['mode']);
            }
            releaseWrite($maintenance,$state['commit']);
        } elseif ($command === 'publish') {
            if (!in_array($phase,['frozen','publishing'],true) || !$hasMarker || !str_starts_with(releaseRead($rootTarget),$gate)
                || !str_starts_with(releaseRead(releaseTarget($live,'public/.htaccess')),$gates['public/.htaccess'])) {
                throw new RuntimeException('La publicación requiere mantenimiento activo.');
            }
            foreach ($entries as $path=>$entry) {
                if (releaseFileHash(releaseTarget($job,'candidate/'.$path))!==$entry['new'] ||
                    ($entry['old']!==null && releaseFileHash(releaseTarget($job,'before/'.$path))!==$entry['old'])) {
                    throw new RuntimeException('El candidato o su respaldo cambió: '.$path);
                }
            }
            $state['phase']='publishing';
            releaseWrite($statePath,json_encode($state,JSON_THROW_ON_ERROR));
            $publishEntries=array_diff_key($entries,$gates)+array_intersect_key($entries,$gates);
            foreach ($publishEntries as $path=>$entry) {
                $target=releaseTarget($live,$path);
                if ($entry['new']===null) {
                    $current=releaseFileHash($target);
                    if ($phase==='publishing' && $current===null) continue;
                    if ($current!==$entry['old']) throw new RuntimeException('Cambió el archivo a retirar: '.$path);
                    releaseRemove($target);
                    if (releaseFileHash($target)!==null) throw new RuntimeException('El archivo retirado aún está presente: '.$path);
                    continue;
                }
                $bytes=releaseRead(releaseTarget($job,'candidate/'.$path));
                if (hash('sha256',$bytes)!==$entry['new']) throw new RuntimeException('Candidato alterado: '.$path);
                releaseWrite($target,isset($gates[$path])?$gates[$path].$bytes.$errorDocument:$bytes,$entry['mode'],0755);
            }
            $state['phase']='published';
        } elseif ($command === 'rollback') {
            if (!in_array($phase,['frozen','refrozen','publishing','published','rolling-back','resumed'],true)) throw new RuntimeException('Fase de recuperación inválida.');
            if ($phase==='resumed' && hash_file('sha256',$rootTarget)!==$entries['.htaccess']['new']) {
                throw new RuntimeException('El DocumentRoot cambió después de la reapertura. Compara con el respaldo antes de recuperar.');
            }
            $state['phase']='rolling-back';
            releaseWrite($statePath,json_encode($state,JSON_THROW_ON_ERROR));
            $page=releaseRead(releaseTarget($job,'candidate/public/maintenance.html'));
            if (hash('sha256',$page)!==$entries['public/maintenance.html']['new']) throw new RuntimeException('La página de mantenimiento cambió desde la preparación.');
            releaseWrite($maintenancePage,$page,0644);
            foreach($gates as $path=>$prefix){
                releaseWrite(releaseTarget($live,$path),$prefix.releaseRead(releaseTarget($job,'before/'.$path)).$errorDocument,$entries[$path]['mode']);
            }
            releaseWrite($maintenance,$state['commit']);
            if($phase!=='frozen'){
                if($drain>0)sleep($drain);
                foreach ($entries as $path=>$entry) {
                    if (isset($gates[$path])) continue;
                    $target=releaseTarget($live,$path);
                    if ($entry['old']===null) { releaseRemove($target); continue; }
                    if ($entry['new']===null && !in_array(releaseFileHash($target),[null,$entry['old']],true)) {
                        throw new RuntimeException('Un archivo ajeno ocupa la ruta a restaurar: '.$path);
                    }
                    $bytes=releaseRead(releaseTarget($job,'before/'.$path));
                    if (hash('sha256',$bytes)!==$entry['old']) throw new RuntimeException('Respaldo alterado: '.$path);
                    releaseWrite($target,$bytes,$entry['mode'],0755);
                }
            }
            $state['phase']='restored';
        } else {
            if (!in_array($phase,['published','restored'],true)) throw new RuntimeException('Valida el sitio publicado o restaurado antes de reabrir.');
            $which=$phase==='published'?'candidate':'before';
            $revision=$phase==='published'?'new':'old';
            foreach ($entries as $path=>$entry) {
                $target=releaseTarget($live,$path);
                if (!isset($gates[$path])) {
                    if (releaseFileHash($target)!==$entry[$revision]) throw new RuntimeException('Archivo publicado o restaurado no coincide: '.$path);
                    continue;
                }
                $current=is_file($target)?releaseRead($target):null;
                if ($current!==null && str_starts_with($current,$gates[$path]) && str_ends_with($current,$errorDocument)) {
                    $current=substr($current,strlen($gates[$path]),-strlen($errorDocument));
                }
                if (($current===null?null:hash('sha256',$current))!==$entry[$revision]) {
                    throw new RuntimeException('Archivo publicado o restaurado no coincide: '.$path);
                }
            }
            if ($command==='verify') {
                if (!$hasMarker) throw new RuntimeException('No se encontró el marcador de mantenimiento.');
                echo "OK mantenimiento y archivos verificados\n";
                exit;
            }
            $bytes=releaseRead(releaseTarget($job,$which.'/.htaccess'));
            $expected=$entries['.htaccess'][$revision];
            if (hash('sha256',$bytes)!==$expected) throw new RuntimeException('Reglas del DocumentRoot alteradas.');
            if (is_file(releaseTarget($live,'storage/administrative.maintenance')) && !str_contains($bytes,'administrative.maintenance')) {
                throw new RuntimeException('La versión restaurada requiere cerrar el mantenimiento administrativo por Terminal antes de reabrir.');
            }
            foreach($gates as $path=>$prefix){
                releaseWrite(releaseTarget($live,$path),releaseRead(releaseTarget($job,$which.'/'.$path)),$entries[$path]['mode']);
            }
            releaseRemove($maintenance);
            releaseRemove($maintenancePage);
            releaseRemove(releaseTarget($live,'public/.zynko-release-status.json'));
            $state['phase']=$phase==='restored'?'recovered':'resumed';
        }
    }
    releaseWrite($statePath,json_encode($state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
    echo $state['phase'].' '.$state['commit'].' · '.count($state['entries'])." archivos administrados\n";
} catch (Throwable $error) {
    fwrite(STDERR,'ERROR '.$error->getMessage().PHP_EOL);
    exit(1);
}
