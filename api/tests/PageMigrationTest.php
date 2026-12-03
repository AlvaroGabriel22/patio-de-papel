<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/** Migration 006: troca a página só se o conteúdo ainda for o original; preserva edições e o popup. */
final class PageMigrationTest extends TestCase
{
    private static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = TestDb::fresh();
    }

    protected function setUp(): void
    {
        if (self::$pdo === null) {
            self::markTestSkipped('MySQL de teste indisponível.');
        }
    }

    private function oldPage(string $headline): int
    {
        $pdo = self::$pdo;
        $pdo->exec("INSERT INTO offers (slug, title, price_cents, checkout_url) VALUES ('t-" . bin2hex(random_bytes(4)) . "', 'X', 1799, 'https://pay.kiwify.com.br/x')");
        $id = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO offer_blocks (offer_id, type, json, sort) VALUES (?, ?, ?, ?)');
        $ins->execute([$id, 'hero', json_encode(['headline' => $headline, 'cta' => 'Comprar']), 10]);
        $ins->execute([$id, 'calendar', json_encode(['title' => 'Portinhas']), 20]);
        $ins->execute([$id, 'faq', json_encode(['title' => 'Minhas dúvidas', 'items' => []]), 100]);
        $ins->execute([$id, 'popup', json_encode(['title' => 'Popup editado']), 900]);
        return $id;
    }

    /** @return array<string,array<string,mixed>> */
    private function blocks(int $offerId): array
    {
        $stmt = self::$pdo->prepare('SELECT type, json FROM offer_blocks WHERE offer_id = ? ORDER BY sort');
        $stmt->execute([$offerId]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['type']] = json_decode($r['json'], true);
        }
        return $out;
    }

    private function run006(): void
    {
        (require dirname(__DIR__) . '/migrations/006_pagina_kits.php')(self::$pdo, dirname(__DIR__));
    }

    public function testUntouchedPageIsReplacedButPopupKept(): void
    {
        $id = $this->oldPage('20 dias de Natal com uma atividade nova por dia');
        $this->run006();
        $b = $this->blocks($id);
        self::assertSame(['hero', 'pains', 'kits', 'moments', 'audience', 'gallery', 'how', 'bump', 'proofs', 'pricing', 'guarantee', 'faq', 'popup'], array_keys($b));
        self::assertSame('O Natal inteiro para imprimir', $b['hero']['headline']);
        self::assertCount(7, $b['kits']['items']);
        self::assertSame('Popup editado', $b['popup']['title'], 'popup não é tocado');
    }

    public function testEditedPageKeepsEditsAndOnlyGainsNewBlocks(): void
    {
        $id = $this->oldPage('Meu título editado no painel');
        $this->run006();
        $b = $this->blocks($id);
        self::assertSame('Meu título editado no painel', $b['hero']['headline']);
        self::assertSame('Minhas dúvidas', $b['faq']['title']);
        self::assertArrayNotHasKey('calendar', $b, 'calendário de portinhas sai');
        self::assertArrayHasKey('kits', $b);
        self::assertArrayHasKey('moments', $b);
        self::assertArrayHasKey('bump', $b);

        $this->run006(); // rodar de novo não duplica
        $count = self::$pdo->prepare("SELECT COUNT(*) FROM offer_blocks WHERE offer_id = ? AND type = 'kits'");
        $count->execute([$id]);
        self::assertSame(1, (int) $count->fetchColumn());
    }
}
