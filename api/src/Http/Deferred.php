<?php
declare(strict_types=1);

namespace KitNatal\Http;

use Throwable;

/**
 * Tarefas que rodam DEPOIS de a resposta ir para o navegador (ex.: na S4, o evento Purchase da Meta CAPI).
 * Na Hostinger (LiteSpeed) usa litespeed_finish_request(); no PHP-FPM, fastcgi_finish_request().
 * Sem nenhum dos dois, roda no fim da requisição mesmo (com timeout curto no cliente HTTP).
 */
final class Deferred
{
    /** @var list<callable():void> */
    private static array $tasks = [];

    public static function add(callable $task): void
    {
        self::$tasks[] = $task;
    }

    /** @param callable(Throwable):void|null $onError */
    public static function run(?callable $onError = null): void
    {
        $tasks = self::$tasks;
        self::$tasks = [];
        foreach ($tasks as $t) {
            try {
                $t();
            } catch (Throwable $e) {
                if ($onError) {
                    $onError($e);
                }
            }
        }
    }

    public static function finishRequest(): void
    {
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            @ob_flush();
            flush();
        }
    }
}
