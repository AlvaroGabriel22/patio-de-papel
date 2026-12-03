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
use KitNatal\WhatsApp\RecoveryQueue;
use KitNatal\WhatsApp\Settings;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Recaptação: painel configura → conector reserva, envia e informa → respostas/SAIR. */
final class WhatsAppFlowTest extends TestCase
{
    private const ORIGIN = 'http://admin.test';
    private static ?PDO $pdo = null;
    private static string $key;
    private static string $uploadDir;

    /** 2026-12-10 15:00 em Brasília (dentro da janela 9h–20h). */
    private int $now = 1_765_389_600;
    private Router $router;
    private string $token = '';
    /** @var array<string,string> */
    private array $jar = [];
    private string $csrf = '';

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
        self::$key = base64_encode(random_bytes(32));
        self::$uploadDir = sys_get_temp_dir() . '/kn-wa-' . bin2hex(random_bytes(4));
        @mkdir(self::$uploadDir, 0777, true);
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        $pdo = self::$pdo;
        foreach (['whatsapp_replies', 'recovery_messages', 'whatsapp_connector', 'whatsapp_settings', 'orders', 'leads', 'media', 'admin_sessions', 'rate_limits', 'audit_log', 'admins'] as $t) {
            $pdo->exec("DELETE FROM {$t}");
        }
        $this->router = App::router(
            static fn () => self::$pdo,
            ['app_key' => self::$key, 'cookie_name' => 'kn_admin', 'allowed_origins' => [self::ORIGIN], 'upload_dir' => self::$uploadDir, 'clock' => fn () => $this->now],
            static function (Throwable $e): void {
                throw $e;
            },
        );
        $this->jar = [];
        $this->loginAdmin();
        // Configuração válida e ligada, com PDF de brinde
        file_put_contents(self::$uploadDir . '/' . str_repeat('b', 32) . '.pdf', "%PDF-1.4\nbrinde\n%%EOF");
        $pdo->exec("INSERT INTO media (id, path, mime, size, sha256, alt, original_name) VALUES (1, '" . str_repeat('b', 32) . ".pdf', 'application/pdf', 22, '" . str_repeat('c', 64) . "', '', 'brinde.pdf')");
        $r = $this->admin('PUT', '/api/admin/whatsapp/settings', $this->settings());
        self::assertSame(200, $r->status, $r->body);
        $this->token = json_decode($this->admin('POST', '/api/admin/whatsapp/token', [])->body, true)['token'];
    }

    /** @return array<string,mixed> */
    private function settings(array $over = []): array
    {
        return $over + ['enabled' => true, 'gift_media_id' => 1, 'site_url' => 'https://patiodepapel.test'] + Settings::DEFAULTS;
    }

    // ------------------------------------------------------------------ helpers

    private function loginAdmin(): void
    {
        $secret = Totp::generateSecret();
        self::$pdo->prepare('INSERT INTO admins (email, password_hash, totp_secret) VALUES (?, ?, ?)')
            ->execute(['dona@kit.test', Password::hash('senha-forte-de-teste'), (new Crypto(self::$key))->encrypt($secret)]);
        $this->admin('POST', '/api/admin/auth/login', ['email' => 'dona@kit.test', 'password' => 'senha-forte-de-teste']);
        $this->csrf = json_decode($this->admin('POST', '/api/admin/auth/totp', ['code' => Totp::code($secret, $this->now)])->body, true)['csrf'];
    }

    private function admin(string $method, string $path, mixed $json = null): Response
    {
        $h = ['origin' => self::ORIGIN, 'content-type' => 'application/json', 'x-csrf-token' => $this->csrf];
        $res = App::handle($this->router, new Request($method, $path, [], $h, $json === null ? '' : json_encode($json), '203.0.113.9', $this->jar), [self::ORIGIN]);
        foreach ($res->cookies as $line) {
            [$pair] = explode(';', $line, 2);
            [$k, $v] = explode('=', $pair, 2);
            $this->jar[$k] = $v;
        }
        return $res;
    }

    private function conn(string $method, string $path, mixed $json = null, ?string $token = null): Response
    {
        $h = ['content-type' => 'application/json', 'authorization' => 'Bearer ' . ($token ?? $this->token)];
        return App::handle($this->router, new Request($method, $path, [], $h, $json === null ? '' : json_encode($json), '198.51.100.20'), []);
    }

    /** @return array<string,mixed> */
    private static function body(Response $r): array
    {
        return json_decode($r->body, true) ?? [];
    }

    private function lead(string $phone, int $hoursAgo, array $over = []): int
    {
        $o = $over + ['name' => 'Ana Souza', 'email' => null, 'source' => 'abandono', 'unsubscribed_at' => null];
        self::$pdo->prepare('INSERT INTO leads (name, phone_e164, email, source, unsubscribed_at, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$o['name'], $phone, $o['email'], $o['source'], $o['unsubscribed_at'], gmdate('Y-m-d H:i:s', $this->now - $hoursAgo * 3600)]);
        return (int) self::$pdo->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    private function claim(int $limit = 10): array
    {
        $r = $this->conn('POST', '/api/connector/claim', ['limit' => $limit]);
        self::assertSame(200, $r->status, $r->body);
        return self::body($r)['jobs'];
    }

    // ------------------------------------------------------------------ autenticação

    public function testConnectorNeedsValidToken(): void
    {
        self::assertSame(401, $this->conn('POST', '/api/connector/claim', [], 'wa_' . str_repeat('0', 48))->status);
        self::assertSame(401, $this->conn('POST', '/api/connector/claim', [], '')->status);
        $old = $this->token;
        $this->admin('POST', '/api/admin/whatsapp/token', []);
        self::assertSame(401, $this->conn('POST', '/api/connector/claim', [], $old)->status, 'token antigo para de valer');
        self::assertSame(0, (int) self::$pdo->query("SELECT COUNT(*) FROM whatsapp_settings WHERE connector_token_hash LIKE 'wa_%'")->fetchColumn(), 'só o hash fica no banco');
    }

    // ------------------------------------------------------------------ QR code e vínculo

    public function testQrCodeFlowsToAdminAndExpires(): void
    {
        $this->conn('POST', '/api/connector/status', ['state' => 'qr', 'qr' => '2@abc,def,ghi', 'ai_provider' => 'ollama', 'ai_model' => 'qwen3-vl:2b']);
        $c = self::body($this->admin('GET', '/api/admin/whatsapp'))['connector'];
        self::assertSame('qr', $c['state']);
        self::assertSame('2@abc,def,ghi', $c['qr']);
        self::assertSame('ollama', $c['ai_provider']);

        $this->now += 61;
        self::assertNull(self::body($this->admin('GET', '/api/admin/whatsapp'))['connector']['qr'], 'QR velho não é mostrado');

        $this->conn('POST', '/api/connector/status', ['state' => 'connected', 'phone' => '5511999990000']);
        $c = self::body($this->admin('GET', '/api/admin/whatsapp'))['connector'];
        self::assertSame(['connected', null, '5511999990000'], [$c['state'], $c['qr'], $c['phone']]);

        $this->now += 91;
        self::assertSame('offline', self::body($this->admin('GET', '/api/admin/whatsapp'))['connector']['state'], 'sem heartbeat = desligado');
    }

    public function testAdminCanRequestUnlink(): void
    {
        $this->conn('POST', '/api/connector/status', ['state' => 'connected', 'phone' => '5511999990000']);
        self::assertFalse(self::body($this->conn('POST', '/api/connector/status', ['state' => 'connected']))['logout']);
        $this->admin('POST', '/api/admin/whatsapp/logout', []);
        self::assertTrue(self::body($this->conn('POST', '/api/connector/status', ['state' => 'connected']))['logout']);
        $this->conn('POST', '/api/connector/status', ['state' => 'logged_out']);
        $c = self::body($this->admin('GET', '/api/admin/whatsapp'))['connector'];
        self::assertSame(['logged_out', null, false], [$c['state'], $c['phone'], $c['logout_requested']]);
        self::assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'whatsapp_logout'")->fetchColumn());
    }

    // ------------------------------------------------------------------ configuração

    public function testSettingsValidation(): void
    {
        $r = $this->admin('PUT', '/api/admin/whatsapp/settings', $this->settings([
            'delay_min_hours' => 1, 'window_start_hour' => 20, 'window_end_hour' => 9, 'fallback_template' => 'Veja https://x.com agora mesmo, corre!',
        ]));
        self::assertSame(422, $r->status);
        $f = self::body($r)['error']['fields'];
        self::assertStringContainsString('nunca logo depois', $f['delay_min_hours']);
        self::assertArrayHasKey('window_end_hour', $f);
        self::assertArrayHasKey('fallback_template', $f);

        $r = $this->admin('PUT', '/api/admin/whatsapp/settings', $this->settings(['gift_media_id' => null]));
        self::assertArrayHasKey('gift_media_id', self::body($r)['error']['fields'], 'ligar exige o PDF de brinde');
    }

    public function testPreviewHasLinkWithUtmAndOptout(): void
    {
        $p = self::body($this->admin('GET', '/api/admin/whatsapp'))['preview'];
        self::assertStringStartsWith('Oi, Maria!', $p);
        self::assertStringContainsString('https://patiodepapel.test?utm_source=whatsapp&utm_medium=recuperacao&utm_campaign=natal', $p);
        self::assertStringEndsWith(Settings::OPTOUT_LINE, $p);
    }

    // ------------------------------------------------------------------ quem recebe e quando

    public function testNeverBeforeMinimumDelay(): void
    {
        $this->lead('+5511911110000', 1);       // abandonou há 1 h
        $this->lead('+5511922220000', 11);      // 11 h
        self::assertSame([], $this->claim(), 'nada sai antes do prazo mínimo');
        $this->now += 48 * 3600 + 1;            // passou do prazo máximo (48 h) para os dois
        self::assertCount(2, $this->claim());
    }

    public function testDelayIsSpreadBetweenMinAndMax(): void
    {
        $id = $this->lead('+5511933330000', 0);
        $created = $this->now;
        $due = RecoveryQueue::dueAt($id, $created, 24, 48);
        self::assertGreaterThanOrEqual($created + 24 * 3600, $due);
        self::assertLessThanOrEqual($created + 48 * 3600, $due);
        $this->now = $due - 1;
        self::assertSame([], $this->claim());
        $this->now = $due;
        // pode cair fora da janela de horário; ajusta para o mesmo dia às 15h se preciso
        $hour = (int) gmdate('G', $this->now - 3 * 3600);
        if ($hour < 9 || $hour >= 20) {
            $this->now += ((15 - $hour + 24) % 24) * 3600;
        }
        self::assertCount(1, $this->claim());
    }

    public function testJobContentAndExclusions(): void
    {
        $this->lead('+5511944440000', 72, ['name' => 'joana maria silva']);
        $this->lead('+5511955550000', 72, ['source' => 'checkout']);                     // não é abandono
        $this->lead('+5511966660000', 72, ['email' => 'comprou@x.com']);
        self::$pdo->exec("INSERT INTO orders (kiwify_order_id, status, email) VALUES ('K1', 'compra_aprovada', 'comprou@x.com')");
        $this->lead('+5511977770000', 72, ['unsubscribed_at' => gmdate('Y-m-d H:i:s')]);    // saiu da lista
        $this->lead('+5511988880000', 24 * 11);                                           // velho demais (> 10 dias)
        $this->lead('+5511999990000', 80);                                                // mesmo telefone duas vezes:
        $this->lead('+5511999990000', 72, ['name' => 'Bia']);                             //   só o lead mais recente

        $jobs = $this->claim();
        $byPhone = array_column($jobs, null, 'phone');
        self::assertEqualsCanonicalizing(['5511944440000', '5511999990000'], array_keys($byPhone));
        self::assertSame('Joana', $byPhone['5511944440000']['first_name']);
        self::assertStringStartsWith('Oi, Joana!', $byPhone['5511944440000']['fallback_text']);
        self::assertSame('Bia', $byPhone['5511999990000']['first_name']);

        $cfg = self::body($this->conn('GET', '/api/connector/config'));
        self::assertSame('Kit de Natal', $cfg['facts']['produto']);
        self::assertSame(2, (int) self::$pdo->query('SELECT COUNT(*) FROM recovery_messages')->fetchColumn(), 'config não reserva nada (continuam as 2 reservas)');
        $full = self::body($this->conn('POST', '/api/connector/claim', []));
        self::assertSame('nada_pendente', $full['reason']);
        self::assertStringContainsString('Pátio de Papel', $full['persona_prompt']);
        self::assertStringContainsString('{mensagem}', $full['envelope']);
        self::assertSame('/api/connector/gift', $full['gift']['url']);
        self::assertSame([25, 75], $full['interval_seconds']);
    }

    public function testWindowDailyLimitAndDisabled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->lead('+55119000000' . $i . '0', 72);
        }
        $this->admin('PUT', '/api/admin/whatsapp/settings', $this->settings(['daily_limit' => 3]));
        self::assertCount(3, $this->claim());
        self::assertSame('limite_diario', self::body($this->conn('POST', '/api/connector/claim', []))['reason']);

        $this->now += 18 * 3600; // 9h do dia seguinte
        self::assertCount(2, $this->claim(), 'limite zera no dia seguinte');

        $this->now -= 6 * 3600;  // 3h da manhã
        $r = self::body($this->conn('POST', '/api/connector/claim', []));
        self::assertSame('fora_do_horario', $r['reason']);
        self::assertNotNull($r['next_window_at']);

        $this->now += 6 * 3600;
        // (a sessão do admin já expirou com o relógio avançado; desliga direto no banco)
        self::$pdo->exec('UPDATE whatsapp_settings SET enabled = 0');
        self::assertSame('desativado', self::body($this->conn('POST', '/api/connector/claim', []))['reason']);
    }

    // ------------------------------------------------------------------ resultado do envio

    public function testOneRecoveryPerPhoneEver(): void
    {
        $this->lead('+5511912340000', 72);
        [$job] = $this->claim();
        self::assertSame(200, $this->conn('POST', "/api/connector/jobs/{$job['id']}/result", ['status' => 'sent', 'text' => 'Oi, Ana! ...', 'ai_used' => true, 'wa_message_id' => 'ABC'])->status);
        self::assertSame(409, $this->conn('POST', "/api/connector/jobs/{$job['id']}/result", ['status' => 'sent'])->status, 'não informa duas vezes');

        $this->lead('+5511912340000', 0);   // abandonou de novo
        $this->now += 72 * 3600;
        self::assertSame([], $this->claim(), 'o mesmo telefone nunca recebe duas recaptações');

        $msg = self::$pdo->query('SELECT * FROM recovery_messages')->fetch();
        self::assertSame(['sent', 'Oi, Ana! ...', 1], [$msg['status'], $msg['text'], (int) $msg['ai_used']]);
    }

    public function testFailedIsRetriedUpToThreeTimesButUnknownIsNot(): void
    {
        $this->lead('+5511923450000', 72);
        for ($i = 1; $i <= 3; $i++) {
            $jobs = $this->claim();
            self::assertCount(1, $jobs, "tentativa {$i}");
            $this->conn('POST', "/api/connector/jobs/{$jobs[0]['id']}/result", ['status' => 'failed', 'error' => 'WhatsApp desconectado']);
        }
        self::assertSame([], $this->claim(), 'desiste depois de 3 falhas');

        $this->lead('+5511934560000', 72);
        self::assertCount(1, $this->claim());
        $this->now += RecoveryQueue::CLAIM_SECONDS + 1; // conector sumiu sem informar
        self::assertSame([], $this->claim(), 'reserva vencida não é repetida: pode ter sido enviada');
        self::assertSame('unknown', self::$pdo->query("SELECT status FROM recovery_messages WHERE phone = '+5511934560000'")->fetchColumn());
    }

    public function testNotOnWhatsappIsSkippedForever(): void
    {
        $this->lead('+5511945670000', 72);
        [$job] = $this->claim();
        $this->conn('POST', "/api/connector/jobs/{$job['id']}/result", ['status' => 'skipped', 'error' => 'Número sem WhatsApp']);
        $this->now += 86400;
        self::assertSame([], $this->claim());
    }

    // ------------------------------------------------------------------ respostas e SAIR

    public function testRepliesOnlyFromContactedLeadsAndOptout(): void
    {
        $this->lead('+5511956780000', 72);
        [$job] = $this->claim();
        $this->conn('POST', "/api/connector/jobs/{$job['id']}/result", ['status' => 'sent', 'text' => 'oi']);
        self::assertSame(['5511956780000'], self::body($this->conn('GET', '/api/connector/contacts'))['phones']);

        $stranger = self::body($this->conn('POST', '/api/connector/replies', ['phone' => '5521999998888', 'text' => 'oi amigo']));
        self::assertFalse($stranger['stored'], 'conversa de quem não é lead nunca é guardada');

        $r = self::body($this->conn('POST', '/api/connector/replies', ['phone' => '5511956780000', 'text' => 'Que lindo, obrigada!', 'wa_message_id' => 'M1']));
        self::assertSame([true, false], [$r['stored'], $r['optout']]);
        self::assertFalse(self::body($this->conn('POST', '/api/connector/replies', ['phone' => '5511956780000', 'text' => 'Que lindo, obrigada!', 'wa_message_id' => 'M1']))['stored'], 'sem duplicar');

        $r = self::body($this->conn('POST', '/api/connector/replies', ['phone' => '5511956780000', 'text' => ' Sair ', 'wa_message_id' => 'M2']));
        self::assertTrue($r['optout']);
        self::assertStringContainsString('não vai receber mais', $r['confirm_text']);
        self::assertNotNull(self::$pdo->query("SELECT unsubscribed_at FROM leads WHERE phone_e164 = '+5511956780000'")->fetchColumn());

        $replies = self::body($this->admin('GET', '/api/admin/whatsapp/replies'))['items'];
        self::assertCount(2, $replies);
        self::assertTrue($replies[0]['is_optout']);
    }

    public function testOptoutWords(): void
    {
        foreach (['SAIR', 'sair da lista', 'Parar', 'stop', 'Não quero mais receber', 'cancelar.'] as $t) {
            self::assertTrue(RecoveryQueue::isOptout($t), $t);
        }
        foreach (['não sei sair de casa com criança kkk', 'quero comprar', 'oi', 'pare de brincadeira, vou comprar'] as $t) {
            self::assertFalse(RecoveryQueue::isOptout($t), $t);
        }
    }

    public function testGiftDownloadAndStats(): void
    {
        $g = $this->conn('GET', '/api/connector/gift');
        self::assertSame(200, $g->status);
        self::assertSame('application/pdf', $g->header('Content-Type'));
        self::assertStringStartsWith('%PDF', (string) file_get_contents((string) $g->file));

        $this->lead('+5511967890000', 2);
        $this->lead('+5511978900000', 72);
        $stats = self::body($this->admin('GET', '/api/admin/whatsapp'))['stats'];
        self::assertSame([1, 1], [$stats['aguardando_prazo'], $stats['prontos']]);
    }
}
