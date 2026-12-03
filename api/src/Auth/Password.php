<?php
declare(strict_types=1);

namespace KitNatal\Auth;

use InvalidArgumentException;

final class Password
{
    public const MIN_LENGTH = 12;

    public static function hash(string $password): string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            throw new InvalidArgumentException('A senha precisa ter pelo menos ' . self::MIN_LENGTH . ' caracteres.');
        }
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** Hash válido usado quando o e-mail não existe, para o tempo de resposta não revelar contas. */
    public static function dummyHash(): string
    {
        static $hash = null;
        return $hash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID);
    }
}
