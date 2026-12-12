<?php
declare(strict_types=1);

final class ZynkoMaintenanceMode
{
    public static function active(string $root): bool
    {
        return is_file($root.'/storage/administrative.maintenance') || is_file($root.'/storage/deployment.maintenance');
    }

    public static function setAdministrative(string $root, bool $enabled): void
    {
        $dir=$root.'/storage';
        $orchestration=$dir.'/deployment.orchestration.lock';
        $deployment=fopen($orchestration,'c+e');
        if(!$deployment||!flock($deployment,LOCK_EX|LOCK_NB))throw new RuntimeException('Ya hay una publicación en curso.');
        $file=$dir.'/administrative.maintenance';
        $lock=$dir.'/deployment.lock';
        if (is_link($file) || is_link($lock)) throw new RuntimeException('Ruta de mantenimiento no válida.');
        $handle=fopen($lock,'c');
        if (!$handle) throw new RuntimeException('No se pudo abrir el bloqueo de mantenimiento.');
        try {
            if (!flock($handle,LOCK_EX|LOCK_NB)) throw new RuntimeException('Ya hay una operación de mantenimiento.');
            if ($enabled && is_file($dir.'/deployment.maintenance')) throw new RuntimeException('Hay una publicación en mantenimiento.');
            if ($enabled && !is_file($root.'/public/maintenance.html')) throw new RuntimeException('Falta la página estática de mantenimiento.');
            if ($enabled && !is_file($file) && !touch($file)) throw new RuntimeException('No se pudo activar el mantenimiento.');
            if (!$enabled && is_file($file) && !unlink($file)) throw new RuntimeException('No se pudo retirar el mantenimiento administrativo.');
        } finally {
            fclose($handle);
            fclose($deployment);
        }
    }
}
