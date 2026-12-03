<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Auth\Password;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Manutenção remota (/api/ops) usada no deploy sem SSH. */
final class OpsTest extends TestCase
{
    private const TOKEN = 'ops-token-de-teste-com-mais-de-32-caracteres';
    private static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível.');
        }
        foreach (['admin_sessions', 'audit_log', 'rate_limits', 'admins'] as $t) {
            self::$pdo->exec("DELETE FROM {$t}");
        }
    }

    private function call(string $path, array $body = [], ?string $token = self::TOKEN, string $configured = self::TOKEN): Response
    {
        $router = App::router(static fn () => self::$pdo, ['ops_token' => $configured], static function (Throwable $e): void {
            throw $e;
        });
        $h = ['content-type' => 'application/json'] + ($token !== null ? ['x-ops-token' => $token] : []);
        return App::handle($router, new Request('POST', $path, [], $h, json_encode($body), '198.51.100.77'), []);
    }

    private static function latestMigration(): string
    {
        $files = array_map('basename', array_merge(glob(dirname(__DIR__) . '/migrations/*.sql') ?: [], glob(dirname(__DIR__) . '/migrations/*.php') ?: []));
        sort($files);
        return (string) end($files);
    }

    public function testHiddenWithoutStrongToken(): void
    {
        self::assertSame(404, $this->call('/api/ops/migrate', [], 'x', '')->status);
        self::assertSame(404, $this->call('/api/ops/migrate', [], 'curto', 'curto')->status, 'token fraco = desativado');
    }

    public function testRejectsWrongToken(): void
    {
        self::assertSame(401, $this->call('/api/ops/migrate', [], null)->status);
        self::assertSame(401, $this->call('/api/ops/migrate', [], 'errado')->status);
    }

    public function testMigrateIsIdempotent(): void
    {
        $r = json_decode($this->call('/api/ops/migrate')->body, true);
        self::assertTrue($r['ok']);
        self::assertSame([], $r['applied'], 'banco já migrado: nada a aplicar');
        self::assertFalse($r['seeded'], 'oferta já existe: não duplica');
        self::assertSame(self::latestMigration(), $r['schema']);
    }

    public function testAdminLifecycle(): void
    {
        $create = $this->call('/api/ops/admin', ['action' => 'create', 'email' => 'Dona@Kit.test', 'password' => 'senha-bem-forte-123']);
        self::assertSame(200, $create->status, $create->body);
        $hash = self::$pdo->query("SELECT password_hash FROM admins WHERE email = 'dona@kit.test'")->fetchColumn();
        self::assertTrue(Password::verify('senha-bem-forte-123', (string) $hash));

        self::assertSame(422, $this->call('/api/ops/admin', ['action' => 'create', 'email' => 'dona@kit.test', 'password' => 'senha-bem-forte-123'])->status, 'não duplica');
        self::assertSame(422, $this->call('/api/ops/admin', ['action' => 'create', 'email' => 'outra@kit.test', 'password' => 'curta'])->status, 'senha mínima');

        self::$pdo->exec("UPDATE admins SET totp_secret = 'x', failed_logins = 3, locked_until = UTC_TIMESTAMP() + INTERVAL 1 HOUR");
        self::assertSame(200, $this->call('/api/ops/admin', ['action' => 'reset-2fa', 'email' => 'dona@kit.test'])->status);
        self::assertSame(200, $this->call('/api/ops/admin', ['action' => 'unlock', 'email' => 'dona@kit.test'])->status);
        $row = self::$pdo->query('SELECT totp_secret, failed_logins, locked_until FROM admins')->fetch();
        self::assertSame([null, 0, null], [$row['totp_secret'], (int) $row['failed_logins'], $row['locked_until']]);
        self::assertSame(3, (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action LIKE '%_ops'")->fetchColumn());
    }

    public function testDiagReportsEnvironment(): void
    {
        $router = App::router(static fn () => self::$pdo, ['ops_token' => self::TOKEN], static function (Throwable $e): void {
            throw $e;
        });
        $r = App::handle($router, new Request('GET', '/api/ops/diag', [], ['x-ops-token' => self::TOKEN, 'x-forwarded-for' => '203.0.113.9'], '', '10.0.0.1'), []);
        $d = json_decode($r->body, true);
        self::assertSame(200, $r->status);
        self::assertTrue($d['extensions']['sodium']);
        self::assertTrue($d['argon2id']);
        self::assertSame(self::latestMigration(), $d['database']['schema']);
        self::assertSame(['10.0.0.1', '203.0.113.9'], [$d['ip']['remote_addr'], $d['ip']['x_forwarded_for']]);
        $denied = App::handle($router, new Request('GET', '/api/ops/diag', [], ['x-ops-token' => 'errado'], '', '10.0.0.2'), []);
        self::assertSame(401, $denied->status);
    }
}
