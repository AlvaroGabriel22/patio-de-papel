<?php
declare(strict_types=1);

namespace KitNatal\Http;

final class Request
{
    /**
     * @param array<string,string> $query
     * @param array<string,string> $headers chaves em minúsculas
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly string $ip = '',
        /** @var array<string,string> */
        public readonly array $cookies = [],
        /** @var array<string,mixed> $_FILES */
        public readonly array $files = [],
        /** @var array<string,string> campos de formulário (multipart) */
        public readonly array $post = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with((string) $k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            array_map('strval', $_GET),
            $headers,
            (string) file_get_contents('php://input'),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            array_map('strval', $_COOKIE),
            $_FILES,
            array_map(static fn ($v) => is_string($v) ? $v : '', $_POST),
        );
    }

    /** @return array<mixed>|null */
    public function json(): ?array
    {
        if ($this->body === '') {
            return null;
        }
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : null;
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function isJson(): bool
    {
        return str_starts_with(strtolower((string) $this->header('content-type')), 'application/json');
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
