<?php
declare(strict_types=1);

final class ZynkoApiPolicyException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}

final class ZynkoAccessPolicy
{
    public static function scopeCatalog(): array
    {
        return [
            'health:read'=>['Salud funcional','Comprueba la API mediante una lectura autorizada del canal.','fa-solid fa-heart-pulse'],
            'izzy:billing-help:read'=>['Ayuda de Facturación IZZY','Consulta guías aprobadas del módulo de Facturación.','fa-solid fa-book-open'],
            'channels:read'=>['Leer canales','Identifique el ID de cada canal conectado.','fa-solid fa-satellite-dish'],
            'whatsapp:send'=>['WhatsApp individual','Envíe texto, plantilla o adjuntos a un destinatario.','fa-brands fa-whatsapp'],
            'whatsapp:bulk'=>['WhatsApp masivo','Envíe a varios contactos autorizados en una solicitud.','fa-solid fa-users'],
            'whatsapp:status'=>['Estados de WhatsApp','Consulte el UUID, la entrega y el motivo de fallo.','fa-solid fa-list-check'],
            'whatsapp:calls:config'=>['Configuración de llamadas de WhatsApp','Lee los ajustes de voz y transferencia del canal asignado.','fa-solid fa-phone'],
            'messages:send'=>['Mensajes generales','Conserve el endpoint individual de mensajería anterior.','fa-solid fa-paper-plane'],
            'messages:bulk'=>['Envío masivo por canal','Envía texto a 2–100 destinatarios autorizados de Messenger, Instagram y otros canales compatibles.','fa-solid fa-people-group'],
            'messages:receive'=>['Recibir mensajes','Ingrese mensajes y active el flujo de NIVO.','fa-solid fa-inbox'],
            'nivo:context'=>['Consultar NIVO','Consulte el contexto autorizado de NIVO.','fa-solid fa-robot'],
        ];
    }
    public static function normalizeScopes(array $requested): array
    {
        return array_values(array_intersect(array_keys(self::scopeCatalog()),array_filter($requested,'is_string')));
    }

    public static function normalizeOrigin(string $value): string
    {
        $value=trim($value);
        if($value==='')return '';
        if(!preg_match('#^https?://#i',$value))$value='https://'.$value;
        $p=parse_url($value);
        if(!is_array($p)||empty($p['scheme'])||empty($p['host']))return '';
        $scheme=strtolower((string)$p['scheme']);
        if(!in_array($scheme,['http','https'],true))return '';
        $host=strtolower((string)$p['host']);
        $port=!empty($p['port'])?':'.(int)$p['port']:'';
        return $scheme.'://'.$host.$port;
    }

    public static function normalizeOriginList(string|array $raw): array
    {
        $items=is_array($raw)?$raw:preg_split('/[\r\n,;]+/',(string)$raw);
        $out=[];
        foreach($items?:[] as $item){$origin=self::normalizeOrigin((string)$item);if($origin!==''&&!in_array($origin,$out,true))$out[]=$origin;}
        return array_slice($out,0,50);
    }

    public static function normalizeIpList(string|array $raw): array
    {
        $items=is_array($raw)?$raw:preg_split('/[\r\n,;]+/',(string)$raw);
        $out=[];
        foreach($items?:[] as $item){$ip=trim((string)$item);if($ip!==''&&(filter_var($ip,FILTER_VALIDATE_IP)||preg_match('/^[0-9a-f:.]+\/\d{1,3}$/i',$ip))&&!in_array($ip,$out,true))$out[]=$ip;}
        return array_slice($out,0,50);
    }

    /** Validate every entered network: never silently discard an administrator's rule. */
    public static function validatedIpList(string|array $raw): array
    {
        $entries=is_array($raw)?$raw:preg_split('/[\r\n,;]+/',(string)$raw);
        $result=[];
        foreach($entries?:[] as $value){
            $entry=trim((string)$value);
            if($entry==='')continue;
            if(str_contains($entry,'/')){
                $parts=explode('/',$entry);
                if(count($parts)!==2||!filter_var($parts[0],FILTER_VALIDATE_IP)||!ctype_digit($parts[1])){
                    throw new InvalidArgumentException('IP/CIDR no válido: '.$entry.'. Ingrese una IP o una red como 203.0.113.0/24.');
                }
                $max=str_contains($parts[0],':')?128:32;
                if((int)$parts[1]>$max){
                    throw new InvalidArgumentException('Máscara CIDR fuera de rango en '.$entry.'. Máximo /'.$max.'.');
                }
            }elseif(!filter_var($entry,FILTER_VALIDATE_IP)){
                throw new InvalidArgumentException('IP no válida: '.$entry.'. No escriba dominios en el campo IP/CIDR.');
            }
            if(!in_array($entry,$result,true))$result[]=$entry;
            if(count($result)>50)throw new InvalidArgumentException('Se permiten como máximo 50 direcciones o redes IP por clave.');
        }
        return $result;
    }

