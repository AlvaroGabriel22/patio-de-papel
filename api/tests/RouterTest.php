<?php
declare(strict_types=1);

namespace KitNatal\Tests;

use KitNatal\Http\Request;
use KitNatal\Http\Response;
use KitNatal\Http\Router;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RouterTest extends TestCase
{
    private function router(?callable $onError = null): Router
    {
        $r = new Router($onError);
        $r->get('/api/ping', fn () => Response::json(['pong' => true]));
        $r->get('/api/days/{num}', fn ($req, $p) => Response::json(['num' => $p['num']]));
        $r->post('/api/ping', fn () => Response::json(['posted' => true], 201));
        $r->get('/api/boom', fn () => throw new RuntimeException('falhou'));
        return $r;
    }

    public function testMatchesStaticRoute(): void
    {
        $res = $this->router()->dispatch(new Request('GET', '/api/ping'));
        self::assertSame(200, $res->status);
        self::assertSame('{"pong":true}', $res->body);
    }

    public function testIgnoresTrailingSlash(): void
    {
        self::assertSame(200, $this->router()->dispatch(new Request('GET', '/api/ping/'))->status);
    }

    public function testExtractsNamedParams(): void
    {
        $res = $this->router()->dispatch(new Request('GET', '/api/days/7'));
        self::assertSame('{"num":"7"}', $res->body);
    }

    public function testDistinguishesMethods(): void
    {
        self::assertSame(201, $this->router()->dispatch(new Request('POST', '/api/ping'))->status);
    }

    public function testHeadFallsBackToGet(): void
    {
        self::assertSame(200, $this->router()->dispatch(new Request('HEAD', '/api/ping'))->status);
    }

    public function testReturns404ForUnknownPath(): void
    {
        $res = $this->router()->dispatch(new Request('GET', '/api/nada'));
        self::assertSame(404, $res->status);
        self::assertStringContainsString('not_found', $res->body);
    }

    public function testReturns405WithAllowHeader(): void
    {
        $res = $this->router()->dispatch(new Request('DELETE', '/api/ping'));
        self::assertSame(405, $res->status);
        self::assertSame('GET, POST', $res->headers['Allow']);
    }

    public function testParamDoesNotCrossSlashes(): void
    {
        self::assertSame(404, $this->router()->dispatch(new Request('GET', '/api/days/1/2'))->status);
    }

    public function testExceptionBecomes500WithoutLeakingMessage(): void
    {
        $seen = null;
        $res = $this->router(function ($e) use (&$seen) { $seen = $e; })->dispatch(new Request('GET', '/api/boom'));
        self::assertSame(500, $res->status);
        self::assertStringNotContainsString('falhou', $res->body);
        self::assertInstanceOf(RuntimeException::class, $seen);
    }
}
