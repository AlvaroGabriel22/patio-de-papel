<?php
declare(strict_types=1);

namespace KitNatal\Auth;

use InvalidArgumentException;
use KitNatal\Http\Deferred;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Mail\Mail;
use KitNatal\Mail\Mailer;
use KitNatal\Security\AuditLog;
use KitNatal\Security\RateLimiter;
use PDO;

/**
 * "Esqueci minha senha" do painel.
 *
 * - A resposta do pedido é sempre a mesma (exista ou não o e-mail) e o envio acontece depois da resposta,
 *   então nem o texto nem o tempo revelam quem é admin.
 * - O link leva um token aleatório de 256 bits no #fragmento (não vai para logs nem Referer); o banco guarda só o sha256.
 * - Vale 30 min, é de uso único e um pedido novo invalida o anterior.
 * - Trocar a senha encerra todas as sessões. O 2FA continua valendo: e-mail sozinho não dá acesso ao painel.
 */
final class PasswordReset
{
    public const TTL_SECONDS = 1800;
    public const IP_LIMIT = 10;
    public const EMAIL_LIMIT = 3;
    public const WINDOW_SECONDS = 3600;

    /**
     * @param \Closure():?Mailer $mailer
     * @param list<string> $allowedOrigins
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly RateLimiter $limiter,
        private readonly AuditLog $audit,
        private readonly \Closure $mailer,
        private readonly string $panelUrl,
        private readonly array $allowedOrigins,
        private readonly bool $defer = true,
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

    /** POST /api/admin/auth/forgot {email} */
    public function request(Request $req): Response
    {
        if ($bad = $this->checkOrigin($req)) {
            return $bad;
        }
        $email = strtolower(trim((string) (($req->json() ?? [])['email'] ?? '')));
        if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::error(422, 'validation', 'Digite um e-mail válido.', ['email' => 'E-mail inválido.']);
        }
        if (!$this->limiter->hit('reset:ip:' . $req->ip, self::IP_LIMIT, self::WINDOW_SECONDS, $this->now())
            || !$this->limiter->hit('reset:email:' . hash('sha256', $email), self::EMAIL_LIMIT, self::WINDOW_SECONDS, $this->now())) {
            return self::tooMany();
        }
        $mailer = ($this->mailer)();
        if ($mailer === null || $this->panelUrl === '') {
            return Response::error(503, 'mail_unavailable', 'O envio de e-mail ainda não foi configurado no servidor.');
        }

        $stmt = $this->pdo->prepare('SELECT id, email FROM admins WHERE email = ?');
        $stmt->execute([$email]);
        $admin = $stmt->fetch() ?: null;

