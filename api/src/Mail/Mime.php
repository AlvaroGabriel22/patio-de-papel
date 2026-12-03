<?php
declare(strict_types=1);

namespace KitNatal\Mail;

/** Monta a mensagem MIME (UTF-8, base64), texto puro + HTML. */
final class Mime
{
    public static function build(Mail $mail, string $fromEmail, string $fromName, string $domain, ?int $now = null): string
    {
        $now ??= time();
        $from = $fromName !== '' ? self::encodeHeader($fromName) . ' <' . $fromEmail . '>' : $fromEmail;
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s', $now) . ' +0000',
            'From: ' . $from,
            'To: <' . $mail->to . '>',
            'Subject: ' . self::encodeHeader($mail->subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];

        if ($mail->html === null) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            return implode("\r\n", $headers) . "\r\n\r\n" . self::b64($mail->text);
        }

        $boundary = 'kn-' . bin2hex(random_bytes(12));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $parts = [];
        foreach (['text/plain' => $mail->text, 'text/html' => $mail->html] as $type => $content) {
            $parts[] = "--{$boundary}\r\nContent-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . self::b64($content);
        }
        return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts) . "\r\n--{$boundary}--";
    }

    /** RFC 2047: cabeçalho com acentos, sem quebras de linha (evita injeção de cabeçalho). */
    public static function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private static function b64(string $s): string
    {
        return rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $s)), 76, "\r\n"));
    }
}
