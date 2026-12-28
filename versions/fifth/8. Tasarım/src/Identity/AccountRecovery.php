<?php
declare(strict_types=1);

namespace STS\Identity;

use STS\Domain\{Problem, Validate};
use STS\Infrastructure\{Audit, Database};
use STS\School\AccessPolicy;
use STS\Shared\Clock;

final class AccountRecovery
{
    public function __construct(
        private Database $db,
        private UserRepository $users,
        private AccessPolicy $access,
        private Audit $audit,
        private Clock $clock,
        private string $runtime,
    ) {}

    // Rehearsal delivery is local, with an independent mailbox for each synthetic address.
    public function request(array $actor, int $userId): string
    {
        $this->access->requireRole($actor, ['admin']);
        return $this->db->transaction(function () use ($actor, $userId): string {
            $user = $this->users->byId($userId) ?? throw new Problem('Hesap bulunamadı.', 404);
            if (!$user['active'] || $user['archived_at'] !== null) {
                throw new Problem('Pasif hesap için yenileme başlatılamaz.', 409);
            }
            $email = strtolower((string) $user['email']);
            if ($email === '') {
                throw new Problem('Kurtarma e-postası kayıtlı değil. Mevcut parola geçerlidir.', 422);
            }
            if (!str_ends_with($email, '.test')) {
                throw new Problem('Prova teslimatı yalnızca .test adreslerine açıktır. Mevcut parola geçerlidir.', 422);
            }
            $now = $this->clock->now();
            $last = $this->db->one('SELECT issued_at FROM recovery_requests WHERE user_id = ?', [$userId]);
            if ($last && $now < $last['issued_at'] + 120) {
                throw new Problem('Yeniden istemek için iki dakika bekleyiniz.', 429, (int) $last['issued_at'] + 120);
            }
            $verified = $this->db->one('SELECT 1 FROM recovery_channels WHERE user_id = ? AND email = ?', [$userId, $email]);
            $purpose = $verified ? 'reset' : 'verify';
            $token = bin2hex(random_bytes(32));
            $this->db->execute(
                'INSERT OR REPLACE INTO recovery_requests(user_id, email, purpose, digest, auth_version, issued_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$userId, $email, $purpose, hash('sha256', $token), $user['auth_version'], $now, $now + 900]
            );
            $this->deliver($email, '/recover/' . $purpose . '#' . $token);
            $this->audit->record((int) $actor['id'], 'recovery_' . $purpose . '_requested', 'user', $userId);
            return $verified
                ? 'Tek kullanımlık parola yenileme bağlantısı prova posta kutusuna bırakıldı. Bağlantı 15 dakika geçerlidir.'
                : 'E-posta doğrulama bağlantısı prova posta kutusuna bırakıldı. Doğrulamanın ardından yenileme isteğini tekrarlayın.';
        });
    }

    private function deliver(string $email, string $link): void
    {
        $dir = $this->runtime . '/recovery-mailbox';
        if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))) {
            throw new Problem('Prova kutusuna teslim başarısız. Yeniden deneyebilirsiniz.', 503);
        }
        $tmp = $dir . '/' . bin2hex(random_bytes(16));
        try {
            if (@file_put_contents($tmp, $link . "\n", LOCK_EX) !== strlen($link) + 1
                || !@chmod($tmp, 0600) || !@rename($tmp, $dir . '/' . hash('sha256', $email) . '.link')) {
                throw new Problem('Prova kutusuna teslim başarısız. Yeniden deneyebilirsiniz.', 503);
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function complete(string $purpose, string $token, string $password = ''): void
    {
        $this->db->transaction(function () use ($purpose, $token, $password): void {
            $now = $this->clock->now();
            $row = $this->db->one(
                'SELECT r.* FROM recovery_requests r JOIN users u ON u.id = r.user_id AND u.email = r.email
                 AND u.auth_version = r.auth_version AND u.active = 1 AND u.archived_at IS NULL
                 WHERE r.digest = ? AND r.purpose = ? AND r.expires_at > ?',
                [hash('sha256', $token), $purpose, $now]
            );
            if (!$row) {
                throw new Problem('Bağlantı geçersiz veya süresi dolmuş. Yeni bağlantı isteyiniz.', 422);
            }
            $id = (int) $row['user_id'];
            if ($purpose === 'verify') {
                $this->db->execute('INSERT OR REPLACE INTO recovery_channels(user_id, email, verified_at) VALUES (?, ?, ?)', [$id, $row['email'], $now]);
            } else {
                if (!$this->db->one('SELECT 1 FROM recovery_channels WHERE user_id = ? AND email = ?', [$id, $row['email']])) {
                    throw new Problem('Kurtarma adresi yeniden doğrulanmalıdır.', 409);
                }
                $this->users->reset($id, Validate::password($password), $now);
            }
            $this->db->execute('DELETE FROM recovery_requests WHERE user_id = ?', [$id]);
            $this->audit->record($id, $purpose === 'verify' ? 'recovery_email_verified' : 'password_reset', 'user', $id);
        });
    }
}
