<?php
declare(strict_types=1);

final class ApiIntegration
{
    public const STATUS_SCOPES=[
        'v1/whatsapp/send'=>['whatsapp:status'],
        'v1/messages/bulk'=>['messages:bulk'],
        'v1/messages/send'=>['messages:send'],
        'v1/messages/receive'=>['messages:receive','messages:send'],
    ];

    public static function requestId(?string $receipt): ?string
    {
        return $receipt===null?null:hash('sha256',$receipt);
    }

    public static function id(array $credential): int
    {
        return (int) ($credential['integration_id'] ?? $credential['id']);
    }

    public static function keyMembership(string $tenantColumn): string
    {
        return "SELECT k.id FROM api_keys k WHERE k.tenant_id=$tenantColumn AND (k.id=? OR k.integration_id=?)";
    }

    public static function receiptKey(int $integration, int $channel, string $operation, string $key): string
    {
        return match ($operation) {
            'v1/whatsapp/send' => 'wa:'.hash('sha256', $integration.':'.$key),
            'v1/messages/bulk' => 'bulk:'.hash('sha256', $integration.':'.$key),
            'v1/messages/send', 'v1/messages/receive' =>
                'msg:'.hash('sha256', json_encode([$integration, $channel, $operation, $key], JSON_THROW_ON_ERROR)),
            default => throw new InvalidArgumentException('Operación de integración desconocida.'),
        };
    }

    public static function lockTenant(PDO $db, int $tenant): void
    {
        $query = $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');
        $query->execute([$tenant]);
        if (!$query->fetchColumn()) throw new RuntimeException('Empresa no encontrada.');
    }

    public static function lockActiveCredential(PDO $db, int $tenant, array $credential): bool
    {
        self::lockTenant($db, $tenant);
        $query = $db->prepare('SELECT scopes_json,channel_id,delivery_mode,integration_id FROM api_keys
            WHERE tenant_id=? AND id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW()) FOR UPDATE');
        $query->execute([$tenant, $credential['id']]);
        $current = $query->fetch(PDO::FETCH_ASSOC);
        if (!$current) return false;
        foreach ($current as $field => $value) {
            if ($credential[$field] !== $value) return false;
        }
        return true;
    }
}
