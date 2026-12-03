<?php
declare(strict_types=1);

namespace KitNatal\WhatsApp;

use KitNatal\Content\BlockSchema;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\RateLimiter;
use PDO;

/**
 * API usada pelo conector de WhatsApp (/api/connector/*).
 * Autenticação: "Authorization: Bearer wa_..." (token gerado no painel; o banco guarda só o sha256).
 */
final class ConnectorController
{
    public const VALID_STATES = ['starting', 'qr', 'connected', 'disconnected', 'logged_out', 'stopped'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Settings $settings,
        private readonly RecoveryQueue $queue,
        private readonly RateLimiter $limiter,
        private readonly string $uploadDir,
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    /** @param callable(Request,array<string,string>):Response $handler */
    public function guard(callable $handler): \Closure
    {
        return function (Request $req, array $params) use ($handler): Response {
            $auth = (string) $req->header('authorization');
            $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
            if (!$this->settings->tokenMatches($token)) {
                if (!$this->limiter->hit('connector:fail:' . $req->ip, 20, 900, $this->now())) {
                    return Response::error(429, 'too_many_attempts', 'Muitas tentativas.');
                }
                return Response::error(401, 'invalid_token', 'Token do conector inválido. Gere um novo no painel (WhatsApp).');
            }
            return $handler($req, $params);
        };
    }

    /** Heartbeat + QR code + número conectado. Responde se o painel pediu para desvincular. */
    public function status(Request $req): Response
    {
        $in = $req->json() ?? [];
        $state = (string) ($in['state'] ?? '');
        if (!in_array($state, self::VALID_STATES, true)) {
            return Response::error(422, 'invalid_state', 'Estado inválido.');
        }
        $qr = $state === 'qr' ? substr((string) ($in['qr'] ?? ''), 0, 2000) : null;
        $phone = preg_replace('/\D/', '', (string) ($in['phone'] ?? '')) ?: null;
        $clean = static fn ($v, int $max) => $v === null ? null : mb_substr(BlockSchema::cleanText((string) $v, false), 0, $max);
        $now = gmdate('Y-m-d H:i:s', $this->now());

        $this->pdo->prepare(
            'INSERT INTO whatsapp_connector (id, state, qr, qr_at, phone, ai_provider, ai_model, version, last_seen_at)
             VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE state = VALUES(state), qr = VALUES(qr), qr_at = VALUES(qr_at),
               phone = COALESCE(VALUES(phone), IF(VALUES(state) = \'logged_out\', NULL, phone)),
               ai_provider = VALUES(ai_provider), ai_model = VALUES(ai_model), version = VALUES(version), last_seen_at = VALUES(last_seen_at)'
        )->execute([
            $state, $qr, $qr ? $now : null, $phone ? substr($phone, 0, 20) : null,
            $clean($in['ai_provider'] ?? null, 20), $clean($in['ai_model'] ?? null, 80), $clean($in['version'] ?? null, 20), $now,
        ]);
        if ($state === 'logged_out') {
            $this->pdo->exec('UPDATE whatsapp_connector SET logout_requested = 0, phone = NULL WHERE id = 1');
        }
        $logout = (bool) $this->pdo->query('SELECT logout_requested FROM whatsapp_connector WHERE id = 1')->fetchColumn();
        return Response::json(['ok' => true, 'logout' => $logout], 200, ['Cache-Control' => 'no-store']);
    }

    /** Persona, fatos e envelope atuais (usado pelo --testar-ia; não reserva nada). */
    public function config(): Response
    {
        $s = $this->settings->get();
        return Response::json($this->context($s, $this->productTitle()), 200, ['Cache-Control' => 'no-store']);
    }

    private function productTitle(): string
    {
        return (string) ($this->pdo->query('SELECT title FROM offers ORDER BY id LIMIT 1')->fetchColumn() ?: 'Kit Natal 20 Dias');
    }

    /** Reserva envios e devolve tudo o que o conector precisa para escrever e mandar. */
    public function claim(Request $req): Response
    {
        $limit = max(1, min(50, (int) (($req->json() ?? [])['limit'] ?? 10)));
        $s = $this->settings->get();
        $product = $this->productTitle();
        return Response::json($this->queue->claim($s, $limit, $product) + $this->context($s, $product), 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param array<string,mixed> $s
     * @return array<string,mixed>
     */
    private function context(array $s, string $product): array
    {
        $gift = null;
        if ($s['gift_media_id'] !== null) {
            $m = $this->pdo->prepare('SELECT sha256, size FROM media WHERE id = ?');
            $m->execute([$s['gift_media_id']]);
            if ($row = $m->fetch()) {
                $gift = ['url' => '/api/connector/gift', 'sha256' => $row['sha256'], 'size' => (int) $row['size'], 'filename' => 'Presente-Patio-de-Papel.pdf'];
            }
        }
        return [
            'persona_prompt' => $s['persona_prompt'],
            'facts' => [
                'marca' => 'Pátio de Papel',
                'produto' => $product,
                'publico' => 'crianças de 3 a 6 anos',
                'formato' => 'atividades de Natal em PDF para imprimir em casa',
                'brinde' => 'uma atividade de Natal em PDF, enviada junto com a mensagem',
                'situacao' => RecoveryQueue::SITUACAO['abandono'], // cada envio traz a sua (job.situacao)
            ],
            'envelope' => Settings::envelope($s['site_url']),
            'gift' => $gift,
            'interval_seconds' => [$s['interval_min_seconds'], $s['interval_max_seconds']],
        ];
    }

    public function result(Request $req, int $id): Response
    {
        return $this->queue->report($id, $req->json() ?? [])
            ? Response::json(['ok' => true])
            : Response::error(409, 'not_claimed', 'Envio não está reservado (já informado ou expirado).');
    }

    public function contacts(): Response
    {
        return Response::json(['phones' => $this->queue->contactedPhones()], 200, ['Cache-Control' => 'no-store']);
    }

    public function reply(Request $req): Response
    {
        $in = $req->json() ?? [];
        $r = $this->queue->reply((string) ($in['phone'] ?? ''), (string) ($in['text'] ?? ''), isset($in['wa_message_id']) ? (string) $in['wa_message_id'] : null);
        return Response::json($r + ($r['optout'] ? ['confirm_text' => 'Pronto, você não vai receber mais mensagens nossas. Obrigado e feliz Natal!'] : []));
    }

    /** PDF de brinde (o conector baixa uma vez e guarda em cache pelo sha256). */
    public function gift(): Response
    {
        $s = $this->settings->get();
        if ($s['gift_media_id'] === null) {
            return Response::error(404, 'no_gift', 'Nenhum PDF de brinde configurado.');
        }
        $m = $this->pdo->prepare("SELECT path FROM media WHERE id = ? AND mime = 'application/pdf'");
        $m->execute([$s['gift_media_id']]);
        $path = $m->fetchColumn();
        $full = $path ? $this->uploadDir . '/' . $path : '';
        if (!$path || !is_file($full)) {
            return Response::error(404, 'no_gift', 'Arquivo do brinde não encontrado.');
        }
        return new Response(200, '', [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) filesize($full),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], [], $full);
    }
}
