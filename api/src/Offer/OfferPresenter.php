<?php
declare(strict_types=1);

namespace KitNatal\Offer;

use DateTimeImmutable;
use DateTimeZone;

/** Converte as linhas do banco no JSON público da oferta. */
final class OfferPresenter
{
    /**
     * @param array{offer:array<string,mixed>,blocks:list<array<string,mixed>>,days:list<array<string,mixed>>} $row
     * @return array<string,mixed>
     */
    public static function toPublic(array $row): array
    {
        $o = $row['offer'];
        $discount = (bool) (int) $o['discount_enabled'];
        $compare = $o['compare_cents'] !== null ? (int) $o['compare_cents'] : null;
        $price = (int) $o['price_cents'];

        $blocks = [];
        foreach ($row['blocks'] as $b) {
            $data = is_string($b['json']) ? json_decode($b['json'], true) : $b['json'];
            $blocks[] = ['type' => (string) $b['type'], 'data' => is_array($data) ? $data : []];
        }

        $days = array_map(static fn (array $d): array => [
            'day' => (int) $d['day_num'],
            'title' => (string) $d['title'],
            'skill' => (string) $d['skill'],
            'learns' => (string) ($d['learns'] ?? ''),
            'image' => $d['preview_image'] !== null && $d['preview_image'] !== '' ? (string) $d['preview_image'] : null,
        ], $row['days']);

        return [
            'slug' => (string) $o['slug'],
            'title' => (string) $o['title'],
            'price_cents' => $price,
            // Preço "de" só aparece com desconto ligado e se for maior que o preço atual
            'compare_cents' => $discount && $compare !== null && $compare > $price ? $compare : null,
            'checkout_url' => (string) $o['checkout_url'],
            'countdown_until' => self::isoUtc($o['countdown_until'] ?? null),
            'blocks' => $blocks,
            'days' => $days,
            'updated_at' => self::isoUtc($o['updated_at'] ?? null),
        ];
    }

    private static function isoUtc(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
        return $dt->format('Y-m-d\TH:i:s\Z');
    }
}
