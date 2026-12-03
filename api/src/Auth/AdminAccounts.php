<?php
declare(strict_types=1);

namespace KitNatal\Auth;

use InvalidArgumentException;
use KitNatal\Security\AuditLog;
use PDO;
use RuntimeException;

/** Criar admin, trocar senha, zerar 2FA, desbloquear. Usado pelo terminal (bin/admin.php) e pela manutenção remota (/api/ops). */
final class AdminAccounts
{
    public function __construct(private readonly PDO $pdo, private readonly AuditLog $audit)
    {
    }

    private function id(string $email): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM admins WHERE email = ?');
        $stmt->execute([$email]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public static function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('E-mail inválido.');
        }
        return $email;
    }

    public function create(string $email, string $password, string $origin): void
    {
        $email = self::normalizeEmail($email);
        if ($this->id($email) !== null) {
            throw new RuntimeException('Já existe um admin com esse e-mail.');
        }
        $this->pdo->prepare('INSERT INTO admins (email, password_hash) VALUES (?, ?)')->execute([$email, Password::hash($password)]);
        $this->audit->log((int) $this->pdo->lastInsertId(), "admin_created_{$origin}", null, $origin);
    }

    public function changePassword(string $email, string $password, string $origin): void
    {
        $id = $this->require($email);
        $this->pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([Password::hash($password), $id]);
        $this->pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$id]);
        $this->audit->log($id, "password_changed_{$origin}", null, $origin);
    }

    public function resetTotp(string $email, string $origin): void
    {
        $id = $this->require($email);
        $this->pdo->prepare('UPDATE admins SET totp_secret = NULL, totp_last_step = NULL WHERE id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$id]);
        $this->audit->log($id, "totp_reset_{$origin}", null, $origin);
    }

    public function unlock(string $email, string $origin): void
    {
        $id = $this->require($email);
        $this->pdo->prepare('UPDATE admins SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$id]);
        $this->audit->log($id, "unlocked_{$origin}", null, $origin);
    }

    private function require(string $email): int
    {
        return $this->id(self::normalizeEmail($email)) ?? throw new RuntimeException('Admin não encontrado.');
    }
}
