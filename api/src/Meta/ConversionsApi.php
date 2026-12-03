<?php
declare(strict_types=1);

namespace KitNatal\Meta;

use KitNatal\Support\HttpClient;

/**
 * Conversions API da Meta (evento Purchase no servidor, a partir do webhook de compra aprovada).
 * Dados pessoais vão com SHA-256, como a Meta exige. event_id = order_id da Kiwify (deduplicação).
 */
final class ConversionsApi
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $pixelId,
        private readonly string $token,
        private readonly string $siteUrl,
        private readonly string $graphVersion = 'v23.0',
        private readonly string $testEventCode = '',
    ) {
    }

    public function enabled(): bool
    {
        return $this->pixelId !== '' && $this->token !== '';
    }

    public static function hash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        return hash('sha256', mb_strtolower(trim($value)));
    }

    /**
     * @param array<string,mixed> $order linha de orders
     * @return array<string,mixed>
     */
    public function purchaseEvent(array $order): array
    {
        $name = trim((string) ($order['name'] ?? ''));
        $parts = $name !== '' ? preg_split('/\s+/', $name) : [];
        $phone = preg_replace('/\D/', '', (string) ($order['phone'] ?? '')) ?: null; // 55DDDNÚMERO, sem "+"
        $time = isset($order['approved_at']) && $order['approved_at'] ? (int) strtotime($order['approved_at'] . ' UTC') : time();

        $user = array_filter([
            'em' => self::wrap(self::hash($order['email'] ?? null)),
            'ph' => self::wrap($phone ? hash('sha256', $phone) : null),
            'fn' => self::wrap(self::hash($parts[0] ?? null)),
            'ln' => self::wrap(count($parts) > 1 ? self::hash((string) end($parts)) : null),
            'country' => self::wrap(hash('sha256', 'br')),
            'external_id' => self::wrap(self::hash($order['email'] ?? null)),
        ]);

        return [
            'event_name' => 'Purchase',
            'event_time' => $time,
            'event_id' => (string) $order['kiwify_order_id'],
            'action_source' => 'website',
            'event_source_url' => $this->siteUrl,
            'user_data' => $user,
            'custom_data' => array_filter([
                'currency' => 'BRL',
                'value' => round(((int) ($order['amount_cents'] ?? 0)) / 100, 2),
                'order_id' => (string) $order['kiwify_order_id'],
                'content_type' => 'product',
                'content_ids' => !empty($order['product_id']) ? [(string) $order['product_id']] : null,
                'content_name' => $order['product_name'] ?? null,
            ], static fn ($v) => $v !== null),
        ];
    }

    /**
     * Envia o Purchase. Devolve null se deu certo ou a mensagem de erro.
     * @param array<string,mixed> $order
     */
    public function sendPurchase(array $order): ?string
    {
        if (!$this->enabled()) {
            return 'META_PIXEL_ID/META_CAPI_TOKEN não configurados';
        }
        $body = ['data' => [$this->purchaseEvent($order)], 'access_token' => $this->token];
        if ($this->testEventCode !== '') {
            $body['test_event_code'] = $this->testEventCode;
        }
        try {
            $res = $this->http->postJson(sprintf('https://graph.facebook.com/%s/%s/events', $this->graphVersion, rawurlencode($this->pixelId)), $body, [], 10);
        } catch (\Throwable $e) {
            return mb_substr('Meta indisponível: ' . $e->getMessage(), 0, 500);
        }
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return null;
        }
        $msg = json_decode($res['body'], true)['error']['message'] ?? '';
        return mb_substr("Meta respondeu HTTP {$res['status']} {$msg}", 0, 500);
    }

    /** @return list<string>|null */
    private static function wrap(?string $hash): ?array
    {
        return $hash === null ? null : [$hash];
    }
}
