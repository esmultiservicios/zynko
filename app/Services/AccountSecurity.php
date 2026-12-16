<?php
declare(strict_types=1);

use OTPHP\TOTP;

final class AccountSecurity
{
    public const SESSION_IDLE_SECONDS = 1800;

    public function __construct(
        private PDO $db,
        private string $currentKey = '',
        private string $previousKey = ''
    ) {}

    public function hasAuthenticator(int $userId): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM account_authenticators WHERE user_id=?');
        $query->execute([$userId]);
        return (bool)$query->fetchColumn();
    }

    public function requiresEnrollment(int $tenantId, string $role): bool
    {
        $query = $this->db->prepare('SELECT required_roles FROM account_security_policies WHERE tenant_id=?');
        $query->execute([$tenantId]);
        $roles = json_decode((string)$query->fetchColumn(), true) ?: [];
        return in_array('*', $roles, true) || in_array($role, $roles, true);
    }

    public function enrollmentPending(int $userId): bool
    {
        $query = $this->db->prepare('SELECT mfa_enabled FROM users WHERE id=?');
        $query->execute([$userId]);
        return (bool)$query->fetchColumn();
    }

    public function requiresAnyEnrollment(int $userId): bool
    {
        $query = $this->db->prepare("SELECT tu.role_code,p.required_roles FROM tenant_users tu JOIN account_security_policies p ON p.tenant_id=tu.tenant_id JOIN tenants t ON t.id=tu.tenant_id WHERE tu.user_id=? AND t.status NOT IN ('closed','suspended')");
        $query->execute([$userId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $membership) {
            $roles = json_decode($membership['required_roles'], true) ?: [];
            if (in_array('*',$roles,true)||in_array($membership['role_code'],$roles,true)) return true;
        }
        return false;
    }

    public function replaceAuthenticator(int $userId, string $secret, string $code, int $now, string $priorEnrollment): ?array
    {
        $step = self::matchingStep($secret,$code,$now);
        if ($step===null) return null;
        return $this->transaction(function () use ($userId,$secret,$step,$priorEnrollment): ?array {
            $query = $this->db->prepare("UPDATE account_authenticators SET secret_envelope=?,last_step=?,enrolled_at=NOW() WHERE user_id=? AND enrolled_at=?");
            $query->execute([$this->encrypt($secret,$userId),$step,$userId,$priorEnrollment]);
            return $query->rowCount()===1?$this->replaceRecoveryCodes($userId):null;
        });
    }

    public function resetForEnrollment(int $userId, int $tenantId, int $actorId, string $caseReference): void
    {
        $this->transaction(function () use ($userId,$tenantId,$actorId,$caseReference): void {
            $query=$this->db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $query->execute([$userId]);
            if(!$query->fetchColumn()||!$this->hasAuthenticator($userId))throw new RuntimeException('No se encontró un autenticador activo para esa cuenta.');
            $this->db->prepare('UPDATE users SET mfa_enabled=1 WHERE id=?')->execute([$userId]);
            $this->forgetRecognizedDevices($userId);
            $this->db->prepare('DELETE FROM account_authenticators WHERE user_id=?')->execute([$userId]);
            $this->db->prepare('DELETE FROM account_recovery_codes WHERE user_id=?')->execute([$userId]);
            $this->removeWhatsApp($userId);
            $this->db->prepare('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL')->execute([$userId]);
            $this->db->prepare('INSERT INTO account_security_recoveries(user_id,tenant_id,actor_id,case_reference) VALUES(?,?,?,?)')
                ->execute([$userId,$tenantId,$actorId,$caseReference]);
        });
    }

    public static function authenticator(?string $secret = null): TOTP
    {
        return $secret === null ? TOTP::generate() : TOTP::createFromSecret($secret);
    }

    public static function matchingStep(string $secret, string $code, int $now): ?int
    {
        if (!preg_match('/^[0-9]{6}$/D', $code)) return null;
        $authenticator = self::authenticator($secret);
        $step = intdiv($now, 30);
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if ($candidate >= 0 && hash_equals($authenticator->at($candidate * 30), $code)) return $candidate;
        }
        return null;
    }

    public function encrypt(string $secret, int $userId): string
    {
        $key = $this->decodeKey($this->currentKey);
        $id = substr(hash('sha256', $key), 0, 16);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, "zynko-totp:v1:$userId:$id", 16);
        if ($cipher === false) throw new RuntimeException('No se pudo proteger el autenticador.');
        return 'v1:'.$id.':'.base64_encode($nonce.$tag.$cipher);
    }

    public function decrypt(string $envelope, int $userId): string
    {
        [$version, $id, $encoded] = array_pad(explode(':', $envelope, 3), 3, '');
        $payload = base64_decode($encoded, true);
        if ($version !== 'v1' || $payload === false || strlen($payload) <= 28) throw new RuntimeException('Autenticador no disponible.');
        foreach ([$this->currentKey, $this->previousKey] as $configured) {
            if ($configured === '') continue;
            $key = $this->decodeKey($configured);
            if (!hash_equals(substr(hash('sha256', $key), 0, 16), $id)) continue;
            $plain = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16), "zynko-totp:v1:$userId:$id");
            if ($plain !== false) return $plain;
            break;
        }
        throw new RuntimeException('Autenticador no disponible.');
    }

    private function decodeKey(string $hex): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/iD', $hex)) throw new RuntimeException('Falta la clave de cifrado de 2FA.');
        return hex2bin($hex);
    }

    public function allowAttempt(string $purpose, string $identity, int $limit, ?int $now = null): bool
    {
        $window = intdiv($now ?? time(), 300);
        $scope = hash('sha256', $purpose."\0".$identity);
        return $this->transaction(function () use ($scope, $window, $limit): bool {
            $query = $this->db->prepare('INSERT INTO account_auth_attempts(scope,window_number,attempts) VALUES(UNHEX(?),?,1) ON DUPLICATE KEY UPDATE attempts=IF(window_number=VALUES(window_number),LEAST(attempts+1,10000),1),window_number=VALUES(window_number)');
            $query->execute([$scope,$window]);
            $query = $this->db->prepare('SELECT attempts FROM account_auth_attempts WHERE scope=UNHEX(?)');
            $query->execute([$scope]);
            return (int)$query->fetchColumn() <= $limit;
        });
    }

    public function enroll(int $userId, string $secret, string $code, int $now): ?array
    {
        $step = self::matchingStep($secret, $code, $now);
        if ($step === null) return null;
        return $this->transaction(function () use ($userId, $secret, $step): ?array {
            $query = $this->db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $query->execute([$userId]);
            if (!$query->fetchColumn() || $this->hasAuthenticator($userId)) return null;
            $query = $this->db->prepare('INSERT INTO account_authenticators(user_id,secret_envelope,last_step) VALUES(?,?,?)');
            $query->execute([$userId, $this->encrypt($secret, $userId), $step]);
            $this->db->prepare('UPDATE users SET mfa_enabled=1 WHERE id=?')->execute([$userId]);
            return $this->replaceRecoveryCodes($userId);
        });
    }

    public function forgetRecognizedDevices(int $userId): void
    {
        $this->db->prepare('DELETE FROM account_recognized_devices WHERE user_id=?')->execute([$userId]);
    }

    public function verify(int $userId, string $code, int $now): ?string
    {
        return $this->transaction(fn () => $this->consumeFactor($userId, $code, $now));
    }

    public function regenerate(int $userId, string $proof, int $now): ?array
    {
        return $this->transaction(fn () => $this->consumeFactor($userId, $proof, $now) === null
            ? null : $this->replaceRecoveryCodes($userId));
    }

    public function disable(int $userId, string $proof, int $now): bool
    {
        return $this->transaction(function () use ($userId, $proof, $now): bool {
            if ($this->consumeFactor($userId, $proof, $now) === null) return false;
            $this->db->prepare('DELETE FROM account_recovery_codes WHERE user_id=?')->execute([$userId]);
            $this->removeWhatsApp($userId);
            $this->forgetRecognizedDevices($userId);
            $this->db->prepare('DELETE FROM account_authenticators WHERE user_id=?')->execute([$userId]);
            $this->db->prepare('UPDATE users SET mfa_enabled=0 WHERE id=?')->execute([$userId]);
            return true;
        });
    }

    private function removeWhatsApp(int $userId): void
    {
        $this->db->prepare('DELETE FROM account_whatsapp_challenges WHERE user_id=?')->execute([$userId]);
        $this->db->prepare('DELETE FROM account_whatsapp_methods WHERE user_id=?')->execute([$userId]);
    }

    private function consumeFactor(int $userId, string $code, int $now): ?string
    {
        $query = $this->db->prepare('SELECT secret_envelope,last_step FROM account_authenticators WHERE user_id=? FOR UPDATE');
        $query->execute([$userId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $normalized = strtoupper(str_replace('-', '', trim($code)));
        if (preg_match('/^[A-F0-9]{32}$/D', $normalized)) {
            $query = $this->db->prepare('UPDATE account_recovery_codes SET consumed_at=NOW() WHERE user_id=? AND digest=UNHEX(?) AND consumed_at IS NULL');
            $query->execute([$userId, hash('sha256', $normalized)]);
            return $query->rowCount() === 1 ? 'recovery' : null;
        }
        $secret = $this->decrypt($row['secret_envelope'], $userId);
        $step = self::matchingStep($secret, trim($code), $now);
        if ($step === null || $step <= (int)$row['last_step']) return null;
        $query = $this->db->prepare('UPDATE account_authenticators SET last_step=?,secret_envelope=? WHERE user_id=? AND last_step<?');
        $query->execute([$step,$this->encrypt($secret,$userId),$userId,$step]);
        return $query->rowCount() === 1 ? 'totp' : null;
    }

    private function replaceRecoveryCodes(int $userId): array
    {
        $this->db->prepare('DELETE FROM account_recovery_codes WHERE user_id=?')->execute([$userId]);
        $insert = $this->db->prepare('INSERT INTO account_recovery_codes(user_id,digest) VALUES(?,UNHEX(?))');
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $plain = strtoupper(bin2hex(random_bytes(16)));
            $insert->execute([$userId, hash('sha256', $plain)]);
            $codes[] = implode('-', str_split($plain, 8));
        }
        return $codes;
    }

    private function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }
}
