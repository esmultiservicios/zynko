<?php
declare(strict_types=1);

require_once __DIR__.'/../app/Support/MetaCoexistence.php';
require_once __DIR__.'/../app/Services/ChannelWebhookEvents.php';

function check(bool $result, string $case): void
{
    if (!$result) {
        throw new RuntimeException($case);
    }
    echo "OK $case\n";
}

function rejects(callable $operation, string $expected): bool
{
    try {
        $operation();
        return false;
    } catch (RuntimeException $error) {
        return str_contains($error->getMessage(), $expected);
    }
}

$env = ['META_COEXISTENCE_CONFIG_ID'=>'10001', 'META_APP_ID'=>'10002', 'META_APP_SECRET'=>'dummy', 'META_WEBHOOK_VERIFY_TOKEN'=>'dummy'];
check(MetaCoexistence::ready($env) && !MetaCoexistence::ready(array_diff_key($env, ['META_COEXISTENCE_CONFIG_ID'=>true])), 'La opción tiene habilitación independiente del flujo general');
check(rejects(fn () => MetaCoexistence::requireNumber('15555556844'), 'Selecciona en Meta'), 'Rechaza otro número con los mismos cuatro dígitos');
$phone = '10003';
$waba = '10004';
$app = '10002';
$target = ['id'=>$phone, 'display_phone_number'=>'+'.MetaCoexistence::PHONE];
$proof = ['appsecret_proof'=>'dummy'];
$discovery = static fn ($edge, $params) => isset($params['after'])
    ? ['data'=>[$target]]
    : ['data'=>[['id'=>'10005', 'display_phone_number'=>'15555556844']], 'paging'=>['next'=>'opaque', 'cursors'=>['after'=>'second']]];
check(MetaCoexistence::findAuthorizedPhone($discovery, $waba, '', 'dummy', $proof) === $target, 'Descubre el 6844 autorizado cuando Meta devuelve solo la WABA');
check(rejects(fn () => MetaCoexistence::findAuthorizedPhone($discovery, $waba, '10006', 'dummy', $proof), 'no pertenece'), 'Rechaza un Phone Number ID ajeno');
$expiry = time() + 300;
$debug = ['app_id'=>$app, 'is_valid'=>true, 'scopes'=>['whatsapp_business_management', 'whatsapp_business_messaging'], 'expires_at'=>$expiry + 300, 'data_access_expires_at'=>$expiry];
$asset = $target + ['is_on_biz_app'=>true, 'platform_type'=>'CLOUD_API'];
$validate = static fn (array $d, array $a) => MetaCoexistence::validateAssets(
    fn ($edge) => $edge === 'debug_token' ? ['data'=>$d] : $a,
    $app, 'dummy', 'dummy', $phone, $waba, $proof
);
check($validate($debug, $asset) === $expiry, 'Valida los dos permisos, el uso simultáneo y la primera expiración efectiva');
check(rejects(fn () => $validate(array_replace($debug, ['scopes'=>['whatsapp_business_management']]), $asset), 'whatsapp_business_messaging'), 'Rechaza autorización sin permiso de mensajería');
check(rejects(fn () => $validate($debug + ['granular_scopes'=>[['scope'=>'whatsapp_business_management', 'target_ids'=>['10006']]]], $asset), 'no incluye'), 'Rechaza un permiso restringido a otra WABA');
check(rejects(fn () => $validate($debug, array_replace($asset, ['is_on_biz_app'=>false])), 'uso simultáneo'), 'Rechaza Cloud API sin confirmación de la app móvil');
check(rejects(fn () => $validate(array_replace($debug, ['data_access_expires_at'=>time()-1]), $asset), 'venció'), 'Rechaza el acceso a datos vencido');

$methods = [];
$subscribed = false;
$graph = static function ($edge, $params, $token, $method = 'GET') use (&$methods, &$subscribed, $waba, $app): array {
    if ($edge !== $waba.'/subscribed_apps') {
        throw new LogicException('Operación Graph inesperada.');
    }
    $methods[] = $method;
    if ($method === 'POST') {
        $subscribed = true;
        return ['success'=>true];
    }
    return ['data'=>$subscribed ? [['whatsapp_business_api_data'=>['id'=>$app]]] : []];
};
MetaCoexistence::ensureWebhook($graph, $app, $waba, 'dummy', $proof);
MetaCoexistence::ensureWebhook($graph, $app, $waba, 'dummy', $proof);
check($methods === ['GET','POST','GET','GET'], 'Suscribe y confirma por lectura, sin duplicar una suscripción existente');
check(rejects(fn () => MetaCoexistence::ensureWebhook(fn ($edge,$params,$token,$method='GET') => $method === 'POST'
    ? ['success'=>true] : ['data'=>[['whatsapp_business_api_data'=>['id'=>'10099']]]], $app, $waba, 'dummy', $proof),
    'no confirmó'), 'Rechaza el éxito de escritura sin la app correcta en la lectura');

$value = ['metadata'=>['phone_number_id'=>$phone], 'message_echoes'=>[['id'=>'wamid.test.app', 'to'=>'15555550100', 'type'=>'text', 'text'=>['body'=>'Hola']]]];
$payload = ['object'=>'whatsapp_business_account','entry'=>[['id'=>$waba,'changes'=>[['field'=>'smb_message_echoes','value'=>$value]]]]];
$batches = ChannelWebhookEvents::meta($payload);
check(($batches[0]['asset']??'') === $phone && ($batches[0]['account']??'') === $waba && !empty($batches[0]['events'][0]['echo']), 'El webhook existente reconoce un mensaje enviado desde la app móvil');
