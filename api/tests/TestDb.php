<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Migrator;
use PDO;
use RuntimeException;
use Throwable;

/** Banco de integração. Recria tudo do zero — por isso SÓ aceita banco com nome terminado em "_test". */
final class TestDb
{
    public static function fresh(): ?PDO
    {
        $name = getenv('TEST_DB_NAME') ?: 'kit_natal_test';
        if (!str_ends_with($name, '_test')) {
            throw new RuntimeException("Recusado: TEST_DB_NAME='{$name}' não termina em _test.");
        }
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST') ?: (getenv('DB_HOST') ?: '127.0.0.1'), getenv('TEST_DB_PORT') ?: (getenv('DB_PORT') ?: '3306'), $name),
                getenv('TEST_DB_USER') ?: 'kit',
                getenv('TEST_DB_PASS') ?: 'kit_local_only',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
            );
        } catch (Throwable) {
            return null;
        }
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $pdo->exec("DROP TABLE `{$t}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        Migrator::migrate($pdo, dirname(__DIR__) . '/migrations');
        Migrator::seed($pdo, dirname(__DIR__) . '/seeds/offer.php');
        return $pdo;
    }
}
