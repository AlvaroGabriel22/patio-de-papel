<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Auth\Password;
use KitNatal\Auth\Totp;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Security\Crypto;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Integração do painel contra um MySQL real.
 * Usa TEST_DB_* e SÓ roda em banco cujo nome termina em "_test" (ele apaga todas as tabelas).
 */
final class AdminFlowTest extends TestCase
{
    private const ORIGIN = 'http://admin.test';
    private const EMAIL = 'dona@kit.test';
    private const PASSWORD = 'senha-forte-de-teste';

    private static ?PDO $pdo = null;
    private static string $key;
    private static string $uploadDir;

    private int $now = 1_900_000_000;
    private Router $router;
    /** @var array<string,string> */
    private array $jar = [];

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
        self::$key = base64_encode(random_bytes(32));
        self::$uploadDir = sys_get_temp_dir() . '/kn-uploads-' . bin2hex(random_bytes(4));
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        $pdo = self::$pdo;
        foreach (['admin_sessions', 'rate_limits', 'audit_log', 'leads'] as $t) {
            $pdo->exec("DELETE FROM {$t}");
        }
        $pdo->exec('DELETE FROM admins');
        $pdo->prepare('INSERT INTO admins (email, password_hash) VALUES (?, ?)')->execute([self::EMAIL, Password::hash(self::PASSWORD)]);

