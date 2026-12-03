<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Security\AuditLog;
use KitNatal\Support\Csv;
use PHPUnit\Framework\TestCase;

final class CsvAndAuditTest extends TestCase
{
    public function testEscapesFormulasAndQuotes(): void
    {
        self::assertSame("\"'=HYPERLINK(\"\"x\"\")\"", Csv::cell('=HYPERLINK("x")'));
        self::assertSame("\"'+5511987654321\"", Csv::cell('+5511987654321'));
        self::assertSame('"Ana; Maria"', Csv::cell('Ana; Maria'));
        self::assertSame('""', Csv::cell(null));
    }

    public function testBuildHasBomAndSemicolons(): void
    {
        $csv = Csv::build(['a', 'b'], [[1, 'x']]);
        self::assertStringStartsWith("\xEF\xBB\xBF\"a\";\"b\"\r\n", $csv);
        self::assertStringEndsWith("\"1\";\"x\"\r\n", $csv);
    }

    public function testDiffOnlyChangedFields(): void
    {
        $d = AuditLog::diff(['price' => 1990, 'active' => true, 'list' => [1]], ['price' => 2490, 'active' => 1, 'list' => [1]]);
        self::assertSame(['price' => ['from' => 1990, 'to' => 2490]], $d);
    }
}
