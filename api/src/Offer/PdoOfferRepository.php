<?php
declare(strict_types=1);

namespace KitNatal\Offer;

use PDO;

final class PdoOfferRepository implements OfferRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findActive(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, slug, title, price_cents, compare_cents, discount_enabled, checkout_url,
                    countdown_until, updated_at
               FROM offers WHERE slug = :slug AND active = 1 LIMIT 1'
        );
        $stmt->execute(['slug' => $slug]);
        $offer = $stmt->fetch();
        if (!$offer) {
            return null;
        }

        $blocks = $this->pdo->prepare('SELECT type, json, sort FROM offer_blocks WHERE offer_id = :id ORDER BY sort, id');
        $blocks->execute(['id' => $offer['id']]);

        $days = $this->pdo->prepare(
            'SELECT day_num, title, skill, learns, preview_image FROM days WHERE offer_id = :id ORDER BY day_num'
        );
        $days->execute(['id' => $offer['id']]);

        $blocks = $blocks->fetchAll();
        // O popup promete um PDF: sem brinde configurado (aba WhatsApp), ele não vai para a página.
        if (\KitNatal\Leads\LeadsController::giftFile($this->pdo) === null) {
            $blocks = array_values(array_filter($blocks, static fn ($b) => $b['type'] !== 'popup'));
        }

        return ['offer' => $offer, 'blocks' => $blocks, 'days' => $days->fetchAll()];
    }
}
