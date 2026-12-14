<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once __DIR__ . '/../app/Support/Environment.php';
require_once __DIR__.'/../app/Support/WebSocketProbe.php';
require_once __DIR__.'/../app/Support/ZynkoRealtimeTicket.php';
require_once __DIR__.'/../app/Support/WebSocketRuntime.php';
require_once __DIR__.'/../app/Support/RecoveryMode.php';


$root = dirname(__DIR__);
if (ZynkoRecoveryMode::active($root)) {
    fwrite(STDERR,"ZYNKO WebSocket está en cuarentena de recuperación.\n");
    exit(2);
}

const WS_MAX_CLIENTS = 192;
const WS_MAX_PENDING = 24;
const WS_HANDSHAKE_SECONDS = 10;
const WS_MAX_INPUT_BYTES = 8192;
const WS_MAX_QUEUE_BYTES = 2 * 1024 * 1024;

function wsEnv(string $path): array
{
    $values = @parse_ini_file($path, false, INI_SCANNER_RAW);
    return is_array($values) ? $values : [];
}

function frame(string $payload, int $opcode = 1): string
{
    $length = strlen($payload);
    $header = chr(0x80 | $opcode);

    if ($length <= 125) {
        return $header . chr($length) . $payload;
    }

    if ($length <= 65535) {
        return $header . chr(126) . pack('n', $length) . $payload;
    }

    return $header . chr(127) . pack('NN', 0, $length) . $payload;
}

function decodeFrame(string &$buffer): ?array
{
    if (strlen($buffer) < 2) {
        return null;
    }

    $byte1 = ord($buffer[0]);
    $byte2 = ord($buffer[1]);
    $opcode = $byte1 & 0x0f;
    $masked = ($byte2 & 0x80) !== 0;
    $length = $byte2 & 0x7f;
    $position = 2;

    if ($length === 126) {
        if (strlen($buffer) < 4) {
            return null;
        }
        $length = unpack('n', substr($buffer, 2, 2))[1];
        $position = 4;
    } elseif ($length === 127) {
        if (strlen($buffer) < 10) {
            return null;
        }
        $parts = unpack('Nhi/Nlo', substr($buffer, 2, 8));
        if ($parts['hi'] !== 0) {
            return ['opcode' => 8, 'payload' => ''];
        }
        $length = $parts['lo'];
        $position = 10;
    }

    if (!$masked || $length > WS_MAX_INPUT_BYTES || ($opcode >= 8 && $length > 125)) {
        return ['opcode' => 8, 'payload' => ''];
    }

    if (strlen($buffer) < $position + 4) {
        return null;
    }
    $mask = substr($buffer, $position, 4);
    $position += 4;

    if (strlen($buffer) < $position + $length) {
        return null;
    }

    $payload = substr($buffer, $position, $length);
    $buffer = substr($buffer, $position + $length);

    for ($index = 0; $index < $length; $index++) {
        $payload[$index] = $payload[$index] ^ $mask[$index % 4];
    }

    return ['opcode' => $opcode, 'payload' => $payload];
}

function handshake($socket, string $request, array $env, PDO $db): ?array
{
    if (!preg_match('/^GET[ \t]+\S+[ \t]+HTTP\/1\.[01]\r?\n/D', $request)) {
        return null;
    }

    if (!preg_match('/Sec-WebSocket-Key:\s*(.+)\r?$/mi', $request, $keyMatch)) {
        return null;
    }

    $diagnostic = ZynkoWebSocketProbe::verify($request, trim($keyMatch[1]), (string)($env['APP_KEY'] ?? ''));
    if ($diagnostic) {
        $auth = ['aud'=>'health'];
    } else {
        if (!preg_match('/^Sec-WebSocket-Protocol:[ \t]*zynko\.v2,[ \t]*ticket\.([A-Za-z0-9_.-]+)[ \t]*\r?$/mi', $request, $offer)) return null;
        $auth = ZynkoRealtimeTicket::read($env, $offer[1]);
        try {
            if (!$auth || !ZynkoRealtimeTicket::authorized($db, $auth)) return null;
        } catch (PDOException $error) {
            return null;
        }
    }

    $accept = base64_encode(
        sha1(trim($keyMatch[1]) . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true)
    );

    fwrite(
        $socket,
        "HTTP/1.1 101 Switching Protocols\r\n"
        . "Upgrade: websocket\r\n"
        . "Connection: Upgrade\r\n"
        . "Sec-WebSocket-Accept: {$accept}\r\n"
        . ($diagnostic ? "" : "Sec-WebSocket-Protocol: zynko.v2\r\n")
        . "\r\n"
    );

    return $auth;
}

