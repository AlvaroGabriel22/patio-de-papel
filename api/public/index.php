<?php
declare(strict_types=1);

use KitNatal\App;
use KitNatal\Db;
use KitNatal\Env;
use KitNatal\Http\Request;
use KitNatal\Offer\PdoOfferRepository;

// Autoload PSR-4 sem depender de vendor/ em produção
spl_autoload_register(static function (string $class): void {
    $prefix = 'KitNatal\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// .env fica FORA da raiz pública. APP_ENV_FILE permite apontar o caminho em produção.
Env::load(getenv('APP_ENV_FILE') ?: dirname(__DIR__, 2) . '/.env');

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$router = App::router(
    static fn () => new PdoOfferRepository(Db::pdo()),
    [App::class, 'logError'],
);
$router->dispatch(Request::fromGlobals())->send();
