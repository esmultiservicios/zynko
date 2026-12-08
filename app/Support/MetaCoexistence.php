<?php
declare(strict_types=1);

require_once __DIR__.'/ChannelIdentity.php';

final class MetaCoexistence
{
    public const PHONE = '50489136844';
    public const INTENT = 'existing_business_app';
    public const FINISH_EVENT = 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';

    public static function configId(array $env): string
    {
        $id = trim((string)($env['META_COEXISTENCE_CONFIG_ID'] ?? ''));
        return preg_match('/^[0-9]{5,30}$/D', $id) ? $id : '';
    }

    public static function ready(array $env): bool
    {
        return self::configId($env) !== ''
            && preg_match('/^[0-9]{5,30}$/D', trim((string)($env['META_APP_ID'] ?? '')))
            && trim((string)($env['META_APP_SECRET'] ?? '')) !== ''
            && (trim((string)($env['META_WEBHOOK_VERIFY_TOKEN'] ?? '')) !== ''
                || trim((string)($env['META_VERIFY_TOKEN'] ?? '')) !== '');
    }

    public static function requireNumber(string $display): void
    {
        if (ChannelIdentity::phone($display) !== self::PHONE) {
            throw new RuntimeException('Selecciona en Meta el número de ES MULTISERVICIOS terminado en 6844.');
        }
    }

    /** Meta can return the WABA without a phone number ID for app onboarding. */
    public static function findAuthorizedPhone(callable $graph, string $waba, string $phone, string $token, array $proof): array
    {
        $after = '';
        $found = null;
        $params = ['fields' => 'id,display_phone_number,verified_name', 'limit' => 100] + $proof;
        for ($page = 0; $page < 20; $page++) {
            $result = $graph($waba.'/phone_numbers', $params + ($after !== '' ? ['after' => $after] : []), $token);
            foreach ($result['data'] ?? [] as $item) {
                $id = (string)($item['id'] ?? '');
                if ($phone !== '' && $id === $phone) {
                    return $item;
                }
                if ($phone === '' && preg_match('/^[0-9]{5,30}$/D', $id)
                    && ChannelIdentity::phone((string)($item['display_phone_number'] ?? '')) === self::PHONE) {
                    if ($found && (string)$found['id'] !== $id) {
                        throw new RuntimeException('Meta devolvió más de un identificador para el 6844.');
                    }
                    $found = $item;
                }
            }
            if (empty($result['paging']['next'])) {
                if ($found !== null) {
                    return $found;
                }
                break;
            }
            $next = (string)($result['paging']['cursors']['after'] ?? '');
            if ($next === '' || $next === $after) {
                break;
            }
            $after = $next;
        }
        throw new RuntimeException('El número no pertenece a la cuenta autorizada o no es accesible.');
    }

    /** Confirm Coexistence independently of the browser completion event. No send, registration or import. */
    public static function validateAssets(callable $graph, string $appId, string $appSecret, string $token, string $phone, string $waba, array $proof): ?int
    {
        $debug = $graph('debug_token', ['input_token' => $token], $appId.'|'.$appSecret)['data'] ?? [];
        $scopes = $debug['scopes'] ?? [];
        if (($debug['is_valid'] ?? false) !== true || (string)($debug['app_id'] ?? '') !== $appId
            || !is_array($scopes) || array_diff(['whatsapp_business_management', 'whatsapp_business_messaging'], $scopes)) {
            throw new RuntimeException('Meta debe autorizar whatsapp_business_management y whatsapp_business_messaging para esta app.');
        }
        foreach ($debug['granular_scopes'] ?? [] as $grant) {
            $scope = $grant['scope'] ?? '';
            $targets = $grant['target_ids'] ?? [];
            if ($scope === 'whatsapp_business_management' && $targets !== [] && !in_array($waba, array_map('strval', $targets), true)) {
                throw new RuntimeException('El permiso de administración de Meta no incluye la cuenta de WhatsApp seleccionada.');
            }
        }

        $asset = $graph($phone, ['fields' => 'id,display_phone_number,is_on_biz_app,platform_type'] + $proof, $token);
        if ((string)($asset['id'] ?? '') !== $phone || ($asset['is_on_biz_app'] ?? false) !== true
            || ($asset['platform_type'] ?? '') !== 'CLOUD_API') {
            throw new RuntimeException('Meta aún no confirma el uso simultáneo de WhatsApp Business y Cloud API para este número.');
        }
        self::requireNumber((string)($asset['display_phone_number'] ?? ''));

        $deadlines = array_filter([(int)($debug['expires_at'] ?? 0), (int)($debug['data_access_expires_at'] ?? 0)], fn (int $value): bool => $value > 0);
        $deadline = $deadlines ? min($deadlines) : null;
        if ($deadline !== null && $deadline <= time()) {
            throw new RuntimeException('La autorización de Meta venció. Abre nuevamente la vinculación.');
        }
        return $deadline;
    }

    public static function ensureWebhook(callable $graph, string $appId, string $waba, string $token, array $proof): void
    {
        $edge = $waba.'/subscribed_apps';
        $hasApp = static function () use ($graph, $edge, $appId, $token, $proof): bool {
            $after = '';
            for ($page = 0; $page < 20; $page++) {
                $result = $graph($edge, $proof + ($after !== '' ? ['after' => $after] : []), $token);
                foreach ($result['data'] ?? [] as $app) {
                    if ((string)($app['whatsapp_business_api_data']['id'] ?? $app['id'] ?? '') === $appId) {
                        return true;
                    }
                }
                $next = !empty($result['paging']['next']) ? (string)($result['paging']['cursors']['after'] ?? '') : '';
                if ($next === '' || $next === $after) {
                    return false;
                }
                $after = $next;
            }
            throw new RuntimeException('No se pudo comprobar la lista completa de apps suscritas a la WABA.');
        };

        if ($hasApp()) {
            return;
        }
        if (($graph($edge, $proof, $token, 'POST')['success'] ?? false) !== true || !$hasApp()) {
            throw new RuntimeException('Meta no confirmó la suscripción de la app de ZYNKO al webhook de la WABA.');
        }
    }

    /** Run under the asset and verified-number locks, before creating a channel. */
    public static function requireUnclaimedNumber(PDO $pdo): void
    {
        $q = $pdo->prepare('SELECT channel_id FROM channel_verified_phones WHERE phone=?');
        $q->execute([self::PHONE]);
        if ($q->fetchColumn()) {
            throw new RuntimeException('El número ya pertenece a un canal de ZYNKO. No se reemplazó ninguna conexión.');
        }
        $rows = $pdo->query("SELECT display_address,settings_json FROM channels WHERE type='whatsapp' AND status<>'disconnected'");
        foreach ($rows as $row) {
            $settings = ChannelSecurity::settings($row);
            if (ChannelIdentity::phone((string)($settings['verified_phone'] ?? '')) === self::PHONE
                || ChannelIdentity::phone((string)($row['display_address'] ?? '')) === self::PHONE) {
                throw new RuntimeException('El número ya figura en un canal de ZYNKO. Confirma cuál es la conexión antes de continuar.');
            }
        }
    }
}
