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
    } catch (RuntimeException|InvalidArgumentException $error) {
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

$payload['entry'][0]['changes'] = [
    ['field'=>'history','value'=>[
        'metadata'=>['phone_number_id'=>$phone],
        'history'=>[['errors'=>[['code'=>2593109]]]],
    ]],
    ['field'=>'messages','value'=>[
        'metadata'=>['phone_number_id'=>$phone],
        'messages'=>[['type'=>'unsupported','errors'=>[['code'=>131060]]]],
    ]],
];
$batches = ChannelWebhookEvents::meta($payload);
check(array_column(array_column($batches, 'events')[0], 'kind') === ['coexistence_history_declined']
    && array_column(array_column($batches, 'events')[1], 'kind') === ['coexistence_unsupported'],
    'Se distinguen el historial no compartido y el mensaje no disponible sin crear mensajes');

$payload['entry'][0]['time']=time()-2;
$payload['entry'][0]['id']='77777';
$payload['entry'][0]['changes']=[['field'=>'account_update','value'=>[
    'event'=>'PARTNER_REMOVED','waba_info'=>['waba_id'=>$waba,'owner_business_id'=>'88888'],
    'disconnection_info'=>['reason'=>'PRIMARY_INACTIVITY','initiated_by'=>'SYSTEM'],
]]];
$lifecycle=ChannelWebhookEvents::coexistenceLifecycle($payload);
check($lifecycle[0]['account']===$waba&&$lifecycle[0]['events'][0]['reason']==='PRIMARY_INACTIVITY',
    'El ciclo de vida se enruta por la cuenta de mensajería y conserva el motivo');

$payload['entry'][0]['id']=$waba;
$payload['entry'][0]['changes']=[['field'=>'history','value'=>[
    'metadata'=>['phone_number_id'=>$phone,'display_phone_number'=>'15555550100'],
    'history'=>[['metadata'=>['phase'=>2,'chunk_order'=>3,'progress'=>100],'threads'=>[[
        'context'=>['user_id'=>'BSUID.test','username'=>'contacto'],
        'messages'=>[['from'=>'15555550100','type'=>'text','text'=>['body'=>'Histórico'],'id'=>'wamid.history']],
    ]]]],
]]];
$events=ChannelWebhookEvents::meta($payload)[0]['events'];
check($events[0]['from']==='bsuid:BSUID.test'&&$events[0]['name']==='contacto'&&$events[0]['echo']
    &&$events[0]['historical']&&$events[1]['progress']===100&&$events[1]['chunk']===3,
    'Historial saliente con BSUID sin teléfono y progreso real');

$point = ['latitude'=>0, 'longitude'=>'-87.2068', 'address'=>'QA <b>Destino</b>'];
$fixed = ['id'=>'wamid.qa.location','type'=>'location','location'=>$point];
$incoming = ChannelWebhookEvents::whatsapp($fixed,'15555550100','QA');
$echo = ChannelWebhookEvents::whatsapp($fixed,'15555550100','QA',true);
check($echo['echo'] && $incoming['location']['latitude']===0.0 && $echo['location']===$incoming['location'],
    'Conserva la ubicación fija entrante y saliente, incluido el ecuador');
$html=InboxLocation::card('location',$incoming['location'],false);
check(str_contains($html,'QA &lt;b&gt;Destino&lt;/b&gt;') && str_contains($html,'query=0%2C-87.2068')
    && str_contains($html,'noopener noreferrer') && !str_contains($html,'src='),'Escapa dirección y solo comparte coordenadas al abrir el mapa');
$fixed['location']['longitude']=181;
check(!isset(ChannelWebhookEvents::whatsapp($fixed,'15555550100','QA')['location']), 'Rechaza coordenadas fuera de rango');
$unsupported = ['id'=>'wamid.qa.unsupported','type'=>'unsupported','unsupported'=>['type'=>'location']];
check(ChannelWebhookEvents::whatsapp($unsupported,'15555550100','QA',true)['message_type']==='location_unsupported',
    'Conserva el evento no compatible con indicación explícita de ubicación');
unset($unsupported['unsupported']);
check(ChannelWebhookEvents::whatsapp($unsupported,'15555550100','QA')===null, 'Un evento desconocido no se clasifica como ubicación');
$live = ChannelWebhookEvents::whatsapp(['id'=>'wamid.qa.live','type'=>'live_location','location'=>$point],'15555550100','QA',true);
check($live['message_type']==='live_location' && !isset($live['location'])
    && !str_contains(InboxLocation::card('live_location',null,true),'href='),'Un marcador explícito en vivo no inventa seguimiento ni coordenadas');

require_once __DIR__.'/../app/Services/ChannelStructuredMessage.php';
require_once __DIR__.'/../app/Support/InboxSendMedia.php';
$coexistence=['type'=>'whatsapp','settings_json'=>'{"provider_mode":"meta_coexistence"}'];
$messenger=['type'=>'messenger'];
$webchat=['type'=>'webchat'];
$contact=ChannelStructuredMessage::build($coexistence,['kind'=>'contacts','name'=>' QA ','phone'=>'+15555550100']);
check($contact===['kind'=>'contacts','name'=>'QA','phone'=>'+15555550100']
    && !str_contains(ChannelStructuredMessage::body($contact),$contact['phone']),
    'Ficha de contacto validada sin teléfono en el resumen');
check(rejects(fn()=>ChannelStructuredMessage::build($messenger,$contact),'no es compatible'),
    'Messenger no permite fichas de WhatsApp');
check(rejects(fn()=>ChannelStructuredMessage::build($coexistence,['kind'=>'contacts','name'=>'QA','phone'=>'123']),
    'formato internacional'),'Rechaza teléfono sin formato internacional');
check(InboxSendMedia::capabilities($coexistence)['contacts'] && InboxSendMedia::capabilities($coexistence)['location']
    && !InboxSendMedia::capabilities($messenger)['location']
    && !InboxSendMedia::capabilities($webchat)['contacts']
    && InboxSendMedia::capabilities(['type'=>'x'])['formats']===[],
    'Las acciones ofrecidas corresponden al conector');
