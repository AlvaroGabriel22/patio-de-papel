<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Content\BlockSchema;
use PHPUnit\Framework\TestCase;

final class BlockSchemaTest extends TestCase
{
    public function testSeedBlocksAreValid(): void
    {
        $seed = require dirname(__DIR__) . '/seeds/offer.php';
        foreach ($seed['blocks'] as $b) {
            [, $errors] = BlockSchema::validate($b['type'], $b['data']);
            self::assertSame([], $errors, "bloco {$b['type']}");
        }
    }

    public function testRequiredAndMaxLength(): void
    {
        [, $errors] = BlockSchema::validate('hero', ['headline' => '', 'cta' => str_repeat('x', 61)]);
        self::assertSame('Obrigatório.', $errors['headline']);
        self::assertStringContainsString('60', $errors['cta']);
    }

    public function testDropsUnknownFieldsAndControlChars(): void
    {
        [$clean, $errors] = BlockSchema::validate('guarantee', ['title' => " Garantia\x07 ", 'text' => "linha 1\r\nlinha 2", 'hack' => '<script>']);
        self::assertSame([], $errors);
        self::assertSame(['title' => 'Garantia', 'text' => "linha 1\nlinha 2"], $clean);
    }

    public function testImagesMustBeUploadedMedia(): void
    {
        [, $errors] = BlockSchema::validate('hero', ['headline' => 'a', 'cta' => 'b', 'image' => 'https://evil.example/x.png']);
        self::assertArrayHasKey('image', $errors);
        [$clean, $errors] = BlockSchema::validate('hero', ['headline' => 'a', 'cta' => 'b', 'image' => '/api/public/media/' . str_repeat('a', 32) . '.webp']);
        self::assertSame([], $errors);
        self::assertSame('/api/public/media/' . str_repeat('a', 32) . '.webp', $clean['image']);
    }

    public function testNestedItemsAreValidatedWithPaths(): void
    {
        [, $errors] = BlockSchema::validate('faq', ['title' => 'FAQ', 'items' => [['q' => 'ok?', 'a' => 'sim'], ['q' => '', 'a' => 'x']]]);
        self::assertSame(['items.1.q' => 'Obrigatório.'], $errors);
    }

    public function testMaxItems(): void
    {
        [, $errors] = BlockSchema::validate('hero', ['headline' => 'a', 'cta' => 'b', 'trust' => ['1', '2', '3', '4', '5']]);
        self::assertArrayHasKey('trust', $errors);
    }

    public function testHighlightMustBeInsideHeadline(): void
    {
        [, $errors] = BlockSchema::validate('hero', ['headline' => '20 dias de Natal', 'highlight' => 'Páscoa', 'cta' => 'x']);
        self::assertArrayHasKey('highlight', $errors);
    }

    public function testSelectOptions(): void
    {
        [, $errors] = BlockSchema::validate('skills', ['title' => 't', 'items' => [['icon' => 'rocket', 'title' => 'x']]]);
        self::assertArrayHasKey('items.0.icon', $errors);
    }
}
