<?php
declare(strict_types=1);

namespace KitNatal;

use KitNatal\Admin\ContentAdminController;
use KitNatal\Admin\OfferAdminController;
use KitNatal\Admin\ReportsController;
use KitNatal\Auth\AdminAuth;
use KitNatal\Auth\AdminContext;
use KitNatal\Auth\PasswordReset;
use KitNatal\Delivery\Delivery;
use KitNatal\Delivery\DownloadLink;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Kiwify\WebhookController;
use KitNatal\Leads\GiftLink;
use KitNatal\Leads\LeadsController;
use KitNatal\Mail\Mailer;
use KitNatal\Mail\SmtpMailer;
use KitNatal\Media\MediaController;
use KitNatal\Meta\ConversionsApi;
use KitNatal\Offer\OfferController;
use KitNatal\Offer\OfferRepository;
use KitNatal\Offer\PdoOfferRepository;
use KitNatal\Ops\OpsController;
use KitNatal\Security\AuditLog;
use KitNatal\Security\Crypto;
use KitNatal\Security\RateLimiter;
use KitNatal\Support\CurlHttpClient;
use KitNatal\Support\HttpClient;
use KitNatal\WhatsApp\ConnectorController;
use KitNatal\WhatsApp\RecoveryQueue;
use KitNatal\WhatsApp\Settings as WhatsAppSettings;
use KitNatal\WhatsApp\WhatsAppAdminController;
use PDO;
use Throwable;

/**
 * Monta as rotas. Tudo é criado sob demanda: a rota pública da oferta não abre sessão nem lê a APP_KEY.
 *
 * Config:
 *  - app_key (string, base64 32 bytes)  - cookie_name  - allowed_origins (list<string>)
 *  - upload_dir  - require_uploaded_file (bool, false só em teste)  - clock (Closure():int, só em teste)
 *  - kiwify_token  - meta_pixel_id, meta_capi_token, meta_test_code, meta_graph_version  - public_site_url
 *  - mailer (Mailer; fake em teste — sem ele, lê SMTP_* do .env)  - panel_url (base do link de recuperação de senha)
 *  - download_secret, deliverables_dir, kiwify_product_kit, kiwify_product_oficina (entrega por e-mail)
 *  - ops_token (manutenção remota)  - http (HttpClient; fake em teste)  - defer (bool: Purchase da Meta depois da resposta; false em teste)
 */
