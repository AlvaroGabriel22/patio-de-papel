<?php
declare(strict_types=1);

namespace KitNatal\Media;

/**
 * Regra 5 do CLAUDE.md: só webp/png/jpeg/pdf, até 20 MB, checando o CONTEÚDO real do arquivo
 * (não só a extensão). SVG fica de fora de propósito: pode carregar script.
 */
final class UploadValidator
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    public const MAX_DIMENSION = 8000;

    /** mime detectado => extensão gravada */
    public const ALLOWED = [
        'image/webp' => 'webp',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'application/pdf' => 'pdf',
    ];

    /** Extensões aceitas no nome original, por mime. */
    private const NAME_EXT = [
        'image/webp' => ['webp'],
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'application/pdf' => ['pdf'],
    ];

    /**
     * @return array{ok:true,mime:string,ext:string,width:?int,height:?int,size:int,sha256:string}|array{ok:false,error:string}
     */
    public static function validate(string $path, string $originalName, int $uploadError = UPLOAD_ERR_OK): array
    {
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            return self::fail('Arquivo maior que 20 MB.');
        }
        if ($uploadError !== UPLOAD_ERR_OK || !is_file($path)) {
            return self::fail('Falha no envio. Tente de novo.');
        }
        $size = (int) filesize($path);
        if ($size === 0) {
            return self::fail('Arquivo vazio.');
        }
        if ($size > self::MAX_BYTES) {
            return self::fail('Arquivo maior que 20 MB.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!isset(self::ALLOWED[$mime])) {
            return self::fail('Tipo de arquivo não permitido. Envie WebP, PNG, JPEG ou PDF.');
        }

        // O nome também precisa bater: bloqueia "foto.php" com bytes de JPEG (arquivo poliglota).
        $nameExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($nameExt, self::NAME_EXT[$mime], true)) {
            return self::fail('A extensão do arquivo não corresponde ao conteúdo.');
        }

        $width = $height = null;
        if ($mime === 'application/pdf') {
            $head = (string) file_get_contents($path, false, null, 0, 5);
            if ($head !== '%PDF-') {
                return self::fail('PDF inválido.');
            }
        } else {
            $info = @getimagesize($path);
            $expected = ['image/webp' => IMAGETYPE_WEBP, 'image/png' => IMAGETYPE_PNG, 'image/jpeg' => IMAGETYPE_JPEG][$mime];
            if ($info === false || $info[2] !== $expected) {
                return self::fail('Imagem inválida ou corrompida.');
            }
            [$width, $height] = $info;
            if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                return self::fail('Dimensões da imagem fora do limite (máx. 8000 px).');
            }
        }

        return [
            'ok' => true,
            'mime' => $mime,
            'ext' => self::ALLOWED[$mime],
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'sha256' => (string) hash_file('sha256', $path),
        ];
    }

    /** @return array{ok:false,error:string} */
    private static function fail(string $msg): array
    {
        return ['ok' => false, 'error' => $msg];
    }
}
