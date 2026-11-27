<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhoneTest extends TestCase
{
    /** @return array<string,array{string,string}> */
    public static function valid(): array
    {
        return [
            'celular com máscara' => ['(11) 98765-4321', '+5511987654321'],
            'celular só dígitos' => ['21987654321', '+5521987654321'],
            'com +55' => ['+55 31 99876-5432', '+5531998765432'],
            'com 55 sem +' => ['5541988887777', '+5541988887777'],
            'com 0055' => ['0055 85 98888-7777', '+5585988887777'],
            'com zero de tronco' => ['011987654321', '+5511987654321'],
            'com operadora' => ['0 21 11 98765-4321', '+5511987654321'],
            'fixo' => ['(11) 3456-7890', '+551134567890'],
            'fixo com operadora' => ['0 15 11 3456-7890', '+551134567890'],
        ];
    }

    #[DataProvider('valid')]
    public function testNormalizesValidNumbers(string $input, string $expected): void
    {
        self::assertSame($expected, Phone::toE164($input));
    }

    /** @return array<string,array{string}> */
    public static function invalid(): array
    {
        return [
            'vazio' => [''],
            'curto' => ['98765-4321'],
            'longo demais' => ['119876543210'],
            'DDD inexistente' => ['(20) 98765-4321'],
            'celular sem 9' => ['(11) 88765-4321'],
            'fixo começando com 1' => ['(11) 1456-7890'],
            'letras' => ['abc'],
        ];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidNumbers(string $input): void
    {
        self::assertNull(Phone::toE164($input));
    }
}
