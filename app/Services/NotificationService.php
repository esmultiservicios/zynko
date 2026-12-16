<?php

declare(strict_types=1);
require_once __DIR__.'/../Support/ZynkoTransport.php';
require_once __DIR__.'/../Support/ZynkoSecrets.php';
require_once __DIR__ . '/../Support/Environment.php';


require_once __DIR__ . '/EmailTemplates.php';
require_once __DIR__ . '/EmailValidator.php';

final class NotificationService
{
    private EmailValidator $emailValidator;

    public function __construct(
        private PDO $pdo,
        private string $root
    ) {
        $this->emailValidator = new EmailValidator();
    }

    private function dec(?string $value): string
    {
        $env=@parse_ini_file(zynkoEnvFile($this->root),false,INI_SCANNER_RAW)?:[];
        return ZynkoSecrets::open($value,$env,'mail',true);
    }

    private function platformTenantId(): int
    {
        require_once __DIR__.'/../Support/Plan.php';
        return zynkoPlatformTenantId($this->pdo);
    }

    /** Platform account-security mail must never use a customer's unrelated mailbox. */
    private function securityConfig(): ?array
    {
        $platformId = $this->platformTenantId();
        return $platformId > 0 ? $this->cfg($platformId, 'noreply') : null;
    }

    private function unavailable(int $tenantId, string $to, string $subject, array $meta, string $message, bool $skipped = false): array
    {
        $result = ['success'=>false, 'message'=>$message];
        if ($skipped) $result['skipped'] = true;
        $this->logDirect($tenantId, $to, $subject, [], $result, $meta);
        return $result;
    }