function queueFrame(array &$client, string $payload, int $opcode = 1): void
{
    if ($client['drop']) return;
    $length = strlen($payload);
    $headerBytes = $length <= 125 ? 2 : ($length <= 65535 ? 4 : 10);
    if (strlen($client['out']) + $length + $headerBytes > WS_MAX_QUEUE_BYTES) {
        $client['drop'] = true;
        return;
    }
    $client['out'] .= frame($payload, $opcode);
}

function currentVisitorConversation(PDO $pdo, int $tenantId, int $visitorId): int
{
    if ($tenantId < 1 || $visitorId < 1) {
        return 0;
    }

    $statement = $pdo->prepare(
        'SELECT conversation_id FROM webchat_visitors WHERE id=? AND tenant_id=? LIMIT 1'
    );
    $statement->execute([$visitorId, $tenantId]);

    return (int) ($statement->fetchColumn() ?: 0);
}

function webchatMayReceiveEvent(PDO $pdo, array &$client, array $payload, array $event): bool
{
    if (($client['auth']['aud'] ?? '') !== 'webchat') {
        return true;
    }

    $tenantId = (int) ($client['auth']['tenant_id'] ?? 0);
    $visitorId = (int) ($client['auth']['visitor_id'] ?? 0);
    $eventVisitorId = (int) ($payload['data']['visitor_id'] ?? 0);
    $eventConversationId = (int) (
        $payload['data']['conversation_id']
        ?? (($event['entity_type'] ?? '') === 'conversation' ? $event['entity_id'] : 0)
    );

    if ($eventVisitorId > 0 && $eventVisitorId !== $visitorId) return false;
    if ($eventConversationId < 1) return $eventVisitorId === $visitorId;
    try {
        return currentVisitorConversation($pdo, $tenantId, $visitorId) === $eventConversationId;
    } catch (PDOException $error) {
        return false;
    }
}

/** Match the public widget's HTTP message fields and refresh notifications. */
function webchatEvent(array $event): ?array
{
    $data = $event['data'];
    $public = ['conversation_id' => (int)($data['conversation_id'] ?? 0)];
    if ($event['event'] === 'message.created' && is_array($data['message'] ?? null)) {
        $fields = ['id','uuid','conversation_id','direction','sender_type','sender_user_id',
            'sender_name','type','body','media_json','status','sent_at','created_at'];
        $public['message'] = array_intersect_key($data['message'],array_flip($fields));
        if(($public['message']['direction']??'')==='out'){
            require_once dirname(__DIR__).'/app/Support/MessageFormat.php';
            require_once dirname(__DIR__).'/app/Support/InboxMessageTrace.php';
            $public['message']['runs']=MessageFormat::runs(InboxMessageTrace::displayBody($public['message']));
        }
    } elseif (!in_array($event['event'], ['conversation.assigned','conversation.updated',
        'conversation.resolved','conversation.closed'],true)) {
        return null;
    }
    $event['data'] = $public;
    return $event;
}

$env = wsEnv(zynkoEnvFile($root));
$host = trim((string)($env['WS_HOST'] ?? '127.0.0.1'));
// Producción segura: localhost puede resolver a ::1 en algunos servidores y romper el proxy Apache que apunta a IPv4.
if ($host === '' || strtolower($host) === 'localhost') {
    $host = '127.0.0.1';
}
$port = (int) ($env['WS_PORT'] ?? 8080);
$appKey = $env['APP_KEY'] ?? '';

