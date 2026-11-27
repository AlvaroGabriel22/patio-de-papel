<?php
declare(strict_types=1);

namespace KitNatal\Support;

/**
 * Normalização de telefone brasileiro para E.164 (+55DDNNNNNNNNN).
 * Aceita celular (9 dígitos começando com 9) e fixo (8 dígitos começando com 2–5).
 */
final class Phone
{
    /** DDDs válidos no Brasil (Anatel). */
    private const DDDS = [
        11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38,
        41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69,
        71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99,
    ];

    public static function toE164(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        // Remove prefixos: 00 55, 55, 0 (tronco), 0 + operadora (0XX)
        if (str_starts_with($digits, '0055')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        } elseif ((strlen($digits) === 13 || strlen($digits) === 14) && $digits[0] === '0') {
            $digits = substr($digits, 3); // 0 + código de operadora (2 dígitos)
        } elseif (strlen($digits) >= 11 && $digits[0] === '0') {
            $digits = substr($digits, 1);
        }

        $len = strlen($digits);
        if ($len !== 10 && $len !== 11) {
            return null;
        }
        $ddd = (int) substr($digits, 0, 2);
        if (!in_array($ddd, self::DDDS, true)) {
            return null;
        }
        $local = substr($digits, 2);
        if ($len === 11 && $local[0] !== '9') {
            return null;
        }
        if ($len === 10 && !in_array($local[0], ['2', '3', '4', '5'], true)) {
            return null;
        }
        return '+55' . $digits;
    }
}
