<?php
declare(strict_types=1);

namespace KitNatal\Mail;

interface Mailer
{
    /** @throws \RuntimeException se o envio falhar */
    public function send(Mail $mail): void;
}
