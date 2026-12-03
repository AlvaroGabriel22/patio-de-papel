<?php
declare(strict_types=1);

namespace KitNatal\Support;

interface HttpClient
{
    /**
     * POST com corpo JSON.
     * @param array<mixed> $body
     * @param array<string,string> $headers
     * @return array{status:int,body:string}
     * @throws \RuntimeException em falha de rede/timeout
     */
    public function postJson(string $url, array $body, array $headers = [], int $timeoutSeconds = 4): array;
}