final class App
{
    /**
     * @param callable():PDO $pdo
     * @param array<string,mixed> $config
     * @param (callable():OfferRepository)|null $offerRepo
     */
    public static function router(callable $pdo, array $config = [], ?callable $onError = null, ?callable $offerRepo = null): Router
    {
        $offerRepo ??= static fn () => new PdoOfferRepository($pdo());
        $router = new Router($onError);

        $audit = static function () use ($pdo): AuditLog {
            static $a = null;
            return $a ??= new AuditLog($pdo());
        };
        $auth = static function () use ($pdo, $config, $audit): AdminAuth {
            static $a = null;
            return $a ??= new AdminAuth(
                $pdo(),
                new Crypto((string) ($config['app_key'] ?? '')),
                new RateLimiter($pdo()),
                $audit(),
                (string) ($config['cookie_name'] ?? '__Host-kn_admin'),
                array_values($config['allowed_origins'] ?? []),
                'Kit Natal',
                $config['clock'] ?? null,
            );
        };
        $media = static fn () => new MediaController($pdo(), $audit(), (string) ($config['upload_dir'] ?? ''), (bool) ($config['require_uploaded_file'] ?? true));

        /** Rota protegida: login completo (senha + TOTP), CSRF e Origin em gravações. */
        $admin = static fn (callable $h) => static fn (Request $r, array $p) => $auth()->guard($h)($r, $p);

        // ---------------------------------------------------------------- público
        $router->get('/api/health', static fn () => Response::json(['ok' => true], 200, ['Cache-Control' => 'no-store']));
        $router->get('/api/public/offer', static fn ($req) => (new OfferController($offerRepo(), [
            'tracking' => ['meta_pixel_id' => (string) ($config['meta_pixel_id'] ?? '') ?: null],
        ]))->show($req));
        $router->get('/api/public/media/{file}', static fn ($req, $p) => $media()->servePublic($p['file']));

        // Manutenção remota sem SSH (header X-Ops-Token = OPS_TOKEN)
        $ops = static fn () => new OpsController($pdo(), (string) ($config['ops_token'] ?? ''), new RateLimiter($pdo()), dirname(__DIR__), $config['clock'] ?? null);
        $router->post('/api/ops/migrate', static fn (Request $r) => $ops()->guard(static fn () => $ops()->migrate())($r));
        $router->get('/api/ops/diag', static fn (Request $r) => $ops()->guard(static fn (Request $q) => $ops()->diag($q))($r));
        $router->post('/api/ops/admin', static fn (Request $r) => $ops()->guard(static fn (Request $q) => $ops()->admin($q))($r));
        $router->post('/api/ops/deliverable', static fn (Request $r) => $ops()->guard(static fn (Request $q) => $ops()->deliverable($q))($r));
        $router->post('/api/ops/delivery-test', static fn (Request $r) => $ops()->guard(static fn (Request $q) => $ops()->deliveryTest($q, self::delivery($pdo(), $config)))($r));

        // Webhook da Kiwify (assinatura HMAC-SHA1 em ?signature=)
        $router->post('/api/webhooks/kiwify', static fn (Request $r) => self::kiwify($pdo(), $config)->handle($r));

        // Popup do brinde
        $leads = static fn () => new LeadsController(
            $pdo(), new RateLimiter($pdo()), new GiftLink((string) ($config['app_key'] ?? '')), (string) ($config['upload_dir'] ?? ''), $config['clock'] ?? null,
        );
        $router->post('/api/public/leads', static fn (Request $r) => $leads()->create($r));
        $router->get('/api/public/gift/{token}', static fn (Request $r, array $p) => $leads()->download($p['token']));

        // Download dos PDFs comprados (link assinado do e-mail de entrega)
        $router->get('/api/public/download/{token}', static fn (Request $r, array $p) => self::delivery($pdo(), $config)->download($p['token'], $r->ip, new RateLimiter($pdo())));

        // ---------------------------------------------------------------- login do painel
        $router->post('/api/admin/auth/login', static fn ($req) => $auth()->login($req));
        $router->post('/api/admin/auth/totp', static fn ($req) => $auth()->verifyTotp($req));
        $router->get('/api/admin/auth/me', static fn ($req) => $auth()->me($req));
        $router->post('/api/admin/auth/logout', static fn ($req) => $auth()->logout($req));

        // Esqueci minha senha (link por e-mail; o 2FA continua obrigatório no login)
        $reset = static fn () => new PasswordReset(
            $pdo(), new RateLimiter($pdo()), $audit(),
            static fn (): ?Mailer => $config['mailer'] ?? self::mailerFromEnv(),
            (string) ($config['panel_url'] ?? ''),
            array_values($config['allowed_origins'] ?? []),
            (bool) ($config['defer'] ?? true),
            $config['clock'] ?? null,
        );
        $router->post('/api/admin/auth/forgot', static fn (Request $r) => $reset()->request($r));
        $router->post('/api/admin/auth/reset/check', static fn (Request $r) => $reset()->check($r));
        $router->post('/api/admin/auth/reset', static fn (Request $r) => $reset()->reset($r));

        // ---------------------------------------------------------------- painel
        $offer = static fn () => new OfferAdminController($pdo(), $audit());
        $content = static fn () => new ContentAdminController($pdo(), $audit());
        $reports = static fn () => new ReportsController($pdo(), $audit());

        $router->get('/api/admin/offer', $admin(static fn () => $offer()->show()));
        $router->put('/api/admin/offer', $admin(static fn (Request $r, array $p, AdminContext $c) => $offer()->update($r, $c)));

        $router->get('/api/admin/blocks', $admin(static fn () => $content()->blocks()));
        $router->put('/api/admin/blocks/{id}', $admin(static fn (Request $r, array $p, AdminContext $c) => $content()->updateBlock($r, (int) $p['id'], $c)));
        $router->get('/api/admin/days', $admin(static fn () => $content()->days()));
        $router->put('/api/admin/days/{num}', $admin(static fn (Request $r, array $p, AdminContext $c) => $content()->updateDay($r, (int) $p['num'], $c)));

        $router->get('/api/admin/media', $admin(static fn () => $media()->list()));
        $router->post('/api/admin/media', $admin(static fn (Request $r, array $p, AdminContext $c) => $media()->upload($r, $c)));
        $router->put('/api/admin/media/{id}', $admin(static fn (Request $r, array $p, AdminContext $c) => $media()->updateAlt($r, (int) $p['id'], $c)));
        $router->delete('/api/admin/media/{id}', $admin(static fn (Request $r, array $p, AdminContext $c) => $media()->delete((int) $p['id'], $c)));
        $router->get('/api/admin/media/{id}/file', $admin(static fn (Request $r, array $p) => $media()->serveAdmin((int) $p['id'])));

        $router->get('/api/admin/leads', $admin(static fn (Request $r, array $p, AdminContext $c) => $reports()->leads($r, $c)));
        $router->get('/api/admin/orders', $admin(static fn (Request $r, array $p, AdminContext $c) => $reports()->orders($r, $c)));
        // ---------------------------------------------------------------- WhatsApp (painel)
        $waQueue = static fn () => new RecoveryQueue($pdo(), $config['clock'] ?? null);
        $waAdmin = static fn () => new WhatsAppAdminController($pdo(), new WhatsAppSettings($pdo()), $waQueue(), $audit(), $config['clock'] ?? null);
        $router->get('/api/admin/whatsapp', $admin(static fn () => $waAdmin()->show()));
        $router->put('/api/admin/whatsapp/settings', $admin(static fn (Request $r, array $p, AdminContext $c) => $waAdmin()->update($r, $c)));
        $router->post('/api/admin/whatsapp/token', $admin(static fn (Request $r, array $p, AdminContext $c) => $waAdmin()->rotateToken($c)));
        $router->post('/api/admin/whatsapp/logout', $admin(static fn (Request $r, array $p, AdminContext $c) => $waAdmin()->logout($c)));
        $router->get('/api/admin/whatsapp/messages', $admin(static fn (Request $r) => $waAdmin()->messages($r)));
        $router->get('/api/admin/whatsapp/replies', $admin(static fn (Request $r) => $waAdmin()->replies($r)));

        // ---------------------------------------------------------------- conector de WhatsApp (token próprio)
        $connector = static fn () => new ConnectorController(
            $pdo(), new WhatsAppSettings($pdo()), $waQueue(), new RateLimiter($pdo()), (string) ($config['upload_dir'] ?? ''), $config['clock'] ?? null,
        );
        $conn = static fn (callable $h) => static fn (Request $r, array $p) => $connector()->guard($h)($r, $p);
        $router->post('/api/connector/status', $conn(static fn (Request $r) => $connector()->status($r)));
        $router->get('/api/connector/config', $conn(static fn () => $connector()->config()));
        $router->post('/api/connector/claim', $conn(static fn (Request $r) => $connector()->claim($r)));
        $router->post('/api/connector/jobs/{id}/result', $conn(static fn (Request $r, array $p) => $connector()->result($r, (int) $p['id'])));
        $router->get('/api/connector/contacts', $conn(static fn () => $connector()->contacts()));
        $router->post('/api/connector/replies', $conn(static fn (Request $r) => $connector()->reply($r)));
        $router->get('/api/connector/gift', $conn(static fn () => $connector()->gift()));

        $router->get('/api/admin/audit', $admin(static fn (Request $r) => $reports()->audit($r)));

        return $router;
    }

