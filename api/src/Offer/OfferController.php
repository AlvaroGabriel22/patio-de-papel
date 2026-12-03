<?php
declare(strict_types=1);

namespace KitNatal\Offer;

use KitNatal\Http\Request;
use KitNatal\Http\Response;

final class OfferController
{
    public const DEFAULT_SLUG = 'kit-natal-20-dias';
    public const CACHE_SECONDS = 60;

    /** @param array<string,mixed> $extra dados públicos somados à resposta (ex.: ID do Pixel) */
    public function __construct(private readonly OfferRepository $repo, private readonly array $extra = [])
    {
    }

    public function show(Request $request): Response
    {
        $slug = $request->query['slug'] ?? self::DEFAULT_SLUG;
        if (!preg_match('/^[a-z0-9-]{1,64}$/', $slug)) {
            return Response::error(400, 'invalid_slug', 'Slug inválido.');
        }
        $row = $this->repo->findActive($slug);
        if ($row === null) {
            return Response::error(404, 'offer_not_found', 'Oferta não encontrada.');
        }
        // Cache de 60 s: mudanças no painel aparecem no site em até 1 minuto.
        return Response::json(OfferPresenter::toPublic($row) + $this->extra, 200, [
            'Cache-Control' => 'public, max-age=' . self::CACHE_SECONDS,
        ]);
    }
}
