<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        Env::reset();
        $this->file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($this->file, "# comentário\nKN_A=1\nKN_B=\"com espaço\"\nKN_C='x=y'\ninvalida\nlower=no\n\nKN_FLAG=true\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        putenv('KN_A');
        Env::reset();
    }

    public function testParsesValuesAndQuotes(): void
    {
        Env::load($this->file);
        self::assertSame('1', Env::get('KN_A'));
        self::assertSame('com espaço', Env::get('KN_B'));
        self::assertSame('x=y', Env::get('KN_C'));
        self::assertNull(Env::get('lower'));
        self::assertTrue(Env::bool('KN_FLAG'));
        self::assertSame('padrão', Env::get('KN_MISSING', 'padrão'));
    }

    public function testRealEnvironmentWins(): void
    {
        putenv('KN_A=do-ambiente');
        Env::load($this->file);
        self::assertSame('do-ambiente', Env::get('KN_A'));
    }

    public function testMissingFileIsIgnored(): void
    {
        Env::load('/nao/existe/.env');
        self::assertNull(Env::get('KN_A'));
    }
}
