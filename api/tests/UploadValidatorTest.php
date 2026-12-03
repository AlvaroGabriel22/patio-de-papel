<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Media\UploadValidator;
use PHPUnit\Framework\TestCase;

final class UploadValidatorTest extends TestCase
{
    public const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $tmp = [];

    private function file(string $bytes): string
    {
        $p = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($p, $bytes);
        return $this->tmp[] = $p;
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->tmp, 'is_file'));
    }

    public function testAcceptsPng(): void
    {
        $r = UploadValidator::validate($this->file(base64_decode(self::PNG_1X1)), 'capa.PNG');
        self::assertTrue($r['ok']);
        self::assertSame(['image/png', 'png', 1, 1], [$r['mime'], $r['ext'], $r['width'], $r['height']]);
    }

    public function testAcceptsPdf(): void
    {
        $r = UploadValidator::validate($this->file("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), 'atividades.pdf');
        self::assertTrue($r['ok']);
        self::assertSame('pdf', $r['ext']);
    }

    public function testRejectsPhpFile(): void
    {
        $r = UploadValidator::validate($this->file("<?php system(\$_GET['c']);"), 'shell.php');
        self::assertFalse($r['ok']);
    }

    public function testRejectsPhpDisguisedAsPng(): void
    {
        $r = UploadValidator::validate($this->file("<?php echo 1;"), 'foto.png');
        self::assertFalse($r['ok']);
    }

    public function testRejectsRealImageWithPhpExtension(): void
    {
        $r = UploadValidator::validate($this->file(base64_decode(self::PNG_1X1)), 'foto.php');
        self::assertFalse($r['ok']);
        self::assertStringContainsString('extensão', $r['error']);
    }

    public function testRejectsDoubleExtension(): void
    {
        self::assertFalse(UploadValidator::validate($this->file(base64_decode(self::PNG_1X1)), 'foto.png.php')['ok']);
    }

    public function testRejectsSvg(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        self::assertFalse(UploadValidator::validate($this->file($svg), 'logo.svg')['ok']);
        self::assertFalse(UploadValidator::validate($this->file($svg), 'logo.png')['ok']);
    }

    public function testRejectsEmptyAndUploadErrors(): void
    {
        self::assertFalse(UploadValidator::validate($this->file(''), 'a.png')['ok']);
        self::assertStringContainsString('20 MB', UploadValidator::validate('/nao/existe', 'a.png', UPLOAD_ERR_INI_SIZE)['error']);
    }

    public function testRejectsTruncatedImage(): void
    {
        self::assertFalse(UploadValidator::validate($this->file(substr(base64_decode(self::PNG_1X1), 0, 20)), 'a.png')['ok']);
    }
}
