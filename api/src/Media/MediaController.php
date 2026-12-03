<?php
declare(strict_types=1);

namespace KitNatal\Media;

use KitNatal\Auth\AdminContext;
use KitNatal\Content\BlockSchema;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use PDO;

final class MediaController
{
    /**
     * @param string $uploadDir pasta FORA do public_html
     * @param bool $requireUploadedFile false só nos testes (is_uploaded_file só vale em requisição real)
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly AuditLog $audit,
        private readonly string $uploadDir,
        private readonly bool $requireUploadedFile = true,
    ) {
    }

    public static function publicUrl(string $path): string
    {
        return '/api/public/media/' . $path;
    }

    /** @param array<string,mixed> $row */
    private static function present(array $row): array
    {
        $isImage = str_starts_with((string) $row['mime'], 'image/');
        return [
            'id' => (int) $row['id'],
            'url' => $isImage ? self::publicUrl($row['path']) : null,
            'mime' => $row['mime'],
            'size' => (int) $row['size'],
            'width' => $row['width'] !== null ? (int) $row['width'] : null,
            'height' => $row['height'] !== null ? (int) $row['height'] : null,
            'alt' => $row['alt'],
            'original_name' => $row['original_name'],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($row['created_at'] . ' UTC')),
        ];
    }

    public function list(): Response
    {
        $rows = $this->pdo->query('SELECT * FROM media ORDER BY id DESC LIMIT 500')->fetchAll();
        return Response::json(['items' => array_map([self::class, 'present'], $rows)], 200, ['Cache-Control' => 'no-store']);
    }

    public function upload(Request $req, AdminContext $ctx): Response
    {
        $file = $req->files['file'] ?? null;
        if (!is_array($file) || is_array($file['name'] ?? null)) {
            return Response::error(422, 'no_file', 'Envie um arquivo no campo "file".');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($this->requireUploadedFile && $tmp !== '' && !is_uploaded_file($tmp)) {
            return Response::error(422, 'invalid_upload', 'Falha no envio.');
        }
        $original = BlockSchema::cleanText(basename((string) ($file['name'] ?? '')), false);
        $check = UploadValidator::validate($tmp, $original, (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE));
        if (!$check['ok']) {
            return Response::error(422, 'invalid_file', $check['error']);
        }

        // Mesmo arquivo já enviado: devolve o existente.
        $dup = $this->pdo->prepare('SELECT * FROM media WHERE sha256 = ? LIMIT 1');
        $dup->execute([$check['sha256']]);
        if ($row = $dup->fetch()) {
            return Response::json(self::present($row), 200);
        }

        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0750, true) && !is_dir($this->uploadDir)) {
            return Response::error(500, 'storage', 'Pasta de uploads indisponível.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $check['ext'];
        $dest = $this->uploadDir . '/' . $name;
        $moved = $this->requireUploadedFile ? move_uploaded_file($tmp, $dest) : rename($tmp, $dest);
        if (!$moved) {
            return Response::error(500, 'storage', 'Não foi possível gravar o arquivo.');
        }
        @chmod($dest, 0640);

        $alt = mb_substr(BlockSchema::cleanText((string) ($req->post['alt'] ?? ''), false), 0, 255);
        $this->pdo->prepare('INSERT INTO media (path, mime, size, width, height, sha256, alt, original_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$name, $check['mime'], $check['size'], $check['width'], $check['height'], $check['sha256'], $alt, mb_substr($original, 0, 190)]);
        $id = (int) $this->pdo->lastInsertId();
        $this->audit->log($ctx->adminId, 'media_upload', ['id' => $id, 'name' => $original, 'mime' => $check['mime'], 'size' => $check['size']], $ctx->ip);

        $stmt = $this->pdo->prepare('SELECT * FROM media WHERE id = ?');
        $stmt->execute([$id]);
        return Response::json(self::present($stmt->fetch()), 201);
    }

    public function updateAlt(Request $req, int $id, AdminContext $ctx): Response
    {
        $row = $this->find($id);
        if (!$row) {
            return Response::error(404, 'not_found', 'Arquivo não encontrado.');
        }
        $alt = BlockSchema::cleanText((string) (($req->json() ?? [])['alt'] ?? ''), false);
        if (mb_strlen($alt) > 255) {
            return Response::error(422, 'validation', 'Máximo de 255 caracteres.', ['fields' => ['alt' => 'Máximo de 255 caracteres.']]);
        }
        $this->pdo->prepare('UPDATE media SET alt = ? WHERE id = ?')->execute([$alt, $id]);
        $this->audit->log($ctx->adminId, 'media_update', ['id' => $id] + AuditLog::diff(['alt' => $row['alt']], ['alt' => $alt]), $ctx->ip);
        return Response::json(self::present(['alt' => $alt] + $row));
    }

    public function delete(int $id, AdminContext $ctx): Response
    {
        $row = $this->find($id);
        if (!$row) {
            return Response::error(404, 'not_found', 'Arquivo não encontrado.');
        }
        $url = self::publicUrl($row['path']);
        $blocks = $this->pdo->prepare("SELECT type FROM offer_blocks WHERE JSON_SEARCH(json, 'one', ?) IS NOT NULL");
        $blocks->execute([$url]);
        $days = $this->pdo->prepare('SELECT day_num FROM days WHERE preview_image = ?');
        $days->execute([$url]);
        $refs = [
            ...array_map(static fn ($t) => ['kind' => 'bloco', 'ref' => $t], $blocks->fetchAll(PDO::FETCH_COLUMN)),
            ...array_map(static fn ($d) => ['kind' => 'dia', 'ref' => $d], $days->fetchAll(PDO::FETCH_COLUMN)),
        ];
        if ($refs) {
            $where = implode(', ', array_map(static fn ($r) => $r['kind'] . ' ' . $r['ref'], $refs));
            return Response::error(409, 'in_use', "Arquivo em uso ({$where}). Troque a imagem antes de apagar.");
        }
        $this->pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        @unlink($this->uploadDir . '/' . $row['path']);
        $this->audit->log($ctx->adminId, 'media_delete', ['id' => $id, 'name' => $row['original_name']], $ctx->ip);
        return Response::noContent();
    }

    /** Imagens públicas (usadas na página de vendas). */
    public function servePublic(string $file): Response
    {
        if (!preg_match('/^[a-f0-9]{32}\.(webp|png|jpg)$/', $file)) {
            return Response::error(404, 'not_found', 'Arquivo não encontrado.');
        }
        $stmt = $this->pdo->prepare("SELECT * FROM media WHERE path = ? AND mime LIKE 'image/%'");
        $stmt->execute([$file]);
        $row = $stmt->fetch();
        return $row ? $this->serve($row, 'public, max-age=31536000, immutable') : Response::error(404, 'not_found', 'Arquivo não encontrado.');
    }

    /** Qualquer arquivo (inclusive PDF), só para o painel. */
    public function serveAdmin(int $id): Response
    {
        $row = $this->find($id);
        return $row ? $this->serve($row, 'private, no-store') : Response::error(404, 'not_found', 'Arquivo não encontrado.');
    }

    /** @param array<string,mixed> $row */
    private function serve(array $row, string $cache): Response
    {
        $full = $this->uploadDir . '/' . $row['path'];
        if (!is_file($full)) {
            return Response::error(404, 'not_found', 'Arquivo não encontrado.');
        }
        return new Response(200, '', [
            'Content-Type' => $row['mime'],
            'Content-Length' => (string) filesize($full),
            'Cache-Control' => $cache,
            'Content-Disposition' => 'inline',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ], [], $full);
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM media WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }
}