    private function cfg(int $tenantId, string $purpose = 'notifications', bool $test = false): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT * FROM correo WHERE tenant_id=? AND is_default=1 AND estado=1 ORDER BY correo_id DESC LIMIT 1'
        );
        $query->execute([$tenantId]);

        $config = $query->fetch() ?: null;
        if (!$config || strtoupper((string)$config['metodo_envio']) !== 'GRAPH') return $config;
        // Graph credentials identify the application; only a saved purpose mailbox may send.
        // Primary is reserved for configuration; a general test uses the notifications route.
        $explicitPurposeTest = $test && $purpose !== 'primary';
        if ($purpose === 'primary') $purpose = 'notifications';
        $platformId=$this->platformTenantId();
        try {
            if ($tenantId!==$platformId && !$explicitPurposeTest) {
                $hasRoutes=$this->pdo->prepare('SELECT COUNT(*) FROM mail_sender_routes WHERE tenant_id=?');
                $hasRoutes->execute([$tenantId]);
                if (!(int)$hasRoutes->fetchColumn()) return $config;
            }
            $route = $this->pdo->prepare('SELECT mailbox FROM mail_sender_routes WHERE tenant_id=? AND purpose=?'.($test?'':' AND verified_at IS NOT NULL'));
            $route->execute([$tenantId,$purpose]);
            $mailbox = trim((string)($route->fetchColumn() ?: ''));
            if ($tenantId===$platformId && strcasecmp($mailbox,'administracion@esmultiservicios.com')===0) {
                $config['graph_user']='';
                $config['_sender_route_error']='El correo administrativo de ES MULTISERVICIOS no es un remitente Graph de ZYNKO. Configure el buzón correspondiente.';
            } elseif (!filter_var($mailbox,FILTER_VALIDATE_EMAIL)) {
                $config['graph_user']='';
                $config['_sender_route_error']='Remitente Graph no guardado o no validado: '.$purpose.'. Configure y pruebe este buzón en Remitentes por propósito.';
            } else { $config['graph_user']=$mailbox; $config['_sender_purpose']=$purpose; }
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') throw $e;
            if($tenantId!==$platformId && !$explicitPurposeTest) return $config;
            $config['graph_user']='';
            $config['_sender_route_error']='Falta la tabla de remitentes Graph. Aplique la actualización de ZYNKO.';
        }
        return $config;
    }

    public function canSendMessageNotice(int $tenantId): bool
    {
        if (empty($this->setting($tenantId)['message_enabled'])) return false;
        $config = $this->cfg($tenantId);
        return $config !== null && empty($config['_sender_route_error']);
    }

    private function setting(int $tenantId): array
    {
        $defaults = [
            'login_enabled' => 1,
            'message_enabled' => 1,
            'handoff_enabled' => 1,
            'critical_enabled' => 1,
            'cooldown_minutes' => 10,
        ];

        try {
            $query = $this->pdo->prepare(
                'SELECT * FROM notification_runtime_settings WHERE tenant_id=?'
            );
            $query->execute([$tenantId]);

            return $query->fetch() ?: $defaults;
        } catch (Throwable $e) {
            return $defaults;
        }
    }

    private function publicBase(): string
    {
        $env = @parse_ini_file(zynkoEnvFile($this->root), false, INI_SCANNER_RAW) ?: [];
        $base = trim((string)($env['APP_URL'] ?? ''));

        if ($base === '') {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
            $base = ($https ? 'https' : 'http') . '://' . (string)'zynko.local';
        }

        $base = rtrim($base, '/');
        if (str_ends_with(strtolower($base), '/public')) {
            $base = substr($base, 0, -7);
        }

        return rtrim($base, '/');
    }

    public function send(
        int $tenantId,
        string $event,
        string $to,
        string $subject,
        string $message,
        array $meta = []
    ): array {
        $settings = $this->setting($tenantId);
        $map = [
            'login' => 'login_enabled',
            'message' => 'message_enabled',
            'handoff' => 'handoff_enabled',
            'critical' => 'critical_enabled',
        ];
        $column = $map[$event] ?? 'critical_enabled';

        if (empty($settings[$column])) {
            return $this->unavailable($tenantId, $to, $subject, ['event'=>$event], 'Notificación desactivada en las preferencias de correo.', true);
        }

        $cooldown = max(0, (int)($settings['cooldown_minutes'] ?? 10));
        $dedupeKey = (string)($meta['dedupe_key'] ?? $event);

        if ($event === 'message' && $cooldown > 0) {
            $query = $this->pdo->prepare(
                "SELECT id
                 FROM notification_log
                 WHERE tenant_id=?
                   AND channel='email'
                   AND status='sent'
                   AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.dedupe_key'))=?
                   AND created_at>=DATE_SUB(NOW(),INTERVAL ? MINUTE)
                 LIMIT 1"
            );
            $query->execute([$tenantId, $dedupeKey, $cooldown]);

            if ($query->fetch()) {
                return [
                    'success' => false,
                    'skipped' => true,
                    'message' => 'Agrupado para evitar spam',
                ];
            }
        }

        $config = $event === 'login' ? $this->securityConfig() : $this->cfg($tenantId, 'notifications');
        if (!$config) {
            return $this->unavailable($tenantId, $to, $subject, ['event'=>$event], $event === 'login' ? 'Proveedor de correo de ZYNKO no configurado para seguridad.' : 'Correo no configurado');
        }

        $query = $this->pdo->prepare(
            'SELECT t.name,b.app_title,b.logo_path
             FROM tenants t
             LEFT JOIN branding_settings b ON b.tenant_id=t.id
             WHERE t.id=?'
        );
        $query->execute([$tenantId]);
        $branding = $query->fetch() ?: [];
        $base = $this->publicBase();

        $html = EmailTemplates::generic(
            strtoupper($event === 'message' ? 'NUEVO MENSAJE' : ($event === 'login' ? 'SEGURIDAD' : 'NIVO')),
            $subject,
            $message,
            [
                'company_name' => $branding['name'] ?? 'Tu empresa',
                'app_title' => $branding['app_title'] ?? 'ZYNKO',
                'logo_url' => !empty($branding['logo_path'])
                    ? $base . '/' . ltrim((string)$branding['logo_path'], '/')
                    : '',
                'app_url' => $base . (!empty($meta['followup_contact']) && empty($meta['followup_conversation'])
                    ? '/?page=clients&contact='.(int)$meta['followup_contact'].'#client-activities'
                    : '/?page=' . ($event === 'message' || $event === 'handoff' ? 'inbox' : 'dashboard')
                        . (!empty($meta['followup_conversation'])?'&conversation='.(int)$meta['followup_conversation']:'')),
            ],
            $event === 'login' ? 'SEGURIDAD' : strtoupper($event)
        );

        $result = $this->deliver($config, $to, $subject, $html);
        $this->logDirect($tenantId, $to, $subject, $config, $result, array_merge($meta, [
            'sender_purpose' => $event==='login'?'noreply':'notifications',
            'event' => $event,
            'dedupe_key' => $dedupeKey,
        ]));

        return $result;
    }

    public function sendAccountCreated(int $tenantId, string $to): array
    {
        $config = $this->securityConfig();
        if (!$config) return $this->unavailable($tenantId, $to, 'Tu cuenta de ZYNKO fue creada', ['event'=>'account_created'], 'Proveedor de correo de ZYNKO no configurado para seguridad.');

        $query = $this->pdo->prepare(
            'SELECT t.name,b.app_title,b.logo_path
             FROM tenants t
             LEFT JOIN branding_settings b ON b.tenant_id=t.id
             WHERE t.id=?'
        );
        $query->execute([$tenantId]);
        $branding = $query->fetch() ?: [];
        $base = $this->publicBase();
        $settings = [
            'company_name' => $branding['name'] ?? 'Tu empresa',
            'app_title' => $branding['app_title'] ?? 'ZYNKO',
            'logo_url' => !empty($branding['logo_path'])
                ? $base . '/' . ltrim((string)$branding['logo_path'], '/')
                : '',
            'app_url' => $base . '/',
        ];
        $subject = 'Tu cuenta de ZYNKO fue creada';
        $html = EmailTemplates::accountCreated($settings);
        $result = $this->deliver($config, $to, $subject, $html);

        $this->logSimple(
            $tenantId,
            $to,
            $subject,
            $config,
            $result,
            ['event' => 'account_created']
        );

        return $result;
    }

    public function sendRegistrationCode(
        int $platformTenantId,
        string $to,
        string $code,
        string $company
    ): array {
        $config = $this->cfg($platformTenantId, 'noreply');
        if (!$config) return $this->unavailable($platformTenantId, $to, 'ZYNKO · Código de verificación', ['event'=>'registration_verification'], 'El correo principal de ZYNKO no está configurado.');

        $query = $this->pdo->prepare(
            'SELECT t.name,b.app_title,b.logo_path
             FROM tenants t
             LEFT JOIN branding_settings b ON b.tenant_id=t.id
             WHERE t.id=?'
        );
        $query->execute([$platformTenantId]);
        $branding = $query->fetch() ?: [];
        $base = $this->publicBase();
        $settings = [
            'company_name' => $branding['name'] ?? 'ZYNKO',
            'app_title' => $branding['app_title'] ?? 'ZYNKO',
            'logo_url' => !empty($branding['logo_path'])
                ? $base . '/' . ltrim((string)$branding['logo_path'], '/')
                : '',
            'app_url' => $base . '/',
        ];
        $subject = 'ZYNKO · Código de verificación';
        $html = EmailTemplates::verificationCode($code, $company, $settings);
        $result = $this->deliver($config, $to, $subject, $html);

        $this->logDirect(
            $platformTenantId,
            $to,
            $subject,
            $config,
            $result,
            [
                'event' => 'registration_verification',
                'company' => $company,
            ]
        );

        return $result;
    }

    public function sendFreeAccountWelcome(int $platformTenantId, string $to, array $account): array
    {
        $config = $this->cfg($platformTenantId, 'noreply');
        if (!$config) return $this->unavailable($platformTenantId, $to, 'Bienvenido a ZYNKO · Plan Gratis activado', ['event'=>'free_account_welcome'], 'El correo principal de ZYNKO no está configurado.');

        $subject = 'Bienvenido a ZYNKO · Plan Gratis activado';
        $html = EmailTemplates::freeAccountWelcome(
            $account,
            $this->platformSettings($platformTenantId, '/')
        );
        $result = $this->deliver($config, $to, $subject, $html);

        $this->logDirect(
            $platformTenantId,
            $to,
            $subject,
            $config,
            $result,
            [
                'event' => 'free_account_welcome',
                'tenant_id' => $account['tenant_id'] ?? null,
            ]
        );

        return $result;
    }

    public function sendNewCustomerAdmin(int $platformTenantId, string $to, array $customer): array
    {
        $config = $this->cfg($platformTenantId);
        if (!$config) return $this->unavailable($platformTenantId, $to, 'ZYNKO · Nuevo cliente registrado', ['event'=>'new_customer'], 'El correo principal de ZYNKO no está configurado.');

        $subject = 'ZYNKO · Nuevo cliente registrado · ' . ($customer['company_name'] ?? 'Nueva empresa');
        $html = EmailTemplates::newCustomerAdmin(
            $customer,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );
        $result = $this->deliver($config, $to, $subject, $html);

        $this->logDirect(
            $platformTenantId,
            $to,
            $subject,
            $config,
            $result,
            [
                'event' => 'new_customer',
                'tenant_id' => $customer['tenant_id'] ?? null,
                'customer_email' => $customer['email'] ?? '',
            ]
        );

        return $result;
    }

    public function sendPasswordReset(int $tenantId, string $to, string $url): array
    {
        $config = $this->securityConfig();
        if (!$config) return $this->unavailable($tenantId, $to, 'ZYNKO - Restablecer contraseña', ['event'=>'password_reset'], 'Proveedor de correo de ZYNKO no configurado para seguridad.');

        $query = $this->pdo->prepare('SELECT name FROM tenants WHERE id=?');
        $query->execute([$tenantId]);
        $company = (string)($query->fetchColumn() ?: 'Tu empresa');
        $subject = 'ZYNKO - Restablecer contraseña';
        $html = EmailTemplates::generic(
            'SEGURIDAD',
            'Restablecer contraseña',
            'Recibimos una solicitud para restablecer tu contraseña. Abre este enlace (válido por 30 minutos): '
                . $url
                . "\n\nSi no solicitaste este cambio, ignora este mensaje.",
            [
                'company_name' => $company,
                'app_title' => 'ZYNKO',
                'app_url' => $url,
            ],
            'SEGURIDAD'
        );
        $result = $this->deliver($config, $to, $subject, $html);

        $this->logDirect(
            $tenantId,
            $to,
            $subject,
            $config,
            $result,
            ['event' => 'password_reset']
        );

        return $result;
    }

    public function sendPasswordChanged(int $tenantId, string $to): array
    {
        $subject = 'ZYNKO · Tu contraseña fue actualizada';
        $config = $this->securityConfig();
        if (!$config) return $this->unavailable($tenantId, $to, $subject, ['event'=>'password_changed'], 'Proveedor de correo de ZYNKO no configurado para seguridad.');
        $html = EmailTemplates::generic('SEGURIDAD', 'Contraseña actualizada',
            'La contraseña de tu cuenta de ZYNKO fue modificada el '.date('d/m/Y H:i').'. Se revocaron las sesiones anteriores. Si no reconoces este cambio, contacta de inmediato con soporte.',
            $this->platformSettings($tenantId, '/?page=login'), 'SEGURIDAD');
        $result = $this->deliver($config, $to, $subject, $html);
        $this->logDirect($tenantId, $to, $subject, $config, $result, ['event'=>'password_changed']);
        return $result;
    }

    private function platformSettings(int $platformTenantId, string $path = '/?page=billing'): array
    {
        $query = $this->pdo->prepare(
            'SELECT t.name,b.app_title,b.logo_path
             FROM tenants t
             LEFT JOIN branding_settings b ON b.tenant_id=t.id
             WHERE t.id=?'
        );
        $query->execute([$platformTenantId]);
        $branding = $query->fetch() ?: [];
        $base = $this->publicBase();

        return [
            'company_name' => $branding['name'] ?? 'ZYNKO',
            'app_title' => $branding['app_title'] ?? 'ZYNKO',
            'logo_url' => !empty($branding['logo_path'])
                ? $base . '/' . ltrim((string)$branding['logo_path'], '/')
                : '',
            'app_url' => $base . $path,
        ];
    }

    private function directPlatformMail(
        int $platformTenantId,
        string $to,
        string $subject,
        string $html,
        array $meta = []
    ): array {
        $event = (string)($meta['event'] ?? '');
        $purpose = str_starts_with($event,'subscription_') || str_starts_with($event,'plan_') ? 'billing' : (str_starts_with($event,'public_contact_') ? 'support' : ($event==='user_lifecycle'?'noreply':'notifications'));
        $config = $this->cfg($platformTenantId,$purpose);
        if (!$config) return $this->unavailable($platformTenantId, $to, $subject, $meta, 'El correo principal de ZYNKO no está configurado.');

        $result = $this->deliver($config, $to, $subject, $html);
        $this->logDirect($platformTenantId, $to, $subject, $config, $result, $meta);

        return $result;
    }

    public function sendPlanCatalogAdmin(
        int $platformTenantId,
        string $to,
        string $action,
        array $plan,
        ?array $previousPlan = null
    ): array {
        $verb = [
            'created' => 'creado',
            'updated' => 'actualizado',
            'deleted' => 'eliminado',
        ][$action] ?? 'actualizado';
        $subject = 'ZYNKO · Plan ' . $verb . ' · ' . ($plan['name'] ?? 'Plan');
        $html = EmailTemplates::planCatalogEvent(
            $action,
            $plan,
            $this->platformSettings($platformTenantId),
            $previousPlan
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'plan_' . $action,
                'plan_id' => $plan['id'] ?? null,
                'plan_name' => $plan['name'] ?? '',
            ]
        );
    }

    public function sendPlanRequestCustomer(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Solicitud de plan recibida · ' . ($data['plan_name'] ?? 'Plan');
        $html = EmailTemplates::planRequestCustomer(
            $data,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'plan_request_customer',
                'tenant_id' => $data['tenant_id'] ?? null,
                'plan_id' => $data['plan_id'] ?? null,
                'request_id' => $data['request_id'] ?? null,
            ]
        );
    }

    public function sendPlanRequestAdmin(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Nueva solicitud de plan · ' . ($data['company_name'] ?? 'Empresa');
        $html = EmailTemplates::planRequestAdmin(
            $data,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'plan_request_admin',
                'tenant_id' => $data['tenant_id'] ?? null,
                'plan_id' => $data['plan_id'] ?? null,
                'request_id' => $data['request_id'] ?? null,
            ]
        );
    }

    public function sendSubscriptionCustomer(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Tu suscripción fue actualizada · ' . ($data['plan_name'] ?? 'Plan');
        $html = EmailTemplates::subscriptionChangedCustomer(
            $data,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'subscription_customer',
                'tenant_id' => $data['tenant_id'] ?? null,
                'plan_id' => $data['plan_id'] ?? null,
                'status' => $data['status'] ?? '',
            ]
        );
    }

    public function sendSubscriptionAdmin(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Suscripción actualizada · ' . ($data['company_name'] ?? 'Empresa');
        $html = EmailTemplates::subscriptionChangedAdmin(
            $data,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'subscription_admin',
                'tenant_id' => $data['tenant_id'] ?? null,
                'plan_id' => $data['plan_id'] ?? null,
                'status' => $data['status'] ?? '',
            ]
        );
    }

    public function sendPlanRequestResolved(int $platformTenantId, string $to, array $data): array
    {
        $approved = ($data['resolution'] ?? '') === 'approved';
        $subject = 'ZYNKO · Solicitud de plan '
            . ($approved ? 'aprobada' : 'actualizada')
            . ' · '
            . ($data['plan_name'] ?? 'Plan');
        $html = EmailTemplates::planRequestResolved(
            $data,
            $this->platformSettings($platformTenantId, '/?page=billing')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'plan_request_' . ($data['resolution'] ?? 'updated'),
                'tenant_id' => $data['tenant_id'] ?? null,
                'plan_id' => $data['plan_id'] ?? null,
                'request_id' => $data['request_id'] ?? null,
            ]
        );
    }

    public function sendUserLifecycle(
        int $platformTenantId,
        string $to,
        string $title,
        string $message,
        array $meta = []
    ): array {
        $html = EmailTemplates::userLifecycle(
            $title,
            $message,
            $this->platformSettings($platformTenantId, '/?page=users')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            'ZYNKO · ' . $title,
            $html,
            array_merge(['event' => 'user_lifecycle'], $meta)
        );
    }

    public function sendChannelLifecycle(
        int $platformTenantId,
        string $to,
        string $title,
        string $message,
        array $meta = []
    ): array {
        $html = EmailTemplates::channelLifecycle(
            $title,
            $message,
            $this->platformSettings($platformTenantId, '/?page=channels')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            'ZYNKO · ' . $title,
            $html,
            array_merge(['event' => 'channel_lifecycle'], $meta)
        );
    }

    public function sendAdministrativeEvent(
        int $platformTenantId,
        string $to,
        string $title,
        string $message,
        array $meta = []
    ): array {
        $page = preg_replace('/[^a-z0-9_-]/i', '', (string)($meta['page'] ?? 'dashboard')) ?: 'dashboard';
        $settings = $this->platformSettings($platformTenantId, '/?page=' . $page);
        $html = ($meta['event'] ?? '') === 'service_monitor' && !empty($meta['changes']) && is_array($meta['changes'])
            ? EmailTemplates::serviceMonitor($title, $message, $meta['changes'], $settings)
            : EmailTemplates::administrativeNotice($title, $message, $settings, (string)($meta['event'] ?? ''));

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            'ZYNKO · ' . $title,
            $html,
            array_merge(['event' => 'admin_action'], $meta)
        );
    }

    public function sendPublicContactAdmin(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Nueva consulta web · ' . ($data['subject_label'] ?? 'Contacto');
        $html = EmailTemplates::publicContactAdmin(
            $data,
            $this->platformSettings($platformTenantId, '/#contacto')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'public_contact_admin',
                'inquiry_id' => $data['inquiry_id'] ?? null,
                'contact_email' => $data['email'] ?? '',
                'source' => $data['source'] ?? '',
            ]
        );
    }

    public function sendPublicContactConfirmation(int $platformTenantId, string $to, array $data): array
    {
        $subject = 'ZYNKO · Recibimos tu consulta';
        $html = EmailTemplates::publicContactConfirmation(
            $data,
            $this->platformSettings($platformTenantId, '/')
        );

        return $this->directPlatformMail(
            $platformTenantId,
            $to,
            $subject,
            $html,
            [
                'event' => 'public_contact_confirmation',
                'inquiry_id' => $data['inquiry_id'] ?? null,
                'source' => $data['source'] ?? '',
            ]
        );
    }

    public function sendTest(int $tenantId, string $to, string $purpose = 'primary', ?string $expectedMailbox = null): array
    {
        if (!in_array($purpose,['primary','notifications','noreply','billing','support'],true)) throw new InvalidArgumentException('Remitente inválido.');
        $config = $this->cfg($tenantId,$purpose,true);
        if ($purpose==='primary' && !empty($config['_sender_purpose'])) $purpose=$config['_sender_purpose'];
        if (!$config) {
            return [
                'success' => false,
                'message' => 'Primero guarda y activa un proveedor de correo.',
            ];
        }

        if ($expectedMailbox !== null && (strtoupper((string)$config['metodo_envio'])!=='GRAPH' || strcasecmp((string)($config['graph_user']??''),$expectedMailbox)!==0)) {
            return ['success'=>false,'message'=>'El remitente guardado cambió antes de la prueba. Guarde el buzón de nuevo.'];
        }

        $query = $this->pdo->prepare(
            'SELECT t.name,b.app_title,b.logo_path
             FROM tenants t
             LEFT JOIN branding_settings b ON b.tenant_id=t.id
             WHERE t.id=?'
        );
        $query->execute([$tenantId]);
        $branding = $query->fetch() ?: [];
        $base = $this->publicBase();
        $settings = [
            'company_name' => $branding['name'] ?? 'Tu empresa',
            'app_title' => $branding['app_title'] ?? 'ZYNKO',
            'logo_url' => !empty($branding['logo_path'])
                ? $base . '/' . ltrim((string)$branding['logo_path'], '/')
                : '',
            'app_url' => $base . '/',
        ];
        $subject = 'ZYNKO · Prueba de correo'.($purpose!=='primary'?' · '.$purpose:'');
        if($purpose!=='primary' && strtoupper((string)$config['metodo_envio'])!=='GRAPH')return ['success'=>false,'message'=>'Active Microsoft Graph para probar remitentes.'];
        $html = EmailTemplates::test($settings);
        $result = $this->deliver($config, $to, $subject, $html);
        $result['sender_mailbox']=strtoupper((string)$config['metodo_envio'])==='GRAPH'?($config['graph_user']??''):($config['correo']??'');
        $result['sender_verified']=false;
        if (!empty($result['success']) && $purpose !== 'primary') {
            $update = $this->pdo->prepare('UPDATE mail_sender_routes SET verified_at=NOW() WHERE tenant_id=? AND purpose=? AND mailbox=?');
            $update->execute([$tenantId,$purpose,$config['graph_user']]);
            $check=$this->pdo->prepare('SELECT COUNT(*) FROM mail_sender_routes WHERE tenant_id=? AND purpose=? AND mailbox=? AND verified_at IS NOT NULL');
            $check->execute([$tenantId,$purpose,$config['graph_user']]);
            $result['sender_verified']=(bool)$check->fetchColumn();
        }

        $this->logSimple(
            $tenantId,
            $to,
            $subject,
            $config,
            $result,
            ['event' => 'test','sender_purpose'=>$purpose,'sender'=>strtoupper((string)$config['metodo_envio'])==='GRAPH'?($config['graph_user']??''):($config['correo']??'')]
        );

        return $result;
    }

    public function testIdentity(int $tenant, array $config, string $mailbox, string $recipient): bool
    {
        if (!filter_var($mailbox,FILTER_VALIDATE_EMAIL)) return false;
        if ($config['metodo_envio']==='GRAPH') {
            $config['graph_user']=$mailbox;
        } else {
            $host=(string)$config['server'];
            $addresses=filter_var($host,FILTER_VALIDATE_IP)?[$host]:gethostbynamel($host);
            if (!$addresses) return false;
            foreach ($addresses as $address) {
                if (!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)) return false;
            }
            $config['_smtp_address']=$addresses[0];
            $config['_smtp_from']=$mailbox;
        }
        $subject='ZYNKO · Prueba de identidad de correo';
        $result=$this->deliver($config,$recipient,$subject,'<p>Prueba de conexión y remitente de ZYNKO.</p>');
        $this->logSimple($tenant,$recipient,$subject,$config,$result,['event'=>'identity_test','sender'=>$mailbox]);
        return !empty($result['success']);
    }

    public function dispatchEmailApi(int $tenant,array $config,string $mailbox,array $payload): string
    {
        $config['_email_api']=$payload;
        $addresses=array_values(array_unique([...$payload['to'],...$payload['cc'],...$payload['bcc']]));
        if($config['metodo_envio']==='GRAPH'){
            $config['graph_user']=$mailbox;
            $result=$this->graph($config,$payload['to'],$payload['subject'],$payload['content']);
        }else{
            $host=(string)$config['server'];
            $ips=filter_var($host,FILTER_VALIDATE_IP)?[$host]:gethostbynamel($host);
            if(!$ips)return 'retry';
            foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE))return 'failed';
            $config['_smtp_address']=$ips[0];
            $config['_smtp_from']=$mailbox;
            $result=$this->smtp($config,$addresses,$payload['subject'],$payload['content']);
        }
        return !empty($result['success'])?'accepted':($result['email_api_state']??'failed');
    }

    private function nivoInlineImage(string $html): ?string
    {
        if (!str_contains($html, 'cid:zynko-nivo')) return null;
        $path = $this->root . '/public/assets/img/nivo-email-mail.png';
        return is_file($path) && is_readable($path) ? (file_get_contents($path) ?: null) : null;
    }

    private function deliver(array $config, string|array $to, string $subject, string $html): array
    {
        if (!empty($config['_sender_route_error'])) return ['success'=>false,'message'=>$config['_sender_route_error'],'sent_recipients'=>[],'rejected_recipients'=>[]];
        try {
            $validated = $this->emailValidator->validateRecipients($to);
            $validRecipients = $validated['valid'];
            $rejectedRecipients = $validated['rejected'];

            if ($validRecipients === []) {
                return [
                    'success' => false,
                    'message' => $this->validationFailureMessage($rejectedRecipients),
                    'sent_recipients' => [],
                    'rejected_recipients' => $rejectedRecipients,
                ];
            }

            $result = strtoupper((string)($config['metodo_envio'] ?? '')) === 'GRAPH'
                ? $this->graph($config, $validRecipients, $subject, $html)
                : $this->smtp($config, $validRecipients, $subject, $html);

            $result['sender'] = strtoupper((string)($config['metodo_envio']??''))==='GRAPH'?(string)($config['graph_user']??''):(string)($config['correo']??'');
            $result['rejected_recipients'] = array_merge(
                $rejectedRecipients,
                $result['rejected_recipients'] ?? []
            );
            $result['sent_recipients'] = $result['sent_recipients'] ?? [];
            $result['partial'] = !empty($result['success']) && !empty($result['rejected_recipients']);

            if (!empty($result['success']) && !empty($result['rejected_recipients'])) {
                $result['message'] = 'Enviado a destinatarios válidos; algunos destinatarios fueron rechazados.';
            }

            return $result;
        } catch (Throwable $e) {
            return ['success'=>false,'message'=>'Error interno al procesar el envío de correo. Revise la configuración y el proveedor.','sent_recipients'=>[],'rejected_recipients'=>[]];
        }
    }

    private function graph(array $config, array $recipients, string $subject, string $html): array
    {
        $tenant = trim((string)($config['tenant_graph_id'] ?? ''));
        $client = trim((string)($config['client_id'] ?? ''));
        $secret = $this->dec($config['client_secret'] ?? '');
        $from = trim((string)($config['graph_user'] ?? ''));

        if (!$tenant || !$client || !$secret || !$from || !function_exists('curl_init')) {
            return [
                'success' => false,
                'message' => 'Microsoft Graph incompleto',
                'sent_recipients' => [],
                'rejected_recipients' => [],
            ];
        }

        $ch = curl_init(
            'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token'
        );
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => http_build_query([
                'client_id' => $client,
                'client_secret' => $secret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]),
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        $json = json_decode((string)$raw, true);
        if ($code < 200 || $code >= 300 || empty($json['access_token'])) {
            return [
                'success' => false,
                'message' => 'No se pudo autenticar Microsoft Graph',
                'email_api_state' => ($code===0||$code===429||$code>=500)?'retry':'failed',
                'sent_recipients' => [],
                'rejected_recipients' => [],
            ];
        }

        $toRecipients = [];
        foreach ($recipients as $recipient) {
            $toRecipients[] = [
                'emailAddress' => [
                    'address' => $recipient,
                ],
            ];
        }

        $payload = [
            'message' => [
                'subject' => $subject,
                'body' => [
                    'contentType' => 'HTML',
                    'content' => $html,
                ],
                'toRecipients' => $toRecipients,
            ],
            'saveToSentItems' => (bool)($config['save_to_sent_items'] ?? 1),
        ];

        if(isset($config['_email_api'])){
            $email=$config['_email_api'];
            $payload['message']['body']['contentType']=$email['format']==='text'?'Text':'HTML';
            $payload['message']['internetMessageHeaders']=[['name'=>'X-Zynko-Request-Id','value'=>$email['request_id']]];
            $address=static fn(string $mail)=>['emailAddress'=>['address'=>$mail]];
            foreach(['cc','bcc'] as $kind)$payload['message'][$kind.'Recipients']=array_map($address,$email[$kind]);
            if($email['reply_to']!==null)$payload['message']['replyTo']=[$address($email['reply_to'])];
            $payload['message']['attachments']=array_map(static fn($file)=>[
                '@odata.type'=>'#microsoft.graph.fileAttachment','name'=>$file['name'],'contentType'=>$file['mime'],'contentBytes'=>$file['base64']
            ],$email['attachments']);
        }

        $nivoBytes = isset($config['_email_api'])?null:$this->nivoInlineImage($html);
        if ($nivoBytes !== null) {
            $payload['message']['attachments'] = [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => 'nivo.png',
                'contentType' => 'image/png',
                'contentBytes' => base64_encode($nivoBytes),
                'contentId' => 'zynko-nivo',
                'isInline' => true,
            ]];
        }

        $ch = curl_init(
            'https://graph.microsoft.com/v1.0/users/' . rawurlencode($from) . '/sendMail'
        );
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $json['access_token'],
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($code === 202) {
            return [
                'success' => true,
                'message' => 'Enviado',
                'sent_recipients' => $recipients,
                'rejected_recipients' => [],
            ];
        }

        return [
            'success' => false,
            'message' => 'Error Graph HTTP ' . $code,
            'email_api_state' => $code===429?'retry':(($code===0||$code===408||$code>=500)?'uncertain':'failed'),
            'sent_recipients' => [],
            'rejected_recipients' => [],
        ];
    }

    private function smtp(array $config, array $recipients, string $subject, string $html): array
    {
        $host = trim((string)($config['server'] ?? ''));
        $port = (int)($config['port'] ?? 587);
        $secure = strtolower((string)($config['smtp_secure'] ?? 'tls'));
        $user = trim((string)($config['correo'] ?? ''));
        $password = $this->dec($config['password'] ?? '');

        if (!ZynkoTransport::mailHost($host) || $port<1 || $port>65535 || !in_array($secure,['ssl','tls'],true) || !$user || !$password) {
            return [
                'success' => false,
                'message' => 'SMTP incompleto',
                'sent_recipients' => [],
                'rejected_recipients' => [],
            ];
        }

        $context=stream_context_create(['ssl'=>['peer_name'=>$host,'verify_peer'=>true,
            'verify_peer_name'=>true,'allow_self_signed'=>false,'crypto_method'=>ZynkoTransport::TLS_CLIENT]]);
        $peer=$config['_smtp_address']??$host;
        $address=str_contains($peer,':')?'['.$peer.']':$peer;
        $from=$config['_smtp_from']??$user;
        $fp = @stream_socket_client(
            ($secure === 'ssl' ? 'tls://' : 'tcp://') . $address . ':' . $port,
            $errorNumber,
            $errorMessage,
            12, STREAM_CLIENT_CONNECT, $context
        );

        if (!$fp) {
            return [
                'success' => false,
                'message' => 'No se pudo conectar SMTP',
                'email_api_state' => 'retry',
                'sent_recipients' => [],
                'rejected_recipients' => [],
            ];
        }

        stream_set_timeout($fp, 15);

        $read = static function () use ($fp): array {
            $raw = '';
            while (($line = fgets($fp, 515)) !== false) {
                $raw .= $line;
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }

            return [
                'code' => (int)substr($raw, 0, 3),
                'raw' => trim($raw),
            ];
        };

        $command = static function (string $value, int|array $accepted) use ($fp, $read): array {
            fwrite($fp, $value . "\r\n");
            $response = $read();

            if (!in_array($response['code'], (array)$accepted, true)) {
                throw new RuntimeException('SMTP ' . $response['code']);
            }

            return $response;
        };

        $dataStarted=false;
        try {
            $read();
            $command('EHLO ' . 'zynko.local', 250);

            if ($secure === 'tls') {
                $command('STARTTLS', 220);
                $cryptoEnabled = @stream_socket_enable_crypto(
                    $fp,
                    true,
                    ZynkoTransport::TLS_CLIENT
                );
                if ($cryptoEnabled !== true) {
                    throw new RuntimeException('No se pudo iniciar TLS en SMTP');
                }
                $command('EHLO ' . 'zynko.local', 250);
            }

            $command('AUTH LOGIN', 334);
            $command(base64_encode($user), 334);
            $command(base64_encode($password), 235);
            $command('MAIL FROM:<' . $from . '>', 250);

            $acceptedRecipients = [];
            $smtpRejected = [];

            foreach ($recipients as $recipient) {
                fwrite($fp, 'RCPT TO:<' . $recipient . ">\r\n");
                $response = $read();

                if (in_array($response['code'], [250, 251], true)) {
                    $acceptedRecipients[] = $recipient;
                    continue;
                }

                $smtpRejected[] = [
                    'valid' => false,
                    'email' => $recipient,
                    'original' => $recipient,
                    'domain' => strtolower((string)substr(strrchr($recipient, '@') ?: '', 1)),
                    'code' => 'smtp_recipient_rejected',
                    'reason' => 'El servidor SMTP rechazó el destinatario con código ' . $response['code'] . '.',
                    'suggestion' => null,
                    'dns' => 'validated_before_smtp',
                    'smtp_code' => $response['code'],
                ];
            }

            if ($acceptedRecipients === [] || (isset($config['_email_api'])&&$smtpRejected)) {
                @fwrite($fp, "QUIT\r\n");
                fclose($fp);

                return [
                    'success' => false,
                    'message' => 'El servidor SMTP rechazó los destinatarios.',
                    'email_api_state' => array_filter($smtpRejected,static fn($item)=>$item['smtp_code']>=500)?'failed':'retry',
                    'sent_recipients' => [],
                    'rejected_recipients' => $smtpRejected,
                ];
            }

            $command('DATA', 354);
            $nivoBytes = isset($config['_email_api'])?null:$this->nivoInlineImage($html);
            $boundary = 'zynko_related_' . bin2hex(random_bytes(12));
            $headers = [
                'From: ZYNKO <' . $from . '>',
                'To: ' . implode(', ', array_map(
                    static fn(string $recipient): string => '<' . $recipient . '>',
                    $acceptedRecipients
                )),
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                $nivoBytes !== null ? 'Content-Type: multipart/related; boundary="' . $boundary . '"' : 'Content-Type: text/html; charset=UTF-8',
            ];
            if ($nivoBytes === null) $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($html));
            if ($nivoBytes !== null) {
                $body = '--' . $boundary . "\r\n"
                    . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($html))
                    . "\r\n--" . $boundary . "\r\n"
                    . "Content-Type: image/png; name=\"nivo.png\"\r\n"
                    . "Content-ID: <zynko-nivo>\r\nContent-Disposition: inline; filename=\"nivo.png\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n\r\n"
                    . chunk_split(base64_encode($nivoBytes))
                    . "\r\n--" . $boundary . "--\r\n";
            }
            if(isset($config['_email_api'])){
                $email=$config['_email_api'];
                $boundary='zynko_mix_'.bin2hex(random_bytes(18));
                $headers=['From: <'.$from.'>','To: '.implode(",\r\n " ,$email['to']),
                    'Subject: =?UTF-8?B?'.base64_encode($subject).'?=','MIME-Version: 1.0',
                    'Content-Type: multipart/mixed; boundary="'.$boundary.'"'];
                $headers[]='X-Zynko-Request-Id: '.$email['request_id'];
                if($email['cc'])$headers[]='Cc: '.implode(",\r\n " ,$email['cc']);
                if($email['reply_to']!==null)$headers[]='Reply-To: '.$email['reply_to'];
                $type=$email['format']==='text'?'text/plain':'text/html';
                $body='--'.$boundary."\r\nContent-Type: ".$type."; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html));
                foreach($email['attachments'] as $file){
                    $body.='--'.$boundary."\r\nContent-Type: ".$file['mime']."\r\nContent-Transfer-Encoding: base64\r\n"
                        .'Content-Disposition: attachment; filename="'.$file['name']."\"\r\n\r\n".chunk_split($file['base64']);
                }
                $body.='--'.$boundary."--\r\n";
            }
            // Dot-stuff for SMTP DATA without modifying the HTML message.
            $body = preg_replace('/(?<=\n)\./', '..', $body) ?? $body;
            $dataStarted=true;
            $data=implode("\r\n",$headers)."\r\n\r\n".$body."\r\n.\r\n";
            for($offset=0,$length=strlen($data);$offset<$length;$offset+=$count){
                $count=fwrite($fp,substr($data,$offset));
                if($count===false||$count===0)throw new RuntimeException('Conexión interrumpida durante SMTP DATA');
            }
            $dataResponse = $read();
            if ($dataResponse['code'] < 200 || $dataResponse['code'] >= 300) {
                throw new RuntimeException('SMTP ' . $dataResponse['code']);
            }

            @fwrite($fp, "QUIT\r\n");
            fclose($fp);

            return [
                'success' => true,
                'message' => 'Enviado',
                'sent_recipients' => $acceptedRecipients,
                'rejected_recipients' => $smtpRejected,
            ];
        } catch (Throwable $e) {
            @fclose($fp);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'email_api_state' => preg_match('/^SMTP 4[0-9]{2}$/D',$e->getMessage())?'retry':
                    (preg_match('/^SMTP 5[0-9]{2}$/D',$e->getMessage())?'failed':($dataStarted?'uncertain':'retry')),
                'sent_recipients' => [],
                'rejected_recipients' => [],
            ];
        }
    }

    private function validationFailureMessage(array $rejectedRecipients): string
    {
        if ($rejectedRecipients === []) {
            return 'No hay destinatarios válidos para enviar el correo.';
        }

        $first = $rejectedRecipients[0];
        $message = (string)($first['reason'] ?? 'Destino inválido.');
        $suggestion = trim((string)($first['suggestion'] ?? ''));

        if ($suggestion !== '') {
            $message .= ' Posible corrección: ' . $suggestion . '.';
        }

        return $message;
    }

    private function deliveryMeta(array $meta, array $result): array
    {
        $meta['sender'] = $result['sender'] ?? ($meta['sender'] ?? '');
        $meta['email_delivery'] = [
            'sent_recipients' => $result['sent_recipients'] ?? [],
            'rejected_recipients' => $result['rejected_recipients'] ?? [],
            'partial' => !empty($result['partial']),
        ];

        return $meta;
    }

    private function logDirect(
        int $tenantId,
        string $to,
        string $subject,
        array $config,
        array $result,
        array $meta = []
    ): void {
        try {
            $event = (string)($meta['event'] ?? 'system');
            $typeCode = match (true) {
                str_starts_with($event, 'registration_'),
                $event === 'user_lifecycle',
                in_array($event, ['login','password_reset','password_changed','account_created'], true) => 'security',
                $event === 'message' => 'conversation_alerts',
                $event === 'handoff' => 'nivo_ai',
                $event === 'email_test' => 'email_tests',
                str_starts_with($event, 'plan_'),
                str_starts_with($event, 'subscription_'),
                $event === 'free_account_welcome',
                $event === 'new_customer' => 'company_lifecycle',
                $event === 'channel_lifecycle' => 'channel_events',
                default => 'system_alerts',
            };

            $query = $this->pdo->prepare(
                'SELECT correo_tipo_id FROM correo_tipo WHERE codigo=? LIMIT 1'
            );
            $query->execute([$typeCode]);
            $type = $query->fetchColumn() ?: null;
            $logMeta = $this->deliveryMeta($meta, $result);

            $this->pdo->prepare(
                'INSERT INTO notification_log(
                    tenant_id,correo_tipo_id,channel,recipient,subject,status,provider,error_message,metadata_json,sent_at
                 ) VALUES(?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $tenantId,
                $type,
                'email',
                $to,
                $subject,
                !empty($result['success']) ? 'sent' : (!empty($result['skipped']) ? 'skipped' : 'failed'),
                $config['metodo_envio'] ?? 'SYSTEM',
                !empty($result['success']) ? null : ($result['message'] ?? 'Error'),
                json_encode($logMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                !empty($result['success']) ? date('Y-m-d H:i:s') : null,
            ]);
        } catch (Throwable $e) {
            error_log("ZYNKO: no se pudo registrar el resultado de una notificación de correo.");
        }
    }

    private function logSimple(
        int $tenantId,
        string $to,
        string $subject,
        array $config,
        array $result,
        array $meta
    ): void {
        try {
            $this->pdo->prepare(
                'INSERT INTO notification_log(
                    tenant_id,channel,recipient,subject,status,provider,error_message,metadata_json,sent_at
                 ) VALUES(?,?,?,?,?,?,?,?,?)'
            )->execute([
                $tenantId,
                'email',
                $to,
                $subject,
                !empty($result['success']) ? 'sent' : (!empty($result['skipped']) ? 'skipped' : 'failed'),
                $config['metodo_envio'] ?? 'SYSTEM',
                !empty($result['success']) ? null : ($result['message'] ?? 'Error'),
                json_encode(
                    $this->deliveryMeta($meta, $result),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                !empty($result['success']) ? date('Y-m-d H:i:s') : null,
            ]);
        } catch (Throwable $e) {
            error_log("ZYNKO: no se pudo registrar el resultado de una notificación de correo.");
        }
    }
}
