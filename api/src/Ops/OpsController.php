<?php
declare(strict_types=1);

namespace KitNatal\Ops;

use KitNatal\Auth\AdminAccounts;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Migrator;
use KitNatal\Security\AuditLog;
use KitNatal\Security\RateLimiter;
use PDO;
use Throwable;

/**
 * Manutenção remota para hospedagem sem SSH (deploy com `hostinger up`):
 *   POST /api/ops/migrate                      aplica migrations pendentes (+ seed se não houver oferta)
 *   POST /api/ops/admin {action,email,password} create | password | reset-2fa | unlock
 * Protegido pelo header X-Ops-Token = OPS_TOKEN (só no arquivo de configuração do servidor).
 * Sem OPS_TOKEN configurado, as rotas respondem 404 (como se não existissem).
 */
final class OpsController
{
    public const MIN_TOKEN_LENGTH = 32;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $token,
        private readonly RateLimiter $limiter,
        private readonly string $apiDir,
        private readonly ?\Closure $clock = null,
    ) {
    }

    /** @param callable(Request):Response $handler */
    public function guard(callable $handler): \Closure
    {
        return function (Request $req) use ($handler): Response {
            if (strlen($this->token) < self::MIN_TOKEN_LENGTH) {
                return Response::error(404, 'not_found', 'Rota não encontrada.');
            }
            if (!hash_equals($this->token, (string) $req->header('x-ops-token'))) {
                if (!$this->limiter->hit('ops:fail:' . $req->ip, 10, 3600, $this->clock ? ($this->clock)() : time())) {
                    return Response::error(429, 'too_many_attempts', 'Muitas tentativas.');
                }
                return Response::error(401, 'invalid_token', 'Token inválido.');
            }
            return $handler($req);
        };
    }

    public function migrate(): Response
    {
        $applied = Migrator::migrate($this->pdo, $this->apiDir . '/migrations');
        $seeded = Migrator::seed($this->pdo, $this->apiDir . '/seeds/offer.php');
        $last = $this->pdo->query('SELECT name FROM schema_migrations ORDER BY name DESC LIMIT 1')->fetchColumn();
        return Response::json(['ok' => true, 'applied' => $applied, 'seeded' => $seeded !== null, 'schema' => $last], 200, ['Cache-Control' => 'no-store']);
    }

    /** Diagnóstico pós-deploy: configuração, extensões, banco, pasta de uploads e IP visto atrás do CDN. */
    public function diag(Request $req): Response
    {
        $storage = (string) \KitNatal\Env::get('STORAGE_DIR', '');
        $uploads = $storage . '/uploads';
        if ($storage !== '' && !is_dir($uploads)) {
            @mkdir($uploads, 0750, true);
            @mkdir($storage . '/logs', 0750, true);
        }
        $probe = $uploads . '/.probe-' . bin2hex(random_bytes(4));
        $writable = @file_put_contents($probe, 'ok') === 2;
        if ($writable) {
            @unlink($probe);
        }
        $publicHtml = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : null;
        $schema = null;
        try {
            $schema = $this->pdo->query('SELECT name FROM schema_migrations ORDER BY name DESC LIMIT 1')->fetchColumn() ?: null;
        } catch (Throwable) {
            $schema = 'sem tabela schema_migrations';
        }
        $h = static fn (string $n) => $req->header($n);
        return Response::json([
            'php' => PHP_VERSION,
            'extensions' => ['sodium' => extension_loaded('sodium'), 'pdo_mysql' => extension_loaded('pdo_mysql'), 'curl' => extension_loaded('curl'), 'fileinfo' => extension_loaded('fileinfo'), 'mbstring' => extension_loaded('mbstring')],
            'argon2id' => defined('PASSWORD_ARGON2ID'),
            'env_loaded' => \KitNatal\Env::get('DB_NAME') !== null,
            'app_key_ok' => strlen((string) base64_decode((string) \KitNatal\Env::get('APP_KEY', ''), true)) === 32,
            'database' => ['ok' => true, 'schema' => $schema],
            'storage' => ['dir' => $storage, 'outside_public_html' => $publicHtml !== null && $storage !== '' && !str_starts_with((string) realpath($storage), $publicHtml), 'writable' => $writable],
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'delivery' => $this->deliveryCheck($storage),
            'meta' => $this->metaCheck(($req->query['checks'] ?? '') === '1'),
            'mail' => $this->mailCheck(($req->query['checks'] ?? '') === '1'),
            'ip' => ['remote_addr' => $req->ip, 'x_forwarded_for' => $h('x-forwarded-for'), 'x_real_ip' => $h('x-real-ip'), 'cf_connecting_ip' => $h('cf-connecting-ip'), 'true_client_ip' => $h('true-client-ip'), 'via' => $h('via')],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function admin(Request $req): Response
    {
        $in = $req->json() ?? [];
        $action = (string) ($in['action'] ?? '');
        $email = (string) ($in['email'] ?? '');
        $password = (string) ($in['password'] ?? '');
        $accounts = new AdminAccounts($this->pdo, new AuditLog($this->pdo));
        try {
            match ($action) {
                'create' => $accounts->create($email, $password, 'ops'),
                'password' => $accounts->changePassword($email, $password, 'ops'),
                'reset-2fa' => $accounts->resetTotp($email, 'ops'),
                'unlock' => $accounts->unlock($email, 'ops'),
                default => throw new \InvalidArgumentException('Ação inválida (create, password, reset-2fa, unlock).'),
            };
        } catch (Throwable $e) {
            return Response::error(422, 'ops_failed', $e->getMessage());
        }
        return Response::json(['ok' => true, 'action' => $action], 200, ['Cache-Control' => 'no-store']);
    }
    /**
     * Pixel + Conversions API: diz o que está configurado (nunca devolve o token) e, com ?checks=1,
     * envia um evento de diagnóstico de teste (não é compra) para provar que o token funciona.
     * @return array<string,mixed>
     */
    private function metaCheck(bool $live): array
    {
        $pixel = (string) \KitNatal\Env::get('META_PIXEL_ID', '');
        $token = (string) \KitNatal\Env::get('META_CAPI_TOKEN', '');
        $out = [
            'pixel_id' => $pixel !== '' ? $pixel : null,
            'capi_token_set' => $token !== '',
            'test_event_code_set' => (string) \KitNatal\Env::get('META_TEST_EVENT_CODE', '') !== '',
        ];
        if (!$live || $pixel === '' || $token === '' || !function_exists('curl_init')) {
            return $out;
        }
        // Envia um evento personalizado de diagnóstico (não é Purchase; vai com test_event_code), que só um token válido consegue.
        $version = (string) (\KitNatal\Env::get('META_GRAPH_VERSION', 'v23.0') ?: 'v23.0');
        $event = [
            'event_name' => 'DiagnosticoConexao',
            'event_time' => time(),
            'action_source' => 'website',
            'event_source_url' => 'https://fluxlabio.tech/',
            'user_data' => ['external_id' => [hash('sha256', 'diagnostico-servidor')], 'client_user_agent' => 'kit-natal-diag'],
        ];
        try {
            $res = (new \KitNatal\Support\CurlHttpClient())->postJson(
                "https://graph.facebook.com/{$version}/" . rawurlencode($pixel) . '/events',
                ['data' => [$event], 'test_event_code' => 'TEST_DIAG', 'access_token' => $token],
                [],
                8,
            );
            $json = json_decode($res['body'], true) ?: [];
            $out['send_check'] = $res['status'] === 200
                ? ['ok' => true, 'events_received' => $json['events_received'] ?? null]
                : ['ok' => false, 'status' => $res['status'], 'error' => $json['error']['message'] ?? 'sem detalhe'];
        } catch (Throwable $e) {
            $out['send_check'] = ['ok' => false, 'error' => $e->getMessage()];
        }
        return $out;
    }

    /** SMTP: o que está configurado (sem a senha) e, com ?checks=1, conecta e faz login sem enviar nada. @return array<string,mixed> */
    private function mailCheck(bool $live): array
    {
        $out = [
            'smtp_host' => \KitNatal\Env::get('SMTP_HOST', '') ?: null,
            'from' => \KitNatal\Env::get('MAIL_FROM', '') ?: null,
            'password_set' => (string) \KitNatal\Env::get('SMTP_PASS', '') !== '',
        ];
        $mailer = \KitNatal\App::mailerFromEnv();
        if (!$live || !$mailer instanceof \KitNatal\Mail\SmtpMailer) {
            return $out;
        }
        try {
            $mailer->probe();
            $out['login_check'] = ['ok' => true];
        } catch (Throwable $e) {
            $out['login_check'] = ['ok' => false, 'error' => $e->getMessage()];
        }
        return $out;
    }
    /** POST /api/ops/delivery-test {email, oficina} — manda o e-mail de entrega real (pedido fictício, nada gravado, nada para a Meta). */
    public function deliveryTest(Request $req, \KitNatal\Delivery\Delivery $delivery): Response
    {
        $in = $req->json() ?? [];
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::error(422, 'ops_failed', 'E-mail inválido.');
        }
        try {
            $delivery->sendTest($email, (bool) ($in['oficina'] ?? false));
        } catch (Throwable $e) {
            return Response::error(502, 'ops_failed', $e->getMessage());
        }
        return Response::json(['ok' => true, 'sent_to' => $email], 200, ['Cache-Control' => 'no-store']);
    }
    /** Entrega por e-mail: segredo configurado (sem mostrar) e quais PDFs estão na pasta. @return array<string,mixed> */
    private function deliveryCheck(string $storage): array
    {
        $dir = $storage . '/entregaveis';
        $missing = [];
        foreach (\KitNatal\Delivery\Materials::ALL as $slug => $m) {
            if (\KitNatal\Delivery\Materials::path($dir, $slug) === null) {
                $missing[] = $m[1];
            }
        }
        return [
            'signing_secret_ok' => strlen((string) \KitNatal\Env::get('DOWNLOAD_SIGNING_SECRET', '')) >= 32,
            'files_dir' => $dir,
            'files_missing' => $missing,
            'kit_ids' => \KitNatal\Env::get('KIWIFY_PRODUCT_KIT', '') ?: null,
            'oficina_ids' => \KitNatal\Env::get('KIWIFY_PRODUCT_OFICINA', '') ?: null,
        ];
    }
    /**
     * POST /api/ops/deliverable (multipart, campo "file") — grava um PDF da entrega em STORAGE_DIR/entregaveis/.
     * Só aceita os nomes da lista de materiais e conteúdo PDF de verdade; a pasta fica fora do public_html.
     */
    public function deliverable(Request $req): Response
    {
        $f = $req->files['file'] ?? null;
        $name = is_array($f) ? basename((string) ($f['name'] ?? '')) : '';
        $allowed = array_column(\KitNatal\Delivery\Materials::ALL, 1);
        if (!is_array($f) || (int) ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            return Response::error(422, 'ops_failed', 'Arquivo não chegou (erro de upload ' . (is_array($f) ? (int) ($f['error'] ?? -1) : -1) . ').');
        }
        if (!in_array($name, $allowed, true)) {
            return Response::error(422, 'ops_failed', 'Nome não esperado. Use: ' . implode(', ', $allowed));
        }
        $tmp = (string) $f['tmp_name'];
        if (!is_uploaded_file($tmp) || (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf') {
            return Response::error(422, 'ops_failed', 'Não é um PDF.');
        }
        $dir = rtrim((string) \KitNatal\Env::get('STORAGE_DIR', ''), '/') . '/entregaveis';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            return Response::error(500, 'ops_failed', 'Não consegui criar a pasta de entregáveis.');
        }
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
            return Response::error(500, 'ops_failed', 'Não consegui gravar o arquivo.');
        }
        @chmod($dir . '/' . $name, 0640);
        return Response::json(['ok' => true, 'file' => $name, 'bytes' => filesize($dir . '/' . $name)], 200, ['Cache-Control' => 'no-store']);
    }
}
