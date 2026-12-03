<?php
declare(strict_types=1);

namespace KitNatal;

use PDO;

final class Migrator
{
    /** @return list<string> migrations aplicadas agora */
    public static function migrate(PDO $pdo, string $dir): array
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
          name VARCHAR(190) PRIMARY KEY,
          applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = array_merge(glob($dir . '/*.sql') ?: [], glob($dir . '/*.php') ?: []);
        usort($files, static fn ($a, $b) => strcmp(basename($a), basename($b)));
        $done = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            if (str_ends_with($name, '.php')) {
                // Migration em PHP: o arquivo devolve function (PDO $pdo, string $apiDir): void
                (require $file)($pdo, dirname($dir));
            } else {
                $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents($file)) ?? '';
                // DDL no MySQL faz commit implícito; executamos instrução por instrução.
                foreach (array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql) ?: [])) as $stmt) {
                    $pdo->exec($stmt);
                }
            }
            $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
            $done[] = $name;
        }
        return $done;
    }

    /**
     * Insere a oferta do seed se ela ainda não existir.
     * @return int|null id da oferta criada (null se já existia)
     */
    public static function seed(PDO $pdo, string $file): ?int
    {
        /** @var array{offer:array<string,mixed>,blocks:list<array{type:string,data:array<mixed>}>,days:list<array<string,mixed>>} $seed */
        $seed = require $file;
        $exists = $pdo->prepare('SELECT id FROM offers WHERE slug = ?');
        $exists->execute([$seed['offer']['slug']]);
        if ($exists->fetchColumn()) {
            return null;
        }
        $pdo->beginTransaction();
        $o = $seed['offer'];
        $pdo->prepare('INSERT INTO offers (slug, title, price_cents, compare_cents, discount_enabled, checkout_url, countdown_until, active)
                       VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
            ->execute([$o['slug'], $o['title'], $o['price_cents'], $o['compare_cents'], $o['discount_enabled'], $o['checkout_url'], $o['countdown_until']]);
        $offerId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO offer_blocks (offer_id, type, json, sort) VALUES (?, ?, ?, ?)');
        foreach ($seed['blocks'] as $i => $b) {
            $sort = $b['type'] === 'popup' ? 900 : ($i + 1) * 10;
            $ins->execute([$offerId, $b['type'], json_encode($b['data'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $sort]);
        }
        $ins = $pdo->prepare('INSERT INTO days (offer_id, day_num, title, skill, learns, preview_image) VALUES (?, ?, ?, ?, ?, NULL)');
        foreach ($seed['days'] as $d) {
            $ins->execute([$offerId, $d['day'], $d['title'], $d['skill'], $d['learns']]);
        }
        $pdo->commit();
        return $offerId;
    }
}
