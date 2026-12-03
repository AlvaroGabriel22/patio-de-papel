<?php
declare(strict_types=1);

/**
 * Reenvia para a Meta (Conversions API) os Purchases que falharam nos últimos 7 dias.
 * Cron na Hostinger, a cada 15 min:  php /home/USUARIO/kit-natal/api/bin/meta-capi.php
 */

use KitNatal\App;
use KitNatal\Db;

require dirname(__DIR__) . '/src/bootstrap.php';

$r = App::kiwify(Db::pdo(), App::configFromEnv())->retryPurchases();
if ($r['sent'] || $r['failed']) {
    echo gmdate('c') . " meta-capi: {$r['sent']} enviados, {$r['failed']} falharam\n";
}
