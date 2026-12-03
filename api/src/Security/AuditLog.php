<?php
declare(strict_types=1);

namespace KitNatal\Security;

use PDO;

final class AuditLog
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed>|null $diff */
    public function log(?int $adminId, string $action, ?array $diff, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO audit_log (admin_id, action, diff_json, ip) VALUES (?, ?, ?, ?)')
            ->execute([
                $adminId,
                substr($action, 0, 64),
                $diff === null ? null : json_encode($diff, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                substr($ip, 0, 45),
            ]);
    }

    /**
     * Só os campos que mudaram: {campo: {from, to}}.
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     * @return array<string,array{from:mixed,to:mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $out = [];
        foreach ($after as $k => $v) {
            $old = $before[$k] ?? null;
            if (self::normalize($old) !== self::normalize($v)) {
                $out[$k] = ['from' => $old, 'to' => $v];
            }
        }
        return $out;
    }

    private static function normalize(mixed $v): string
    {
        if (is_bool($v)) {
            $v = (int) $v;
        }
        return is_array($v) ? (string) json_encode($v) : (string) $v;
    }
}
