<?php
declare(strict_types=1);

namespace KitNatal\Kiwify;

use KitNatal\Delivery\Delivery;
use KitNatal\Delivery\Materials;
use KitNatal\Http\Deferred;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Meta\ConversionsApi;
use KitNatal\Security\RateLimiter;
use PDO;
use Throwable;

/**
 * POST /api/webhooks/kiwify?signature=<hmac-sha1>
 *
 * Conforme a doc oficial da Kiwify (Receber e validar webhooks):
 * - assinatura = HMAC-SHA1 (hex) do corpo BRUTO com o token do webhook, no parâmetro "signature";
 * - responder 2xx em até 40 s (senão a Kiwify reenvia, de 1 a 10 min);
 * - sem proteção contra replay na assinatura → idempotência por order_id + webhook_event_type.
 *
 * Todo evento válido é gravado cru em webhook_events (auditoria e reprocessamento).
 */
final class WebhookController
{
    /** Ordem dos status: um evento atrasado nunca "rebaixa" o pedido (ex.: pix_gerado depois de aprovado). */
    private const RANK = ['pix_gerado' => 1, 'boleto_gerado' => 1, 'compra_recusada' => 2, 'compra_aprovada' => 3, 'compra_reembolsada' => 4, 'chargeback' => 4];
    /** Mesmo telefone/e-mail abandonado de novo em 24 h não vira outro lead. */
    private const LEAD_DEDUP_SECONDS = 86400;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $token,
        private readonly RateLimiter $limiter,
        private readonly ConversionsApi $capi,
        private readonly bool $defer = true,
        private readonly ?\Closure $clock = null,
        private readonly ?Delivery $delivery = null,
        /** @var list<string> */ private readonly array $kitIds = [],
        /** @var list<string> */ private readonly array $oficinaIds = [],
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    private function sqlNow(): string
    {
        return gmdate('Y-m-d H:i:s', $this->now());
    }