    /** Validate web origins separately; domains never grant IP access. */
    public static function validatedOriginList(string|array $raw): array
    {
        $entries=is_array($raw)?$raw:preg_split('/[\r\n,;]+/',(string)$raw);
        $result=[];
        foreach($entries?:[] as $value){
            $entry=trim((string)$value);
            if($entry==='')continue;
            $origin=self::normalizeOrigin($entry);
            if($origin==='')throw new InvalidArgumentException('Origen no válido: '.$entry.'. Use https://dominio.com[:puerto].');
            if(!in_array($origin,$result,true))$result[]=$origin;
            if(count($result)>50)throw new InvalidArgumentException('Se permiten como máximo 50 orígenes por clave.');
        }
        return $result;
    }

    public static function requestOrigin(): string
    {
        return self::normalizeOrigin((string)($_SERVER['HTTP_ORIGIN']??''));
    }

    public static function requestIp(): string
    {
        return trim((string)($_SERVER['REMOTE_ADDR']??''));
    }

    public static function originAllowed(string $origin,array $allowed): bool
    {
        if(!$allowed)return true;
        $origin=self::normalizeOrigin($origin);
        if($origin==='')return false;
        foreach($allowed as $candidate){if(hash_equals(self::normalizeOrigin((string)$candidate),$origin))return true;}
        return false;
    }

    public static function ipAllowed(string $ip,array $allowed): bool
    {
        if(!$allowed)return true;
        if(!filter_var($ip,FILTER_VALIDATE_IP))return false;
        $ipBin=inet_pton($ip);
        foreach($allowed as $candidate){
            $candidate=trim((string)$candidate);
            if(str_contains($candidate,'/')){
                if(self::ipInCidr($ip,$candidate))return true;
            }elseif(filter_var($candidate,FILTER_VALIDATE_IP) && inet_pton($candidate)===$ipBin){
                return true;
            }
        }
        return false;
    }

    private static function ipInCidr(string $ip,string $cidr): bool
    {
        [$subnet,$prefix]=explode('/',$cidr,2);
        if(!ctype_digit($prefix))return false;
        $bits=(int)$prefix;
        $ipBin=@inet_pton($ip);$subnetBin=@inet_pton((string)$subnet);
        if($ipBin===false||$subnetBin===false||strlen($ipBin)!==strlen($subnetBin))return false;
        $max=strlen($ipBin)*8;if($bits<0||$bits>$max)return false;
        $bytes=intdiv($bits,8);$rem=$bits%8;
        if($bytes>0&&substr($ipBin,0,$bytes)!==substr($subnetBin,0,$bytes))return false;
        if($rem===0)return true;$mask=(0xFF<<(8-$rem))&0xFF;
        return (ord($ipBin[$bytes])&$mask)===(ord($subnetBin[$bytes])&$mask);
    }

