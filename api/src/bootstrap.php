<?php
declare(strict_types=1);

// Autoload PSR-4 sem depender de vendor/ em produção.
spl_autoload_register(static function (string $class): void {
    $prefix = 'KitNatal\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

/*
 * Onde ficam a configuração e os uploads:
 * - Desenvolvimento (repositório): .env e storage/ na raiz do projeto.
 * - Produção (Hostinger, publicado com `hostinger up`): o código fica em public_html/_app/api/src. Como cada
 *   deploy substitui o public_html inteiro, a configuração (kit-natal.env) e os uploads (kit-natal-storage/)
 *   ficam UMA PASTA ACIMA do public_html, onde o deploy não mexe e a web não alcança.
 * APP_ENV_FILE e STORAGE_DIR no ambiente têm prioridade.
 */
(static function (): void {
    $root = dirname(__DIR__, 2);                   // repositório: raiz | produção: public_html/_app
    $isProduction = basename($root) === '_app';
    $siteRoot = $isProduction ? dirname($root, 2) : $root; // produção: pasta acima do public_html

    $envFile = getenv('APP_ENV_FILE') ?: ($isProduction ? $siteRoot . '/kit-natal.env' : $root . '/.env');
    KitNatal\Env::load($envFile);

    if (KitNatal\Env::get('STORAGE_DIR', '') === '') {
        putenv('STORAGE_DIR=' . ($isProduction ? $siteRoot . '/kit-natal-storage' : $root . '/storage'));
    }
})();