    public function handle(Request $req): Response
    {
        if ($this->token === '') {
            return Response::error(503, 'not_configured', 'KIWIFY_WEBHOOK_TOKEN não configurado.');
        }
        $sig = strtolower((string) ($req->query['signature'] ?? ''));
        if (!preg_match('/^[a-f0-9]{40}$/', $sig) || !hash_equals(hash_hmac('sha1', $req->body, $this->token), $sig)) {
            if (!$this->limiter->hit('kiwify:bad:' . $req->ip, 30, 900, $this->now())) {
                return Response::error(429, 'too_many_attempts', 'Muitas tentativas.');
            }
            return Response::error(401, 'invalid_signature', 'Assinatura inválida.');
        }
        $data = json_decode($req->body, true);
        if (!is_array($data)) {
            return Response::error(400, 'invalid_json', 'JSON inválido.');
        }

        $p = new KiwifyPayload($data);
        $event = $p->event();
        $key = $p->idempotencyKey($req->body);

        $existing = $this->pdo->prepare("SELECT id, processed_at FROM webhook_events WHERE provider = 'kiwify' AND idempotency_key = ?");
        $existing->execute([$key]);
        $row = $existing->fetch();
        if ($row && $row['processed_at'] !== null) {
            return Response::json(['ok' => true, 'duplicate' => true], 200); // reenvio: nada a fazer
        }
        if ($row) {
            $eventId = (int) $row['id']; // processamento anterior falhou: tenta de novo
        } else {
            $this->pdo->prepare(
                "INSERT INTO webhook_events (provider, event, idempotency_key, payload_json, signature_ok, received_at) VALUES ('kiwify', ?, ?, ?, 1, ?)"
            )->execute([$event ?? ('ignorado:' . substr((string) ($data['webhook_event_type'] ?? '?'), 0, 40)), $key, $req->body, $this->sqlNow()]);
            $eventId = (int) $this->pdo->lastInsertId();
        }

        try {
            $this->pdo->beginTransaction();
            $orderId = $this->process($event, $p);
            $this->pdo->prepare('UPDATE webhook_events SET processed_at = ?, error = NULL WHERE id = ?')->execute([$this->sqlNow(), $eventId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->pdo->prepare('UPDATE webhook_events SET error = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 500), $eventId]);
            throw $e; // 500 → a Kiwify reenvia e o evento é reprocessado
        }

        if ($event === 'compra_aprovada' && $orderId !== null) {
            $send = fn () => $this->sendPurchase($orderId);
            $this->defer ? Deferred::add($send) : $send();
            if ($this->delivery !== null) {
                // E-mail com os PDFs depois da resposta; se falhar, o cron tenta de novo.
                $deliver = fn () => $this->delivery->send($orderId);
                $this->defer ? Deferred::add($deliver) : $deliver();
            }
        }
        return Response::json(['ok' => true, 'event' => $event ?? 'ignorado'], 200);
    }

    /** @return int|null id do pedido (orders.id) quando o evento é de pedido */
    private function process(?string $event, KiwifyPayload $p): ?int
    {
        if ($event === null) {
            return null; // assinaturas e afins: guardado, sem efeito
        }
        if ($event === KiwifyPayload::ABANDONED) {
            $this->lead($p);
            return null;
        }
        $orderId = $this->upsertOrder($event, $p);
        if ($event === 'compra_aprovada' && $orderId !== null && $this->delivery !== null) {
            $materials = Materials::forOrder($p->mainProduct(), $p->allProducts(), $this->kitIds, $this->oficinaIds);
            $this->delivery->queue($orderId, $p->email(), $p->name(), $materials);
        }
        if (in_array($event, ['pix_gerado', 'boleto_gerado'], true)) {
            $this->lead($p); // gerou Pix/boleto e pode não pagar: entra na recaptação (que ignora quem pagou)
        }
        return $orderId;
    }

    private function upsertOrder(string $status, KiwifyPayload $p): ?int
    {
        $kid = $p->orderId();
        if ($kid === null) {
            throw new \RuntimeException('Evento de pedido sem order_id');
        }
        $cur = $this->pdo->prepare('SELECT id, status FROM orders WHERE kiwify_order_id = ? FOR UPDATE');
        $cur->execute([$kid]);
        $row = $cur->fetch();
        $utm = $p->utm();
        $fields = [
            'product_id' => $p->productId(), 'product_name' => $p->productName(), 'amount_cents' => $p->amountCents(),
            'payment_method' => $p->paymentMethod(), 'name' => $p->name(), 'phone' => $p->phone(), 'email' => $p->email(),
            'bumps_json' => json_encode($p->productSummary(), JSON_UNESCAPED_UNICODE),
        ] + $utm;
        if ($status === 'compra_aprovada') {
            $fields['approved_at'] = $p->approvedAtUtc() ?? $this->sqlNow();
        }

        if (!$row) {
            $cols = array_keys($fields);
            $this->pdo->prepare(
                'INSERT INTO orders (kiwify_order_id, status, ' . implode(', ', $cols) . ', created_at) VALUES (?, ?, ' . implode(', ', array_fill(0, count($cols), '?')) . ', ?)'
            )->execute([$kid, $status, ...array_values($fields), $this->sqlNow()]);
            return (int) $this->pdo->lastInsertId();
        }

        // Completa dados que faltavam; status só sobe na ordem (evento fora de ordem não rebaixa).
        $set = [];
        $args = [];
        foreach ($fields as $col => $val) {
            if ($val !== null && $val !== '' && $val !== 0 && $val !== '[]') {
                $set[] = "{$col} = ?";
                $args[] = $val;
            }
        }
        if ((self::RANK[$status] ?? 0) >= (self::RANK[$row['status']] ?? 0)) {
            $set[] = 'status = ?';
            $args[] = $status;
        }
        if ($set) {
            $this->pdo->prepare('UPDATE orders SET ' . implode(', ', $set) . ' WHERE id = ?')->execute([...$args, $row['id']]);
        }
        return (int) $row['id'];
    }

    private function lead(KiwifyPayload $p): void
    {
        $phone = $p->phone();
        $email = $p->email();
        if ($phone === null && $email === null) {
            return;
        }
        $dup = $this->pdo->prepare(
            "SELECT COUNT(*) FROM leads WHERE source = 'abandono' AND created_at >= ? AND ((? IS NOT NULL AND phone_e164 = ?) OR (? IS NOT NULL AND email = ?))"
        );
        $dup->execute([gmdate('Y-m-d H:i:s', $this->now() - self::LEAD_DEDUP_SECONDS), $phone, $phone, $email, $email]);
        if ((int) $dup->fetchColumn() > 0) {
            return;
        }
        $utm = $p->utm();
        $this->pdo->prepare(
            "INSERT INTO leads (phone_e164, name, email, source, utm_source, utm_medium, utm_campaign, utm_content, utm_term, created_at)
             VALUES (?, ?, ?, 'abandono', ?, ?, ?, ?, ?, ?)"
        )->execute([$phone, $p->name(), $email, ...array_values($utm), $this->sqlNow()]);
    }

    /** Envia (ou reenvia) o Purchase de um pedido aprovado e registra o resultado no pedido. */
    public function sendPurchase(int $orderId): ?string
    {
        $o = $this->pdo->prepare("SELECT * FROM orders WHERE id = ? AND status = 'compra_aprovada' AND capi_sent_at IS NULL");
        $o->execute([$orderId]);
        $order = $o->fetch();
        if (!$order) {
            return null;
        }
        $error = $this->capi->sendPurchase($order);
        $this->pdo->prepare('UPDATE orders SET capi_sent_at = ?, capi_error = ? WHERE id = ?')
            ->execute([$error === null ? $this->sqlNow() : null, $error, $orderId]);
        return $error;
    }

    /** Reenvia Purchases pendentes dos últimos 7 dias (limite da Meta). @return array{sent:int,failed:int} */
    public function retryPurchases(): array
    {
        $ids = $this->pdo->prepare("SELECT id FROM orders WHERE status = 'compra_aprovada' AND capi_sent_at IS NULL AND approved_at >= ? ORDER BY id LIMIT 200");
        $ids->execute([gmdate('Y-m-d H:i:s', $this->now() - 7 * 86400)]);
        $r = ['sent' => 0, 'failed' => 0];
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->sendPurchase((int) $id) === null ? $r['sent']++ : $r['failed']++;
        }
        return $r;
    }
}
