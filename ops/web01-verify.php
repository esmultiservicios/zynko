<?php
declare(strict_types=1);

// Operator-side check in the cPanel checkout. Never submits a deployment.
require_once __DIR__.'/../bin/cpanel-release.php';

function web01LauncherAttempt(string $journal, ?array $before, string $head): array
{
    clearstatcache(true, $journal);
    if (is_link($journal) || !is_file($journal)) throw new DomainException('Sin registro final del lanzador.');
    $file = fopen($journal, 'rb');
    if (!$file) throw new DomainException('Registro del lanzador no disponible.');
    try {
        $stat = fstat($file);
        if (!$stat || (isset($before['ino']) && ($stat['dev'] !== $before['dev'] || $stat['ino'] !== $before['ino']))) {
            throw new DomainException('El registro cambió durante la comprobación.');
        }
        // A fresh check must see exactly one new final record. On reconnect
        // inspect only the last record and never search backwards for success.
        $offset = $before['size'] ?? max(0, $stat['size'] - 4096);
        if ($stat['size'] <= $offset || $stat['size'] - $offset > 4096 || fseek($file, $offset) !== 0) {
            throw new DomainException('Sin un intento nuevo inequívoco. No repita Deploy.');
        }
        $bytes = stream_get_contents($file, 4097);
        if (!$bytes || !str_ends_with($bytes, "\n")) throw new DomainException('Registro incompleto.');
        $lines = explode("\n", rtrim($bytes, "\r\n"));
        if ($before !== null && count($lines) !== 1) throw new DomainException('Hay varios intentos. Revisar el registro privado.');
        $row = json_decode(end($lines), true, 8);
        if (($row['sha'] ?? null) !== $head || !is_string($row['id'] ?? null)
            || !preg_match('/^[0-9a-f]{32}$/D', $row['id']) || !is_int($row['exit'] ?? null)) {
            throw new DomainException('El último intento carece de ID válido o pertenece a otro SHA.');
        }
        return $row;
    } finally {
        fclose($file);
    }
}

function web01Check(string $root, string ...$args): void
{
    $process = proc_open([PHP_BINARY, $root.'/bin/cpanel-deploy.php', ...$args],
        [STDIN, STDOUT, STDERR], $pipes, $root);
    if (!is_resource($process)) throw new DomainException('No se pudo iniciar la comprobación.');
    $code = proc_close($process);
    if ($code !== 0) exit($code > 0 ? $code : 75);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
try {
    $home = releasePath((string)getenv('HOME'));
    $root = releasePath($home.'/repositories/zynko');
    if ($root !== releasePath(dirname(__DIR__)) || PHP_OS_FAMILY !== 'Linux' || !function_exists('posix_geteuid')
        || posix_geteuid() === 0 || fileowner($root) !== posix_geteuid()) {
        throw new DomainException('Usar la cuenta de cPanel en el checkout ZYNKO de WEB01.');
    }
    $dir = releaseTarget($home, 'credentials/zynko/releases');
    $journal = releaseTarget($dir, 'launcher.jsonl');
    $head = trim(releaseGit($root, 'rev-parse', 'HEAD'));
    if (trim(releaseGit($root, 'symbolic-ref', 'HEAD')) !== 'refs/heads/main'
        || trim(releaseGit($root, 'rev-parse', 'refs/remotes/origin/main')) !== $head
        || releaseGit($root, 'status', '--porcelain', '--untracked-files=normal') !== '') {
        throw new DomainException('Staging debe estar limpio y sincronizado con origin/main.');
    }
    $base = $argv[1] ?? '';
    $before = null;
    $panel = '';
    echo "HEAD=$head\n";
    if ($base !== '--receipt') {
        $active = json_decode(releaseRead(releaseTarget($dir, 'active.json')), true);
        if (!preg_match('/^[a-f0-9]{40}$/D', $base) || ($active['sha'] ?? null) !== $base
            || $base === $head || trim(releaseGit($root, 'merge-base', $base, $head)) !== $base) {
            throw new DomainException('El activo o la ascendencia difieren de lo esperado. No publicar.');
        }
        echo "Activo previo=$base\n";
        web01Check($root, '--check-supervisor');
        clearstatcache(true);
        $active = json_decode(releaseRead(releaseTarget($dir, 'active.json')), true);
        if (($active['sha'] ?? null) !== $base || trim(releaseGit($root, 'rev-parse', 'HEAD')) !== $head) {
            throw new DomainException('El activo o HEAD cambió durante la comprobación. No publicar.');
        }
        $before = is_file($journal) ? stat($journal) : ['size'=>0];
        if (!$before || is_link($journal)) throw new DomainException('Registro del lanzador no verificable.');
        echo "Compare HEAD con el commit aprobado. Si coincide, pulse Deploy HEAD Commit una vez en otra pestaña.\n";
        echo "Cuando termine, pegue Last Deployed SHA para cotejarlo o pulse Enter para revisar solo el recibo.\n";
        $panel = trim((string)fgets(STDIN));
    }
    $row = web01LauncherAttempt($journal, $before, $head);
    echo "Lanzador SHA={$row['sha']} id={$row['id']} salida={$row['exit']}\n";
    if ($panel !== '' && !preg_match('/^[0-9a-f]{40}$/D', $panel)) throw new DomainException('Last Deployed SHA requiere 40 caracteres hexadecimales.');
    web01Check($root, '--status', $row['id'], ...($panel === '' ? [] : [$panel]));
    if ($row['exit'] !== 0 || trim(releaseGit($root, 'rev-parse', 'HEAD')) !== $head) {
        throw new DomainException('Resultado inconsistente. Conservar el recibo y revisar el lanzador.');
    }
    echo "OK recibo firmado, HEAD y estado activo. ".($panel === '' ? 'Falta cotejar Last Deployed SHA.' : 'SHA informado de cPanel coincidente.')."\n";
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof DomainException ? $error->getMessage() : 'No se pudo confirmar el estado privado de WEB01.')."\n");
    exit(75);
}
