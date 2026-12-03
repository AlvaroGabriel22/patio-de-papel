<?php
declare(strict_types=1);

/**
 * Tenta de novo os e-mails de entrega que falharam (até 3 novas tentativas por pedido, últimos 7 dias).
 * Cron na Hostinger, a cada 15 min:  /opt/alt/php83/usr/bin/php …/public_html/_app/api/bin/delivery-mail.php
 */

use KitNatal\App;
use KitNatal\Db;

require dirname(__DIR__) . '/src/bootstrap.php';

$r = App::delivery(Db::pdo(), App::configFromEnv())->retry();
if ($r['sent'] || $r['failed']) {
    echo gmdate('c') . " entrega: {$r['sent']} enviados, {$r['failed']} falharam\n";
}