    /** @param array<string,mixed> $config */
    public static function kiwify(PDO $pdo, array $config): WebhookController
    {
        $http = $config['http'] ?? null;
        return new WebhookController(
            $pdo,
            (string) ($config['kiwify_token'] ?? ''),
            new RateLimiter($pdo),
            new ConversionsApi(
                $http instanceof HttpClient ? $http : new CurlHttpClient(),
                (string) ($config['meta_pixel_id'] ?? ''),
                (string) ($config['meta_capi_token'] ?? ''),
                (string) ($config['public_site_url'] ?? ''),
                (string) ($config['meta_graph_version'] ?? 'v23.0'),
                (string) ($config['meta_test_code'] ?? ''),
            ),
            (bool) ($config['defer'] ?? true),
            $config['clock'] ?? null,
            self::delivery($pdo, $config),
            self::ids($config['kiwify_product_kit'] ?? ''),
            self::ids($config['kiwify_product_oficina'] ?? ''),
        );
    }

    /** Entrega dos PDFs por e-mail (links assinados de 30 dias). */
    public static function delivery(PDO $pdo, array $config): Delivery
    {
        return new Delivery(
            $pdo,
            static fn (): ?Mailer => array_key_exists('mailer', $config) ? $config['mailer'] : self::mailerFromEnv(),
            new DownloadLink((string) ($config['download_secret'] ?? '')),
            (string) ($config['deliverables_dir'] ?? ''),
            (string) ($config['public_site_url'] ?? ''),
            $config['clock'] ?? null,
        );
    }

