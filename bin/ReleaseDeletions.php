<?php
declare(strict_types=1);

final class ReleaseDeletions
{
    public static function review(string $source, string $live, string $plans, string $active, string $candidate): array
    {
        foreach ([$active, $candidate] as $sha) {
            if (!preg_match('/^[a-f0-9]{40}$/D', $sha)) throw new DomainException('Falta un SHA completo para verificar eliminaciones.');
        }
        if (trim(releaseGit($source, 'merge-base', $active, $candidate)) !== $active) {
            throw new DomainException('El plan de eliminación requiere un candidato descendiente del SHA activo.');
        }
        $paths = array_values(array_filter(explode("\0", releaseGit($source, 'diff', '--name-only',
            '--diff-filter=D', '--no-renames', '-z', $active, $candidate, '--',
            'app', 'bin', 'database', 'public', 'routes', 'websocket', 'bridge', '.htaccess', 'index.php',
            'composer.json', 'composer.lock', 'robots.txt', 'sitemap.xml')), 'strlen'));
        if (!$paths) return [];
        foreach ($paths as $path) {
            // Scope deliberately limited to tracked service code, with no nested or runtime directories.
            if (!preg_match('~^app/Support/[A-Za-z][A-Za-z0-9_-]*\.php$~D', $path)) {
                throw new DomainException('La eliminación incluye una ruta fuera del ámbito autorizado app/Support/*.php.');
            }
        }
        if (!is_dir($plans)) {
            throw new DomainException('Falta el plan privado de eliminación para '.$candidate.' ('.implode(', ', $paths).').');
        }
        $plans = releasePath($plans);
        if (releaseInside($plans, $live) || releaseInside($plans, $source)
            || preg_match('~(?:^|/)(?:public_html|wwwroot)(?:/|$)~i', $plans)) {
            throw new DomainException('El directorio de aprobación debe quedar fuera del checkout y del sitio publicado.');
        }
        $file = releaseTarget($plans, $candidate.'.json');
        if (!is_file($file)) {
            throw new DomainException('Falta el plan privado de eliminación para '.$candidate.' ('.implode(', ', $paths).').');
        }
        if (PHP_OS_FAMILY !== 'Windows' && (fileowner($plans) !== posix_geteuid() || fileowner($file) !== posix_geteuid()
            || (fileperms($plans) & 0777) !== 0700 || (fileperms($file) & 0777) !== 0600)) {
            throw new DomainException('El plan de eliminación requiere propietario cPanel y permisos 0700/0600.');
        }
        if (filesize($file) > 32768) throw new DomainException('El plan privado de eliminación es demasiado grande.');
        try {
            $plan = json_decode(releaseRead($file), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('El JSON del plan privado de eliminación es inválido.');
        }
        if (($plan['active'] ?? null) !== $active || ($plan['candidate'] ?? null) !== $candidate
            || !is_array($plan['deletions'] ?? null) || !array_is_list($plan['deletions'])) {
            throw new DomainException('El plan privado de eliminación no corresponde al SHA activo y candidato.');
        }
        $approved = [];
        foreach ($plan['deletions'] as $entry) {
            $path = $entry['path'] ?? null;
            if (!is_string($path) || !in_array($path, $paths, true) || isset($approved[$path])
                || !is_string($entry['sha256'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $entry['sha256'])
                || !is_string($entry['reason'] ?? null) || trim($entry['reason']) === '' || strlen($entry['reason']) > 500) {
                throw new DomainException('El plan contiene una eliminación duplicada, ajena o sin huella y motivo válidos.');
            }
            $approved[$path] = $entry['sha256'];
        }
        if (count($approved) !== count($paths)) throw new DomainException('El plan no autoriza todas las eliminaciones del candidato.');

        foreach ($approved as $path => $hash) {
            $blob = releaseGit($source, 'ls-tree', $active, '--', $path);
            if (!preg_match('/^100(?:644|755) blob /', $blob)
                || hash('sha256', releaseGit($source, 'show', $active.':'.$path)) !== $hash
                || releaseFileHash(releaseTarget($live, $path)) !== $hash) {
                throw new DomainException('El archivo activo no coincide con el Git y la huella aprobada: '.$path);
            }
            $name = pathinfo($path, PATHINFO_FILENAME);
            $references = releaseGitRun($source, [0, 1], 'grep', '-ilF', '-e', $name, $candidate, '--',
                'app', 'bin', 'database', 'public', 'routes', 'websocket', 'bridge', 'composer.json', 'composer.lock', 'index.php', '.htaccess');
            if ($references !== '') throw new DomainException('El candidato conserva referencias de ejecución a '.$path);
        }
        return $approved;
    }

    public static function verifyComposer(string $source, array $deletions): void
    {
        foreach (array_keys($deletions) as $path) {
            foreach (['autoload_classmap.php', 'autoload_static.php', 'autoload_files.php'] as $map) {
                $file = releaseTarget($source, 'vendor/composer/'.$map);
                if (is_file($file) && stripos(releaseRead($file), pathinfo($path, PATHINFO_FILENAME)) !== false) {
                    throw new DomainException('Composer conserva una referencia a '.$path.'. Regenera vendor con composer.lock.');
                }
            }
        }
    }
}
