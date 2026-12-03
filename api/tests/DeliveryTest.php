<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Delivery\Delivery;
use KitNatal\Delivery\Materials;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Mail\ArrayMailer;
use KitNatal\Mail\Mail;
use KitNatal\Mail\Mailer;
use KitNatal\Support\HttpClient;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Entrega dos PDFs por e-mail a partir do webhook de compra aprovada da Kiwify. */
final class DeliveryTest extends TestCase
{
    private const TOKEN = 'token-webhook-teste';
    private const SECRET = 'segredo-de-download-com-mais-de-32-caracteres';

    private static ?PDO $pdo = null;
    private static string $files;
    private int $now = 1_900_000_000;
    private Router $router;
    private ArrayMailer $mailer;
    private bool $smtpDown = false;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
        self::$files = sys_get_temp_dir() . '/kn-entregaveis-' . bin2hex(random_bytes(4));
        mkdir(self::$files);
        foreach (Materials::ALL as [, $file]) {
            file_put_contents(self::$files . '/' . $file, "%PDF-1.4 {$file}");
        }
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível (defina TEST_DB_*).');
        }
        foreach (['delivery_emails', 'orders', 'webhook_events', 'rate_limits', 'leads'] as $t) {
            self::$pdo->exec("DELETE FROM {$t}");
        }
        $this->mailer = new ArrayMailer();
        $this->smtpDown = false;
        $this->router = $this->router([]);
    }

    /** @param array<string,mixed> $extra */
    private function router(array $extra): Router
    {
        $test = $this;
        $mailer = new class ($test) implements Mailer {
            public function __construct(private readonly DeliveryTest $t)
            {
            }
            public function send(Mail $mail): void
            {
                $this->t->deliver($mail);
            }
        };
        $http = new class implements HttpClient {
            public function postJson(string $url, array $body, array $headers = [], int $timeoutSeconds = 4): array
            {
                return ['status' => 200, 'body' => '{}'];
            }
        };
        return App::router(static fn () => self::$pdo, $extra + [
            'kiwify_token' => self::TOKEN, 'mailer' => $mailer, 'http' => $http, 'defer' => false,
            'download_secret' => self::SECRET, 'deliverables_dir' => self::$files, 'public_site_url' => 'https://loja.test',
            'clock' => fn () => $this->now,
        ], static function (Throwable $e): void {
            throw $e;
        });
    }

    /** Chamado pelo mailer falso. */
    public function deliver(Mail $mail): void
    {
        if ($this->smtpDown) {
            throw new \RuntimeException('SMTP: não conectou');
        }
        $this->mailer->send($mail);
    }

    /** @param array<string,mixed> $extra */
    private function webhook(string $orderId, string $event = 'order_approved', string $product = 'Kit de Natal', string $pid = 'prod-kit', array $extra = []): Response
    {
        $body = json_encode($extra + [
            'order_id' => $orderId, 'order_status' => 'paid', 'webhook_event_type' => $event, 'approved_date' => '2026-12-10 10:00',
            'Product' => ['product_id' => $pid, 'product_name' => $product],
            'Customer' => ['full_name' => 'JOANA maria souza', 'email' => 'Joana@Exemplo.com'],
            'Commissions' => ['charge_amount' => 1799],
        ]);
        $req = new Request('POST', '/api/webhooks/kiwify', ['signature' => hash_hmac('sha1', $body, self::TOKEN)], [], $body, '203.0.113.5');
        return App::handle($this->router, $req, []);
    }

    /** @return list<string> */
    private static function links(Mail $m): array
    {
        preg_match_all('~https://loja\.test(/api/public/download/[^\s"]+)~', $m->text, $mm);
        return $mm[1];
    }

    private function get(string $path): Response
    {
        return App::handle($this->router, new Request('GET', $path, [], [], '', '198.51.100.1'), []);
    }

    public function testApprovedOrderSendsOneEmailWithSevenMaterials(): void
    {
        self::assertSame(200, $this->webhook('A1')->status);
        self::assertCount(1, $this->mailer->sent);
        $m = $this->mailer->sent[0];
        self::assertSame('joana@exemplo.com', $m->to);
        self::assertSame('Seu Kit de Natal chegou! 🎄', $m->subject);
        self::assertStringStartsWith('Olá, Joana!', $m->text);
        self::assertStringContainsString('área de membros da Kiwify', $m->text);
        self::assertStringContainsString('Imprima em preto e branco', str_replace('imprima', 'Imprima', $m->text));
        self::assertCount(7, self::links($m));
        self::assertStringNotContainsString('Oficina', $m->text);

        // Reenvio do mesmo webhook (a Kiwify reenvia) não gera outro e-mail
        $this->webhook('A1');
        $this->webhook('A1', 'order_approved', 'Kit de Natal', 'prod-kit', ['extra' => 'reenvio com corpo diferente']);
        self::assertCount(1, $this->mailer->sent);
        $row = self::$pdo->query('SELECT status, email, sent_at FROM delivery_emails')->fetch();
        self::assertSame(['enviado', 'joana@exemplo.com'], [$row['status'], $row['email']]);
        self::assertNotNull($row['sent_at']);
    }

    public function testBumpInsideOrderAddsOficina(): void
    {
        $this->webhook('B1', extra: ['order_bumps' => [['id' => 'prod-of', 'name' => 'Oficina de Natal']]]);
        self::assertCount(8, self::links($this->mailer->sent[0]));
        self::assertStringContainsString('Oficina de Natal', $this->mailer->sent[0]->text);
    }

    public function testBumpAsSeparateOrderSendsOficinaOnly(): void
    {
        $this->webhook('C1');
        $this->webhook('C2', product: 'Oficina de Natal', pid: 'prod-of');
        self::assertCount(2, $this->mailer->sent);
        self::assertSame('Sua Oficina de Natal chegou! 🎄', $this->mailer->sent[1]->subject);
        self::assertCount(1, self::links($this->mailer->sent[1]));
    }

    public function testProductIdsWhenConfigured(): void
    {
        $this->router = $this->router(['kiwify_product_kit' => 'kit-123', 'kiwify_product_oficina' => 'of-456']);
        $this->webhook('D1', product: 'Outro produto qualquer', pid: 'zzz');
        self::assertCount(0, $this->mailer->sent, 'produto que não é o kit nem a Oficina: nada a entregar');
        $this->webhook('D2', product: 'Nome mudou na Kiwify', pid: 'kit-123', extra: ['items' => [['product_id' => 'of-456', 'product_name' => 'X']]]);
        self::assertCount(8, self::links($this->mailer->sent[0]));
    }

    public function testOnlyApprovedOrdersAreDelivered(): void
    {
        $this->webhook('E1', 'pix_created');
        $this->webhook('E2', 'order_rejected');
        self::assertCount(0, $this->mailer->sent);
        $this->webhook('E1'); // pagou o Pix
        self::assertCount(1, $this->mailer->sent);
    }

    public function testSmtpFailureKeepsWebhook200AndRetriesUpToThreeTimes(): void
    {
        $this->smtpDown = true;
        self::assertSame(200, $this->webhook('F1')->status, 'falha de e-mail não derruba o webhook');
        $delivery = App::delivery(self::$pdo, ['mailer' => new class ($this) implements Mailer {
            public function __construct(private readonly DeliveryTest $t)
            {
            }
            public function send(Mail $mail): void
            {
                $this->t->deliver($mail);
            }
        }, 'download_secret' => self::SECRET, 'deliverables_dir' => self::$files, 'public_site_url' => 'https://loja.test', 'clock' => fn () => $this->now]);

        self::assertSame(['sent' => 0, 'failed' => 1], $delivery->retry());
        self::assertSame(['sent' => 0, 'failed' => 1], $delivery->retry());
        $row = self::$pdo->query('SELECT status, attempts, last_error FROM delivery_emails')->fetch();
        self::assertSame(['falhou', 3], [$row['status'], (int) $row['attempts']]);
        self::assertStringContainsString('SMTP', $row['last_error']);

        $this->smtpDown = false;
        self::assertSame(['sent' => 1, 'failed' => 0], $delivery->retry(), '4ª tentativa (3ª nova) funciona');
        self::assertCount(1, $this->mailer->sent);
        self::assertSame(['sent' => 0, 'failed' => 0], $delivery->retry(), 'enviado não reenvia');

        // Esgotou as tentativas: para de tentar
        self::$pdo->exec("UPDATE delivery_emails SET status = 'falhou', attempts = " . Delivery::MAX_ATTEMPTS);
        self::assertSame(['sent' => 0, 'failed' => 0], $delivery->retry());
    }

    public function testSignedDownloadAndRevocation(): void
    {
        $this->webhook('G1');
        $links = self::links($this->mailer->sent[0]);
        $r = $this->get($links[0]);
        self::assertSame(200, $r->status);
        self::assertSame('application/pdf', $r->headers['Content-Type']);
        self::assertStringContainsString('attachment; filename="Kit_Brincadeiras_de_Natal.pdf"', $r->headers['Content-Disposition']);
        self::assertSame('private, no-store', $r->headers['Cache-Control']);

        // Adulterado: trocar o material ou a assinatura
        self::assertSame(410, $this->get(str_replace('brincadeiras-de-natal', 'oficina-de-natal', $links[0]))->status);
        self::assertSame(410, $this->get(substr($links[0], 0, -1) . (str_ends_with($links[0], '0') ? '1' : '0'))->status);
        self::assertContains($this->get('/api/public/download/..%2F..%2Fkit-natal.env')->status, [404, 410]);

        // Vale 30 dias
        $this->now += 31 * 86400;
        self::assertSame(410, $this->get($links[1])->status);
        $this->now -= 31 * 86400;

        // Reembolso: link para de funcionar
        $this->webhook('G1', 'order_refunded');
        self::assertSame(410, $this->get($links[1])->status);
    }

    public function testRefundBeforeSendingCancelsDelivery(): void
    {
        $this->smtpDown = true;
        $this->webhook('H1');
        $this->webhook('H1', 'order_refunded');
        $this->smtpDown = false;
        $delivery = App::delivery(self::$pdo, ['mailer' => $this->mailer, 'download_secret' => self::SECRET, 'deliverables_dir' => self::$files, 'public_site_url' => 'https://loja.test']);
        $delivery->retry();
        self::assertCount(0, $this->mailer->sent);
        self::assertSame('cancelado', self::$pdo->query('SELECT status FROM delivery_emails')->fetchColumn());
    }

    public function testWithoutSecretDeliveryFailsSafely(): void
    {
        $this->router = $this->router(['download_secret' => 'curto']);
        self::assertSame(200, $this->webhook('I1')->status);
        self::assertCount(0, $this->mailer->sent);
        self::assertStringContainsString('DOWNLOAD_SIGNING_SECRET', (string) self::$pdo->query('SELECT last_error FROM delivery_emails')->fetchColumn());
    }
}
