<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Auth\Password;
use KitNatal\Auth\Totp;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Mail\ArrayMailer;
use KitNatal\Mail\Mail;
use KitNatal\Mail\Mime;
use KitNatal\Security\Crypto;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Recuperação de senha do painel por e-mail (integração com MySQL de teste). */
final class PasswordResetTest extends TestCase
{
    private const ORIGIN = 'http://admin.test';
    private const EMAIL = 'dona@kit.test';
    private const PASSWORD = 'senha-forte-de-teste';
    private const NEW_PASSWORD = 'outra-senha-bem-longa';

    private static ?PDO $pdo = null;
    private static string $key;

    private int $now = 1_900_000_000;
    private Router $router;
    private ArrayMailer $mailer;
    /** @var array<string,string> */
    private array $jar = [];

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
        self::$key = base64_encode(random_bytes(32));
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        foreach (['admin_password_resets', 'admin_sessions', 'rate_limits', 'audit_log', 'admins'] as $t) {
            self::$pdo->exec("DELETE FROM {$t}");
        }
        self::$pdo->prepare('INSERT INTO admins (email, password_hash) VALUES (?, ?)')->execute([self::EMAIL, Password::hash(self::PASSWORD)]);
        $this->mailer = new ArrayMailer();
        $this->router = $this->makeRouter(['mailer' => $this->mailer]);
        $this->jar = [];
    }

    /** @param array<string,mixed> $extra */
    private function makeRouter(array $extra): Router
    {
        return App::router(
            static fn () => self::$pdo,
            $extra + [
                'app_key' => self::$key,
                'cookie_name' => 'kn_admin',
                'allowed_origins' => [self::ORIGIN],
                'panel_url' => 'https://admin.kit.test',
                'defer' => false,
                'clock' => fn () => $this->now,
            ],
            static function (Throwable $e): void {
                throw $e;
            },
        );
    }

    private function call(string $method, string $path, mixed $json = null, string $ip = '203.0.113.7'): Response
    {
        $h = ['origin' => self::ORIGIN, 'content-type' => 'application/json'];
        $req = new Request($method, $path, [], $h, $json !== null ? json_encode($json) : '', $ip, $this->jar);
        $res = App::handle($this->router, $req, [self::ORIGIN]);
        foreach ($res->cookies as $line) {
            [$pair] = explode(';', $line, 2);
            [$k, $v] = explode('=', $pair, 2);
            if ($v === '' || str_contains($line, 'Max-Age=0')) {
                unset($this->jar[$k]);
            } else {
                $this->jar[$k] = $v;
            }
        }
        return $res;
    }

    private function requestToken(string $email = self::EMAIL): string
    {
        $r = $this->call('POST', '/api/admin/auth/forgot', ['email' => $email]);
        self::assertSame(202, $r->status, $r->body);
        $mail = end($this->mailer->sent);
        self::assertInstanceOf(Mail::class, $mail);
        self::assertSame(1, preg_match('~https://admin\.kit\.test/#/redefinir\?t=([a-f0-9]{64})~', $mail->text, $m));
        return $m[1];
    }

    public function testSendsLinkOnlyToExistingAdminWithSameAnswer(): void
    {
        $a = $this->call('POST', '/api/admin/auth/forgot', ['email' => ' DONA@kit.test ']);
        $b = $this->call('POST', '/api/admin/auth/forgot', ['email' => 'ninguem@kit.test']);
        self::assertSame(202, $a->status);
        self::assertSame($a->status, $b->status);
        self::assertSame($a->body, $b->body, 'resposta não pode revelar se o e-mail é de admin');
        self::assertCount(1, $this->mailer->sent);

        $mail = $this->mailer->sent[0];
        self::assertSame(self::EMAIL, $mail->to);
        self::assertStringContainsString('203.0.113.7', $mail->text);
        self::assertStringContainsString('#/redefinir?t=', (string) $mail->html);

        // No banco fica só o hash do token
        preg_match('~t=([a-f0-9]{64})~', $mail->text, $m);
        $stored = self::$pdo->query('SELECT id FROM admin_password_resets')->fetchColumn();
        self::assertSame(hash('sha256', $m[1]), $stored);
    }

    public function testResetChangesPasswordKillsSessionsAndKeepsTotp(): void
    {
        $secret = Totp::generateSecret();
        self::$pdo->prepare('UPDATE admins SET totp_secret = ? WHERE email = ?')->execute([(new Crypto(self::$key))->encrypt($secret), self::EMAIL]);
        // Sessão aberta antes da troca
        self::assertSame(200, $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->status);
        self::assertSame(200, $this->call('POST', '/api/admin/auth/totp', ['code' => Totp::code($secret, $this->now)])->status);
        $oldJar = $this->jar;

        $token = $this->requestToken();
        self::assertSame(200, $this->call('POST', '/api/admin/auth/reset/check', ['token' => $token])->status);
        $r = $this->call('POST', '/api/admin/auth/reset', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertSame(200, $r->status, $r->body);

        // E-mail de aviso
        self::assertSame('Sua senha do painel foi alterada', end($this->mailer->sent)->subject);
        // Sessão antiga morreu
        $this->jar = $oldJar;
        self::assertSame(401, $this->call('GET', '/api/admin/auth/me')->status);
        // Senha antiga não entra; a nova entra e AINDA pede o 2FA
        self::assertSame(401, $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->status);
        $login = $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::NEW_PASSWORD]);
        self::assertSame(200, $login->status);
        self::assertSame('totp', json_decode($login->body, true)['next']);
        // Link é de uso único
        self::assertSame(410, $this->call('POST', '/api/admin/auth/reset', ['token' => $token, 'password' => 'mais-uma-senha-longa'])->status);
        self::assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'password_reset_email'")->fetchColumn());
    }

    public function testLinkExpiresAfterThirtyMinutesAndNewRequestReplacesOld(): void
    {
        $first = $this->requestToken();
        $second = $this->requestToken();
        self::assertSame(410, $this->call('POST', '/api/admin/auth/reset/check', ['token' => $first])->status, 'pedido novo invalida o anterior');

        $this->now += 31 * 60;
        self::assertSame(410, $this->call('POST', '/api/admin/auth/reset', ['token' => $second, 'password' => self::NEW_PASSWORD])->status);
        self::assertSame(410, $this->call('POST', '/api/admin/auth/reset', ['token' => 'nada', 'password' => self::NEW_PASSWORD])->status);
        self::assertSame(410, $this->call('POST', '/api/admin/auth/reset', ['token' => str_repeat('a', 64), 'password' => self::NEW_PASSWORD])->status);
    }

    public function testWeakPasswordIsRejectedAndTokenStaysValid(): void
    {
        $token = $this->requestToken();
        self::assertSame(422, $this->call('POST', '/api/admin/auth/reset', ['token' => $token, 'password' => 'curta'])->status);
        self::assertSame(422, $this->call('POST', '/api/admin/auth/reset', ['token' => $token, 'password' => self::EMAIL])->status);
        self::assertSame(200, $this->call('POST', '/api/admin/auth/reset', ['token' => $token, 'password' => self::NEW_PASSWORD])->status);
    }

    public function testRateLimitsPerEmailAndOrigin(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::assertSame(202, $this->call('POST', '/api/admin/auth/forgot', ['email' => self::EMAIL], "198.51.100.$i")->status);
        }
        self::assertSame(429, $this->call('POST', '/api/admin/auth/forgot', ['email' => self::EMAIL], '198.51.100.9')->status);
        self::assertCount(3, $this->mailer->sent);
        $this->now += 3601;
        self::assertSame(202, $this->call('POST', '/api/admin/auth/forgot', ['email' => self::EMAIL])->status);

        $req = new Request('POST', '/api/admin/auth/forgot', [], ['origin' => 'https://evil.test', 'content-type' => 'application/json'], '{"email":"dona@kit.test"}', '203.0.113.7', []);
        self::assertSame(403, App::handle($this->router, $req, [self::ORIGIN])->status);
        self::assertSame(422, $this->call('POST', '/api/admin/auth/forgot', ['email' => 'não-é-email'])->status);
    }

    public function testWithoutMailerSays503(): void
    {
        $this->router = $this->makeRouter(['mailer' => null, 'panel_url' => '']);
        self::assertSame(503, $this->call('POST', '/api/admin/auth/forgot', ['email' => self::EMAIL])->status);
    }

    public function testMimeIsSafeAndUtf8(): void
    {
        $raw = Mime::build(new Mail("a@b.test", "Olá\r\nBcc: x@y.test", "Texto com acento: ç", '<p>oi</p>'), 'no-reply@kit.test', 'Pátio de Papel', 'kit.test', 0);
        [$head] = explode("\r\n\r\n", $raw, 2);
        self::assertStringNotContainsString("\r\nBcc:", $head, 'quebra de linha no assunto não pode criar cabeçalho');
        self::assertStringContainsString('From: =?UTF-8?B?' . base64_encode('Pátio de Papel') . '?= <no-reply@kit.test>', $head);
        self::assertStringContainsString('multipart/alternative', $head);
        self::assertStringContainsString(base64_encode('Texto com acento: ç'), $raw);
    }
}
