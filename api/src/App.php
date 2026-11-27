<?php
declare(strict_types=1);

namespace KitNatal;

use KitNatal\Http\Response;
use KitNatal\Http\Router;
use KitNatal\Offer\OfferController;
use KitNatal\Offer\OfferRepository;
use Throwable;

/** Monta as rotas. Dependências entram por fábricas para facilitar os testes. */
final class App
{
    /** @param callable():OfferRepository $offerRepo */
    public static function router(callable $offerRepo, ?callable $onError = null): Router
    {
        $router = new Router($onError);

        $router->get('/api/health', static fn () => Response::json(['ok' => true], 200, ['Cache-Control' => 'no-store']));
        $router->get('/api/public/offer', static fn ($req) => (new OfferController($offerRepo()))->show($req));

        return $router;
    }

    public static function logError(Throwable $e): void
    {
        $dir = Env::get('STORAGE_DIR', dirname(__DIR__, 2) . '/storage') . '/logs';
        $line = sprintf("[%s] %s: %s in %s:%d\n", gmdate('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
        if (is_dir($dir) && is_writable($dir)) {
            error_log($line, 3, $dir . '/api.log');
        } else {
            error_log($line);
        }
    }
}
