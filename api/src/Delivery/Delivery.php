<?php
declare(strict_types=1);

namespace KitNatal\Delivery;

use KitNatal\Http\Response;
use KitNatal\Mail\Mail;
use KitNatal\Mail\Mailer;
use KitNatal\Security\RateLimiter;
use PDO;
use Throwable;

/**
 * Entrega por e-mail: pedido aprovado → 1 e-mail com um botão por PDF (links assinados de 30 dias).
 *
 * - Idempotente pelo pedido (delivery_emails.order_id é único): reenvio do webhook não gera outro e-mail.
 * - Falhou? Fica registrado e o cron tenta de novo (1 envio + até 3 novas tentativas), sem afetar a resposta ao webhook.
 * - Na hora de enviar e de baixar, pedido reembolsado/chargeback não recebe nem baixa.
 */
final class Delivery
{
    public const MAX_ATTEMPTS = 4; // 1ª tentativa + 3 de novo
    private const REVOKED = ['compra_reembolsada', 'chargeback'];

    /** @param \Closure():?Mailer $mailer */
    public function __construct(
        private readonly PDO $pdo,
        private readonly \Closure $mailer,
        private readonly DownloadLink $links,
        private readonly string $filesDir,
        private readonly string $siteUrl,
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    private function sqlNow(): string
    {
        return gmdate('Y-m-d H:i:s', $this->now());
    }

    /** Registra a entrega do pedido (uma vez só). Chamado dentro da transação do webhook. @param list<string> $materials */
    public function queue(int $orderId, ?string $email, ?string $name, array $materials): bool
    {
        if ($email === null || !$materials) {
            return false;
        }
        $st = $this->pdo->prepare(
            'INSERT IGNORE INTO delivery_emails (order_id, email, name, materials, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $st->execute([$orderId, $email, $name, implode(',', $materials), $this->sqlNow(), $this->sqlNow()]);
        return $st->rowCount() === 1;
    }

    /** Tenta enviar a entrega do pedido. Devolve null se enviou (ou não havia o que enviar) ou a mensagem de erro. */
    public function send(int $orderId): ?string
    {
        $st = $this->pdo->prepare(
            "SELECT d.*, o.status AS order_status FROM delivery_emails d JOIN orders o ON o.id = d.order_id
             WHERE d.order_id = ? AND d.status IN ('pendente', 'falhou') AND d.attempts < ?"
        );
        $st->execute([$orderId, self::MAX_ATTEMPTS]);
        $d = $st->fetch();
        if (!$d) {
            return null;
        }
        if (in_array($d['order_status'], self::REVOKED, true)) {
            $this->pdo->prepare("UPDATE delivery_emails SET status = 'cancelado', updated_at = ? WHERE id = ?")->execute([$this->sqlNow(), $d['id']]);
            return null;
        }

        // Reserva a tentativa antes de enviar: dois processos ao mesmo tempo não mandam dois e-mails.
        $claim = $this->pdo->prepare('UPDATE delivery_emails SET attempts = attempts + 1, updated_at = ? WHERE id = ? AND attempts = ?');
        $claim->execute([$this->sqlNow(), $d['id'], $d['attempts']]);
        if ($claim->rowCount() !== 1) {
            return null;
        }

        try {
            $mailer = ($this->mailer)() ?? throw new \RuntimeException('SMTP não configurado');
            if (!$this->links->enabled()) {
                throw new \RuntimeException('DOWNLOAD_SIGNING_SECRET não configurado (mín. 32 caracteres)');
            }
            $materials = array_values(array_filter(explode(',', (string) $d['materials']), static fn ($s) => isset(Materials::ALL[$s])));
            $mailer->send($this->mail((string) $d['email'], $d['name'], (string) $orderId, $materials));
            $this->pdo->prepare("UPDATE delivery_emails SET status = 'enviado', sent_at = ?, last_error = NULL, updated_at = ? WHERE id = ?")
                ->execute([$this->sqlNow(), $this->sqlNow(), $d['id']]);
            return null;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
            $this->pdo->prepare("UPDATE delivery_emails SET status = 'falhou', last_error = ?, updated_at = ? WHERE id = ?")
                ->execute([$error, $this->sqlNow(), $d['id']]);
            return $error;
        }
    }

    /** Cron: tenta de novo as entregas que falharam (últimos 7 dias). @return array{sent:int,failed:int} */
    public function retry(): array
    {
        $ids = $this->pdo->prepare("SELECT order_id FROM delivery_emails WHERE status IN ('pendente', 'falhou') AND attempts < ? AND created_at >= ? ORDER BY id LIMIT 100");
        $ids->execute([self::MAX_ATTEMPTS, gmdate('Y-m-d H:i:s', $this->now() - 7 * 86400)]);
        $r = ['sent' => 0, 'failed' => 0];
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->send((int) $id) === null ? $r['sent']++ : $r['failed']++;
        }
        return $r;
    }

    /** E-mail de teste com links reais (pedido fictício "t…", nada gravado no banco). */
    public function sendTest(string $email, bool $withOficina): void
    {
        $mailer = ($this->mailer)() ?? throw new \RuntimeException('SMTP não configurado');
        if (!$this->links->enabled()) {
            throw new \RuntimeException('DOWNLOAD_SIGNING_SECRET não configurado (mín. 32 caracteres)');
        }
        $materials = Materials::kit();
        if ($withOficina) {
            $materials[] = 'oficina-de-natal';
        }
        $mailer->send($this->mail($email, 'Teste', 't' . bin2hex(random_bytes(4)), $materials));
    }

    /** GET /api/public/download/{token} */
    public function download(string $token, string $ip, RateLimiter $limiter): Response
    {
        if (!$limiter->hit('download:ip:' . $ip, 120, 3600, $this->now())) {
            return Response::error(429, 'too_many_attempts', 'Muitos downloads seguidos. Tente de novo daqui a pouco.');
        }
        $link = $this->links->verify($token, $this->now());
        if ($link === null) {
            return self::expired();
        }
        if ($link['order'][0] !== 't') {
            $o = $this->pdo->prepare('SELECT status FROM orders WHERE id = ?');
            $o->execute([(int) $link['order']]);
            $status = $o->fetchColumn();
            if ($status === false || in_array($status, self::REVOKED, true)) {
                return self::expired();
            }
        }
        $path = Materials::path($this->filesDir, $link['slug']);
        if ($path === null) {
            return Response::error(404, 'not_found', 'Arquivo indisponível no momento. Baixe pela área de membros da Kiwify.');
        }
        return new Response(200, '', [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => 'attachment; filename="' . basename($path) . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ], [], $path);
    }

    private static function expired(): Response
    {
        return Response::error(410, 'link_expired', 'Este link venceu. Seus PDFs continuam na área de membros da Kiwify (o acesso está no seu e-mail).');
    }

    // ------------------------------------------------------------------ e-mail

    /** @param list<string> $materials */
    public function mail(string $to, ?string $name, string $orderRef, array $materials): Mail
    {
        $first = $name ? (preg_split('/\s+/', trim($name))[0] ?? '') : '';
        $first = $first !== '' ? mb_convert_case(mb_strtolower($first), MB_CASE_TITLE) : '';
        $hello = $first !== '' ? "Olá, {$first}!" : 'Olá!';
        $onlyOficina = $materials === ['oficina-de-natal'];
        $subject = $onlyOficina ? 'Sua Oficina de Natal chegou! 🎄' : 'Seu Kit de Natal chegou! 🎄';
        $base = rtrim($this->siteUrl, '/') . '/api/public/download/';

        $groups = ['kit' => 'Os 4 kits de Natal', 'bonus' => 'Os 3 bônus', 'oficina' => 'Oficina de Natal'];
        $text = "{$hello}\n\n" . ($onlyOficina ? 'Sua Oficina de Natal está pronta para baixar:' : 'Seu Kit de Natal está pronto para baixar. É só tocar em cada material:') . "\n";
        $html = '';
        foreach ($groups as $group => $label) {
            $items = array_values(array_filter($materials, static fn ($s) => Materials::group($s) === $group));
            if (!$items) {
                continue;
            }
            $text .= "\n{$label}:\n";
            $html .= '<p style="margin:22px 0 8px;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#1f5f3f">' . self::e($label) . '</p>';
            foreach ($items as $slug) {
                $url = $base . $this->links->make($orderRef, $slug, $this->now());
                $text .= '- ' . Materials::title($slug) . ": {$url}\n";
                $html .= '<a href="' . self::e($url) . '" style="display:block;margin:0 0 8px;padding:12px 16px;border-radius:10px;background:#b42e27;color:#ffffff;'
                    . 'text-decoration:none;font-weight:700;font-size:15px">⬇ ' . self::e(Materials::title($slug)) . '</a>';
            }
        }

        $text .= "\nOs links valem por 30 dias. O acesso também está na área de membros da Kiwify (o link chegou em outro e-mail, da Kiwify), "
            . "e lá os PDFs ficam disponíveis para sempre.\n\n"
            . "Dica: imprima em preto e branco. A criança pinta!\n\n"
            . "Feliz Natal,\nPátio de Papel";

        $body = '<p style="margin:0 0 6px;font-size:18px;font-weight:700">' . self::e($hello) . '</p>'
            . '<p style="margin:0">' . ($onlyOficina ? 'Sua Oficina de Natal está pronta para baixar:' : 'Seu Kit de Natal está pronto para baixar. É só tocar em cada material:') . '</p>'
            . $html
            . '<p style="margin:22px 0 0;padding:12px 14px;border-radius:10px;background:#fff4d6;font-size:14px">✏️ <strong>Dica:</strong> imprima em preto e branco. A criança pinta!</p>'
            . '<p style="margin:18px 0 0;font-size:13px;color:#5b4a3c">Os links valem por 30 dias. O acesso também está na <strong>área de membros da Kiwify</strong> '
            . '(o link chegou em outro e-mail, da Kiwify), e lá os PDFs ficam disponíveis para sempre.</p>'
            . '<p style="margin:18px 0 0">Feliz Natal,<br>Pátio de Papel</p>';

        $layout = '<!doctype html><html lang="pt-BR"><body style="margin:0;background:#f6efe2;font-family:Arial,Helvetica,sans-serif;color:#3a2a1f">'
            . '<div style="max-width:520px;margin:0 auto;padding:20px 14px">'
            . '<p style="margin:0 0 10px;text-align:center;font-size:22px;letter-spacing:6px">🎄⭐🎁</p>'
            . '<div style="background:#ffffff;border:2px dashed #d9b98c;border-radius:16px;padding:24px 20px">' . $body . '</div>'
            . '<p style="margin:14px 0 0;text-align:center;font-size:11px;color:#8a7766">Você recebeu este e-mail porque comprou na fluxlabio.tech.</p>'
            . '</div></body></html>';

        return new Mail($to, $subject, $text, $layout);
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES);
    }
}
