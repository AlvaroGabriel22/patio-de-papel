<?php
declare(strict_types=1);

namespace KitNatal\Leads;

use KitNatal\Content\BlockSchema;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Offer\OfferController;
use KitNatal\Security\RateLimiter;
use KitNatal\Support\Phone;
use PDO;

/**
 * Popup do brinde: POST /api/public/leads e GET /api/public/gift/{token}.
 *
 * - Só JSON (formulário de outro site não consegue postar).
 * - Honeypot: o campo "website" fica escondido; robô que preenche recebe "ok" e nada é gravado.
 * - Limite: 5 envios por IP a cada 10 min e 3 por telefone por dia.
 * - LGPD: sem consent=true o envio é recusado; o texto aceito é o do servidor (bloco "popup").
 * - Telefone normalizado para E.164; só celular (o contato depois é pelo WhatsApp).
 * - Resposta traz o link de download do PDF (assinado, vale 24 h). A recaptação pelo WhatsApp
 *   vem 1–2 dias depois, se a pessoa não comprar (WhatsApp\RecoveryQueue).
 */
final class LeadsController
{
    public const IP_LIMIT = 5;
    public const IP_WINDOW = 600;
    public const PHONE_LIMIT = 3;
    public const PHONE_WINDOW = 86400;
    public const GIFT_FILENAME = 'Presente-Patio-de-Papel.pdf';

    private const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly RateLimiter $limiter,
        private readonly GiftLink $links,
        private readonly string $uploadDir,
        private readonly ?\Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    public function create(Request $req): Response
    {
        if (!$req->isJson()) {
            return Response::error(415, 'unsupported_media_type', 'Envie JSON.');
        }
        if (!$this->limiter->hit('lead:ip:' . $req->ip, self::IP_LIMIT, self::IP_WINDOW, $this->now())) {
            return Response::error(429, 'too_many_requests', 'Muitas tentativas. Tente de novo em alguns minutos.');
        }
        $in = $req->json() ?? [];

        // Honeypot: finge sucesso para o robô não aprender (sem link de download).
        if (trim((string) ($in['website'] ?? '')) !== '') {
            return Response::json(['ok' => true], 201, ['Cache-Control' => 'no-store']);
        }

        $errors = [];
        $name = BlockSchema::cleanText((string) ($in['name'] ?? ''), false);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || !preg_match('/\p{L}/u', $name)) {
            $errors['name'] = 'Informe seu nome.';
        }
        $phone = Phone::toE164((string) ($in['phone'] ?? ''));
        if ($phone === null || strlen($phone) !== 14) { // +55 + DDD + 9 dígitos = celular
            $errors['phone'] = 'Informe um celular com DDD, ex.: (11) 98765-4321.';
        }
        if (($in['consent'] ?? null) !== true) {
            $errors['consent'] = 'Marque a caixa para autorizar o contato pelo WhatsApp.';
        }
        if ($errors) {
            $code = isset($errors['consent']) && count($errors) === 1 ? 'consent_required' : 'validation';
            return Response::error(422, $code, 'Confira os campos destacados.', ['fields' => $errors]);
        }

        $popup = self::popupBlock($this->pdo);
        if ($popup === null || ($popup['enabled'] ?? 'sim') !== 'sim' || $this->giftPath() === null) {
            return Response::error(404, 'popup_disabled', 'Indisponível no momento.');
        }
        if (!$this->limiter->hit('lead:phone:' . $phone, self::PHONE_LIMIT, self::PHONE_WINDOW, $this->now())) {
            return Response::error(429, 'too_many_requests', 'Esse número já foi cadastrado hoje.');
        }

        $utm = [];
        foreach (self::UTM_KEYS as $k) {
            $v = BlockSchema::cleanText((string) ($in[$k] ?? ''), false);
            $utm[] = $v === '' ? null : mb_substr($v, 0, in_array($k, ['utm_source', 'utm_medium'], true) ? 120 : 190);
        }
        $nowSql = gmdate('Y-m-d H:i:s', $this->now());
        $this->pdo->prepare(
            "INSERT INTO leads (phone_e164, name, source, consent_at, consent_text, utm_source, utm_medium, utm_campaign, utm_content, utm_term, ip, created_at)
             VALUES (?, ?, 'popup', ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$phone, $name, $nowSql, (string) $popup['consent_text'], ...$utm, substr($req->ip, 0, 45), $nowSql]);
        $leadId = (int) $this->pdo->lastInsertId();

        return Response::json([
            'ok' => true,
            'download_url' => '/api/public/gift/' . $this->links->make($leadId, $this->now()),
        ], 201, ['Cache-Control' => 'no-store']);
    }

    public function download(string $token): Response
    {
        $leadId = $this->links->verify($token, $this->now());
        if ($leadId === null) {
            return Response::error(404, 'link_expired', 'Link inválido ou vencido. Preencha o formulário de novo para baixar.');
        }
        $exists = $this->pdo->prepare('SELECT 1 FROM leads WHERE id = ?');
        $exists->execute([$leadId]);
        $path = $this->giftPath();
        if (!$exists->fetchColumn() || $path === null) {
            return Response::error(404, 'not_found', 'Arquivo indisponível.');
        }
        return new Response(200, '', [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => 'attachment; filename="' . self::GIFT_FILENAME . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ], [], $path);
    }

    /** Caminho do PDF de brinde (o mesmo da recaptação pelo WhatsApp) ou null. */
    private function giftPath(): ?string
    {
        $path = self::giftFile($this->pdo);
        $full = $path ? $this->uploadDir . '/' . $path : null;
        return $full && is_file($full) ? $full : null;
    }

    public static function giftFile(PDO $pdo): ?string
    {
        $path = $pdo->query(
            "SELECT m.path FROM whatsapp_settings s JOIN media m ON m.id = s.gift_media_id
              WHERE s.id = 1 AND m.mime = 'application/pdf'"
        )->fetchColumn();
        return $path === false ? null : (string) $path;
    }

    /** @return array<string,mixed>|null */
    public static function popupBlock(PDO $pdo): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT b.json FROM offer_blocks b JOIN offers o ON o.id = b.offer_id
              WHERE o.slug = ? AND o.active = 1 AND b.type = 'popup' LIMIT 1"
        );
        $stmt->execute([OfferController::DEFAULT_SLUG]);
        $json = $stmt->fetchColumn();
        return $json === false ? null : (json_decode((string) $json, true) ?: null);
    }
}
