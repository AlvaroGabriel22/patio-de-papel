<?php
declare(strict_types=1);

namespace KitNatal\Support;

/** CSV pronto para o Excel em pt-BR (separador ";" e BOM UTF-8), com proteção contra injeção de fórmula. */
final class Csv
{
    /** @param list<list<scalar|null>> $rows */
    public static function build(array $header, array $rows): string
    {
        $out = "\xEF\xBB\xBF" . self::line($header);
        foreach ($rows as $row) {
            $out .= self::line($row);
        }
        return $out;
    }

    /** @param list<scalar|null> $cells */
    public static function line(array $cells): string
    {
        return implode(';', array_map([self::class, 'cell'], $cells)) . "\r\n";
    }

    public static function cell(mixed $v): string
    {
        $s = (string) ($v ?? '');
        // =, +, -, @, tab e CR no início viram fórmula no Excel/Sheets. Telefones E.164 (+55...) também.
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'" . $s;
        }
        return '"' . str_replace('"', '""', $s) . '"';
    }
}
