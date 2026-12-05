<?php
declare(strict_types=1);

final class ZynkoTransport
{
    public const TLS_CLIENT = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;

    public static function isHttps(array $server, array $environment): bool
    {
        if (in_array(strtolower((string)($server['HTTPS'] ?? '')), ['on','1'], true)) return true;
        $peer = (string)($server['REMOTE_ADDR'] ?? '');
        if (!filter_var($peer, FILTER_VALIDATE_IP)) return false;
        $trusted = preg_split('/[\s,]+/', (string)($environment['ZYNKO_TRUSTED_HTTPS_PROXIES'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        return in_array($peer, $trusted ?: [], true)
            && strtolower(trim((string)($server['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    public static function recoveryBase(array $environment): string
    {
        $url = rtrim(trim((string)($environment['APP_URL'] ?? '')), '/');
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\\\\]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('La recuperación requiere APP_URL con una dirección HTTPS válida.');
        }
        return $url.'/';
    }

    public static function mailHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    public static function realtimeUrl(array $server,array $env): ?string
    {
        $https=self::isHttps($server,$env);
        $scheme=strtolower(trim((string)($env['WS_PUBLIC_SCHEME']??'')));
        if (!in_array($scheme,['ws','wss'],true)) $scheme=$https?'wss':'ws';
        $host=$env['WS_PUBLIC_HOST']??parse_url((string)($env['APP_URL']??''),PHP_URL_HOST);
        $port=(int)($env['WS_PUBLIC_PORT']??$env['WS_PORT']??8080);
        $url=trim((string)($env['WS_PUBLIC_URL']??''));
        if ($url==='') {
            if (!is_string($host) || !self::mailHost(trim($host,'[]'))) return null;
            $bare=trim($host,'[]');
            $hostname=str_contains($bare,':')?'['.$bare.']':$bare;
            $url=$scheme==='wss'?'wss://'.$hostname.'/ws':'ws://'.$hostname.':'.$port;
        }
        $parts=parse_url($url);
        if (!$parts || !in_array($parts['scheme']??'', $https?['wss']:['ws','wss'],true)
            || empty($parts['host']) || !self::mailHost(trim($parts['host'],'[]'))
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\\\\]/',$url)) return null;
        return $url;
    }
}
