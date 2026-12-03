<?php
declare(strict_types=1);

// Entrada pública da API. O código fica em public_html/_app (bloqueado para a web pelo .htaccess).
// Esta mesma entrada atende fluxlabio.tech/api e admin.fluxlabio.tech/api.
$app = null;
for ($dir = __DIR__, $i = 0; $i < 4; $i++, $dir = dirname($dir)) {
    if (is_file($dir . '/_app/api/public/index.php')) {
        $app = $dir . '/_app/api/public/index.php';
        break;
    }
}
if ($app === null) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo '{"error":{"code":"app_missing","message":"Aplicação não encontrada."}}';
    exit;
}
require $app;
