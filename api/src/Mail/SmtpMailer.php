<?php
declare(strict_types=1);

namespace KitNatal\Mail;

use InvalidArgumentException;
use RuntimeException;

/**
 * Cliente SMTP mínimo (sem dependências): SSL direto (465), STARTTLS (587) ou sem criptografia (só local).
 * Na Hostinger: smtp.hostinger.com, porta 465, ssl, usuário = caixa de e-mail do domínio.
 */
final class SmtpMailer implements Mailer
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $encryption, // ssl | tls | none
        private readonly string $username,
        private readonly string $password,
        private readonly string $fromEmail,
        private readonly string $fromName = '',
        private readonly int $timeout = 10,
    ) {
        if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            throw new InvalidArgumentException('SMTP_ENCRYPTION deve ser ssl, tls ou none.');
        }
        self::assertAddress($fromEmail);
    }

    /** Só conecta e faz login (sem enviar nada): diagnóstico da configuração. */
    public function probe(): void
    {
        $this->session(function (): void {
        });
    }

    public function send(Mail $mail): void
    {
        self::assertAddress($mail->to);
        $this->session(function (string $domain) use ($mail): void {
            $this->command('MAIL FROM:<' . $this->fromEmail . '>', 250);
            $this->command('RCPT TO:<' . $mail->to . '>', [250, 251]);
            $this->command('DATA', 354);
            $body = Mime::build($mail, $this->fromEmail, $this->fromName, $domain);
            // Linhas que começam com "." são duplicadas (RFC 5321 §4.5.2).
            $body = preg_replace('/^\./m', '..', $body);
            $this->write($body . "\r\n.");
            $this->expect(250);
        });
    }

    /** Conecta, EHLO, STARTTLS/AUTH, roda $work($domain) e encerra com QUIT. */
    private function session(\Closure $work): void
    {
        $domain = substr(strrchr($this->fromEmail, '@') ?: '@localhost', 1);

        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $socket = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if ($socket === false) {
            throw new RuntimeException("SMTP: não conectou em {$this->host}:{$this->port} ({$errstr})");
        }
        $this->socket = $socket;
        stream_set_timeout($socket, $this->timeout);

        try {
            $this->expect(220);
            $this->command('EHLO ' . $domain, 250);
            if ($this->encryption === 'tls') {
                $this->command('STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('SMTP: STARTTLS falhou.');
                }
                $this->command('EHLO ' . $domain, 250);
            }
            if ($this->username !== '') {
                $this->command('AUTH LOGIN', 334);
                $this->command(base64_encode($this->username), 334, 'usuário');
                $this->command(base64_encode($this->password), 235, 'senha');
            }
            $work($domain);
            $this->command('QUIT', 221);
        } finally {
            fclose($socket);
            $this->socket = null;
        }
    }

    /** @param int|list<int> $want */
    private function command(string $line, int|array $want, ?string $redact = null): void
    {
        $this->write($line);
        $this->expect($want, $redact ?? $line);
    }

    private function write(string $data): void
    {
        if (@fwrite($this->socket, $data . "\r\n") === false) {
            throw new RuntimeException('SMTP: conexão caiu durante o envio.');
        }
    }

    /** @param int|list<int> $want */
    private function expect(int|array $want, string $after = 'conexão'): void
    {
        $reply = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, (array) $want, true)) {
            // Nunca inclui credenciais: os passos do AUTH chegam aqui só como "usuário"/"senha".
            $label = strtok($after, ':') ?: $after;
            throw new RuntimeException(sprintf('SMTP: resposta %s depois de %s: %s', $code ?: 'vazia', $label, trim(substr($reply, 0, 200))));
        }
    }

    public static function assertAddress(string $email): void
    {
        if (preg_match('/[\r\n<>]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Endereço de e-mail inválido.');
        }
    }
}
