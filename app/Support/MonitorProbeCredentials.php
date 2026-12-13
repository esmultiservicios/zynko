<?php
declare(strict_types=1);

require_once __DIR__.'/ZynkoSecrets.php';

final class ZynkoMonitorProbeCredentials
{
    private const FIELDS = [
        'api' => ['ZYNKO_MONITOR_API_KEY'],
        'webchat' => ['ZYNKO_MONITOR_WEBCHAT_TOKEN', 'ZYNKO_MONITOR_WEBCHAT_KEY', 'ZYNKO_MONITOR_WEBCHAT_ORIGIN'],
    ];

    public function __construct(private PDO $pdo, private array $env, private int $tenantId)
    {
        if ($tenantId < 1) throw new RuntimeException('Empresa institucional no disponible.');
    }

    private function setting(string $service): string
    {
        if (!isset(self::FIELDS[$service])) throw new InvalidArgumentException('Sondeo no válido.');
        return 'functional_probe_'.$this->tenantId.'_'.$service;
    }

    public function effective(string $service): array
    {
        $setting = $this->setting($service);
        $query = $this->pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key=?');
        $query->execute([$setting]);
        $stored = $query->fetchColumn();
        $fields = array_fill_keys(self::FIELDS[$service], '');
        if ($stored === false) return array_replace($fields, array_intersect_key($this->env, $fields));
        if ($stored === '') return $fields; // Explicit revocation also disables legacy fallback.
        $decoded = json_decode(ZynkoSecrets::open((string)$stored, $this->env, $setting), true);
        return is_array($decoded) ? array_replace($fields, array_intersect_key($decoded, $fields)) : $fields;
    }

    public function save(string $service, ?array $values): void
    {
        $setting = $this->setting($service);
        if ($values !== null && array_keys($values) !== self::FIELDS[$service]) {
            throw new InvalidArgumentException('Configuración de sondeo no válida.');
        }
        $encrypted = $values === null ? '' : ZynkoSecrets::seal(json_encode($values, JSON_THROW_ON_ERROR), $this->env, $setting);
        $query = $this->pdo->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $query->execute([$setting, $encrypted]);
    }
}
