<?php
declare(strict_types=1);

namespace KitNatal\Mail;

/** Guarda as mensagens em memória (testes) ou só registra no log (MAIL_DRIVER=log). */
final class ArrayMailer implements Mailer
{
    /** @var list<Mail> */
    public array $sent = [];

    public function send(Mail $mail): void
    {
        $this->sent[] = $mail;
    }
}
