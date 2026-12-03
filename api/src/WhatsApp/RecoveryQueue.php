<?php
declare(strict_types=1);

namespace KitNatal\WhatsApp;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Quem recebe a recaptação e quando.
 *
 * Elegível = lead do popup do brinde ("popup") ou de checkout abandonado ("abandono") com telefone, que:
 *  - não saiu da lista (nenhum lead daquele telefone tem unsubscribed_at);
 *  - não comprou (nenhum pedido aprovado com o mesmo telefone ou e-mail);
 *  - nunca recebeu recaptação (uma por telefone, para sempre);
 *  - abandonou há pelo menos delay_min_hours (+ um atraso estável por lead até delay_max_hours)
 *    e há no máximo max_age_days.
 * Envio só dentro da janela de horário (Brasília) e até o limite diário.
 *
 * O conector "reserva" os envios (claim). Se ele sumir sem confirmar, o envio vira "unknown"
 * e NÃO é repetido sozinho: pode ter saído (mesma regra do whats-manha para timeouts).
 */
final class RecoveryQueue
{
    public const CLAIM_SECONDS = 900;
    public const MAX_ATTEMPTS = 3;
    public const SOURCES = ['abandono', 'popup'];

    /** O que a IA sabe sobre cada lead (vai em "situacao" nos fatos). */
    public const SITUACAO = [
        'abandono' => 'Gerou o pagamento ou abandonou o carrinho do kit e não finalizou a compra.',
        'popup' => 'Deixou o WhatsApp no site e já baixou o presente grátis, mas ainda não comprou o kit.',
    ];
    private const TZ = 'America/Sao_Paulo';