if (!preg_match('/^[a-f0-9]{64}$/i', $appKey)) {
    fwrite(STDERR, "APP_KEY inválida. Ejecuta primero el instalador.\n");
    exit(1);
}

$dsn = 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1')
    . ';port=' . ($env['DB_PORT'] ?? '3306')
    . ';dbname=' . ($env['DB_DATABASE'] ?? 'zynko')
    . ';charset=utf8mb4';

/**
 * The daemon is long-lived; the database can close idle/old connections while
 * the WebSocket listener itself remains healthy. Recreate PDO when that happens.
 * Keep the realtime cursor and all client sockets across reconnections.
 */
function openRealtimeDatabase(string $dsn, array $env): PDO
{
    $connection = new PDO(
        $dsn,
        $env['DB_USERNAME'] ?? 'root',
        $env['DB_PASSWORD'] ?? '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 3,
        ]
    );
    $connection->query('SELECT id FROM realtime_events LIMIT 1');
    return $connection;
}

function realtimeConnectionLost(Throwable $error): bool
{
    $code = (string) $error->getCode();
    if (in_array($code, ['2006', '2013', '2055'], true)) return true;
    $message = strtolower($error->getMessage());
    return str_contains($message, 'server has gone away')
        || str_contains($message, 'lost connection to mysql')
        || str_contains($message, 'error while sending query packet')
        || str_contains($message, 'connection refused');
}

try {
    $pdo = openRealtimeDatabase($dsn, $env);
} catch (Throwable $error) {
    fwrite(STDERR, "Base de datos/WebSocket no preparada: {$error->getCode()}\n");
    exit(1);
}

$bindHost = str_contains($host, ':') ? '['.$host.']' : $host;
$server = @stream_socket_server("tcp://{$bindHost}:{$port}", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "No se pudo abrir {$host}:{$port}: {$errstr}\n");
    exit(1);
}

stream_set_blocking($server, false);
try{ZynkoWebSocketRuntime::record($root,$env);}catch(Throwable $error){error_log('ZYNKO: no se pudo registrar la huella del daemon.');}
echo "ZYNKO WebSocket activo en ws://{$host}:{$port}\n";

$clients = [];
$lastEvent = (int) ($pdo->query('SELECT COALESCE(MAX(id),0) FROM realtime_events')->fetchColumn());
$lastPoll = 0.0;
$lastPing = time();
// Back off while the database is unreachable instead of producing an error
// every 200 ms. The last successfully processed event ID is never reset.
$dbRetryAt = 0.0;
$dbRetryDelay = 1;
$dbOffline = false;

