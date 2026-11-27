<?php
declare(strict_types=1);

namespace KitNatal\Offer;

interface OfferRepository
{
    /**
     * Oferta ativa pelo slug, já com blocos e dias.
     * @return array{offer:array<string,mixed>,blocks:list<array<string,mixed>>,days:list<array<string,mixed>>}|null
     */
    public function findActive(string $slug): ?array;
}