    public static function ensureTables(PDO $pdo): void
    {
        static $checked=[];
        $connectionId=spl_object_id($pdo);
        if(isset($checked[$connectionId]))return;
        // Preserve existing keys and make the new per-channel policy opt-in.
        foreach(['channel_id'=>'channel_id BIGINT UNSIGNED NULL','delivery_mode'=>"delivery_mode VARCHAR(20) NOT NULL DEFAULT 'inbox'"] as $column=>$ddl){
            $q=$pdo->query("SHOW COLUMNS FROM api_keys LIKE ".$pdo->quote($column));
            if(!$q->fetch())$pdo->exec("ALTER TABLE api_keys ADD ".$ddl);
        }
        $q=$pdo->query("SHOW COLUMNS FROM conversations LIKE 'api_only'");
        if(!$q->fetch())$pdo->exec("ALTER TABLE conversations ADD api_only TINYINT(1) NOT NULL DEFAULT 0, ADD INDEX idx_conv_api_visibility(tenant_id,api_only)");
        elseif(!$pdo->query("SHOW INDEX FROM conversations WHERE Key_name='idx_conv_api_visibility'")->fetch())$pdo->exec('CREATE INDEX idx_conv_api_visibility ON conversations(tenant_id,api_only)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_message_history(
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            api_key_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
            message_id BIGINT UNSIGNED NOT NULL, destination VARCHAR(80) NOT NULL,
            delivery_mode VARCHAR(20) NOT NULL DEFAULT 'independent',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_api_history_message(message_id),
            INDEX idx_api_history_tenant(tenant_id,created_at),
            INDEX idx_api_history_key(tenant_id,api_key_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_client_policies(
            api_key_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            tenant_id BIGINT UNSIGNED NOT NULL,
            allowed_origins_json JSON NULL,
            allowed_ips_json JSON NULL,
            rate_limit_per_minute INT UNSIGNED NOT NULL DEFAULT 120,
            require_https TINYINT(1) NOT NULL DEFAULT 1,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_api_policy_tenant(tenant_id,active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_rate_limits(
            api_key_id BIGINT UNSIGNED NOT NULL,
            bucket_minute CHAR(12) NOT NULL,
            request_count INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY(api_key_id,bucket_minute)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $checked[$connectionId]=true;
    }

    public static function policyForKey(PDO $pdo,int $keyId,int $tenantId): array
    {
        self::ensureTables($pdo);
        $q=$pdo->prepare('SELECT * FROM api_client_policies WHERE api_key_id=? AND tenant_id=? LIMIT 1');$q->execute([$keyId,$tenantId]);$row=$q->fetch()?:[];
        return [
            'active'=>!array_key_exists('active',$row)||(int)$row['active']===1,
            'require_https'=>!array_key_exists('require_https',$row)||(int)$row['require_https']===1,
            'rate_limit_per_minute'=>max(10,min(5000,(int)($row['rate_limit_per_minute']??120))),
            'allowed_origins'=>json_decode((string)($row['allowed_origins_json']??'[]'),true)?:[],
            'allowed_ips'=>json_decode((string)($row['allowed_ips_json']??'[]'),true)?:[],
        ];
    }

    public static function enforce(PDO $pdo,array $key): array
    {
        $policy=self::policyForKey($pdo,(int)$key['id'],(int)$key['tenant_id']);
        if(!$policy['active'])throw new ZynkoApiPolicyException('La política de acceso de esta clave API está desactivada.','API_KEY_POLICY_DISABLED');
        $origin=self::requestOrigin();
        if($origin!==''&&!self::originAllowed($origin,$policy['allowed_origins']))throw new ZynkoApiPolicyException('El origen web no está autorizado para esta clave API.','ORIGIN_NOT_ALLOWED',['received_origin'=>$origin]);
        if($origin!==''&&$policy['require_https']&&!str_starts_with($origin,'https://')&&!str_starts_with($origin,'http://localhost')&&!str_contains($origin,'.test'))throw new ZynkoApiPolicyException('Esta clave API exige HTTPS para solicitudes desde navegador.','HTTPS_REQUIRED');
        $ip=self::requestIp();
        if(!self::ipAllowed($ip,$policy['allowed_ips'])){
            // Only reached after successful Bearer validation. Never trust client-supplied
            // X-Forwarded-For / X-Real-IP: a remote caller could forge them.
            throw new ZynkoApiPolicyException(
                'La IP pública de salida no está autorizada para esta clave API.',
                'IP_NOT_ALLOWED',
                ['received_ip'=>$ip, 'allowed_ips'=>$policy['allowed_ips'], 'source'=>'REMOTE_ADDR', 'next_step'=>'Autorice la IP/CIDR real en la política de esta clave o ejecute desde un servidor previamente autorizado.']
            );
        }
        $bucket=gmdate('YmdHi');
        $pdo->prepare('INSERT INTO api_rate_limits(api_key_id,bucket_minute,request_count) VALUES(?,?,1) ON DUPLICATE KEY UPDATE request_count=request_count+1')->execute([(int)$key['id'],$bucket]);
        $q=$pdo->prepare('SELECT request_count FROM api_rate_limits WHERE api_key_id=? AND bucket_minute=?');$q->execute([(int)$key['id'],$bucket]);
        if((int)$q->fetchColumn()>$policy['rate_limit_per_minute'])throw new OverflowException('Se alcanzó el límite de solicitudes por minuto para esta clave API.');
        return $policy;
    }
}
