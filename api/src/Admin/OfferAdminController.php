<?php
declare(strict_types=1);

namespace KitNatal\Admin;

use DateTimeImmutable;
use DateTimeZone;
use KitNatal\Auth\AdminContext;
use KitNatal\Content\BlockSchema;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use PDO;
use Throwable;

final class OfferAdminController
{
    public function __construct(private readonly PDO $pdo, private readonly AuditLog $audit)
    {
    }

    /** v1 tem uma oferta só: a primeira cadastrada. */
    public static function offerId(PDO $pdo): ?int
    {
        $id = $pdo->query('SELECT id FROM offers ORDER BY id LIMIT 1')->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** @return array<string,mixed>|null */
    private function load(): ?array
    {
        $id = self::offerId($this->pdo);
        if ($id === null) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, slug, title, price_cents, compare_cents, discount_enabled, checkout_url, countdown_until, active, updated_at FROM offers WHERE id = ?'
        );
        $stmt->execute([$id]);
        $o = $stmt->fetch();
        return [
            'id' => (int) $o['id'],
            'slug' => $o['slug'],
            'title' => $o['title'],
            'price_cents' => (int) $o['price_cents'],
            'compare_cents' => $o['compare_cents'] !== null ? (int) $o['compare_cents'] : null,
            'discount_enabled' => (bool) (int) $o['discount_enabled'],
            'checkout_url' => $o['checkout_url'],
            'countdown_until' => $o['countdown_until'] ? gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($o['countdown_until'] . ' UTC')) : null,
            'active' => (bool) (int) $o['active'],
            'updated_at' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($o['updated_at'] . ' UTC')),
        ];
    }

    public function show(): Response
    {
        $o = $this->load();
        return $o ? Response::json($o, 200, ['Cache-Control' => 'no-store']) : Response::error(404, 'not_found', 'Nenhuma oferta cadastrada.');
    }

    public function update(Request $req, AdminContext $ctx): Response
    {
        $before = $this->load();
        if (!$before) {
            return Response::error(404, 'not_found', 'Nenhuma oferta cadastrada.');
        }
        $in = $req->json() ?? [];
        $errors = [];

        $title = BlockSchema::cleanText((string) ($in['title'] ?? ''), false);
        if ($title === '' || mb_strlen($title) > 160) {
            $errors['title'] = 'Informe um nome de até 160 caracteres.';
        }

        $price = filter_var($in['price_cents'] ?? null, FILTER_VALIDATE_INT);
        if ($price === false || $price < 100 || $price > 10_000_000) {
            $errors['price_cents'] = 'Preço entre R$ 1,00 e R$ 100.000,00.';
        }

        $compare = null;
        if (($in['compare_cents'] ?? null) !== null && $in['compare_cents'] !== '') {
            $compare = filter_var($in['compare_cents'], FILTER_VALIDATE_INT);
            if ($compare === false || $compare > 10_000_000) {
                $errors['compare_cents'] = 'Valor inválido.';
            } elseif (is_int($price) && $compare <= $price) {
                $errors['compare_cents'] = 'O preço "de" precisa ser maior que o preço atual.';
            }
        }

        $discount = (bool) ($in['discount_enabled'] ?? false);
        if ($discount && $compare === null && !isset($errors['compare_cents'])) {
            $errors['compare_cents'] = 'Com o desconto ligado, informe o preço "de".';
        }

        $url = trim((string) ($in['checkout_url'] ?? ''));
        $parts = parse_url($url);
        if (strlen($url) > 500 || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            $errors['checkout_url'] = 'Informe o link https do checkout.';
        }

        $countdown = null;
        $rawCountdown = $in['countdown_until'] ?? null;
        if ($rawCountdown !== null && $rawCountdown !== '') {
            try {
                if (!is_string($rawCountdown) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $rawCountdown)) {
                    throw new \InvalidArgumentException();
                }
                $countdown = (new DateTimeImmutable($rawCountdown))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $errors['countdown_until'] = 'Data inválida.';
            }
        }

        $active = (bool) ($in['active'] ?? true);

        if ($errors) {
            return Response::error(422, 'validation', 'Confira os campos destacados.', ['fields' => $errors]);
        }

        $this->pdo->prepare(
            'UPDATE offers SET title = ?, price_cents = ?, compare_cents = ?, discount_enabled = ?, checkout_url = ?, countdown_until = ?, active = ? WHERE id = ?'
        )->execute([$title, $price, $compare, $discount ? 1 : 0, $url, $countdown, $active ? 1 : 0, $before['id']]);

        $after = $this->load();
        $diff = AuditLog::diff($before, array_diff_key($after, ['updated_at' => 1]));
        if ($diff) {
            $this->audit->log($ctx->adminId, 'offer_update', $diff, $ctx->ip);
        }
        return Response::json($after);
    }
}
