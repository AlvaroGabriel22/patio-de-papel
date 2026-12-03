<?php
declare(strict_types=1);

namespace KitNatal\Http;

final class Response
{
    /**
     * @param array<string,string> $headers
     * @param list<string> $cookies linhas completas de Set-Cookie
     * @param string|null $file caminho de arquivo enviado com readfile() no lugar de $body
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly ?string $file = null,
    ) {
    }

    /** @param array<string,string> $headers */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return new self($status, $body, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    /** @param array<string,mixed> $extra */
    public static function error(int $status, string $code, string $message, array $extra = []): self
    {
        return self::json(['error' => ['code' => $code, 'message' => $message] + $extra], $status, ['Cache-Control' => 'no-store']);
    }

    public static function noContent(): self
    {
        return new self(204, '', ['Cache-Control' => 'no-store']);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, $this->body, [$name => $value] + $this->headers, $this->cookies, $this->file);
    }

    public function withCookie(string $setCookieLine): self
    {
        return new self($this->status, $this->body, $this->headers, [...$this->cookies, $setCookieLine], $this->file);
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return null;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        foreach ($this->cookies as $line) {
            header('Set-Cookie: ' . $line, false);
        }
        if ($this->file !== null) {
            readfile($this->file);
            return;
        }
        // Com o tamanho declarado, o navegador encerra a requisição sem esperar as tarefas adiadas (Deferred).
        header('Content-Length: ' . strlen($this->body));
        echo $this->body;
    }
}
