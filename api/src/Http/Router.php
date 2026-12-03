<?php
declare(strict_types=1);

namespace KitNatal\Http;

use Throwable;

/**
 * Router único. Padrões com parâmetros nomeados: /api/admin/days/{id}
 * Handler: callable(Request $req, array $params): Response
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:callable}> */
    private array $routes = [];

    /** @var callable(Throwable):void|null */
    private $onError;

    public function __construct(?callable $onError = null)
    {
        $this->onError = $onError;
    }

    public function add(string $method, string $pattern, callable $handler): self
    {
        $regex = preg_replace('#\{([a-z_][a-z0-9_]*)\}#i', '(?P<$1>[^/]+)', rtrim($pattern, '/') ?: '/');
        $this->routes[] = ['method' => strtoupper($method), 'regex' => '#^' . $regex . '$#', 'handler' => $handler];
        return $this;
    }

    public function get(string $pattern, callable $handler): self
    {
        return $this->add('GET', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): self
    {
        return $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): self
    {
        return $this->add('DELETE', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): self
    {
        return $this->add('POST', $pattern, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = rtrim($request->path, '/') ?: '/';
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $method = $request->method === 'HEAD' ? 'GET' : $request->method;
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            try {
                return ($route['handler'])($request, $params);
            } catch (Throwable $e) {
                if ($this->onError) {
                    ($this->onError)($e);
                }
                return Response::error(500, 'internal_error', 'Erro interno.');
            }
        }

        if ($allowed !== []) {
            return Response::error(405, 'method_not_allowed', 'Método não permitido.')
                ->withHeader('Allow', implode(', ', array_unique($allowed)));
        }
        return Response::error(404, 'not_found', 'Rota não encontrada.');
    }
}