        $this->router = App::router(
            static fn () => self::$pdo,
            [
                'app_key' => self::$key,
                'cookie_name' => 'kn_admin',
                'allowed_origins' => [self::ORIGIN],
                'upload_dir' => self::$uploadDir,
                'require_uploaded_file' => false,
                'clock' => fn () => $this->now,
            ],
            static function (Throwable $e): void {
                throw $e;
            },
        );
        $this->jar = [];
    }

    // ------------------------------------------------------------------ helpers

    /** @param array<string,string> $headers */
    private function call(string $method, string $path, mixed $json = null, array $headers = [], array $query = [], array $files = [], array $post = []): Response
    {
        $h = array_change_key_case($headers) + ['origin' => self::ORIGIN];
        if ($json !== null) {
            $h['content-type'] = 'application/json';
        }
        $req = new Request($method, $path, $query, $h, $json !== null ? json_encode($json) : '', '203.0.113.7', $this->jar, $files, $post);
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

    /** @return array<string,mixed> */
    private static function body(Response $r): array
    {
        return json_decode($r->body, true) ?? [];
    }

    private function enrolledSecret(): string
    {
        $secret = Totp::generateSecret();
        self::$pdo->prepare('UPDATE admins SET totp_secret = ? WHERE email = ?')->execute([(new Crypto(self::$key))->encrypt($secret), self::EMAIL]);
        return $secret;
    }

    /** Login completo. Devolve o token CSRF. */
    private function login(string $secret): string
    {
        $this->now += 60; // novo passo do TOTP a cada login (anti-replay)
        self::assertSame(200, $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->status);
        $r = $this->call('POST', '/api/admin/auth/totp', ['code' => Totp::code($secret, $this->now)]);
        self::assertSame(200, $r->status, $r->body);
        return self::body($r)['csrf'];
    }

    // ------------------------------------------------------------------ login e 2FA

    public function testFirstLoginEnrollsTotpAndSetsSecureCookie(): void
    {
        $r = $this->call('POST', '/api/admin/auth/login', ['email' => strtoupper(self::EMAIL), 'password' => self::PASSWORD]);
        self::assertSame(200, $r->status);
        $b = self::body($r);
        self::assertSame('totp_setup', $b['next']);
        self::assertStringStartsWith('otpauth://totp/', $b['otpauth']);
        self::assertMatchesRegularExpression('/HttpOnly; Secure; SameSite=Strict/', $r->cookies[0]);
        $preMfa = $this->jar['kn_admin'];

        // Sessão antes do 2FA não acessa o painel
        self::assertSame(401, $this->call('GET', '/api/admin/offer')->status);

        self::assertSame(401, $this->call('POST', '/api/admin/auth/totp', ['code' => '000000'])->status);
        $ok = $this->call('POST', '/api/admin/auth/totp', ['code' => Totp::code($b['secret'], $this->now)]);
        self::assertSame(200, $ok->status);
        self::assertNotSame($preMfa, $this->jar['kn_admin'], 'id da sessão precisa mudar depois do 2FA');

        $me = self::body($this->call('GET', '/api/admin/auth/me'));
        self::assertSame(self::EMAIL, $me['email']);
        self::assertSame(self::body($ok)['csrf'], $me['csrf']);

        // Segredo gravado cifrado, nunca em texto puro
        $stored = self::$pdo->query("SELECT totp_secret FROM admins")->fetchColumn();
        self::assertNotSame($b['secret'], $stored);
        self::assertSame($b['secret'], (new Crypto(self::$key))->decrypt($stored));
    }

    public function testWrongPasswordIsGeneric(): void
    {
        $a = $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => 'errada']);
        $b = $this->call('POST', '/api/admin/auth/login', ['email' => 'ninguem@kit.test', 'password' => 'errada']);
        self::assertSame(401, $a->status);
        self::assertSame($a->body, $b->body);
    }

    public function testLocksAccountForFifteenMinutesAfterFiveFailures(): void
    {
        $secret = $this->enrolledSecret();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => 'errada'])->status);
        }
        $r = $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertSame(429, $r->status, 'senha certa também é recusada durante o bloqueio');
        self::assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'account_locked'")->fetchColumn());

        $this->now += 14 * 60;
        self::assertSame(429, $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->status);
        $this->now += 2 * 60;
        $this->login($secret);
    }

    public function testWrongTotpCodesAlsoLock(): void
    {
        $this->enrolledSecret();
        $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        for ($i = 0; $i < 4; $i++) {
            self::assertSame(401, $this->call('POST', '/api/admin/auth/totp', ['code' => '000000'])->status);
        }
        self::assertSame(429, $this->call('POST', '/api/admin/auth/totp', ['code' => '000000'])->status);
    }

    public function testTotpCodeCannotBeReused(): void
    {
        $secret = $this->enrolledSecret();
        $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $code = Totp::code($secret, $this->now);
        self::assertSame(200, $this->call('POST', '/api/admin/auth/totp', ['code' => $code])->status);

        $this->jar = [];
        $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertSame(401, $this->call('POST', '/api/admin/auth/totp', ['code' => $code])->status);
    }

    public function testPreMfaSessionExpiresAfterFiveMinutes(): void
    {
        $secret = $this->enrolledSecret();
        $this->call('POST', '/api/admin/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->now += 301;
        self::assertSame(401, $this->call('POST', '/api/admin/auth/totp', ['code' => Totp::code($secret, $this->now)])->status);
    }

    public function testIdleSessionExpires(): void
    {
        $this->login($this->enrolledSecret());
        self::assertSame(200, $this->call('GET', '/api/admin/offer')->status);
        $this->now += 2 * 3600 + 1;
        self::assertSame(401, $this->call('GET', '/api/admin/offer')->status);
    }

    public function testLogoutKillsSession(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $token = $this->jar['kn_admin'];
        self::assertSame(204, $this->call('POST', '/api/admin/auth/logout', [], ['x-csrf-token' => $csrf])->status);
        $this->jar['kn_admin'] = $token; // mesmo reaproveitando o cookie antigo
        self::assertSame(401, $this->call('GET', '/api/admin/offer')->status);
    }

    // ------------------------------------------------------------------ CSRF, Origin, CORS

    public function testWritesRequireCsrfAndAllowedOrigin(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $offer = self::body($this->call('GET', '/api/admin/offer'));

        self::assertSame(403, $this->call('PUT', '/api/admin/offer', $offer)->status);
        self::assertSame(403, $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => str_repeat('0', 64)])->status);
        self::assertSame(403, $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => $csrf, 'origin' => 'https://evil.example'])->status);
        self::assertSame(200, $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => $csrf])->status);
    }

    public function testCorsOnlyForAdminOrigin(): void
    {
        $ok = $this->call('OPTIONS', '/api/admin/offer');
        self::assertSame(204, $ok->status);
        self::assertSame(self::ORIGIN, $ok->header('Access-Control-Allow-Origin'));
        self::assertSame('true', $ok->header('Access-Control-Allow-Credentials'));
        self::assertSame(403, $this->call('OPTIONS', '/api/admin/offer', null, ['origin' => 'https://evil.example'])->status);
        self::assertSame('noindex, nofollow', $ok->header('X-Robots-Tag'));
    }

    // ------------------------------------------------------------------ Oferta (aceite: preço aparece no site)

    public function testPriceChangeShowsOnPublicOfferAndIsAudited(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $offer = self::body($this->call('GET', '/api/admin/offer'));
        $offer['price_cents'] = 2490;
        $offer['countdown_until'] = '2026-12-24T23:59:00-03:00';

        $r = $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => $csrf]);
        self::assertSame(200, $r->status, $r->body);
        self::assertSame('2026-12-25T02:59:00Z', self::body($r)['countdown_until']);

        $public = $this->call('GET', '/api/public/offer');
        self::assertSame(2490, self::body($public)['price_cents']);
        self::assertSame('public, max-age=60', $public->header('Cache-Control'));

        $log = self::$pdo->query("SELECT diff_json FROM audit_log WHERE action = 'offer_update'")->fetchColumn();
        $diff = json_decode((string) $log, true);
        self::assertEquals(['from' => 1990, 'to' => 2490], $diff['price_cents']);
        self::assertArrayNotHasKey('title', $diff, 'só os campos que mudaram');
    }

    public function testOfferValidation(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $r = $this->call('PUT', '/api/admin/offer', [
            'title' => '', 'price_cents' => 50, 'compare_cents' => 40, 'discount_enabled' => true,
            'checkout_url' => 'javascript:alert(1)', 'countdown_until' => 'amanhã', 'active' => true,
        ], ['x-csrf-token' => $csrf]);
        self::assertSame(422, $r->status);
        self::assertEqualsCanonicalizing(['title', 'price_cents', 'compare_cents', 'checkout_url', 'countdown_until'], array_keys(self::body($r)['error']['fields']));
    }

    public function testDeactivatedOfferDisappearsFromPublicApi(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $offer = self::body($this->call('GET', '/api/admin/offer'));
        $offer['active'] = false;
        $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => $csrf]);
        self::assertSame(404, $this->call('GET', '/api/public/offer')->status);
        $offer['active'] = true;
        $this->call('PUT', '/api/admin/offer', $offer, ['x-csrf-token' => $csrf]);
        self::assertSame(200, $this->call('GET', '/api/public/offer')->status);
    }

    // ------------------------------------------------------------------ Conteúdo

    public function testBlockAndDayEditing(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $all = self::body($this->call('GET', '/api/admin/blocks'));
        self::assertArrayHasKey('hero', $all['schema']);
        $faq = array_values(array_filter($all['blocks'], fn ($b) => $b['type'] === 'faq'))[0];

        $faq['data']['items'][] = ['q' => 'Nova pergunta?', 'a' => 'Resposta.'];
        $r = $this->call('PUT', "/api/admin/blocks/{$faq['id']}", ['data' => $faq['data']], ['x-csrf-token' => $csrf]);
        self::assertSame(200, $r->status, $r->body);
        $publicFaq = array_values(array_filter(self::body($this->call('GET', '/api/public/offer'))['blocks'], fn ($b) => $b['type'] === 'faq'))[0];
        self::assertSame('Nova pergunta?', end($publicFaq['data']['items'])['q']);

        $faq['data']['items'][] = ['q' => '', 'a' => ''];
        $bad = $this->call('PUT', "/api/admin/blocks/{$faq['id']}", ['data' => $faq['data']], ['x-csrf-token' => $csrf]);
        self::assertSame(422, $bad->status);

        $day = $this->call('PUT', '/api/admin/days/3', ['title' => 'Labirinto novo', 'skill' => 'Raciocínio', 'learns' => 'x', 'image' => null], ['x-csrf-token' => $csrf]);
        self::assertSame(200, $day->status);
        self::assertSame('Labirinto novo', self::body($this->call('GET', '/api/public/offer'))['days'][2]['title']);
        self::assertSame(404, $this->call('PUT', '/api/admin/days/21', ['title' => 'x', 'skill' => 'y'], ['x-csrf-token' => $csrf])->status);
    }

    // ------------------------------------------------------------------ Mídia (aceite: .php e .svg recusados)

    /** @return array<string,mixed> */
    private function upload(string $csrf, string $bytes, string $name): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, $bytes);
        return $this->call('POST', '/api/admin/media', null, ['x-csrf-token' => $csrf], [], [
            'file' => ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes), 'type' => 'image/png'],
        ], ['alt' => 'Capa']);
    }

    public function testUploadRejectsPhpAndSvgAndServesImages(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        self::assertSame(422, $this->upload($csrf, '<?php phpinfo();', 'x.php')->status);
        self::assertSame(422, $this->upload($csrf, '<svg xmlns="http://www.w3.org/2000/svg"/>', 'x.svg')->status);
        self::assertSame(422, $this->upload($csrf, base64_decode(UploadValidatorTest::PNG_1X1), 'x.php')->status);

        $ok = $this->upload($csrf, base64_decode(UploadValidatorTest::PNG_1X1), 'capa.png');
        self::assertSame(201, $ok->status, $ok->body);
        $m = self::body($ok);
        self::assertMatchesRegularExpression('#^/api/public/media/[a-f0-9]{32}\.png$#', $m['url']);
        self::assertFileExists(self::$uploadDir . '/' . basename($m['url']));

        $served = $this->call('GET', $m['url']);
        self::assertSame(200, $served->status);
        self::assertSame('image/png', $served->header('Content-Type'));
        self::assertSame('nosniff', $served->header('X-Content-Type-Options'));

        // A mesma imagem de novo não duplica
        self::assertSame($m['id'], self::body($this->upload($csrf, base64_decode(UploadValidatorTest::PNG_1X1), 'outra.png'))['id']);

        // Em uso no dia 1 → não pode apagar
        $this->call('PUT', '/api/admin/days/1', ['title' => 'Estrela', 'skill' => 'Cores', 'learns' => '', 'image' => $m['url']], ['x-csrf-token' => $csrf]);
        self::assertSame(409, $this->call('DELETE', "/api/admin/media/{$m['id']}", null, ['x-csrf-token' => $csrf])->status);
        $this->call('PUT', '/api/admin/days/1', ['title' => 'Estrela', 'skill' => 'Cores', 'learns' => '', 'image' => null], ['x-csrf-token' => $csrf]);
        self::assertSame(204, $this->call('DELETE', "/api/admin/media/{$m['id']}", null, ['x-csrf-token' => $csrf])->status);
        self::assertFileDoesNotExist(self::$uploadDir . '/' . basename($m['url']));
        self::assertSame(404, $this->call('GET', $m['url'])->status);
    }

    // ------------------------------------------------------------------ Leads, CSV, auditoria

    public function testLeadsFilterAndCsvExport(): void
    {
        $csrf = $this->login($this->enrolledSecret());
        $ins = self::$pdo->prepare('INSERT INTO leads (name, phone_e164, source, consent_at, created_at) VALUES (?, ?, ?, ?, ?)');
        $ins->execute(['=cmd()', '+5511987654321', 'checkout', '2026-11-28 12:00:00', '2026-11-28 12:00:00']);
        $ins->execute(['Bia', '+5521987654321', 'abandono', null, '2026-11-30 12:00:00']);

        $list = self::body($this->call('GET', '/api/admin/leads'));
        self::assertSame(2, $list['total']);
        self::assertArrayHasKey('whatsapp_status', $list['items'][0], 'coluna da recaptação na lista');
        self::assertNull($list['items'][0]['whatsapp_status']);
        self::assertSame(1, self::body($this->call('GET', '/api/admin/leads', null, [], ['source' => 'checkout']))['total']);
        self::assertSame(1, self::body($this->call('GET', '/api/admin/leads', null, [], ['q' => 'Bia']))['total']);
        self::assertSame(1, self::body($this->call('GET', '/api/admin/leads', null, [], ['from' => '2026-11-29', 'to' => '2026-11-30']))['total']);
        self::assertSame(0, self::body($this->call('GET', '/api/admin/leads', null, [], ['q' => "%' OR 1=1 -- "]))['total']);

        $csv = $this->call('GET', '/api/admin/leads', null, [], ['format' => 'csv']);
        self::assertSame(200, $csv->status);
        self::assertStringContainsString('attachment; filename="leads-', (string) $csv->header('Content-Disposition'));
        self::assertStringContainsString("\"'=cmd()\"", $csv->body);
        self::assertStringContainsString("\"'+5511987654321\"", $csv->body);
        self::assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'export_leads'")->fetchColumn());

        $audit = self::body($this->call('GET', '/api/admin/audit'));
        self::assertSame('export_leads', $audit['items'][0]['action']);
        self::assertSame(self::EMAIL, $audit['items'][0]['admin']);
    }

    public function testAllAdminRoutesRequireLogin(): void
    {
        foreach (['/api/admin/offer', '/api/admin/blocks', '/api/admin/days', '/api/admin/media', '/api/admin/leads', '/api/admin/orders', '/api/admin/audit', '/api/admin/media/1/file'] as $path) {
            self::assertSame(401, $this->call('GET', $path)->status, $path);
        }
    }
}