    /** @return list<string> */
    private static function ids(mixed $csv): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $csv))));
    }

    /** @return array<string,mixed> configuração vinda do .env */
    public static function configFromEnv(): array
    {
        $storage = (string) Env::get('STORAGE_DIR', dirname(__DIR__, 2) . '/storage');
        return [
            'app_key' => Env::get('APP_KEY', ''),
            'cookie_name' => Env::get('ADMIN_COOKIE_NAME', '__Host-kn_admin'),
            'allowed_origins' => self::allowedOrigins(),
            'upload_dir' => $storage . '/uploads',
            'kiwify_token' => Env::get('KIWIFY_WEBHOOK_TOKEN', ''),
            'meta_pixel_id' => Env::get('META_PIXEL_ID', ''),
            'meta_capi_token' => Env::get('META_CAPI_TOKEN', ''),
            'meta_test_code' => Env::get('META_TEST_EVENT_CODE', ''),
            'meta_graph_version' => Env::get('META_GRAPH_VERSION', 'v23.0') ?: 'v23.0',
            'public_site_url' => Env::get('PUBLIC_SITE_URL', ''),
            'ops_token' => Env::get('OPS_TOKEN', ''),
            'panel_url' => Env::get('ADMIN_URL', '') ?: (self::allowedOrigins()[0] ?? ''),
            'download_secret' => Env::get('DOWNLOAD_SIGNING_SECRET', ''),
            'deliverables_dir' => $storage . '/entregaveis',
            'kiwify_product_kit' => Env::get('KIWIFY_PRODUCT_KIT', ''),
            'kiwify_product_oficina' => Env::get('KIWIFY_PRODUCT_OFICINA', ''),
        ];
    }

    /** SMTP do .env (SMTP_HOST, SMTP_PORT, SMTP_ENCRYPTION, SMTP_USER, SMTP_PASS, MAIL_FROM, MAIL_FROM_NAME). Null = não configurado. */
    public static function mailerFromEnv(): ?Mailer
    {
        $host = (string) Env::get('SMTP_HOST', '');
        $from = (string) (Env::get('MAIL_FROM', '') ?: Env::get('SMTP_USER', ''));
        if ($host === '' || $from === '') {
            return null;
        }
        $encryption = strtolower((string) Env::get('SMTP_ENCRYPTION', 'ssl')) ?: 'ssl';
        return new SmtpMailer(
            $host,
            (int) (Env::get('SMTP_PORT', '') ?: ($encryption === 'ssl' ? 465 : 587)),
            $encryption,
            (string) Env::get('SMTP_USER', ''),
            (string) Env::get('SMTP_PASS', ''),
            $from,
            (string) Env::get('MAIL_FROM_NAME', 'Pátio de Papel'),
        );
    }

    /**
     * Ponto de entrada HTTP: CORS do painel (admin.dominio → dominio/api) e cabeçalhos comuns.
     * @param list<string> $allowedOrigins
     */
    public static function handle(Router $router, Request $req, array $allowedOrigins): Response
    {
        $isAdmin = str_starts_with($req->path, '/api/admin/');
        $origin = $req->header('origin');
        $corsOk = $isAdmin && $origin !== null && in_array($origin, $allowedOrigins, true);

        if ($req->method === 'OPTIONS') {
            if (!$corsOk) {
                return new Response(403, '', ['Cache-Control' => 'no-store']);
            }
            $res = new Response(204, '', [
                'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE',
                'Access-Control-Allow-Headers' => 'Content-Type, X-CSRF-Token',
                'Access-Control-Max-Age' => '600',
            ]);
        } else {
            $res = $router->dispatch($req);
        }

        if ($corsOk) {
            $res = $res->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Access-Control-Allow-Credentials', 'true')
                ->withHeader('Vary', 'Origin');
        }
        if ($isAdmin) {
            $res = $res->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        return $res;
    }

    /** @return list<string> */
    public static function allowedOrigins(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Env::get('ADMIN_ORIGIN', '')))));
    }

    public static function logError(Throwable $e): void
    {
        $dir = Env::get('STORAGE_DIR', dirname(__DIR__, 2) . '/storage') . '/logs';
        $line = sprintf("[%s] %s: %s in %s:%d\n", gmdate('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
        if (is_dir($dir) && is_writable($dir)) {
            error_log($line, 3, $dir . '/api.log');
        } else {
            error_log($line);
        }
    }
}
