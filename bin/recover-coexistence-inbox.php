<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['from:', 'until:', 'conversation:', 'apply'], $end);
$options = is_array($options) ? $options : [];
$readTime = static function ($value): ?DateTimeImmutable {
    if (!is_string($value)) return null;
    $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
    return $time && $time->format('Y-m-d H:i:s') === $value ? $time : null;
};
$from = $readTime($options['from'] ?? null);
$until = $readTime($options['until'] ?? null);
$conversation = $options['conversation'] ?? null;
$apply = array_key_exists('apply', $options);
if ($end !== count($argv) || !$from || !$until || $until <= $from
    || $until->getTimestamp() - $from->getTimestamp() > 86400
    || ($conversation !== null && (!is_string($conversation) || !preg_match('/^[1-9][0-9]{0,17}$/D', $conversation)))
    || ($apply && $conversation === null)) {
    fwrite(STDERR, "php bin/recover-coexistence-inbox.php --from='YYYY-MM-DD HH:MM:SS' --until='YYYY-MM-DD HH:MM:SS' [--conversation=ID --apply]\n");
    exit(2);
}

$root = dirname(__DIR__);
require_once $root.'/app/Support/Environment.php';
require_once $root.'/app/Support/DeploymentHealth.php';
require_once $root.'/app/Support/MetaCoexistence.php';
require_once $root.'/app/Support/DeploymentWriterGate.php';
require_once $root.'/app/Support/Plan.php';

try {
    if ($apply) ZynkoDeploymentWriterGate::enter($root);
    $env = parse_ini_file(zynkoEnvFile($root), false, INI_SCANNER_RAW);
    $db = ZynkoDeploymentHealth::database($env);
    $tenant = zynkoNamedPlatformTenantId($db);
    if ($tenant <= 0) throw new RuntimeException();

    if ($apply) {
        $db->beginTransaction();
        // Same serialization order as inbound delivery.
        $db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE')->execute([$tenant]);
    } else {
        $db->exec('START TRANSACTION READ ONLY');
    }
    $channel = $db->prepare("SELECT ch.id FROM channels ch JOIN channel_verified_phones v
        ON v.tenant_id=ch.tenant_id AND v.channel_id=ch.id
        JOIN tenants t ON t.id=ch.tenant_id
        WHERE ch.tenant_id=? AND v.phone=? AND ch.type='whatsapp' AND ch.status='connected'
        AND ch.external_account_id='534942759695814' AND ch.external_phone_id='524420147425744'
        AND t.status NOT IN ('closed','suspended')
        AND JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.provider_mode'))='meta_coexistence'
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ch.settings_json,'$.phone_conflict')),'0') IN ('0','false','')"
        .($apply ? ' FOR UPDATE' : ''));
    $channel->execute([$tenant,MetaCoexistence::PHONE]);
    $channelId = $channel->fetchColumn();
    if (!$channelId) throw new RuntimeException();

    $filter = $conversation === null ? '' : ' AND c.id=?';
    $candidate = $db->prepare("SELECT c.id, (SELECT COUNT(*) FROM messages m
            WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id) AS messages
        FROM conversations c
        WHERE c.tenant_id=? AND c.channel_id=? AND c.api_only=1 AND c.status='open'
        AND c.archived_at IS NULL AND c.deleted_at IS NULL AND c.assigned_user_id IS NULL
        AND c.created_at>=? AND c.created_at<?
        AND EXISTS (SELECT 1 FROM messages m WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id)
        AND NOT EXISTS (SELECT 1 FROM messages m LEFT JOIN api_message_history h
            ON h.tenant_id=m.tenant_id AND h.message_id=m.id
            LEFT JOIN channel_structured_outbox s ON s.tenant_id=m.tenant_id AND s.message_id=m.id
            WHERE m.tenant_id=c.tenant_id AND m.conversation_id=c.id AND
            (m.direction<>'in' OR m.sender_type<>'contact' OR m.external_message_id IS NULL OR h.id IS NOT NULL OR s.message_id IS NOT NULL))
        AND NOT EXISTS (SELECT 1 FROM channel_outbox o WHERE o.tenant_id=c.tenant_id AND o.conversation_id=c.id)
        AND NOT EXISTS (SELECT 1 FROM conversations sibling WHERE sibling.tenant_id=c.tenant_id
            AND sibling.channel_id=c.channel_id AND sibling.contact_id=c.contact_id AND sibling.id<>c.id
            AND sibling.deleted_at IS NULL AND sibling.status IN ('open','pending'))
        $filter ORDER BY c.id LIMIT 100".($apply ? ' FOR UPDATE' : ''));
    $params=[$tenant,$channelId,$from->format('Y-m-d H:i:s'),$until->format('Y-m-d H:i:s')];
    if ($conversation !== null) $params[]=$conversation;
    $candidate->execute($params);
    $rows=$candidate->fetchAll(PDO::FETCH_ASSOC);
    if (!$apply) {
        $db->exec('ROLLBACK');
        echo json_encode(['status'=>'preview','candidates'=>$rows],JSON_THROW_ON_ERROR),PHP_EOL;
        exit;
    }
    if (count($rows)!==1) {
        $db->rollBack();
        echo "{\"status\":\"not_eligible_or_already_visible\"}\n";
        exit(3);
    }
    $update=$db->prepare('UPDATE conversations SET api_only=0 WHERE tenant_id=? AND channel_id=? AND id=? AND api_only=1');
    $update->execute([$tenant,$channelId,$conversation]);
    if ($update->rowCount()!==1) throw new RuntimeException();
    $db->prepare("INSERT INTO system_event_logs(tenant_id,level,module,message,context_json)
        VALUES(?,'info','channel_provider','Institutional inbound conversation restored to Inbox',JSON_OBJECT('channel_id',?,'conversation_id',?))")
        ->execute([$tenant,$channelId,$conversation]);
    $db->commit();
    echo json_encode(['status'=>'restored','conversation'=>$rows[0]],JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR,"Coexistence: verificación o recuperación no confirmada.\n");
    exit(1);
}
