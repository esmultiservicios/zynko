<?php
declare(strict_types=1);
/** External configuration shared by web, CLI and background services. */
function zynkoEnvFile(string $root): string
{
    $override = getenv('ZYNKO_ENV_FILE', true);
    if (is_string($override) && trim($override) !== '') {
        $path = str_replace('\\', '/', trim($override));
    } elseif (PHP_OS_FAMILY === 'Windows') {
        $primary = 'C:/credentials/zynko/.env';
        $laragon = 'C:/laragon/credentials/zynko/.env';
        $path = is_file($primary) ? $primary : (is_file($laragon) ? $laragon : $primary);
    } else {
        $path = '/home/esmultiservicios/credentials/zynko/.env';
    }
    if (!preg_match('~^(?:[A-Za-z]:/|/)~', $path) || preg_match('~(?:^|/)\.\.(?:/|$)~', $path)) {
        throw new RuntimeException('ZYNKO: ruta de configuración externa inválida.');
    }
    $dir = realpath(dirname($path));
    $project = realpath($root);
    if ($dir !== false && $project !== false) {
        $dir = rtrim(str_replace('\\','/',$dir),'/');
        $project = rtrim(str_replace('\\','/',$project),'/');
        if (PHP_OS_FAMILY === 'Windows') { $dir=strtolower($dir); $project=strtolower($project); }
        if ($dir === $project || str_starts_with($dir, $project.'/')) {
            throw new RuntimeException('ZYNKO: configuración dentro del proyecto no permitida.');
        }
    }
    if (is_link($path)) throw new RuntimeException('ZYNKO: enlace de configuración no permitido.');
    return $path;
}
