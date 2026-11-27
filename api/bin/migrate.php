<?php
declare(strict_types=1);

/**
 * Uso: php api/bin/migrate.php [--seed]
 * Aplica api/migrations/*.sql em ordem (controle em schema_migrations) e, com --seed,
 * insere a oferta inicial se ela ainda não existir.
 */

use KitNatal\Db;
use KitNatal\Env;

spl_autoload_register(static function (string $class): void {
    $prefix = 'KitNatal\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

Env::load(getenv('APP_ENV_FILE') ?: dirname(__DIR__, 2) . '/.env');
$pdo = Db::pdo();

$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
  name VARCHAR(190) PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(dirname(__DIR__) . '/migrations/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    $sql = (string) file_get_contents($file);
    // DDL no MySQL faz commit implícito; executamos instrução por instrução.
    foreach (array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', preg_replace('/^--.*$/m', '', $sql)) ?: [])) as $stmt) {
        $pdo->exec($stmt);
    }
    $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
    echo "migrated: {$name}\n";
}

if (in_array('--seed', $argv, true)) {
    /** @var array{offer:array<string,mixed>,blocks:list<array{type:string,data:array<mixed>}>,days:list<array<string,mixed>>} $seed */
    $seed = require dirname(__DIR__) . '/seeds/offer.php';
    $exists = $pdo->prepare('SELECT id FROM offers WHERE slug = ?');
    $exists->execute([$seed['offer']['slug']]);
    if ($exists->fetchColumn()) {
        echo "seed: oferta '{$seed['offer']['slug']}' já existe, nada a fazer\n";
        exit(0);
    }

    $pdo->beginTransaction();
    $o = $seed['offer'];
    $pdo->prepare('INSERT INTO offers (slug, title, price_cents, compare_cents, discount_enabled, checkout_url, countdown_until, active)
                   VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
        ->execute([$o['slug'], $o['title'], $o['price_cents'], $o['compare_cents'], $o['discount_enabled'], $o['checkout_url'], $o['countdown_until']]);
    $offerId = (int) $pdo->lastInsertId();

    $ins = $pdo->prepare('INSERT INTO offer_blocks (offer_id, type, json, sort) VALUES (?, ?, ?, ?)');
    foreach ($seed['blocks'] as $i => $b) {
        $ins->execute([$offerId, $b['type'], json_encode($b['data'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ($i + 1) * 10]);
    }
    $ins = $pdo->prepare('INSERT INTO days (offer_id, day_num, title, skill, learns, preview_image) VALUES (?, ?, ?, ?, ?, NULL)');
    foreach ($seed['days'] as $d) {
        $ins->execute([$offerId, $d['day'], $d['title'], $d['skill'], $d['learns']]);
    }
    $pdo->commit();
    echo "seed: oferta criada (id {$offerId}) com " . count($seed['blocks']) . " blocos e " . count($seed['days']) . " dias\n";
}
