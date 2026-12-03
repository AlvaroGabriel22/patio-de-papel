<?php
declare(strict_types=1);

namespace KitNatal\Kiwify;

use DateTimeImmutable;
use DateTimeZone;
use KitNatal\Support\Phone;

/**
 * Normaliza o JSON dos webhooks de venda da Kiwify.
 *
 * Confirmado na doc oficial (docs.kiwify.com.br → Receber e validar webhooks): order_id, order_status,
 * webhook_event_type, payment_method, approved_date (Brasília, "YYYY-MM-DD HH:mm").
 * NÃO documentado para webhooks: nomes do cliente/produto/valores/UTMs. Por isso aceitamos as duas grafias
 * vistas por aí (Customer/customer, Product/product, Commissions/payment, TrackingParameters/tracking).
 * Carrinho abandonado tem outro formato (sem webhook_event_type); também é lido de forma tolerante.
 * Na compra de teste conferimos os campos reais — o evento cru fica em webhook_events.
 */
final class KiwifyPayload
{
    /** webhook_event_type → nosso status de pedido */
    public const ORDER_EVENTS = [
        'order_approved' => 'compra_aprovada',
        'order_rejected' => 'compra_recusada',
        'order_refunded' => 'compra_reembolsada',
        'chargeback' => 'chargeback',
        'pix_created' => 'pix_gerado',
        'billet_created' => 'boleto_gerado',
    ];
    public const ABANDONED = 'carrinho_abandonado';

    /** @param array<string,mixed> $p */
    public function __construct(private readonly array $p)
    {
    }

    /** Evento normalizado: um dos valores de ORDER_EVENTS, carrinho_abandonado, ou null (ignorado). */
    public function event(): ?string
    {
        $type = $this->p['webhook_event_type'] ?? null;
        if (is_string($type)) {
            return self::ORDER_EVENTS[$type] ?? null; // assinaturas etc.: ignorados (o kit não é assinatura)
        }
        // Carrinho abandonado: sem webhook_event_type/order_status, com dados do carrinho.
        if (!isset($this->p['order_id']) && ($this->email() !== null || $this->phone() !== null)) {
            return self::ABANDONED;
        }
        return null;
    }

    public function orderId(): ?string
    {
        $id = $this->p['order_id'] ?? null;
        return is_scalar($id) && (string) $id !== '' ? substr((string) $id, 0, 64) : null;
    }

    /** Chave de idempotência: order_id + evento (doc oficial). Carrinho: id do carrinho ou hash do conteúdo. */
    public function idempotencyKey(string $rawBody): string
    {
        $event = $this->event() ?? 'ignored';
        if ($event === self::ABANDONED) {
            $id = $this->first(['id', 'cart_id', 'checkout_id']);
            return 'cart:' . ($id !== null ? substr($id, 0, 100) : sha1($rawBody));
        }
        return substr(($this->orderId() ?? sha1($rawBody)) . ':' . $event, 0, 160);
    }

    // ------------------------------------------------------------------ cliente

    /** @return array<string,mixed> */
    private function customer(): array
    {
        $c = $this->p['Customer'] ?? $this->p['customer'] ?? null;
        return is_array($c) ? $c : $this->p; // carrinho abandonado traz os dados na raiz
    }

    public function name(): ?string
    {
        $c = $this->customer();
        foreach (['full_name', 'name', 'first_name'] as $k) {
            if (is_string($c[$k] ?? null) && trim($c[$k]) !== '') {
                return mb_substr(trim(preg_replace('/\s+/', ' ', $c[$k]) ?? ''), 0, 120);
            }
        }
        return null;
    }

    public function email(): ?string
    {
        $e = $this->customer()['email'] ?? null;
        if (!is_string($e)) {
            return null;
        }
        $e = strtolower(trim($e));
        return filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 190 ? $e : null;
    }

