<?php
declare(strict_types=1);

namespace KitNatal\Leads;

/**
 * Link de download do brinde: {lead}.{expira}.{assinatura}. Assinado com a APP_KEY (HMAC-SHA256),
 * então só quem deixou o WhatsApp no popup recebe um link válido, e ele expira.
 */
final class GiftLink
{
    public const TTL = 86400;

    public function __construct(private readonly string $appKey)
    {
    }

    private function sign(int $leadId, int $expires): string
    {
        return substr(hash_hmac('sha256', "gift|{$leadId}|{$expires}", 'gift-link|' . $this->appKey), 0, 32);
    }

    public function make(int $leadId, int $now): string
    {
        $exp = $now + self::TTL;
        return "{$leadId}.{$exp}." . $this->sign($leadId, $exp);
    }

    /** Devolve o id do lead se o token é válido e não venceu. */
    public function verify(string $token, int $now): ?int
    {
        if ($this->appKey === '' || !preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        [, $lead, $exp, $sig] = $m;
        if ((int) $exp < $now || !hash_equals($this->sign((int) $lead, (int) $exp), $sig)) {
            return null;
        }
        return (int) $lead;
    }
}
