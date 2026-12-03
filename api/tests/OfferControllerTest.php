<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\App;
use KitNatal\Http\Request;
use KitNatal\Offer\OfferRepository;
use PHPUnit\Framework\TestCase;

final class OfferControllerTest extends TestCase
{
    /** @param array<string,mixed> $offerOverrides */
    private function repo(array $offerOverrides = [], bool $found = true): OfferRepository
    {
        return new class ($offerOverrides, $found) implements OfferRepository {
            /** @var list<string> */
            public array $slugs = [];

            /** @param array<string,mixed> $o */
            public function __construct(private array $o, private bool $found)
            {
            }

            public function findActive(string $slug): ?array
            {
                $this->slugs[] = $slug;
                if (!$this->found) {
                    return null;
                }
                return [
                    'offer' => $this->o + [
                        'id' => 1, 'slug' => $slug, 'title' => 'Kit', 'price_cents' => '1990', 'compare_cents' => '4700',
                        'discount_enabled' => '1', 'checkout_url' => 'https://pay.kiwify.com.br/x',
                        'countdown_until' => '2026-12-25 02:59:59', 'updated_at' => '2026-11-27 10:00:00',
                    ],
                    'blocks' => [['type' => 'hero', 'json' => '{"headline":"Olá"}', 'sort' => 10]],
                    'days' => [['day_num' => '1', 'title' => 'Estrela', 'skill' => 'Cores', 'learns' => 'Cores primárias', 'preview_image' => null]],
                ];
            }
        };
    }

    /** @return array<string,mixed> */
    private function get(OfferRepository $repo, string $path = '/api/public/offer', array $query = []): array
    {
        $res = App::router(fn () => throw new \LogicException('sem banco'), [], null, fn () => $repo)->dispatch(new Request('GET', $path, $query));
        return ['status' => $res->status, 'headers' => $res->headers, 'json' => json_decode($res->body, true)];
    }

    public function testReturnsPublicOfferJson(): void
    {
        $r = $this->get($this->repo());
        self::assertSame(200, $r['status']);
        self::assertSame('public, max-age=60', $r['headers']['Cache-Control']);
        self::assertSame(1990, $r['json']['price_cents']);
        self::assertSame(4700, $r['json']['compare_cents']);
        self::assertSame('2026-12-25T02:59:59Z', $r['json']['countdown_until']);
        self::assertSame([['type' => 'hero', 'data' => ['headline' => 'Olá']]], $r['json']['blocks']);
        self::assertSame(['day' => 1, 'title' => 'Estrela', 'skill' => 'Cores', 'learns' => 'Cores primárias', 'image' => null], $r['json']['days'][0]);
        self::assertArrayNotHasKey('id', $r['json']);
    }

    public function testUsesDefaultSlug(): void
    {
        $repo = $this->repo();
        $this->get($repo);
        self::assertSame(['kit-natal-20-dias'], $repo->slugs);
    }

    public function testHidesCompareWhenDiscountDisabled(): void
    {
        self::assertNull($this->get($this->repo(['discount_enabled' => '0']))['json']['compare_cents']);
    }

    public function testHidesCompareWhenNotHigherThanPrice(): void
    {
        self::assertNull($this->get($this->repo(['compare_cents' => '1990']))['json']['compare_cents']);
    }

    public function testNullCountdown(): void
    {
        self::assertNull($this->get($this->repo(['countdown_until' => null]))['json']['countdown_until']);
    }

    public function testRejectsInvalidSlug(): void
    {
        self::assertSame(400, $this->get($this->repo(), '/api/public/offer', ['slug' => '../etc'])['status']);
    }

    public function testNotFound(): void
    {
        self::assertSame(404, $this->get($this->repo([], false))['status']);
    }
}
