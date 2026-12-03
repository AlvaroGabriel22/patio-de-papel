<?php
declare(strict_types=1);

namespace KitNatal\Delivery;

/**
 * Link de download de um material: {pedido}.{material}.{expira}.{assinatura}
 * HMAC-SHA256 com DOWNLOAD_SIGNING_SECRET. Vale 30 dias. Pedido "t…" = e-mail de teste (sem pedido no banco).
 */
final class DownloadLink
{
    public const TTL = 30 * 86400;

    public function __construct(private readonly string $secret)
    {
    }

    public function enabled(): bool
    {
        return strlen($this->secret) >= 32;
    }

    private function sign(string $order, string $slug, int $exp): string
    {
        return substr(hash_hmac('sha256', "download|{$order}|{$slug}|{$exp}", $this->secret), 0, 40);
    }

    public function make(string $order, string $slug, int $now): string
    {
        $exp = $now + self::TTL;
        return "{$order}.{$slug}.{$exp}." . $this->sign($order, $slug, $exp);
    }

    /** @return array{order:string,slug:string}|null */
    public function verify(string $token, int $now): ?array
    {
        if (!$this->enabled() || !preg_match('/^(\d{1,10}|t[a-f0-9]{8})\.([a-z0-9-]{3,60})\.(\d{10})\.([a-f0-9]{40})$/', $token, $m)) {
            return null;
        }
        [, $order, $slug, $exp, $sig] = $m;
        if ((int) $exp < $now || !hash_equals($this->sign($order, $slug, (int) $exp), $sig)) {
            return null;
        }
        return ['order' => $order, 'slug' => $slug];
    }
}
