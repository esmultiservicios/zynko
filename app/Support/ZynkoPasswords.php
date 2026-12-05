<?php
declare(strict_types=1);

final class ZynkoPasswords
{
    public static function validate(string $password): void
    {
        if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 1024) {
            throw new RuntimeException('La contraseña debe tener al menos 12 caracteres y un máximo de 1024 bytes en UTF-8.');
        }
    }

    public static function hash(string $password): string
    {
        self::validate($password);
        return self::hashExisting($password);
    }

    public static function hashExisting(string $password): string
    {
        if (!defined('PASSWORD_ARGON2ID')) throw new RuntimeException('Argon2id no está disponible en este servidor.');
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function upgrade(string $password, string $currentHash): ?string
    {
        if (!defined('PASSWORD_ARGON2ID') || !password_needs_rehash($currentHash, PASSWORD_ARGON2ID)) return null;
        // Bcrypt ignores a suffix beyond 72 bytes. Require an explicit password change for those submissions.
        if ((password_get_info($currentHash)['algoName'] ?? '')==='bcrypt' && strlen($password)>72) return null;
        return self::hashExisting($password);
    }
}
