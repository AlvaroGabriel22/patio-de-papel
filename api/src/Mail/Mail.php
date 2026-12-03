<?php
declare(strict_types=1);

namespace KitNatal\Mail;

/** Uma mensagem pronta para envio (texto puro + HTML opcional). */
final class Mail
{
    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $text,
        public readonly ?string $html = null,
    ) {
    }
}
