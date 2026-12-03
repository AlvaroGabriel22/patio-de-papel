<?php
declare(strict_types=1);

namespace KitNatal\WhatsApp;

use KitNatal\Auth\AdminContext;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use PDO;

/** Painel → WhatsApp: vínculo da conta (QR), configuração da recaptação, fila e respostas. */
final class WhatsAppAdminController
{
    /** Sem notícia do conector por mais que isso = desligado. */
    public const OFFLINE_AFTER = 90;
    /** O WhatsApp troca o QR a cada ~20 s; mais velho que isso não serve. */
    public const QR_TTL = 60;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Settings $settings,
        private readonly RecoveryQueue $queue,
        private readonly AuditLog $audit,
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    private static function iso(?string $sql): ?string
    {
        return $sql ? gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($sql . ' UTC')) : null;
    }

    public function show(): Response
    {
        $s = $this->settings->get();
        $c = $this->pdo->query('SELECT * FROM whatsapp_connector WHERE id = 1')->fetch() ?: null;
        $state = 'offline';
        $qr = null;
        if ($c && $c['last_seen_at'] && $this->now() - (int) strtotime($c['last_seen_at'] . ' UTC') <= self::OFFLINE_AFTER) {
            $state = $c['state'];
            if ($state === 'qr' && $c['qr_at'] && $this->now() - (int) strtotime($c['qr_at'] . ' UTC') <= self::QR_TTL) {
                $qr = $c['qr'];
            }
        }
        $gift = null;
        if ($s['gift_media_id']) {
            $m = $this->pdo->prepare('SELECT id, original_name, size FROM media WHERE id = ?');
            $m->execute([$s['gift_media_id']]);
            $gift = $m->fetch() ?: null;
        }
        return Response::json([
            'connector' => [
                'state' => $state,
                'qr' => $qr,
                'phone' => $c['phone'] ?? null,
                'last_seen_at' => self::iso($c['last_seen_at'] ?? null),
                'ai_provider' => $c['ai_provider'] ?? null,
                'ai_model' => $c['ai_model'] ?? null,
                'version' => $c['version'] ?? null,
                'logout_requested' => (bool) ($c['logout_requested'] ?? false),
            ],
            'settings' => $s,
            'gift' => $gift ? ['id' => (int) $gift['id'], 'name' => $gift['original_name'], 'size' => (int) $gift['size']] : null,
            'stats' => $this->queue->stats($s),
            'preview' => $this->preview($s),
            'min_delay_hours' => Settings::MIN_DELAY_HOURS,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** @param array<string,mixed> $s */
    private function preview(array $s): string
    {
        $product = (string) ($this->pdo->query('SELECT title FROM offers ORDER BY id LIMIT 1')->fetchColumn() ?: 'Kit Natal 20 Dias');
        $text = Settings::renderFallback($s['fallback_template'], 'Maria', $product);
        return str_replace('{mensagem}', $text, Settings::envelope($s['site_url'] ?: 'https://seusite.com.br'));
    }

    public function update(Request $req, AdminContext $ctx): Response
    {
        $before = $this->settings->get();
        [$after, $errors] = $this->settings->update($req->json() ?? []);
        if ($errors) {
            return Response::error(422, 'validation', 'Confira os campos destacados.', ['fields' => $errors]);
        }
        $strip = static fn (array $a) => array_diff_key($a, ['token_configured' => 1, 'token_created_at' => 1]);
        $diff = AuditLog::diff($strip($before), $strip($after));
        foreach (['persona_prompt', 'fallback_template'] as $long) {
            if (isset($diff[$long])) {
                $diff[$long] = ['from' => '(texto anterior)', 'to' => mb_substr((string) $after[$long], 0, 120) . '…'];
            }
        }
        if ($diff) {
            $this->audit->log($ctx->adminId, 'whatsapp_settings', $diff, $ctx->ip);
        }
        return $this->show();
    }

    public function rotateToken(AdminContext $ctx): Response
    {
        $token = $this->settings->rotateToken();
        $this->audit->log($ctx->adminId, 'whatsapp_token', null, $ctx->ip);
        return Response::json(['token' => $token], 200, ['Cache-Control' => 'no-store']);
    }

    public function logout(AdminContext $ctx): Response
    {
        $this->pdo->exec("INSERT INTO whatsapp_connector (id, state, logout_requested) VALUES (1, 'offline', 1)
                          ON DUPLICATE KEY UPDATE logout_requested = 1");
        $this->audit->log($ctx->adminId, 'whatsapp_logout', null, $ctx->ip);
        return $this->show();
    }

    public function messages(Request $req): Response
    {
        $page = max(1, (int) ($req->query['page'] ?? 1));
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM recovery_messages')->fetchColumn();
        $rows = $this->pdo->query(
            'SELECT r.id, r.status, r.phone, r.text, r.ai_used, r.error, r.attempts, r.claimed_at, r.sent_at, l.name, l.created_at AS lead_at
               FROM recovery_messages r JOIN leads l ON l.id = r.lead_id
              ORDER BY r.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50)
        )->fetchAll();
        $items = array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'status' => $r['status'], 'phone' => $r['phone'], 'name' => $r['name'], 'text' => $r['text'],
            'ai_used' => (bool) (int) $r['ai_used'], 'error' => $r['error'], 'attempts' => (int) $r['attempts'],
            'lead_at' => self::iso($r['lead_at']), 'claimed_at' => self::iso($r['claimed_at']), 'sent_at' => self::iso($r['sent_at']),
        ], $rows);
        return Response::json(['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => 50], 200, ['Cache-Control' => 'no-store']);
    }

    public function replies(Request $req): Response
    {
        $page = max(1, (int) ($req->query['page'] ?? 1));
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM whatsapp_replies')->fetchColumn();
        $rows = $this->pdo->query(
            'SELECT w.id, w.phone, w.text, w.is_optout, w.received_at, l.name
               FROM whatsapp_replies w LEFT JOIN leads l ON l.id = w.lead_id
              ORDER BY w.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50)
        )->fetchAll();
        $items = array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'phone' => $r['phone'], 'name' => $r['name'], 'text' => $r['text'],
            'is_optout' => (bool) (int) $r['is_optout'], 'received_at' => self::iso($r['received_at']),
        ], $rows);
        return Response::json(['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => 50], 200, ['Cache-Control' => 'no-store']);
    }
}
