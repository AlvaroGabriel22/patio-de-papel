<?php
declare(strict_types=1);

/**
 * Uso: php api/bin/migrate.php [--seed]
 * Aplica api/migrations/*.sql em ordem (controle em schema_migrations) e, com --seed,
 * insere a oferta inicial se ela ainda não existir.
 */

use KitNatal\Db;
use KitNatal\Migrator;

require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = Db::pdo();
foreach (Migrator::migrate($pdo, dirname(__DIR__) . '/migrations') as $name) {
    echo "migrated: {$name}\n";
}
if (in_array('--seed', $argv, true)) {
    $id = Migrator::seed($pdo, dirname(__DIR__) . '/seeds/offer.php');
    echo $id ? "seed: oferta criada (id {$id})\n" : "seed: oferta já existe, nada a fazer\n";
}
