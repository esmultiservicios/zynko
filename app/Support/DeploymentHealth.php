<?php
declare(strict_types=1);

final class ZynkoDeploymentHealth
{
    public static function version(string $root): string
    {
        $entry=file_get_contents($root.'/public/index.php');
        if(!is_string($entry)||!preg_match('/^\$releaseVersion=\'([0-9]+\.[0-9]+\.[0-9]+)\';$/m',str_replace("\r\n","\n",$entry),$version)){
            throw new RuntimeException('No se pudo identificar la versión del código.');
        }
        return $version[1];
    }

    public static function signature(string $key,string $time): string
    {
        return hash_hmac('sha256',"zynko/deployment/health/v1\n".$time,hex2bin($key));
    }

    public static function database(array $env): PDO
    {
        return new PDO('mysql:host='.$env['DB_HOST'].';port='.($env['DB_PORT']??3306).';dbname='.$env['DB_DATABASE'].';charset=utf8mb4',
            $env['DB_USERNAME'],(string)($env['DB_PASSWORD']??''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
    }

    /** Read the same message projection as Inbox without writing or returning tenant data. */
    public static function inbox(PDO $db): string
    {
        require_once __DIR__.'/Realtime.php';
        $candidate=$db->query("SELECT m.tenant_id,m.conversation_id,m.id
            FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
            JOIN contacts ct ON ct.id=c.contact_id AND ct.tenant_id=c.tenant_id
            JOIN channels ch ON ch.id=c.channel_id AND ch.tenant_id=c.tenant_id
            WHERE c.api_only=0 AND c.deleted_at IS NULL ORDER BY m.id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $tenant=(int)($candidate['tenant_id']??0);
        $conversation=(int)($candidate['conversation_id']??0);
        $message=(int)($candidate['id']??0);
        $rows=zynkoInboxMessages($db,$tenant,$conversation,0,$message);
        InboxMessageTrace::window($db,$tenant,$conversation);
        $delivery=$db->prepare('SELECT status,observed_utc FROM inbox_message_delivery WHERE tenant_id=? AND message_id=?');
        $delivery->execute([$tenant,$message]);
        if(!$candidate)return 'schema-only';
        if(count($rows)!==1)throw new RuntimeException('Inbox message projection');
        json_encode($rows,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        return 'message-read';
    }
}
