<?php
declare(strict_types=1);

use KitNatal\App;
use KitNatal\Db;
use KitNatal\Http\Deferred;
use KitNatal\Http\Request;

require dirname(__DIR__) . '/src/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$config = App::configFromEnv();
$router = App::router(static fn () => Db::pdo(), $config, [App::class, 'logError']);
App::handle($router, Request::fromGlobals(), $config['allowed_origins'])->send();

// Resposta já foi para o navegador; agora as tarefas lentas (ex.: avisar o n8n).
Deferred::finishRequest();
Deferred::run([App::class, 'logError']);
