<?php
declare(strict_types=1);

namespace KitNatal\Admin;

use KitNatal\Auth\AdminContext;
use KitNatal\Content\BlockSchema;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use PDO;

/** Blocos de texto da página e os 20 dias do calendário. */
final class ContentAdminController
{
    public function __construct(private readonly PDO $pdo, private readonly AuditLog $audit)
    {
    }

    public function blocks(): Response
    {
        $offerId = OfferAdminController::offerId($this->pdo);
        $stmt = $this->pdo->prepare('SELECT id, type, json, sort FROM offer_blocks WHERE offer_id = ? ORDER BY sort, id');
        $stmt->execute([$offerId]);
        $blocks = array_map(static fn ($b) => [
            'id' => (int) $b['id'],
            'type' => $b['type'],
            'sort' => (int) $b['sort'],
            'data' => json_decode($b['json'], true) ?: [],
        ], $stmt->fetchAll());
        return Response::json(['schema' => BlockSchema::all(), 'blocks' => $blocks], 200, ['Cache-Control' => 'no-store']);
    }

    public function updateBlock(Request $req, int $id, AdminContext $ctx): Response
    {
        $stmt = $this->pdo->prepare('SELECT id, type, json FROM offer_blocks WHERE id = ?');
        $stmt->execute([$id]);
        $block = $stmt->fetch();
        if (!$block) {
            return Response::error(404, 'not_found', 'Bloco não encontrado.');
        }
        $data = ($req->json() ?? [])['data'] ?? null;
        if (!is_array($data)) {
            return Response::error(422, 'validation', 'Dados inválidos.');
        }
        [$clean, $errors] = BlockSchema::validate($block['type'], $data);
        if ($errors) {
            return Response::error(422, 'validation', 'Confira os campos destacados.', ['fields' => $errors]);
        }
        $before = json_decode($block['json'], true) ?: [];
        $this->pdo->prepare('UPDATE offer_blocks SET json = ? WHERE id = ?')
            ->execute([json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $id]);
        $diff = AuditLog::diff($before, $clean);
        if ($diff) {
            $this->audit->log($ctx->adminId, 'block_update', ['block' => $block['type']] + $diff, $ctx->ip);
        }
        return Response::json(['id' => $id, 'type' => $block['type'], 'data' => $clean]);
    }

    public function days(): Response
    {
        $stmt = $this->pdo->prepare('SELECT day_num, title, skill, learns, preview_image FROM days WHERE offer_id = ? ORDER BY day_num');
        $stmt->execute([OfferAdminController::offerId($this->pdo)]);
        $items = array_map(static fn ($d) => [
            'day' => (int) $d['day_num'],
            'title' => $d['title'],
            'skill' => $d['skill'],
            'learns' => $d['learns'],
            'image' => $d['preview_image'],
        ], $stmt->fetchAll());
        return Response::json(['items' => $items], 200, ['Cache-Control' => 'no-store']);
    }

    public function updateDay(Request $req, int $num, AdminContext $ctx): Response
    {
        $offerId = OfferAdminController::offerId($this->pdo);
        $stmt = $this->pdo->prepare('SELECT day_num AS day, title, skill, learns, preview_image AS image FROM days WHERE offer_id = ? AND day_num = ?');
        $stmt->execute([$offerId, $num]);
        $before = $stmt->fetch();
        if (!$before) {
            return Response::error(404, 'not_found', 'Dia não encontrado.');
        }
        $in = $req->json() ?? [];
        $clean = [
            'title' => BlockSchema::cleanText((string) ($in['title'] ?? ''), false),
            'skill' => BlockSchema::cleanText((string) ($in['skill'] ?? ''), false),
            'learns' => BlockSchema::cleanText((string) ($in['learns'] ?? ''), true),
            'image' => is_string($in['image'] ?? null) && $in['image'] !== '' ? trim($in['image']) : null,
        ];
        $errors = [];
        if ($clean['title'] === '' || mb_strlen($clean['title']) > 160) {
            $errors['title'] = 'Informe um título de até 160 caracteres.';
        }
        if ($clean['skill'] === '' || mb_strlen($clean['skill']) > 120) {
            $errors['skill'] = 'Informe a habilidade (até 120 caracteres).';
        }
        if (mb_strlen($clean['learns']) > 500) {
            $errors['learns'] = 'Máximo de 500 caracteres.';
        }
        if ($clean['image'] !== null && !preg_match(BlockSchema::IMAGE_PATTERN, $clean['image'])) {
            $errors['image'] = 'Use uma imagem enviada na aba Mídia.';
        }
        if ($errors) {
            return Response::error(422, 'validation', 'Confira os campos destacados.', ['fields' => $errors]);
        }
        $this->pdo->prepare('UPDATE days SET title = ?, skill = ?, learns = ?, preview_image = ? WHERE offer_id = ? AND day_num = ?')
            ->execute([$clean['title'], $clean['skill'], $clean['learns'], $clean['image'], $offerId, $num]);
        $diff = AuditLog::diff($before, $clean);
        if ($diff) {
            $this->audit->log($ctx->adminId, 'day_update', ['day' => $num] + $diff, $ctx->ip);
        }
        return Response::json(['day' => $num] + $clean);
    }
}
