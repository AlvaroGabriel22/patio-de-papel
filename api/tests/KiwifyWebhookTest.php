<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Kiwify\KiwifyPayload;
use KitNatal\Meta\ConversionsApi;
use KitNatal\Support\HttpClient;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** S4: webhook da Kiwify (assinatura oficial, idempotência, eventos) e Purchase na Conversions API. */
final class KiwifyWebhookTest extends TestCase
{
    private const TOKEN = 'glqtesteabc'; // 11 caracteres, como a Kiwify gera
    private static ?PDO $pdo = null;
    private int $now = 1_765_389_600;
    private FakeMeta $meta;
    private Router $router;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        foreach (['webhook_events', 'orders', 'recovery_messages', 'leads', 'rate_limits'] as $t) {
            self::$pdo->exec("DELETE FROM {$t}");
        }
        $this->meta = new FakeMeta();
        $this->router = $this->router('1234567890', 'capi-token');
    }

    private function router(string $pixel, string $capi, string $token = self::TOKEN): Router
    {
        return App::router(static fn () => self::$pdo, [
            'kiwify_token' => $token, 'meta_pixel_id' => $pixel, 'meta_capi_token' => $capi,
            'public_site_url' => 'https://fluxlabio.tech', 'http' => $this->meta, 'defer' => false, 'clock' => fn () => $this->now,
        ], static function (Throwable $e): void {
            throw $e;
        });
    }

    private function post(string $body, ?string $signature = null, string $token = self::TOKEN): Response
    {
        $sig = $signature ?? hash_hmac('sha1', $body, $token);
        return App::handle($this->router, new Request('POST', '/api/webhooks/kiwify', ['signature' => $sig], ['content-type' => 'application/json'], $body, '203.0.113.50'), []);
    }

    private function send(array $payload): Response
    {
        return $this->post(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string,mixed> */
    private static function approved(array $over = []): array
    {
        return $over + [
            'order_id' => '9b1c2d3e-0000-4000-8000-000000000001',
            'order_ref' => 'AbC123x',
            'order_status' => 'paid',
            'webhook_event_type' => 'order_approved',
            'payment_method' => 'pix',
            'approved_date' => '2026-12-10 15:00',
            'Customer' => ['full_name' => 'Maria da Silva Souza', 'email' => 'Maria@Example.com', 'mobile' => '+5511999998888', 'CPF' => '52998224725'],
            'Product' => ['product_id' => 'prod-kit-natal', 'product_name' => 'Kit Natal 20 Dias'],
            'Commissions' => ['charge_amount' => 1990, 'product_base_price' => 1990, 'currency' => 'BRL'],
            'TrackingParameters' => ['utm_source' => 'facebook', 'utm_campaign' => 'natal', 'src' => null],
        ];
    }

    private static function one(string $sql): mixed
    {
        return self::$pdo->query($sql)->fetchColumn();
    }

    // ------------------------------------------------------------------ assinatura

    public function testOfficialKiwifyTestVector(): void
    {
        $this->router = $this->router('', '', 'kiwify-token-de-teste');
        $body = '{"order_id":"9b1c2d3e-0000-4000-8000-000000000001","order_status":"paid","webhook_event_type":"order_approved"}';
        $r = $this->post($body, 'bf18f352a4f981b91dfa3f6d8742a81080ab8c86');
        self::assertSame(200, $r->status, 'vetor de teste da doc oficial da Kiwify');
    }

    public function testRejectsMissingOrWrongSignature(): void
    {
        $body = json_encode(self::approved());
        self::assertSame(401, $this->post($body, '')->status);
        self::assertSame(401, $this->post($body, str_repeat('a', 40))->status);
        self::assertSame(401, $this->post($body, hash_hmac('sha1', $body, 'outro-token'))->status);
        // assinatura de um corpo, enviada com outro corpo (adulterado)
        self::assertSame(401, $this->post(str_replace('1990', '1', $body), hash_hmac('sha1', $body, self::TOKEN))->status);
        self::assertSame(0, (int) self::one('SELECT COUNT(*) FROM webhook_events'), 'nada é gravado sem assinatura válida');
    }

    public function testSignatureIsOverRawBytesNotReserializedJson(): void
    {
        $raw = "{\"order_id\": \"X1\",  \"webhook_event_type\": \"order_rejected\", \"order_status\": \"refused\"}\n";
        self::assertSame(200, $this->post($raw)->status);
        self::assertSame(401, $this->post($raw, hash_hmac('sha1', json_encode(json_decode($raw, true)), self::TOKEN))->status);
    }

    public function testNoTokenConfiguredFailsClosed(): void
    {
        $this->router = $this->router('', '', '');
        self::assertSame(503, $this->post('{}', hash_hmac('sha1', '{}', ''))->status);
    }

    // ------------------------------------------------------------------ compra aprovada

    public function testApprovedPurchaseCreatesOrderAndSendsCapiPurchase(): void
    {
        $r = $this->send(self::approved());
        self::assertSame(200, $r->status, $r->body);

        $o = self::$pdo->query('SELECT * FROM orders')->fetch();
        self::assertSame(['compra_aprovada', 1990, '+5511999998888', 'maria@example.com', 'Maria da Silva Souza', 'prod-kit-natal', 'pix', 'facebook', 'natal'],
            [$o['status'], (int) $o['amount_cents'], $o['phone'], $o['email'], $o['name'], $o['product_id'], $o['payment_method'], $o['utm_source'], $o['utm_campaign']]);
        self::assertSame('2026-12-10 18:00:00', $o['approved_at'], 'approved_date vem em Brasília; gravamos em UTC');
        self::assertNotNull($o['capi_sent_at']);

        self::assertCount(1, $this->meta->calls);
        $call = $this->meta->calls[0];
        self::assertSame('https://graph.facebook.com/v23.0/1234567890/events', $call['url']);
        self::assertSame('capi-token', $call['body']['access_token']);
        $ev = $call['body']['data'][0];
        self::assertSame(['Purchase', '9b1c2d3e-0000-4000-8000-000000000001', 'website', 'https://fluxlabio.tech'], [$ev['event_name'], $ev['event_id'], $ev['action_source'], $ev['event_source_url']]);
        self::assertSame(['currency' => 'BRL', 'value' => 19.9], array_intersect_key($ev['custom_data'], ['currency' => 1, 'value' => 1]));
        self::assertSame(hash('sha256', 'maria@example.com'), $ev['user_data']['em'][0]);
        self::assertSame(hash('sha256', '5511999998888'), $ev['user_data']['ph'][0]);
        self::assertSame(hash('sha256', 'maria'), $ev['user_data']['fn'][0]);
        self::assertSame(hash('sha256', 'souza'), $ev['user_data']['ln'][0]);
        self::assertStringNotContainsString('maria', json_encode($ev['user_data']), 'nenhum dado pessoal em texto puro');
        self::assertSame(strtotime('2026-12-10 18:00:00 UTC'), $ev['event_time'], 'hora da aprovação (15:00 em Brasília)');
    }

    public function testResendingSameWebhookDoesNotDuplicate(): void
    {
        $body = json_encode(self::approved());
        $this->post($body);
        $r = $this->post($body);
        self::assertSame(200, $r->status);
        self::assertTrue(json_decode($r->body, true)['duplicate']);
        self::assertSame(1, (int) self::one('SELECT COUNT(*) FROM orders'));
        self::assertSame(1, (int) self::one('SELECT COUNT(*) FROM webhook_events'));
        self::assertCount(1, $this->meta->calls, 'Purchase enviado uma vez só');
    }

    public function testCapiFailureIsRecordedAndRetried(): void
    {
        $this->meta->status = 400;
        $this->send(self::approved());
        $o = self::$pdo->query('SELECT capi_sent_at, capi_error FROM orders')->fetch();
        self::assertNull($o['capi_sent_at']);
        self::assertStringContainsString('HTTP 400', $o['capi_error']);

        $this->meta->status = 200;
        $r = App::kiwify(self::$pdo, ['kiwify_token' => self::TOKEN, 'meta_pixel_id' => '1234567890', 'meta_capi_token' => 'capi-token', 'http' => $this->meta, 'clock' => fn () => $this->now])->retryPurchases();
        self::assertSame(['sent' => 1, 'failed' => 0], $r);
        self::assertNotNull(self::one('SELECT capi_sent_at FROM orders'));
    }

    public function testWithoutMetaConfigTheSaleIsStillRecorded(): void
    {
        $this->router = $this->router('', '');
        self::assertSame(200, $this->send(self::approved())->status);
        self::assertSame('compra_aprovada', self::one('SELECT status FROM orders'));
        self::assertStringContainsString('não configurados', (string) self::one('SELECT capi_error FROM orders'));
        self::assertCount(0, $this->meta->calls);
    }

    // ------------------------------------------------------------------ outros eventos

    public function testPixCreatedThenApprovedNeverDowngrades(): void
    {
        $base = self::approved();
        $this->send(['webhook_event_type' => 'pix_created', 'order_status' => 'waiting_payment'] + $base);
        self::assertSame('pix_gerado', self::one('SELECT status FROM orders'));
        self::assertSame('abandono', self::one('SELECT source FROM leads'), 'Pix gerado entra na recaptação');

        $this->send($base);
        self::assertSame('compra_aprovada', self::one('SELECT status FROM orders'));

        // pix_created atrasado (fora de ordem) não rebaixa
        $this->send(['webhook_event_type' => 'pix_created', 'order_status' => 'waiting_payment', 'order_ref' => 'outro'] + $base);
        self::assertSame('compra_aprovada', self::one('SELECT status FROM orders'));

        $this->send(['webhook_event_type' => 'order_refunded', 'order_status' => 'refunded'] + $base);
        self::assertSame('compra_reembolsada', self::one('SELECT status FROM orders'));
        $this->send(['webhook_event_type' => 'chargeback', 'order_status' => 'chargedback'] + $base);
        self::assertSame('chargeback', self::one('SELECT status FROM orders'));
        self::assertSame(1, (int) self::one('SELECT COUNT(*) FROM orders'));
    }

    public function testRejectedAndBoleto(): void
    {
        $this->send(['webhook_event_type' => 'order_rejected', 'order_status' => 'refused', 'order_id' => 'R1'] + self::approved());
        $this->send(['webhook_event_type' => 'billet_created', 'order_status' => 'waiting_payment', 'order_id' => 'B1'] + self::approved());
        self::assertSame('compra_recusada', self::one("SELECT status FROM orders WHERE kiwify_order_id = 'R1'"));
        self::assertSame('boleto_gerado', self::one("SELECT status FROM orders WHERE kiwify_order_id = 'B1'"));
        self::assertCount(0, $this->meta->calls, 'Purchase só em compra aprovada');
    }

    public function testAbandonedCartBecomesLeadOnce(): void
    {
        $cart = ['id' => 'cart-77', 'name' => 'Joana Lima', 'email' => 'joana@example.com', 'phone' => '(21) 98888-7777', 'product_id' => 'prod-kit-natal', 'status' => 'abandoned'];
        self::assertSame(200, $this->send($cart)->status);
        self::assertSame('carrinho_abandonado', self::one('SELECT event FROM webhook_events'));
        $l = self::$pdo->query('SELECT * FROM leads')->fetch();
        self::assertSame(['abandono', '+5521988887777', 'joana@example.com', 'Joana Lima'], [$l['source'], $l['phone_e164'], $l['email'], $l['name']]);
        self::assertNull($l['consent_at'], 'não inventamos consentimento para quem não marcou nada');

        // mesmo carrinho reenviado: idempotente; outro carrinho da mesma pessoa em 24 h: não duplica o lead
        $this->send($cart);
        $this->send(['id' => 'cart-78'] + $cart);
        self::assertSame(1, (int) self::one('SELECT COUNT(*) FROM leads'));
    }

    public function testSubscriptionEventsAreStoredButIgnored(): void
    {
        $r = $this->send(['webhook_event_type' => 'subscription_renewed', 'order_id' => 'S1', 'order_status' => 'paid']);
        self::assertSame(200, $r->status);
        self::assertSame(0, (int) self::one('SELECT COUNT(*) FROM orders'));
        self::assertSame('ignorado:subscription_renewed', self::one('SELECT event FROM webhook_events'));
    }

    public function testBuyerIsExcludedFromWhatsAppRecovery(): void
    {
        $base = self::approved();
        $this->send(['webhook_event_type' => 'pix_created', 'order_status' => 'waiting_payment'] + $base);
        $this->send($base);
        self::assertSame('compra_aprovada', self::one("SELECT status FROM orders WHERE phone = '+5511999998888'"));
        $q = new \KitNatal\WhatsApp\RecoveryQueue(self::$pdo, fn () => $this->now + 3 * 86400);
        $s = ['enabled' => true, 'gift_media_id' => 1, 'site_url' => 'x', 'window_start_hour' => 0, 'window_end_hour' => 24,
            'daily_limit' => 10, 'delay_min_hours' => 24, 'delay_max_hours' => 48, 'max_age_days' => 10, 'fallback_template' => 'Oi {nome}'];
        self::assertSame([], $q->claim($s, 10, 'Kit')['jobs'], 'quem pagou o Pix não recebe recaptação');
    }

    // ------------------------------------------------------------------ normalização

    public function testPayloadAcceptsLowercaseSalesApiShape(): void
    {
        $p = new KiwifyPayload([
            'order_id' => 'L1', 'webhook_event_type' => 'order_approved',
            'customer' => ['name' => 'Ana', 'email' => 'ana@x.com', 'mobile' => '11987654321'],
            'product' => ['id' => 'p9', 'name' => 'Combo'],
            'payment' => ['charge_amount' => 4990],
            'tracking' => ['utm_source' => 'ig'],
        ]);
        self::assertSame(['compra_aprovada', 'Ana', 'ana@x.com', '+5511987654321', 'p9', 'Combo', 4990, 'ig'],
            [$p->event(), $p->name(), $p->email(), $p->phone(), $p->productId(), $p->productName(), $p->amountCents(), $p->utm()['utm_source']]);
    }

    public function testCapiEventHashing(): void
    {
        $capi = new ConversionsApi($this->meta, 'px', 'tk', 'https://fluxlabio.tech');
        $ev = $capi->purchaseEvent(['kiwify_order_id' => 'K1', 'email' => ' Ana@X.com ', 'phone' => '+55 11 98765-4321', 'name' => 'Ana', 'amount_cents' => 4990, 'approved_at' => '2026-12-10 18:00:00']);
        self::assertSame(hash('sha256', 'ana@x.com'), $ev['user_data']['em'][0]);
        self::assertSame(hash('sha256', '5511987654321'), $ev['user_data']['ph'][0]);
        self::assertArrayNotHasKey('ln', $ev['user_data'], 'sem sobrenome, não envia ln');
        self::assertSame(49.9, $ev['custom_data']['value']);
        self::assertSame(strtotime('2026-12-10 18:00:00 UTC'), $ev['event_time']);
    }
}

/** Meta de mentira: grava as chamadas da Conversions API. */
final class FakeMeta implements HttpClient
{
    /** @var list<array{url:string,body:array<mixed>}> */
    public array $calls = [];
    public int $status = 200;

    public function postJson(string $url, array $body, array $headers = [], int $timeoutSeconds = 4): array
    {
        $this->calls[] = ['url' => $url, 'body' => $body];
        return ['status' => $this->status, 'body' => $this->status === 200 ? '{"events_received":1}' : '{"error":{"message":"Invalid parameter"}}'];
    }
}
