<?php
declare(strict_types=1);
require_once __DIR__.'/ZynkoSecrets.php';
require_once __DIR__.'/Plan.php';
require_once __DIR__.'/../Services/AccountSecurity.php';

final class ZynkoRealtimeTicket
{
    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function issue(array $env,array $claims): string
    {
        $payload=self::encode(json_encode($claims+['exp'=>time()+300],JSON_THROW_ON_ERROR));
        return $payload.'.'.self::encode(hash_hmac('sha256',$payload,ZynkoSecrets::key($env,'realtime'),true));
    }

    public static function read(array $env,string $token): ?array
    {
        if(!preg_match('/^([A-Za-z0-9_-]{1,1024})\.([A-Za-z0-9_-]{43})$/D',$token,$parts))return null;
        try{$expected=self::encode(hash_hmac('sha256',$parts[1],ZynkoSecrets::key($env,'realtime'),true));}
        catch(RuntimeException){return null;}
        if(!hash_equals($expected,$parts[2]))return null;
        $claims=json_decode((string)base64_decode(strtr($parts[1],'-_','+/'),true),true);
        if(!is_array($claims)||($claims['exp']??0)<=time()||($claims['tenant_id']??0)<1)return null;
        return match($claims['aud']??''){
            'inbox'=>($claims['user_id']??0)>0&&($claims['session_id']??0)>0?$claims:null,
            'webchat'=>($claims['visitor_id']??0)>0&&($claims['widget_id']??0)>0&&($claims['installation_id']??0)>0&&($claims['generation']??0)>0?$claims:null,
            default=>null,
        };
    }

    public static function authorized(PDO $db,array $claims): bool
    {
        if(($claims['exp']??0)<=time())return false;
        if(($claims['aud']??'')==='webchat'){
            $q=$db->prepare("SELECT 1 FROM webchat_visitors v JOIN webchat_widgets w ON w.id=v.widget_id AND w.tenant_id=v.tenant_id
                JOIN tenants t ON t.id=v.tenant_id
                JOIN webchat_installations i ON i.widget_id=w.id AND i.tenant_id=w.tenant_id AND i.enabled=1
                WHERE v.id=? AND v.tenant_id=? AND v.widget_id=? AND v.token_generation=?
                AND i.id=? AND v.token_expires_at>UTC_TIMESTAMP() AND w.enabled=1 AND t.status NOT IN ('closed','suspended')");
            $q->execute([$claims['visitor_id'],$claims['tenant_id'],$claims['widget_id'],$claims['generation'],$claims['installation_id']]);
        }elseif(($claims['aud']??'')==='inbox'){
            $q=$db->prepare("SELECT m.role_code FROM user_sessions s JOIN users u ON u.id=s.user_id
                JOIN tenant_users m ON m.user_id=s.user_id JOIN tenants t ON t.id=m.tenant_id
                WHERE s.id=? AND s.user_id=? AND m.tenant_id=? AND s.revoked_at IS NULL AND s.expires_at>NOW()
                AND COALESCE(s.last_active_epoch,UNIX_TIMESTAMP(s.created_at))>=?
                AND u.status='active' AND t.status NOT IN ('closed','suspended')");
            $q->execute([$claims['session_id'],$claims['user_id'],$claims['tenant_id'],time()-AccountSecurity::SESSION_IDLE_SECONDS]);
        }else return false;
        $membership=$q->fetchColumn();
        if (!$membership) return false;
        $tenant=(int)$claims['tenant_id'];
        $plan=zynkoPlanContext($db,$tenant,false);
        if ($claims['aud']==='webchat') return zynkoPlanAllowsChannel($plan,'webchat');
        return zynkoPlanAllowsModule($plan,'inbox')
            || (in_array($membership,['owner','admin'],true) && $tenant===zynkoPlatformTenantId($db));
    }
}
