<?php
declare(strict_types=1);

require_once __DIR__.'/ZynkoSecrets.php';

final class ZynkoCredentialMigration
{
    private const MARKER = 'crypto_credentials_v2';

    public static function run(PDO $db, array $env): void
    {
        $check = $db->prepare('SELECT 1 FROM system_settings WHERE setting_key=?');
        $check->execute([self::MARKER]);
        if ($check->fetchColumn()) return;

        $db->beginTransaction();
        try {
            $start=$db->prepare("INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES(?,'1')");
            $start->execute([self::MARKER]);
            if ($start->rowCount() === 1) {
                self::column($db,$env,'channels',['id'],'token_ciphertext','channel');
                self::column($db,$env,'channel_oauth_accounts',['channel_id'],'refresh_ciphertext','channel');
                self::column($db,$env,'channel_media_assets',['channel_id','asset_key'],'source_ciphertext','channel');
                self::column($db,$env,'correo',['correo_id'],'password','mail');
                self::column($db,$env,'correo',['correo_id'],'imap_password','mail');
                self::column($db,$env,'correo',['correo_id'],'client_secret','mail');
                self::column($db,$env,'outgoing_webhooks',['id'],'secret_ciphertext','webhook');
                self::column($db,$env,'ai_provider_settings',['id'],'api_key_ciphertext','ai');
                self::column($db,$env,'ai_provider_settings',['id'],'admin_key_ciphertext','ai');
                self::column($db,$env,'system_settings',['setting_key'],'setting_value','system','public_turnstile_secret');
                self::channels($db,$env);
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    private static function column(PDO $db,array $env,string $table,array $keys,string $field,string $purpose,?string $systemKey=null): void
    {
        $where=implode(' AND ',array_map(static fn(string $key):string=>"$key=?", $keys));
        $select=$db->prepare("SELECT ".implode(',',$keys).", $field FROM $table WHERE $field IS NOT NULL
            AND $field<>'' AND $field NOT LIKE 'enc:v2:%'".($systemKey===null?'':" AND setting_key=?").' FOR UPDATE');
        $select->execute($systemKey===null?[]:[$systemKey]);
        $update=$db->prepare("UPDATE $table SET $field=? WHERE $where");
        foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $next=self::sealLegacy((string)$row[$field],$env,$purpose);
            if ($next !== $row[$field]) $update->execute([$next,...array_map(static fn(string $key)=>$row[$key],$keys)]);
        }
    }

    private static function channels(PDO $db,array $env): void
    {
        $query=$db->query("SELECT id,type,settings_json FROM channels WHERE settings_json IS NOT NULL
            AND (JSON_CONTAINS_PATH(settings_json,'one','$.verify_token','$.telegram_webhook_secret','$.meta_app_secret_ciphertext')) FOR UPDATE");
        $save=$db->prepare('UPDATE channels SET settings_json=? WHERE id=?');
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $original=json_decode((string)$row['settings_json'],true,512,JSON_THROW_ON_ERROR);
            $settings=$original;
            if ($row['type']==='telegram' && empty($settings['telegram_webhook_secret']) && !empty($settings['verify_token'])) {
                $settings['telegram_webhook_secret']=$settings['verify_token'];
            }
            foreach (['verify_token'=>'webhook','telegram_webhook_secret'=>'webhook','meta_app_secret_ciphertext'=>'channel'] as $field=>$purpose) {
                if (is_string($settings[$field]??null)) $settings[$field]=self::sealLegacy($settings[$field],$env,$purpose);
            }
            if ($settings!==$original) $save->execute([json_encode($settings,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$row['id']]);
        }
    }

    private static function sealLegacy(string $value,array $env,string $purpose): string
    {
        if ($value==='' || str_starts_with($value,'enc:v2:')) return $value;
        $plain=ZynkoSecrets::open($value,$env,$purpose,true);
        if ($plain==='') throw new RuntimeException('No se pudo descifrar una credencial heredada.');
        return ZynkoSecrets::seal($plain,$env,$purpose);
    }
}
