<?php
declare(strict_types=1);

/**
 * Simula um webhook de COMPRA APROVADA da Kiwify (assinado com KIWIFY_WEBHOOK_TOKEN) e passa pelo fluxo real:
 * grava o pedido no banco LOCAL, enfileira e envia o e-mail de entrega pelo SMTP do .env.
 *
 *   docker compose exec api php api/bin/delivery-test.php voce@email.com            # kit (7 materiais)
 *   docker compose exec api php api/bin/delivery-test.php voce@email.com --oficina  # kit + Oficina no mesmo pedido
 *   docker compose exec api php api/bin/delivery-test.php voce@email.com --separado # Oficina como pedido separado
 *
 * Em produção não há terminal: use  bash scripts/prod-ops.sh delivery-test voce@email.com [oficina]
 * (manda o e-mail real sem criar pedido nem enviar compra para a Meta).
 */

use KitNatal\App;
use KitNatal\Db;
use KitNatal\Env;
use KitNatal\Http\Request;

require dirname(__DIR__) . '/src/bootstrap.php';

$email = $argv[1] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php api/bin/delivery-test.php email@dominio [--oficina|--separado]\n");
    exit(1);
}
$mode = $argv[2] ?? '';
$token = (string) Env::get('KIWIFY_WEBHOOK_TOKEN', '');
$config = ['defer' => false] + App::configFromEnv();
$config['meta_capi_token'] = ''; // teste local nunca manda compra para a Meta
$router = App::router(static fn () => Db::pdo(), $config, static function (Throwable $e): void {
    throw $e;
});

$send = static function (array $payload) use ($router, $token): void {
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $req = new Request('POST', '/api/webhooks/kiwify', ['signature' => hash_hmac('sha1', $body, $token)], ['content-type' => 'application/json'], $body, '127.0.0.1');
    $res = $router->dispatch($req);
    echo "webhook {$payload['order_id']} ({$payload['Product']['product_name']}) → {$res->status} {$res->body}\n";
};
$order = static fn (string $id, string $pid, string $pname, int $cents, array $extra = []) => $extra + [
    'order_id' => $id, 'order_status' => 'paid', 'webhook_event_type' => 'order_approved', 'payment_method' => 'pix',
    'approved_date' => date('Y-m-d H:i'),
    'Product' => ['product_id' => $pid, 'product_name' => $pname],
    'Customer' => ['full_name' => 'Maria Teste da Silva', 'first_name' => 'Maria', 'email' => $email, 'mobile' => '+5592999999999'],
    'Commissions' => ['charge_amount' => $cents],
];

$id = 'teste-' . bin2hex(random_bytes(4));
$kitId = explode(',', (string) Env::get('KIWIFY_PRODUCT_KIT', ''))[0] ?: 'teste-kit';
$ofId = explode(',', (string) Env::get('KIWIFY_PRODUCT_OFICINA', ''))[0] ?: 'teste-oficina';
if ($mode === '--oficina') {
    $send($order($id, $kitId, 'Kit de Natal', 2299, ['order_bumps' => [['id' => $ofId, 'name' => 'Oficina de Natal', 'price' => 500]]]));
} else {
    $send($order($id, $kitId, 'Kit de Natal', 1799));
    if ($mode === '--separado') {
        $send($order($id . '-bump', $ofId, 'Oficina de Natal', 500));
    }
}
$st = Db::pdo()->prepare("SELECT o.kiwify_order_id, d.status, d.attempts, d.materials, d.last_error FROM delivery_emails d JOIN orders o ON o.id = d.order_id WHERE o.kiwify_order_id LIKE ?");
$st->execute([$id . '%']);
foreach ($st->fetchAll() as $row) {
    echo "entrega {$row['kiwify_order_id']}: {$row['status']} (tentativas: {$row['attempts']}) materiais: {$row['materials']}" . ($row['last_error'] ? " erro: {$row['last_error']}" : '') . "\n";
}
