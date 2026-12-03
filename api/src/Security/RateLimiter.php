<?php
declare(strict_types=1);

namespace KitNatal\Security;

use PDO;

/** Janela fixa por "bucket" (ex.: login:ip:1.2.3.4) guardada no MySQL — funciona em hospedagem compartilhada. */
final class RateLimiter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Registra uma tentativa. Devolve false se o limite da janela foi excedido. */
    public function hit(string $bucket, int $limit, int $windowSeconds, ?int $now = null): bool
    {
        $now ??= time();
        $bucket = substr($bucket, 0, 190);
        $nowSql = gmdate('Y-m-d H:i:s', $now);
        $cutoff = gmdate('Y-m-d H:i:s', $now - $windowSeconds);

        // Upsert atômico: zera a janela se ela expirou, senão incrementa.
        $this->pdo->prepare(
            'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (:b, 1, :now)
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start < :cutoff, 1, hits + 1),
               window_start = IF(window_start < :cutoff2, :now2, window_start)'
        )->execute(['b' => $bucket, 'now' => $nowSql, 'cutoff' => $cutoff, 'cutoff2' => $cutoff, 'now2' => $nowSql]);

        $stmt = $this->pdo->prepare('SELECT hits FROM rate_limits WHERE bucket = ?');
        $stmt->execute([$bucket]);
        return (int) $stmt->fetchColumn() <= $limit;
    }
}
