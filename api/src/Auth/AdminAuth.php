<?php
declare(strict_types=1);

namespace KitNatal\Auth;

use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use KitNatal\Security\Crypto;
use KitNatal\Security\RateLimiter;
use PDO;

/**
 * Login do painel em duas etapas: senha (argon2id) → TOTP obrigatório.
 *
 * - Sessão guardada no MySQL; o cookie leva um token aleatório e o banco só guarda o sha256 dele.
 * - Cookie HttpOnly + Secure + SameSite=Strict. O id da sessão é trocado depois do 2FA.
 * - 5 falhas (senha ou código) bloqueiam a conta por 15 min. Também há limite por IP.
 * - Toda gravação exige o header X-CSRF-Token e Origin permitido.
 */
final class AdminAuth
{
    public const MAX_FAILS = 5;
    public const LOCK_SECONDS = 900;
    public const IP_LIMIT = 20;
    public const PRE_MFA_SECONDS = 300;
    public const IDLE_SECONDS = 7200;
    public const ABSOLUTE_SECONDS = 43200;

    /** @param list<string> $allowedOrigins */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Crypto $crypto,
        private readonly RateLimiter $limiter,
        private readonly AuditLog $audit,
        private readonly string $cookieName,
        private readonly array $allowedOrigins,
        private readonly string $issuer = 'Kit Natal',
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    private static function sql(int $ts): string
    {
        return gmdate('Y-m-d H:i:s', $ts);
    }

    // ------------------------------------------------------------------ endpoints