        if ($admin) {
            $token = bin2hex(random_bytes(32));
            $this->pdo->prepare('DELETE FROM admin_password_resets WHERE admin_id = ? OR expires_at < ?')
                ->execute([$admin['id'], self::sql($this->now())]);
            $this->pdo->prepare('INSERT INTO admin_password_resets (id, admin_id, ip, created_at, expires_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([hash('sha256', $token), $admin['id'], substr($req->ip, 0, 45), self::sql($this->now()), self::sql($this->now() + self::TTL_SECONDS)]);
            $this->audit->log((int) $admin['id'], 'password_reset_requested', null, $req->ip);

            $link = rtrim($this->panelUrl, '/') . '/#/redefinir?t=' . $token;
            $this->dispatch($mailer, self::requestMail($admin['email'], $link, $req->ip));
        }

        return Response::json([
            'ok' => true,
            'message' => 'Se esse e-mail for de um admin, o link chega em instantes. Ele vale por 30 minutos.',
        ], 202, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/admin/auth/reset/check {token} — só para a tela avisar cedo que o link venceu. */
    public function check(Request $req): Response
    {
        if ($bad = $this->checkOrigin($req) ?? $this->limitIp($req)) {
            return $bad;
        }
        return $this->find((string) (($req->json() ?? [])['token'] ?? '')) === null
            ? self::invalidToken()
            : Response::json(['ok' => true], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/admin/auth/reset {token, password} */
    public function reset(Request $req): Response
    {
        if ($bad = $this->checkOrigin($req) ?? $this->limitIp($req)) {
            return $bad;
        }
        $body = $req->json() ?? [];
        $row = $this->find((string) ($body['token'] ?? ''));
        if ($row === null) {
            return self::invalidToken();
        }
        $password = (string) ($body['password'] ?? '');
        if (strlen($password) > 1024) {
            return Response::error(422, 'validation', 'Senha longa demais.', ['password' => 'Use até 1024 caracteres.']);
        }
        if (strcasecmp(trim($password), (string) $row['email']) === 0) {
            return Response::error(422, 'validation', 'A senha não pode ser o seu e-mail.', ['password' => 'Escolha outra senha.']);
        }
        try {
            $hash = Password::hash($password);
        } catch (InvalidArgumentException $e) {
            return Response::error(422, 'validation', $e->getMessage(), ['password' => $e->getMessage()]);
        }

        $adminId = (int) $row['admin_id'];
        $this->pdo->beginTransaction();
        try {
            // Marca como usado só se ainda não foi (duas abas ao mesmo tempo: só uma vence).
            $use = $this->pdo->prepare('UPDATE admin_password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL');
            $use->execute([self::sql($this->now()), $row['id']]);
            if ($use->rowCount() !== 1) {
                $this->pdo->rollBack();
                return self::invalidToken();
            }
            $this->pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$hash, $adminId]);
            $this->pdo->prepare('DELETE FROM admin_password_resets WHERE admin_id = ? AND id <> ?')->execute([$adminId, $row['id']]);
            $this->pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$adminId]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $this->audit->log($adminId, 'password_reset_email', null, $req->ip);

        if ($mailer = ($this->mailer)()) {
            $this->dispatch($mailer, self::changedMail((string) $row['email'], $req->ip, $this->now()));
        }
        return Response::json(['ok' => true, 'message' => 'Senha alterada. Entre com a senha nova.'], 200, ['Cache-Control' => 'no-store']);
    }

    // ------------------------------------------------------------------ internos

    /** @return array<string,mixed>|null */
    private function find(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.admin_id, a.email FROM admin_password_resets r JOIN admins a ON a.id = r.admin_id
             WHERE r.id = ? AND r.used_at IS NULL AND r.expires_at > ?'
        );
        $stmt->execute([hash('sha256', $token), self::sql($this->now())]);
        return $stmt->fetch() ?: null;
    }

    private function dispatch(Mailer $mailer, Mail $mail): void
    {
        $send = static fn () => $mailer->send($mail);
        $this->defer ? Deferred::add($send) : $send();
    }

    private function limitIp(Request $req): ?Response
    {
        return $this->limiter->hit('reset-use:ip:' . $req->ip, 20, self::WINDOW_SECONDS, $this->now()) ? null : self::tooMany();
    }

    private function checkOrigin(Request $req): ?Response
    {
        $origin = $req->header('origin');
        if ($origin !== null && !in_array($origin, $this->allowedOrigins, true)) {
            return Response::error(403, 'origin', 'Origem não permitida.');
        }
        return null;
    }

    private static function invalidToken(): Response
    {
        return Response::error(410, 'invalid_token', 'Este link venceu ou já foi usado. Peça um novo.');
    }

    private static function tooMany(): Response
    {
        return Response::error(429, 'too_many_attempts', 'Muitos pedidos. Aguarde um pouco e tente de novo.')
            ->withHeader('Retry-After', (string) self::WINDOW_SECONDS);
    }

    public static function requestMail(string $to, string $link, string $ip): Mail
    {
        $text = "Olá!\n\nRecebemos um pedido para redefinir a senha do painel Pátio de Papel.\n\n"
            . "Crie uma senha nova por este link (vale 30 minutos e funciona uma vez só):\n{$link}\n\n"
            . "Depois disso, o login continua pedindo o código do seu aplicativo autenticador.\n\n"
            . "Não foi você? Ignore este e-mail: sua senha atual continua a mesma.\n"
            . "Pedido feito do IP {$ip}.\n\n— Pátio de Papel";
        $l = htmlspecialchars($link, ENT_QUOTES);
        $html = self::layout(
            '<p style="margin:0 0 16px">Recebemos um pedido para redefinir a senha do <strong>painel Pátio de Papel</strong>.</p>'
            . '<p style="margin:24px 0;text-align:center"><a href="' . $l . '" style="display:inline-block;background:#b91c1c;color:#fff;'
            . 'text-decoration:none;font-weight:700;padding:12px 22px;border-radius:8px">Criar senha nova</a></p>'
            . '<p style="margin:0 0 16px;font-size:13px;color:#57534e">O link vale <strong>30 minutos</strong> e funciona uma vez só. '
            . 'Depois disso, o login continua pedindo o código do seu aplicativo autenticador.</p>'
            . '<p style="margin:0;font-size:13px;color:#57534e">Não foi você? Ignore este e-mail: sua senha atual continua a mesma. '
            . 'Pedido feito do IP ' . htmlspecialchars($ip, ENT_QUOTES) . '.</p>'
            . '<p style="margin:16px 0 0;font-size:12px;color:#78716c;word-break:break-all">Se o botão não abrir, copie: ' . $l . '</p>'
        );
        return new Mail($to, 'Redefinir a senha do painel', $text, $html);
    }

    public static function changedMail(string $to, string $ip, int $now): Mail
    {
        $when = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i');
        $text = "Olá!\n\nA senha do painel Pátio de Papel foi alterada em {$when} (horário de Brasília), pelo IP {$ip}.\n"
            . "Todas as sessões abertas foram encerradas.\n\n"
            . "Não foi você? Peça um novo link em \"Esqueci minha senha\" agora e confira o seu e-mail.\n\n— Pátio de Papel";
        $html = self::layout(
            '<p style="margin:0 0 16px">A senha do <strong>painel Pátio de Papel</strong> foi alterada em ' . htmlspecialchars($when, ENT_QUOTES)
            . ' (horário de Brasília), pelo IP ' . htmlspecialchars($ip, ENT_QUOTES) . '.</p>'
            . '<p style="margin:0 0 16px">Todas as sessões abertas foram encerradas.</p>'
            . '<p style="margin:0;font-size:13px;color:#57534e">Não foi você? Peça um novo link em “Esqueci minha senha” agora e confira o seu e-mail.</p>'
        );
        return new Mail($to, 'Sua senha do painel foi alterada', $text, $html);
    }

    private static function layout(string $body): string
    {
        return '<!doctype html><html lang="pt-BR"><body style="margin:0;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917">'
            . '<div style="max-width:480px;margin:0 auto;padding:24px 16px"><div style="background:#fff;border:1px solid #e7e5e4;border-radius:12px;padding:28px">'
            . '<p style="margin:0 0 4px;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#b91c1c">Pátio de Papel</p>'
            . '<h1 style="margin:0 0 20px;font-size:20px">Painel</h1>' . $body
            . '</div></div></body></html>';
    }
}
