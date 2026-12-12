<?php
declare(strict_types=1);

/** Called after channel authorization, inside the transaction that persists the message. */
function zynkoReserveMessageReceipt(PDO $pdo, int $tenant, int $credential, int $channel, string $endpoint, string $key, array $payload): array
{
    $pdo->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
    if ($key === '') return [null, null];

    $scope = 'msg:'.hash('sha256', json_encode([$credential, $channel, $endpoint, $key], JSON_THROW_ON_ERROR));
    $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    $lookup = $pdo->prepare('SELECT response_json,http_status FROM api_idempotency WHERE tenant_id=? AND idempotency_key=?');
    $lookup->execute([$tenant, $scope]);
    if ($old = $lookup->fetch(PDO::FETCH_ASSOC)) {
        $entry = json_decode($old['response_json'], true, 512, JSON_THROW_ON_ERROR);
        if (($entry['request_hash'] ?? '') !== $hash) return [$scope, [409, null]];
        if ($endpoint === 'v1/messages/send' && isset($entry['message_id'])) {
            $statusQuery = $pdo->prepare("SELECT m.uuid,m.conversation_id,m.status
                FROM api_message_history h JOIN messages m ON m.id=h.message_id AND m.tenant_id=h.tenant_id
                JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id AND c.channel_id=h.channel_id
                WHERE h.tenant_id=? AND h.api_key_id=? AND h.channel_id=? AND h.message_id=? AND m.direction='out'");
            $statusQuery->execute([$tenant,$credential,$channel,$entry['message_id']]);
            $message=$statusQuery->fetch(PDO::FETCH_ASSOC);
            if ($message && in_array($message['status'],['sent','delivered','read','failed'],true)) {
                $state=$message['status'];
                $response=$entry['response']??['data'=>[
                    'message_uuid'=>$message['uuid'],'conversation_id'=>(int)$message['conversation_id']
                ]];
                if (($response['data']['status']??null)!==$state) {
                    $response['ok']=$state!=='failed';
                    $response['message']='Estado del envío registrado.';
                    $response['data']['status']=$state;
                    $response['data']['provider_status']=$state;
                }
                return [$scope,[202,$response]];
            }
        }
        return [$scope,isset($entry['response']) ? [(int)$old['http_status'],$entry['response']] : [409,null]];
    }

    // Older entries used the caller's raw key without an owner or operation.
    $lookup->execute([$tenant, $key]);
    if ($legacy = $lookup->fetch(PDO::FETCH_ASSOC)) {
        $log = $pdo->prepare('SELECT 1 FROM api_request_logs WHERE tenant_id=? AND api_key_id=? AND endpoint=? AND idempotency_key=? AND payload_hash=? AND http_status=? LIMIT 1');
        $log->execute([$tenant, $credential, $endpoint, $key, $hash, $legacy['http_status']]);
        $response = json_decode($legacy['response_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!$log->fetchColumn() || !isset($response['data']['conversation_id'])) return [$scope, [409, null]];
        $check = $pdo->prepare('SELECT 1 FROM conversations WHERE id=? AND channel_id=? AND tenant_id=?');
        $check->execute([$response['data']['conversation_id'], $channel, $tenant]);
        return [$scope, $check->fetchColumn() ? [(int)$legacy['http_status'], $response] : [409, null]];
    }

    $pdo->prepare('INSERT INTO api_idempotency(tenant_id,idempotency_key,response_json,http_status) VALUES(?,?,?,409)')
        ->execute([$tenant, $scope, json_encode(['request_hash'=>$hash], JSON_THROW_ON_ERROR)]);
    return [$scope, null];
}

function zynkoFinishMessageReceipt(PDO $pdo, int $tenant, ?string $scope, array $response, int $status): void
{
    if ($scope === null) return;
    $pdo->prepare("UPDATE api_idempotency SET response_json=JSON_SET(response_json,'$.response',JSON_EXTRACT(?, '$')),http_status=? WHERE tenant_id=? AND idempotency_key=?")
        ->execute([json_encode($response, JSON_THROW_ON_ERROR), $status, $tenant, $scope]);
}
