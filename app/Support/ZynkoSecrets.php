<?php
declare(strict_types=1);

final class ZynkoSecrets
{
    public static function redactLogText(string $message): string
    {
        return preg_replace(
            ['~\bBearer[ \t]+[A-Za-z0-9._\~+/=-]+~i', '~\bzk_[a-f0-9]{10}\.[a-f0-9]{48}\b~i',
             '~([?&#](?:access_token|hub_verify_token|token|secret|password|api_key)=)[^&\s]+~i'],
            ['Bearer [protegido]', '[protegido]', '$1[protegido]'],
            $message
        ) ?? '[protegido]';
    }

    public static function key(array $env, string $purpose): string
    {
        $specific = match ($purpose) {
            'realtime' => 'ZYNKO_REALTIME_KEY',
            default => 'ZYNKO_CREDENTIALS_KEY',
        };
        $hex = (string)($env[$specific] ?? '');
        if ($hex === '') $hex = (string)($env['APP_KEY'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/iD', $hex)) {
            throw new RuntimeException('Clave criptográfica no disponible.');
        }
        return hash_hkdf('sha256', hex2bin($hex), 32, 'zynko:'.$purpose.':v2');
    }

    public static function seal(string $value, array $env, string $purpose): string
    {
        $key = self::key($env, $purpose);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'zynko:'.$purpose.':v2', 16);
        if ($cipher === false) throw new RuntimeException('No se pudo proteger la credencial.');
        return 'enc:v2:'.base64_encode($nonce.$tag.$cipher);
    }

    public static function open(?string $value, array $env, string $purpose, bool $allowPlain = false): string
    {
        if ($value === null || $value === '') return '';
        if (!str_starts_with($value, 'enc:')) return $allowPlain ? $value : '';
        $version = substr($value, 0, 7);
        $raw = base64_decode(substr($value, 7), true);
        if ($raw === false || strlen($raw) < 28) return '';
        try {
            if ($version === 'enc:v2:') {
                $key = self::key($env, $purpose);
                $aad = 'zynko:'.$purpose.':v2';
            } elseif ($version === 'enc:v1:') {
                $hex = (string)($env['APP_KEY'] ?? '');
                if (!preg_match('/^[a-f0-9]{64}$/iD', $hex)) return '';
                $key = hex2bin($hex);
                $aad = '';
            } else {
                return '';
            }
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $aad);
            return $plain === false ? '' : $plain;
        } catch (RuntimeException) {
            return '';
        }
    }
}