    public function login(Request $req): Response
    {
        if ($bad = $this->checkOrigin($req)) {
            return $bad;
        }
        $body = $req->json() ?? [];
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        if (!$this->limiter->hit('login:ip:' . $req->ip, self::IP_LIMIT, self::LOCK_SECONDS, $this->now())) {
            return self::tooMany();
        }
        if ($email === '' || $password === '' || strlen($email) > 190 || strlen($password) > 1024) {
            return self::invalidCredentials();
        }

        $stmt = $this->pdo->prepare('SELECT * FROM admins WHERE email = ?');
        $stmt->execute([$email]);
        $admin = $stmt->fetch() ?: null;

        if ($admin && $admin['locked_until'] !== null && strtotime($admin['locked_until'] . ' UTC') > $this->now()) {
            Password::verify($password, Password::dummyHash());
            return self::tooMany();
        }

        $ok = Password::verify($password, $admin['password_hash'] ?? Password::dummyHash());
        if (!$admin || !$ok) {
            if ($admin) {
                $this->registerFailure((int) $admin['id'], $req->ip, 'login_failed_password');
            }
            return self::invalidCredentials();
        }

        if (password_needs_rehash($admin['password_hash'], PASSWORD_ARGON2ID)) {
            $this->pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_ARGON2ID), $admin['id']]);
        }

        // Sessão "meio logada": só serve para o passo do TOTP e vence em 5 min.
        $pending = null;
        $payload = ['next' => 'totp'];
        if ($admin['totp_secret'] === null) {
            $secret = Totp::generateSecret();
            $pending = $this->crypto->encrypt($secret);
            $payload = [
                'next' => 'totp_setup',
                'secret' => $secret,
                'otpauth' => Totp::uri($secret, $admin['email'], $this->issuer),
            ];
        }
        [$token] = $this->createSession((int) $admin['id'], $req, false, $pending, $this->now() + self::PRE_MFA_SECONDS);

        return Response::json($payload, 200, ['Cache-Control' => 'no-store'])
            ->withCookie($this->cookie($token, self::PRE_MFA_SECONDS));
    }

    public function verifyTotp(Request $req): Response
    {
        if ($bad = $this->checkOrigin($req)) {
            return $bad;
        }
        $session = $this->findSession($req);
        if (!$session || (int) $session['mfa_ok'] === 1) {
            return Response::error(401, 'session_expired', 'Sessão expirada. Entre de novo.');
        }
        $stmt = $this->pdo->prepare('SELECT * FROM admins WHERE id = ?');
        $stmt->execute([$session['admin_id']]);
        $admin = $stmt->fetch();
        if (!$admin) {
            return Response::error(401, 'session_expired', 'Sessão expirada. Entre de novo.');
        }
        if ($admin['locked_until'] !== null && strtotime($admin['locked_until'] . ' UTC') > $this->now()) {
            $this->destroySession($session['id']);
            return self::tooMany();
        }

        $enrolling = $admin['totp_secret'] === null;
        $secretEnc = $enrolling ? $session['pending_totp_secret'] : $admin['totp_secret'];
        $secret = $secretEnc ? $this->crypto->decrypt($secretEnc) : null;
        if ($secret === null) {
            return Response::error(401, 'session_expired', 'Sessão expirada. Entre de novo.');
        }

        $code = (string) (($req->json() ?? [])['code'] ?? '');
        $lastStep = $admin['totp_last_step'] !== null ? (int) $admin['totp_last_step'] : null;
        $step = Totp::verify($secret, $code, $this->now(), $lastStep);
        if ($step === null) {
            $locked = $this->registerFailure((int) $admin['id'], $req->ip, 'login_failed_totp');
            if ($locked) {
                $this->destroySession($session['id']);
                return self::tooMany();
            }
            return Response::error(401, 'invalid_code', 'Código inválido.');
        }

        $this->pdo->prepare(
            'UPDATE admins SET totp_secret = ?, totp_last_step = ?, failed_logins = 0, locked_until = NULL, last_login = ? WHERE id = ?'
        )->execute([$enrolling ? $secretEnc : $admin['totp_secret'], $step, self::sql($this->now()), $admin['id']]);

        // Troca o id da sessão depois do 2FA (evita fixação de sessão).
        $this->destroySession($session['id']);
        [$token, $csrf] = $this->createSession((int) $admin['id'], $req, true, null, $this->now() + self::IDLE_SECONDS);
        $this->audit->log((int) $admin['id'], $enrolling ? 'totp_enrolled' : 'login', null, $req->ip);

        return Response::json(['email' => $admin['email'], 'csrf' => $csrf], 200, ['Cache-Control' => 'no-store'])
            ->withCookie($this->cookie($token, self::IDLE_SECONDS));
    }

    public function me(Request $req): Response
    {
        $s = $this->findSession($req);
        if (!$s || (int) $s['mfa_ok'] !== 1) {
            return Response::error(401, 'unauthenticated', 'Faça login.');
        }
        $stmt = $this->pdo->prepare('SELECT email FROM admins WHERE id = ?');
        $stmt->execute([$s['admin_id']]);
        return Response::json(['email' => $stmt->fetchColumn(), 'csrf' => $s['csrf_token']], 200, ['Cache-Control' => 'no-store']);
    }

    public function logout(Request $req): Response
    {
        $s = $this->findSession($req);
        if ($s) {
            if ($bad = $this->checkCsrf($req, $s)) {
                return $bad;
            }
            $this->destroySession($s['id']);
            $this->audit->log((int) $s['admin_id'], 'logout', null, $req->ip);
        }
        return Response::noContent()->withCookie($this->cookie('', -1));
    }

    /**
     * Protege uma rota do painel. O handler recebe (Request, params, AdminContext).
     * @param callable(Request,array<string,string>,AdminContext):Response $handler
     */
    public function guard(callable $handler): \Closure
    {
        return function (Request $req, array $params) use ($handler): Response {
            $s = $this->findSession($req);
            if (!$s || (int) $s['mfa_ok'] !== 1) {
                return Response::error(401, 'unauthenticated', 'Faça login.');
            }
            if ($req->method !== 'GET' && $req->method !== 'HEAD') {
                if ($bad = $this->checkOrigin($req) ?? $this->checkCsrf($req, $s)) {
                    return $bad;
                }
            }
            // Expiração deslizante (2 h parado), com teto absoluto de 12 h desde o login.
            $absolute = strtotime($s['created_at'] . ' UTC') + self::ABSOLUTE_SECONDS;
            $expires = min($this->now() + self::IDLE_SECONDS, $absolute);
            $this->pdo->prepare('UPDATE admin_sessions SET last_seen_at = ?, expires_at = ? WHERE id = ?')
                ->execute([self::sql($this->now()), self::sql($expires), $s['id']]);

            return $handler($req, $params, new AdminContext((int) $s['admin_id'], $req->ip));
        };
    }

    // ------------------------------------------------------------------ internos

    private function registerFailure(int $adminId, string $ip, string $action): bool
    {
        $this->pdo->prepare('UPDATE admins SET failed_logins = failed_logins + 1 WHERE id = ?')->execute([$adminId]);
        $stmt = $this->pdo->prepare('SELECT failed_logins FROM admins WHERE id = ?');
        $stmt->execute([$adminId]);
        $locked = (int) $stmt->fetchColumn() >= self::MAX_FAILS;
        if ($locked) {
            $this->pdo->prepare('UPDATE admins SET failed_logins = 0, locked_until = ? WHERE id = ?')
                ->execute([self::sql($this->now() + self::LOCK_SECONDS), $adminId]);
            $this->pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$adminId]);
        }
        $this->audit->log($adminId, $locked ? 'account_locked' : $action, null, $ip);
        return $locked;
    }

    /** @return array{0:string,1:string} token e csrf */
    private function createSession(int $adminId, Request $req, bool $mfaOk, ?string $pendingSecret, int $expiresAt): array
    {
        $token = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO admin_sessions (id, admin_id, csrf_token, mfa_ok, pending_totp_secret, ip, user_agent, created_at, last_seen_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            hash('sha256', $token), $adminId, $csrf, $mfaOk ? 1 : 0, $pendingSecret, substr($req->ip, 0, 45),
            substr((string) $req->header('user-agent'), 0, 255), self::sql($this->now()), self::sql($this->now()), self::sql($expiresAt),
        ]);
        // Limpeza oportunista de sessões vencidas.
        $this->pdo->prepare('DELETE FROM admin_sessions WHERE expires_at < ?')->execute([self::sql($this->now())]);
        return [$token, $csrf];
    }

    /** @return array<string,mixed>|null */
    private function findSession(Request $req): ?array
    {
        $token = $req->cookie($this->cookieName);
        if ($token === null || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM admin_sessions WHERE id = ? AND expires_at > ?');
        $stmt->execute([hash('sha256', $token), self::sql($this->now())]);
        return $stmt->fetch() ?: null;
    }

    private function destroySession(string $id): void
    {
        $this->pdo->prepare('DELETE FROM admin_sessions WHERE id = ?')->execute([$id]);
    }

    /** @param array<string,mixed> $session */
    private function checkCsrf(Request $req, array $session): ?Response
    {
        $sent = (string) $req->header('x-csrf-token');
        if ($sent === '' || !hash_equals((string) $session['csrf_token'], $sent)) {
            return Response::error(403, 'csrf', 'Token CSRF inválido. Recarregue a página.');
        }
        return null;
    }

    /** Se o navegador mandou Origin, ele precisa ser o painel. */
    private function checkOrigin(Request $req): ?Response
    {
        $origin = $req->header('origin');
        if ($origin !== null && !in_array($origin, $this->allowedOrigins, true)) {
            return Response::error(403, 'origin', 'Origem não permitida.');
        }
        return null;
    }

    private function cookie(string $token, int $maxAge): string
    {
        $parts = [$this->cookieName . '=' . $token, 'Path=/', 'HttpOnly', 'Secure', 'SameSite=Strict'];
        $parts[] = $maxAge < 0 ? 'Max-Age=0' : 'Max-Age=' . $maxAge;
        return implode('; ', $parts);
    }

    private static function invalidCredentials(): Response
    {
        return Response::error(401, 'invalid_credentials', 'E-mail ou senha incorretos.');
    }

    private static function tooMany(): Response
    {
        return Response::error(429, 'too_many_attempts', 'Muitas tentativas. Aguarde 15 minutos e tente de novo.')
            ->withHeader('Retry-After', (string) self::LOCK_SECONDS);
    }
}