    /** Telefone em E.164 (+55…), ou null. */
    public function phone(): ?string
    {
        $c = $this->customer();
        foreach (['mobile', 'phone', 'phone_number', 'cellphone'] as $k) {
            if (is_scalar($c[$k] ?? null) && ($e164 = Phone::toE164((string) $c[$k])) !== null) {
                return $e164;
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ produto e valor

    public function productId(): ?string
    {
        $prod = $this->p['Product'] ?? $this->p['product'] ?? null;
        $id = is_array($prod) ? ($prod['product_id'] ?? $prod['id'] ?? null) : ($this->p['product_id'] ?? null);
        return is_scalar($id) && (string) $id !== '' ? substr((string) $id, 0, 64) : null;
    }

    public function productName(): ?string
    {
        $prod = $this->p['Product'] ?? $this->p['product'] ?? null;
        $n = is_array($prod) ? ($prod['product_name'] ?? $prod['name'] ?? null) : ($this->p['product_name'] ?? null);
        return is_string($n) && $n !== '' ? mb_substr($n, 0, 190) : null;
    }

    /** Valor pago pelo comprador, em centavos (a Kiwify manda em centavos). */
    public function amountCents(): int
    {
        foreach (['Commissions', 'commissions', 'payment'] as $k) {
            $v = $this->p[$k]['charge_amount'] ?? null;
            if (is_numeric($v)) {
                return max(0, (int) $v);
            }
        }
        return 0;
    }

    public function paymentMethod(): ?string
    {
        $m = $this->p['payment_method'] ?? null;
        return is_string($m) ? substr($m, 0, 32) : null;
    }

    /** approved_date vem no horário de Brasília ("YYYY-MM-DD HH:mm"); devolvemos UTC. */
    public function approvedAtUtc(): ?string
    {
        $d = $this->p['approved_date'] ?? null;
        if (!is_string($d) || $d === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($d, new DateTimeZone('America/Sao_Paulo')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{utm_source:?string,utm_medium:?string,utm_campaign:?string,utm_content:?string,utm_term:?string} */
    public function utm(): array
    {
        $t = $this->p['TrackingParameters'] ?? $this->p['tracking'] ?? $this->p['tracking_parameters'] ?? [];
        $t = is_array($t) ? $t : [];
        $out = [];
        foreach (['utm_source' => 120, 'utm_medium' => 120, 'utm_campaign' => 190, 'utm_content' => 190, 'utm_term' => 190] as $k => $max) {
            $v = $t[$k] ?? null;
            $out[$k] = is_scalar($v) && (string) $v !== '' ? mb_substr((string) $v, 0, $max) : null;
        }
        return $out;
    }

    /** @return array{product_id:?string,product_name:?string} */
    public function mainProduct(): array
    {
        return ['product_id' => $this->productId(), 'product_name' => $this->productName()];
    }

    /**
     * Todos os produtos do pedido: o principal e qualquer item/bump que venha dentro do JSON.
     * A doc da Kiwify não descreve como o order bump aparece no webhook, então procuramos em todo o payload
     * objetos com product_id/product_name (ou id/name dentro de chaves com "bump", "product", "item").
     * Se o bump vier como pedido separado, ele é o produto principal desse outro pedido.
     * @return list<array{product_id:?string,product_name:?string}>
     */
    public function allProducts(): array
    {
        $found = [$this->mainProduct()];
        $walk = static function (mixed $node, string $parentKey) use (&$walk, &$found): void {
            if (!is_array($node)) {
                return;
            }
            $looksLikeProduct = isset($node['product_id']) || isset($node['product_name'])
                || (preg_match('/bump|product|item/i', $parentKey) && (isset($node['id']) || isset($node['name'])));
            if ($looksLikeProduct && !array_is_list($node)) {
                $id = $node['product_id'] ?? $node['id'] ?? null;
                $name = $node['product_name'] ?? $node['name'] ?? null;
                $found[] = [
                    'product_id' => is_scalar($id) && (string) $id !== '' ? substr((string) $id, 0, 64) : null,
                    'product_name' => is_string($name) && $name !== '' ? mb_substr($name, 0, 190) : null,
                ];
            }
            foreach ($node as $k => $child) {
                $walk($child, is_string($k) ? $k : $parentKey);
            }
        };
        $walk($this->p, '');
        $unique = [];
        foreach ($found as $f) {
            if ($f['product_id'] !== null || $f['product_name'] !== null) {
                $unique[($f['product_id'] ?? '') . '|' . ($f['product_name'] ?? '')] = $f;
            }
        }
        return array_values($unique);
    }

    /** @return array<string,mixed> resumo do produto para orders.bumps_json */
    public function productSummary(): array
    {
        return array_filter(['product_id' => $this->productId(), 'product_name' => $this->productName(), 'products' => count($all = $this->allProducts()) > 1 ? $all : null], static fn ($v) => $v !== null);
    }

    /** @param list<string> $keys */
    private function first(array $keys): ?string
    {
        foreach ($keys as $k) {
            if (is_scalar($this->p[$k] ?? null) && (string) $this->p[$k] !== '') {
                return (string) $this->p[$k];
            }
        }
        return null;
    }
}
