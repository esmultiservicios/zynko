<?php
declare(strict_types=1);

function zynkoDirectoryBadge(string $kind, string $code, ?string $label = null): string
{
    static $variants = [
        'status' => [
            'active' => ['teal', 'fa-circle-check', 'Activo'],
            'inactive' => ['slate', 'fa-power-off', 'Inactivo'],
            'disabled' => ['slate', 'fa-ban', 'Deshabilitado'],
            'invited' => ['amber', 'fa-envelope', 'Invitado'],
            'pending' => ['amber', 'fa-clock', 'Pendiente'],
            'suspended' => ['red', 'fa-shield', 'Suspendido'],
            'blocked' => ['red', 'fa-lock', 'Bloqueado'],
            'trial' => ['blue', 'fa-hourglass-half', 'En prueba'],
            'past_due' => ['amber', 'fa-clock', 'Vencido'],
            'grace' => ['amber', 'fa-clock', 'Gracia'],
            'closed' => ['slate', 'fa-circle-minus', 'Cerrado'],
            'cancelled' => ['red', 'fa-circle-xmark', 'Cancelado'],
        ],
        'role' => [
            'owner' => ['purple', 'fa-crown', 'Propietario'],
            'admin' => ['blue', 'fa-user-shield', 'Administrador'],
            'supervisor' => ['sky', 'fa-people-group', 'Supervisor'],
            'agent' => ['teal', 'fa-headset', 'Agente'],
            'operator' => ['slate', 'fa-user', 'Operador'],
        ],
        'plan' => [
            'api_only' => ['blue', 'fa-code', 'ZYNKO API'],
            'starter' => ['teal', 'fa-rocket', 'Starter'],
            'pro' => ['purple', 'fa-bolt', 'Pro'],
            'business' => ['gold', 'fa-building', 'Business'],
            '' => ['slate', 'fa-circle-minus', 'Sin plan'],
        ],
    ];
    [$tone, $icon, $text] = $variants[$kind][$code] ?? ['slate', 'fa-circle-info', $code !== '' ? ucfirst($code) : 'Sin estado'];
    $caption = htmlspecialchars($label ?: zynkoUiText($text), ENT_QUOTES, 'UTF-8');
    $roleClass = $kind === 'role' ? ' role' : '';
    return '<span class="ui-badge zynko-directory-badge'.$roleClass.'" data-tone="'.$tone.'">'
        .'<i class="fa-solid '.$icon.'" aria-hidden="true"></i><span>'.$caption.'</span></span>';
}
