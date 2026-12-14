<?php
declare(strict_types=1);

final class ZynkoRecoveryMode
{
    public const MARKER='storage/recovery.quarantine';

    public static function active(string $root): bool
    {
        $path=$root.'/'.self::MARKER;
        clearstatcache(true,$path);
        return is_link($path)||file_exists($path);
    }
}
