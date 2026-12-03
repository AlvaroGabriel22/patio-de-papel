<?php
declare(strict_types=1);

namespace KitNatal\Admin;

use DateTimeImmutable;
use DateTimeZone;
use KitNatal\Auth\AdminContext;
use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Security\AuditLog;
use KitNatal\Support\Csv;
use PDO;

/** Leads, Vendas (com filtro e CSV) e Log de auditoria. */
final class ReportsController
{
    public const PER_PAGE = 50;
    public const CSV_LIMIT = 50000;

    private const LEAD_COLS = ['id', 'created_at', 'name', 'phone_e164', 'email', 'source', 'consent_at', 'unsubscribed_at', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
    private const ORDER_COLS = ['id', 'created_at', 'kiwify_order_id', 'status', 'product_name', 'amount_cents', 'payment_method', 'name', 'email', 'phone', 'approved_at', 'bumps_json', 'capi_sent_at', 'capi_error', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function __construct(private readonly PDO $pdo, private readonly AuditLog $audit)
    {
    }

    public function leads(Request $req, AdminContext $ctx): Response
    {
        $where = [];
        $args = [];
        $this->search($req, ['name', 'email', 'phone_e164'], $where, $args);
        $source = $req->query['source'] ?? '';
        if (in_array($source, ['popup', 'checkout', 'abandono'], true)) {
            $where[] = 'source = ?';
            $args[] = $source;
        }
        $this->dateRange($req, $where, $args);
        $wa = '(SELECT r.status FROM recovery_messages r WHERE r.lead_id = leads.id) AS whatsapp_status';
        return $this->respond($req, $ctx, 'leads', self::LEAD_COLS, $where, $args, 'leads', $wa);
    }

    public function orders(Request $req, AdminContext $ctx): Response
    {
        $where = [];
        $args = [];
        $this->search($req, ['kiwify_order_id', 'email', 'phone'], $where, $args);
        $status = $req->query['status'] ?? '';
        if ($status !== '' && preg_match('/^[a-z_]{1,32}$/', $status)) {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        $this->dateRange($req, $where, $args);
        return $this->respond($req, $ctx, 'orders', self::ORDER_COLS, $where, $args, 'vendas');
    }

    public function audit(Request $req): Response
    {
        $page = max(1, (int) ($req->query['page'] ?? 1));
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.at, a.action, a.diff_json, a.ip, ad.email
               FROM audit_log a LEFT JOIN admins ad ON ad.id = a.admin_id
              ORDER BY a.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        );
        $stmt->execute();
        $items = array_map(static fn ($r) => [
            'id' => (int) $r['id'],
            'at' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($r['at'] . ' UTC')),
            'action' => $r['action'],
            'admin' => $r['email'],
            'ip' => $r['ip'],
            'diff' => $r['diff_json'] !== null ? json_decode($r['diff_json'], true) : null,
        ], $stmt->fetchAll());
        return Response::json(['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => self::PER_PAGE], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param list<string> $cols
     * @param list<string> $where
     * @param list<mixed> $args
     */
    private function respond(Request $req, AdminContext $ctx, string $table, array $cols, array $where, array $args, string $label, string $extraSelect = ''): Response
    {
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $select = implode(', ', $cols);
        $listSelect = $extraSelect !== '' ? "{$select}, {$extraSelect}" : $select;

        if (($req->query['format'] ?? '') === 'csv') {
            $stmt = $this->pdo->prepare("SELECT {$select} FROM {$table}{$sqlWhere} ORDER BY id DESC LIMIT " . self::CSV_LIMIT);
            $stmt->execute($args);
            $rows = array_map('array_values', $stmt->fetchAll());
            // Exportar dados pessoais fica registrado (LGPD).
            $this->audit->log($ctx->adminId, "export_{$table}", ['rows' => count($rows), 'filters' => array_diff_key($req->query, ['format' => 1])], $ctx->ip);
            $filename = sprintf('%s-%s.csv', $label, gmdate('Y-m-d'));
            return new Response(200, Csv::build($cols, $rows), [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'no-store',
            ]);
        }

        $page = max(1, (int) ($req->query['page'] ?? 1));
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM {$table}{$sqlWhere}");
        $count->execute($args);
        $stmt = $this->pdo->prepare("SELECT {$listSelect} FROM {$table}{$sqlWhere} ORDER BY id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $stmt->execute($args);
        $items = array_map(static function (array $r): array {
            foreach (['created_at', 'consent_at', 'unsubscribed_at', 'approved_at', 'capi_sent_at'] as $k) {
                if (isset($r[$k])) {
                    $r[$k] = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($r[$k] . ' UTC'));
                }
            }
            if (array_key_exists('bumps_json', $r)) {
                $r['bumps'] = $r['bumps_json'] !== null ? json_decode($r['bumps_json'], true) : null;
                unset($r['bumps_json']);
            }
            foreach (['id', 'amount_cents'] as $k) {
                if (isset($r[$k])) {
                    $r[$k] = (int) $r[$k];
                }
            }
            return $r;
        }, $stmt->fetchAll());
        return Response::json(['items' => $items, 'total' => (int) $count->fetchColumn(), 'page' => $page, 'per_page' => self::PER_PAGE], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param list<string> $cols colunas fixas (nunca vêm do usuário)
     * @param list<string> $where
     * @param list<mixed> $args
     */
    private function search(Request $req, array $cols, array &$where, array &$args): void
    {
        $q = trim((string) ($req->query['q'] ?? ''));
        if ($q === '' || mb_strlen($q) > 100) {
            return;
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(' . implode(' OR ', array_map(static fn ($c) => "{$c} LIKE ?", $cols)) . ')';
        foreach ($cols as $_) {
            $args[] = $like;
        }
    }

    /**
     * Datas do filtro em horário de Brasília, convertidas para UTC.
     * @param list<string> $where
     * @param list<mixed> $args
     */
    private function dateRange(Request $req, array &$where, array &$args): void
    {
        $tz = new DateTimeZone('America/Sao_Paulo');
        foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
            $v = $req->query[$key] ?? '';
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                continue;
            }
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v, $tz);
            if (!$d) {
                continue;
            }
            if ($key === 'to') {
                $d = $d->modify('+1 day'); // "até" inclui o dia inteiro
            }
            $where[] = "created_at {$op} ?";
            $args[] = $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
    }
}