    public function __construct(private readonly PDO $pdo, private readonly ?\Closure $clock = null)
    {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    private static function sql(int $ts): string
    {
        return gmdate('Y-m-d H:i:s', $ts);
    }

    /** Atraso estável de cada lead dentro da faixa [mín, máx] (espalha os envios). */
    public static function dueAt(int $leadId, int $createdAt, int $minHours, int $maxHours): int
    {
        $span = max(0, $maxHours - $minHours) * 3600;
        $spread = $span > 0 ? (crc32('lead-' . $leadId) % ($span + 1)) : 0;
        return $createdAt + $minHours * 3600 + $spread;
    }

    /** Início do dia de hoje em Brasília, em timestamp UTC. */
    private function todayStart(): int
    {
        $d = (new DateTimeImmutable('@' . $this->now()))->setTimezone(new DateTimeZone(self::TZ))->setTime(0, 0);
        return $d->getTimestamp();
    }

    private function localHour(): int
    {
        return (int) (new DateTimeImmutable('@' . $this->now()))->setTimezone(new DateTimeZone(self::TZ))->format('G');
    }

    /** Reservas vencidas viram "unknown" (podem ter sido enviadas; não repetir). */
    public function expireStaleClaims(): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE recovery_messages SET status = 'unknown', error = 'O conector não confirmou o envio (pode ter saído). Não será repetido.'
              WHERE status = 'claimed' AND claim_expires_at < ?"
        );
        $stmt->execute([self::sql($this->now())]);
        return $stmt->rowCount();
    }

    /**
     * Leads que já podem receber (ou ainda vão poder) a recaptação.
     * @return list<array<string,mixed>>
     */
    private function candidates(array $s, int $limit = 500): array
    {
        $now = $this->now();
        $stmt = $this->pdo->prepare(
            "SELECT l.id, l.name, l.phone_e164, l.email, l.source, l.created_at
               FROM leads l
              WHERE l.source IN ('abandono', 'popup') AND l.phone_e164 IS NOT NULL
                AND l.created_at >= ?
                AND l.id = (SELECT MAX(l2.id) FROM leads l2 WHERE l2.phone_e164 = l.phone_e164 AND l2.source IN ('abandono', 'popup'))
                AND NOT EXISTS (SELECT 1 FROM leads u WHERE u.phone_e164 = l.phone_e164 AND u.unsubscribed_at IS NOT NULL)
                AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.status = 'compra_aprovada'
                                 AND (o.phone = l.phone_e164 OR (l.email IS NOT NULL AND o.email = l.email)))
                AND NOT EXISTS (SELECT 1 FROM recovery_messages r WHERE r.phone = l.phone_e164
                                 AND (r.status <> 'failed' OR r.attempts >= ?))
              ORDER BY l.created_at, l.id
              LIMIT " . max(1, $limit)
        );
        $stmt->execute([self::sql($now - $s['max_age_days'] * 86400), self::MAX_ATTEMPTS]);
        return $stmt->fetchAll();
    }

    /**
     * Reserva até $limit envios para o conector.
     * @param array<string,mixed> $s configuração (Settings::get)
     * @return array{jobs:list<array<string,mixed>>,reason:?string,next_window_at:?string}
     */
    public function claim(array $s, int $limit, string $productTitle): array
    {
        $this->expireStaleClaims();
        $empty = static fn (string $reason, ?string $next = null) => ['jobs' => [], 'reason' => $reason, 'next_window_at' => $next];

        if (!$s['enabled']) {
            return $empty('desativado');
        }
        if ($s['gift_media_id'] === null || $s['site_url'] === '') {
            return $empty('configuracao_incompleta');
        }
        $hour = $this->localHour();
        if ($hour < $s['window_start_hour'] || $hour >= $s['window_end_hour']) {
            return $empty('fora_do_horario', $this->nextWindow($s));
        }

        // Um conector por vez (trava do MySQL, liberada no fim).
        if ((int) $this->pdo->query("SELECT GET_LOCK('kn_wa_claim', 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('Fila ocupada, tente de novo.');
        }
        try {
            $used = $this->pdo->prepare(
                "SELECT COUNT(*) FROM recovery_messages WHERE claimed_at >= ? AND status IN ('claimed', 'sent', 'unknown')"
            );
            $used->execute([self::sql($this->todayStart())]);
            $remaining = $s['daily_limit'] - (int) $used->fetchColumn();
            if ($remaining <= 0) {
                return $empty('limite_diario');
            }
            $take = min($limit, $remaining);

            $jobs = [];
            $now = $this->now();
            foreach ($this->candidates($s) as $lead) {
                if (count($jobs) >= $take) {
                    break;
                }
                $created = (int) strtotime($lead['created_at'] . ' UTC');
                if (self::dueAt((int) $lead['id'], $created, $s['delay_min_hours'], $s['delay_max_hours']) > $now) {
                    continue;
                }
                $this->pdo->prepare(
                    "INSERT INTO recovery_messages (lead_id, phone, status, attempts, claim_expires_at, claimed_at)
                     VALUES (?, ?, 'claimed', 1, ?, ?)
                     ON DUPLICATE KEY UPDATE status = 'claimed', attempts = attempts + 1, error = NULL,
                       claim_expires_at = VALUES(claim_expires_at), claimed_at = VALUES(claimed_at)"
                )->execute([$lead['id'], $lead['phone_e164'], self::sql($now + self::CLAIM_SECONDS), self::sql($now)]);
                $id = $this->pdo->prepare('SELECT id FROM recovery_messages WHERE lead_id = ?');
                $id->execute([$lead['id']]);
                $first = Settings::firstName($lead['name']);
                $jobs[] = [
                    'id' => (int) $id->fetchColumn(),
                    'phone' => ltrim((string) $lead['phone_e164'], '+'),
                    'first_name' => $first,
                    'fallback_text' => Settings::renderFallback($s['fallback_template'], $first, $productTitle),
                    'situacao' => self::SITUACAO[$lead['source']] ?? self::SITUACAO['abandono'],
                ];
            }
            return ['jobs' => $jobs, 'reason' => $jobs ? null : 'nada_pendente', 'next_window_at' => null];
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('kn_wa_claim')");
        }
    }

    /**
     * Resultado de um envio informado pelo conector.
     * @param array<string,mixed> $in
     */
    public function report(int $id, array $in): bool
    {
        $status = (string) ($in['status'] ?? '');
        if (!in_array($status, ['sent', 'failed', 'skipped', 'unknown'], true)) {
            return false;
        }
        $text = mb_substr(trim((string) ($in['text'] ?? '')), 0, 2000);
        $stmt = $this->pdo->prepare(
            "UPDATE recovery_messages SET status = ?, text = ?, ai_used = ?, error = ?, wa_message_id = ?, sent_at = ?, claim_expires_at = NULL
              WHERE id = ? AND status = 'claimed'"
        );
        $stmt->execute([
            $status,
            $text !== '' ? $text : null,
            !empty($in['ai_used']) ? 1 : 0,
            isset($in['error']) ? mb_substr((string) $in['error'], 0, 500) : null,
            isset($in['wa_message_id']) ? substr((string) $in['wa_message_id'], 0, 64) : null,
            $status === 'sent' ? self::sql($this->now()) : null,
            $id,
        ]);
        return $stmt->rowCount() === 1;
    }

    /** Telefones (só dígitos) que receberam recaptação nos últimos 90 dias: o conector só repassa respostas deles. */
    public function contactedPhones(): array
    {
        $stmt = $this->pdo->prepare("SELECT DISTINCT phone FROM recovery_messages WHERE status = 'sent' AND sent_at >= ?");
        $stmt->execute([self::sql($this->now() - 90 * 86400)]);
        return array_map(static fn ($p) => ltrim((string) $p, '+'), $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Resposta de um lead. SAIR/PARAR/... marca o telefone como fora da lista.
     * @return array{stored:bool,optout:bool}
     */
    public function reply(string $phoneDigits, string $text, ?string $waMessageId): array
    {
        $phone = '+' . preg_replace('/\D/', '', $phoneDigits);
        $sent = $this->pdo->prepare("SELECT lead_id FROM recovery_messages WHERE phone = ? AND status = 'sent' ORDER BY id DESC LIMIT 1");
        $sent->execute([$phone]);
        $leadId = $sent->fetchColumn();
        if ($leadId === false) {
            return ['stored' => false, 'optout' => false]; // não é lead da recaptação: não guardamos nada
        }
        $text = mb_substr(trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $text) ?? ''), 0, 1000);
        $optout = self::isOptout($text);

        $ins = $this->pdo->prepare('INSERT IGNORE INTO whatsapp_replies (phone, lead_id, text, is_optout, wa_message_id, received_at) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$phone, $leadId, $text, $optout ? 1 : 0, $waMessageId ? substr($waMessageId, 0, 64) : null, self::sql($this->now())]);
        if ($ins->rowCount() === 0) {
            return ['stored' => false, 'optout' => false]; // mesma mensagem já recebida
        }
        if ($optout) {
            $this->pdo->prepare('UPDATE leads SET unsubscribed_at = ? WHERE phone_e164 = ? AND unsubscribed_at IS NULL')
                ->execute([self::sql($this->now()), $phone]);
        }
        return ['stored' => true, 'optout' => $optout];
    }

    public static function isOptout(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        $t = strtr($t, ['á' => 'a', 'ã' => 'a', 'ç' => 'c', 'é' => 'e', 'í' => 'i', 'ó' => 'o']);
        return (bool) preg_match('/^(sair|parar|pare|stop|cancelar|descadastrar|nao quero( mais)?( receber)?)\b[\s.!]*$/u', $t)
            || (bool) preg_match('/^sair\b/u', $t);
    }

    /** @return array<string,int> */
    public function stats(array $s): array
    {
        $counts = ['aguardando_prazo' => 0, 'prontos' => 0];
        $now = $this->now();
        foreach ($this->candidates($s, 2000) as $lead) {
            $due = self::dueAt((int) $lead['id'], (int) strtotime($lead['created_at'] . ' UTC'), $s['delay_min_hours'], $s['delay_max_hours']);
            $due > $now ? $counts['aguardando_prazo']++ : $counts['prontos']++;
        }
        foreach ($this->pdo->query('SELECT status, COUNT(*) n FROM recovery_messages GROUP BY status')->fetchAll() as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $today = $this->pdo->prepare("SELECT COUNT(*) FROM recovery_messages WHERE status = 'sent' AND sent_at >= ?");
        $today->execute([self::sql($this->todayStart())]);
        $counts['enviados_hoje'] = (int) $today->fetchColumn();
        $counts['respostas'] = (int) $this->pdo->query('SELECT COUNT(*) FROM whatsapp_replies')->fetchColumn();
        return $counts;
    }

    private function nextWindow(array $s): string
    {
        $local = (new DateTimeImmutable('@' . $this->now()))->setTimezone(new DateTimeZone(self::TZ));
        $start = $local->setTime($s['window_start_hour'], 0);
        if ($start <= $local) {
            $start = $start->modify('+1 day');
        }
        return $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
