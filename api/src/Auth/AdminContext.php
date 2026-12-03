<?php
declare(strict_types=1);

namespace KitNatal\Auth;

/** Quem está fazendo a requisição no painel (vai para o audit_log). */
final class AdminContext
{
    public function __construct(public readonly int $adminId, public readonly string $ip)
    {
    }
}
