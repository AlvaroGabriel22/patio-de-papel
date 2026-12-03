<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** Segredo ASCII "12345678901234567890" da RFC 6238, em base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /** Vetores da RFC 6238 (SHA-1), truncados para 6 dígitos. @return list<array{int,string}> */
    public static function rfcVectors(): array
    {
        return [[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']];
    }

    #[DataProvider('rfcVectors')]
    public function testMatchesRfc6238(int $time, string $expected): void
    {
        self::assertSame($expected, Totp::code(self::RFC_SECRET, $time));
    }

    public function testBase32RoundTrip(): void
    {
        $bytes = random_bytes(20);
        self::assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        self::assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
    }

    public function testVerifyAcceptsOneStepOfClockDrift(): void
    {
        $t = 1_800_000_000;
        $prev = Totp::code(self::RFC_SECRET, $t - 30);
        self::assertSame(intdiv($t, 30) - 1, Totp::verify(self::RFC_SECRET, $prev, $t));
        self::assertNull(Totp::verify(self::RFC_SECRET, Totp::code(self::RFC_SECRET, $t - 90), $t));
    }

    public function testVerifyRejectsReplay(): void
    {
        $t = 1_800_000_000;
        $code = Totp::code(self::RFC_SECRET, $t);
        $step = Totp::verify(self::RFC_SECRET, $code, $t);
        self::assertNotNull($step);
        self::assertNull(Totp::verify(self::RFC_SECRET, $code, $t, $step));
    }

    public function testVerifyRejectsGarbage(): void
    {
        self::assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', 59));
        self::assertNull(Totp::verify(self::RFC_SECRET, '12345', 59));
        self::assertSame(1, Totp::verify(self::RFC_SECRET, '287 082', 59));
    }

    public function testUriForAuthenticatorApps(): void
    {
        $uri = Totp::uri('ABC', 'eu@x.com', 'Kit Natal');
        self::assertStringStartsWith('otpauth://totp/Kit%20Natal:eu%40x.com?secret=ABC&issuer=Kit%20Natal', $uri);
    }
}
