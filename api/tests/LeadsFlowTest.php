<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Leads\GiftLink;
use KitNatal\WhatsApp\Settings;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Popup do brinde: WhatsApp → lead com consentimento → PDF na hora → recaptação 1–2 dias depois. */
final class LeadsFlowTest extends TestCase
{
    private static ?PDO $pdo = null;
    private static string $uploadDir;
    private const KEY = 'chave-de-teste-chave-de-teste-123';
    /** 2026-12-10 15:00 em Brasília. */
    private int $now = 1_765_389_600;
    private Router $router;
    private string $ip = '198.51.100.10';

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
        self::$uploadDir = sys_get_temp_dir() . '/kn-leads-' . bin2hex(random_bytes(4));
        @mkdir(self::$uploadDir, 0777, true);
        file_put_contents(self::$uploadDir . '/' . str_repeat('d', 32) . '.pdf', "%PDF-1.4\nbrinde\n%%EOF");
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        $pdo = self::$pdo;
        foreach (['whatsapp_replies', 'recovery_messages', 'whatsapp_settings', 'leads', 'rate_limits', 'media'] as $t) {
            $pdo->exec("DELETE FROM {$t}");
        }
        $pdo->exec("INSERT INTO media (id, path, mime, size, sha256, alt, original_name) VALUES (7, '" . str_repeat('d', 32) . ".pdf', 'application/pdf', 22, '" . str_repeat('e', 64) . "', '', 'brinde.pdf')");
        (new Settings($pdo))->get();
        $pdo->exec("UPDATE whatsapp_settings SET gift_media_id = 7, site_url = 'https://patiodepapel.test', enabled = 1 WHERE id = 1");
        $this->router = App::router(
            static fn () => self::$pdo,
            ['app_key' => self::KEY, 'allowed_origins' => [], 'upload_dir' => self::$uploadDir, 'clock' => fn () => $this->now],
            static function (Throwable $e): void {
                throw $e;
            },
        );
    }

    private function call(string $method, string $path, ?array $json = null, string $contentType = 'application/json'): Response
    {
        $req = new Request($method, $path, [], ['content-type' => $contentType], $json === null ? '' : json_encode($json), $this->ip);
        return App::handle($this->router, $req, []);
    }

    /** @return array<string,mixed> */
    private static function lead(array $over = []): array
    {
        return $over + ['name' => 'Ana Souza', 'phone' => '(11) 98765-4321', 'consent' => true, 'website' => '', 'utm_source' => 'facebook', 'utm_campaign' => 'natal'];
    }

    private static function rows(string $sql): int
    {
        return (int) self::$pdo->query($sql)->fetchColumn();
    }

    // ------------------------------------------------------------------

    public function testLeadGetsStoredWithConsentAndDownloadsPdfRightAway(): void
    {
        $r = $this->call('POST', '/api/public/leads', self::lead());
        self::assertSame(201, $r->status, $r->body);
        $url = json_decode($r->body, true)['download_url'];
        self::assertMatchesRegularExpression('#^/api/public/gift/\d+\.\d{10}\.[a-f0-9]{32}$#', $url);

        $lead = self::$pdo->query('SELECT * FROM leads')->fetch();
        self::assertSame(['+5511987654321', 'popup', 'facebook', $this->ip], [$lead['phone_e164'], $lead['source'], $lead['utm_source'], $lead['ip']]);
        self::assertNotNull($lead['consent_at']);
        self::assertStringContainsString('WhatsApp', $lead['consent_text'], 'texto do consentimento vem do servidor (bloco popup)');

        $pdf = $this->call('GET', $url);
        self::assertSame(200, $pdf->status);
        self::assertSame('application/pdf', $pdf->header('Content-Type'));
        self::assertSame('attachment; filename="Presente-Patio-de-Papel.pdf"', $pdf->header('Content-Disposition'));
        self::assertStringStartsWith('%PDF', (string) file_get_contents((string) $pdf->file));
    }

    public function testDownloadLinkExpiresAndCannotBeForged(): void
    {
        $url = json_decode($this->call('POST', '/api/public/leads', self::lead())->body, true)['download_url'];
        [$id, $exp, $sig] = explode('.', basename($url));

        self::assertSame(404, $this->call('GET', '/api/public/gift/' . ($id + 1) . ".{$exp}.{$sig}")->status, 'trocar o lead invalida a assinatura');
        self::assertSame(404, $this->call('GET', "/api/public/gift/{$id}." . ($exp + 999) . ".{$sig}")->status, 'esticar o prazo também');
        self::assertSame(404, $this->call('GET', '/api/public/gift/' . (new GiftLink('outra-chave'))->make((int) $id, $this->now))->status, 'assinado com outra chave');

        $this->now += GiftLink::TTL + 1;
        self::assertSame(404, $this->call('GET', $url)->status, 'link vence em 24 h');
    }

    public function testConsentIsMandatory(): void
    {
        foreach ([false, null, 'true', 1] as $consent) {
            $r = $this->call('POST', '/api/public/leads', self::lead(['consent' => $consent]));
            self::assertSame(422, $r->status);
            self::assertSame('consent_required', json_decode($r->body, true)['error']['code']);
            self::assertArrayNotHasKey('download_url', json_decode($r->body, true));
        }
        self::assertSame(0, self::rows('SELECT COUNT(*) FROM leads'));
    }

    public function testInvalidPhoneAndName(): void
    {
        foreach (['(11) 3456-7890', '(20) 98765-4321', '1234', ''] as $phone) {
            self::assertSame(422, $this->call('POST', '/api/public/leads', self::lead(['phone' => $phone]))->status, $phone);
        }
        self::assertSame(422, $this->call('POST', '/api/public/leads', self::lead(['name' => ' ']))->status);
        self::assertSame(0, self::rows('SELECT COUNT(*) FROM leads'));
    }

    public function testHoneypotPretendsSuccessWithoutPdf(): void
    {
        $r = $this->call('POST', '/api/public/leads', self::lead(['website' => 'http://spam.example']));
        self::assertSame(201, $r->status);
        self::assertArrayNotHasKey('download_url', json_decode($r->body, true));
        self::assertSame(0, self::rows('SELECT COUNT(*) FROM leads'));
    }

    public function testRequiresJsonAndRateLimits(): void
    {
        self::assertSame(415, $this->call('POST', '/api/public/leads', self::lead(), 'application/x-www-form-urlencoded')->status);
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(201, $this->call('POST', '/api/public/leads', self::lead(['phone' => '(11) 9876' . $i . '-0000']))->status);
        }
        self::assertSame(429, $this->call('POST', '/api/public/leads', self::lead(['phone' => '(21) 98765-0000']))->status, '5 por IP em 10 min');
        $this->now += 601;
        self::assertSame(201, $this->call('POST', '/api/public/leads', self::lead(['phone' => '(21) 98765-0000']))->status);
    }

    public function testPopupHiddenWithoutGiftPdf(): void
    {
        self::assertContains('popup', array_column(json_decode($this->call('GET', '/api/public/offer')->body, true)['blocks'], 'type'));
        self::$pdo->exec('UPDATE whatsapp_settings SET gift_media_id = NULL');
        self::assertNotContains('popup', array_column(json_decode($this->call('GET', '/api/public/offer')->body, true)['blocks'], 'type'), 'sem PDF o popup não aparece');
        self::assertSame(404, $this->call('POST', '/api/public/leads', self::lead())->status);
    }

    public function testDisabledPopupRejectsLeads(): void
    {
        self::$pdo->exec("UPDATE offer_blocks SET json = JSON_SET(json, '$.enabled', 'nao') WHERE type = 'popup'");
        try {
            self::assertSame(404, $this->call('POST', '/api/public/leads', self::lead())->status);
        } finally {
            self::$pdo->exec("UPDATE offer_blocks SET json = JSON_SET(json, '$.enabled', 'sim') WHERE type = 'popup'");
        }
    }

    public function testPopupLeadEntersWhatsAppRecoveryOnlyAfterDelayAndIfNotBought(): void
    {
        $token = (new Settings(self::$pdo))->rotateToken();
        $claim = function () use ($token): array {
            $req = new Request('POST', '/api/connector/claim', [], ['content-type' => 'application/json', 'authorization' => "Bearer {$token}"], '{}', '198.51.100.99');
            return json_decode(App::handle($this->router, $req, [])->body, true);
        };
        $this->call('POST', '/api/public/leads', self::lead());
        $this->ip = '198.51.100.11';
        $this->call('POST', '/api/public/leads', self::lead(['name' => 'Bia', 'phone' => '(21) 98888-7777']));
        self::$pdo->exec("INSERT INTO orders (kiwify_order_id, status, phone) VALUES ('K9', 'compra_aprovada', '+5521988887777')");

        self::assertSame([], $claim()['jobs'], 'nunca logo depois do popup');
        $this->now += 48 * 3600 + 1;
        $jobs = $claim()['jobs'];
        self::assertCount(1, $jobs, 'quem comprou não recebe');
        self::assertSame('5511987654321', $jobs[0]['phone']);
        self::assertStringContainsString('baixou o presente', $jobs[0]['situacao'], 'a IA sabe que a pessoa veio do popup');
    }
}