while (true) {
    $read = [$server];
    $write = [];
    $except = [];

    $pending = 0;
    $now = microtime(true);
    foreach ($clients as $id => $client) {
        if (!$client['handshake']) {
            if ($now - $client['connected'] >= WS_HANDSHAKE_SECONDS) {
                fclose($client['socket']);
                unset($clients[$id]);
                continue;
            }
            $pending++;
        }
        $read[] = $client['socket'];
        if ($client['out'] !== '') {
            $write[] = $client['socket'];
        }
    }

    @stream_select($read, $write, $except, 0, 200000);

    foreach ($read as $socket) {
        if ($socket === $server) {
            $new = @stream_socket_accept($server, 0);
            if ($new) {
                if (count($clients) >= WS_MAX_CLIENTS || $pending >= WS_MAX_PENDING) {
                    fclose($new);
                    continue;
                }
                stream_set_blocking($new, false);
                $clients[(int) $new] = [
                    'socket' => $new,
                    'handshake' => false,
                    'buffer' => '',
                    'out' => '',
                    'drop' => false,
                    'auth' => null,
                    'connected' => microtime(true)
                ];
            }
            continue;
        }

        $id = (int) $socket;
        if (!isset($clients[$id])) {
            continue;
        }

        $chunk = @fread($socket, 8192);
        if ($chunk === '' && feof($socket)) {
            @fclose($socket);
            unset($clients[$id]);
            continue;
        }

        $clients[$id]['buffer'] .= $chunk;

        if (!$clients[$id]['handshake']) {
            if (strlen($clients[$id]['buffer']) > 8192) {
                fclose($socket);
                unset($clients[$id]);
                continue;
            }
            if (!str_contains($clients[$id]['buffer'], "\r\n\r\n")) {
                continue;
            }

            $auth = handshake($socket, $clients[$id]['buffer'], $env, $pdo);
            if (!$auth) {
                @fwrite($socket, "HTTP/1.1 401 Unauthorized\r\nConnection: close\r\n\r\n");
                @fclose($socket);
                unset($clients[$id]);
                continue;
            }

            // A signed probe only proves protocol readiness; it never subscribes to tenant data.
            if(($auth['aud']??'')==='health'){
                fclose($socket);
                unset($clients[$id]);
                continue;
            }
            $clients[$id]['handshake'] = true;
            $clients[$id]['auth'] = $auth;
            $clients[$id]['revalidate_at']=microtime(true)+2;
            $clients[$id]['buffer'] = '';

            if (($auth['aud'] ?? '') === 'webchat' && (int) ($auth['conversation_id'] ?? 0) < 1) {
                try {
                    $clients[$id]['auth']['conversation_id'] = currentVisitorConversation(
                        $pdo,
                        (int) $auth['tenant_id'],
                        (int) $auth['visitor_id']
                    );
                } catch (Throwable $ignore) {
                }
            }

            queueFrame(
                $clients[$id],
                json_encode([
                    'type' => 'connected',
                    'tenant_id' => (int) $auth['tenant_id'],
                    'user_id' => (int) ($auth['user_id'] ?? 0),
                    'visitor_id' => (int) ($auth['visitor_id'] ?? 0),
                    'conversation_id' => (int) ($clients[$id]['auth']['conversation_id'] ?? 0),
                    'at' => date(DATE_ATOM)
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
            continue;
        }

        while (($decoded = decodeFrame($clients[$id]['buffer'])) !== null) {
            if ($decoded['opcode'] === 8) {
                @fclose($socket);
                unset($clients[$id]);
                break;
            }

            if ($decoded['opcode'] === 9) {
                queueFrame($clients[$id], $decoded['payload'], 10);
                continue;
            }

            if ($decoded['opcode'] !== 1) {
                continue;
            }

            $message = json_decode($decoded['payload'], true);
            if (($message['type'] ?? '') === 'ping') {
                queueFrame(
                    $clients[$id],
                    json_encode(['type' => 'pong', 'at' => date(DATE_ATOM)], JSON_UNESCAPED_SLASHES)
                );
            }
        }
    }

    $authorizationTime = microtime(true);
    foreach ($clients as $id => &$client) {
        if (!$client['handshake'] || ($client['revalidate_at'] > $authorizationTime && $client['auth']['exp'] > time())) continue;
        try {
            $authorized = ZynkoRealtimeTicket::authorized($pdo, $client['auth']);
        } catch (PDOException $error) {
            $authorized = false;
        }
        if (!$authorized) {
            @fwrite($client['socket'], frame(pack('n',1008), 8));
            fclose($client['socket']);
            unset($clients[$id]);
            continue;
        }
        $client['revalidate_at'] = $authorizationTime + 2;
    }
    unset($client);

    foreach ($write as $socket) {
        $id = (int) $socket;
        if (!isset($clients[$id]) || $clients[$id]['out'] === '') {
            continue;
        }

        $written = @fwrite($socket, $clients[$id]['out']);
        if ($written === false) {
            @fclose($socket);
            unset($clients[$id]);
            continue;
        }

        if ($written > 0) {
            $clients[$id]['out'] = substr($clients[$id]['out'], $written);
        }
    }

    foreach ($clients as $id => $client) {
        if (!empty($client['drop'])) {
            @fclose($client['socket']);
            unset($clients[$id]);
        }
    }

    $now = microtime(true);
    if ($now - $lastPoll >= 0.20 && $now >= $dbRetryAt) {
        $lastPoll = $now;

        try {
            if ($dbOffline) {
                $pdo = openRealtimeDatabase($dsn, $env);
                $dbOffline = false;
                $dbRetryDelay = 1;
                fwrite(STDERR, "Realtime outbox: MySQL reconectado; eventos pendientes desde #{$lastEvent}.\n");
            }
            $statement = $pdo->prepare(
                "SELECT e.id,e.tenant_id,e.event_type,e.entity_type,e.entity_id,e.payload_json,e.created_at,
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.conversation_id')),
                        IF(e.entity_type='conversation',e.entity_id,NULL)) AS scoped_conversation,
                    c.id AS visible_conversation,c.deleted_at,(SELECT ch.type FROM channels ch WHERE ch.tenant_id=c.tenant_id AND ch.id=c.channel_id) AS authorized_type
                 FROM realtime_events e LEFT JOIN conversations c ON c.tenant_id=e.tenant_id AND c.api_only=0
                    AND c.id=CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.conversation_id')),
                        IF(e.entity_type='conversation',e.entity_id,NULL)) AS UNSIGNED)
                 WHERE e.id>? ORDER BY e.id LIMIT 500"
            );
            $statement->execute([$lastEvent]);

            foreach ($statement as $event) {
                $lastEvent = max($lastEvent, (int) $event['id']);
                if($event['visible_conversation']&&!zynkoPlanAllowsChannel(zynkoPlanContext($pdo,(int)$event['tenant_id']),(string)$event['authorized_type']))continue;
                if ((int)$event['scoped_conversation'] > 0 && (!$event['visible_conversation']
                    || ($event['deleted_at'] !== null && $event['event_type'] !== 'conversation.deleted'))) continue;
                $data = json_decode((string) $event['payload_json'], true);
                if (!is_array($data)) {
                    $data = [];
                }

                $payload = [
                    'type' => 'event',
                    'id' => (int) $event['id'],
                    'event' => $event['event_type'],
                    'entity_type' => $event['entity_type'],
                    'entity_id' => $event['entity_id'],
                    'data' => $data,
                    'created_at' => $event['created_at']
                ];
                $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $publicEvent = webchatEvent($payload);
                $visitorFrame = $publicEvent === null ? null : json_encode($publicEvent,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                foreach ($clients as $clientId => &$client) {
                    if (!$client['handshake']) {
                        continue;
                    }
                    if ((int) ($client['auth']['tenant_id'] ?? 0) !== (int) $event['tenant_id']) {
                        continue;
                    }
                    $visitor = $client['auth']['aud'] === 'webchat';
                    if ($visitor && ($visitorFrame === null || !webchatMayReceiveEvent($pdo, $client, $payload, $event))) {
                        continue;
                    }

                    queueFrame($client, $visitor ? $visitorFrame : $encoded);
                }
                unset($client);
            }
        } catch (Throwable $error) {
            if (realtimeConnectionLost($error) || $dbOffline) {
                if (!$dbOffline) {
                    fwrite(STDERR, 'Realtime outbox: conexión MySQL perdida; iniciando reconexión. ' . $error->getCode() . "\n");
                }
                $dbOffline = true;
                $dbRetryAt = microtime(true) + $dbRetryDelay;
                $dbRetryDelay = min(30, $dbRetryDelay * 2);
            } else {
                // Keep non-connection errors visible without modifying the
                // existing WebSocket event processing semantics.
                fwrite(STDERR, 'Realtime outbox: ' . $error->getCode() . "\n");
                $dbRetryAt = microtime(true) + 2;
            }
        }
    }

    if (time() - $lastPing >= 30) {
        $lastPing = time();
        foreach ($clients as &$client) {
            if ($client['handshake']) {
                queueFrame($client, 'zynko', 9);
            }
        }
        unset($client);
    }
}
