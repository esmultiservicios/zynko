<?php
declare(strict_types=1);

final class ConversationAttachment
{
    public static function path(string $root, string $url, int $tenant, ?int $conversation = null): ?string
    {
        if (!preg_match('~^uploads/(chat|quick[-_]replies)/([0-9]+)/([A-Za-z0-9_./-]+)$~D', $url, $parts)
            || $tenant < 1 || $parts[2] !== (string)$tenant || str_contains($url,'..')) return null;
        $directory = 'uploads/'.$parts[1].'/'.$tenant;
        if ($parts[1] === 'chat' && $conversation !== null) $directory .= '/'.$conversation;
        foreach (['storage','public'] as $store) {
            $base = realpath($root.'/'.$store.'/'.$directory);
            $file = realpath($root.'/'.$store.'/'.$url);
            if ($base && $file && str_starts_with($file,$base.DIRECTORY_SEPARATOR)
                && is_file($file) && filesize($file) <= 20*1024*1024) return $file;
        }
        return null;
    }
}
