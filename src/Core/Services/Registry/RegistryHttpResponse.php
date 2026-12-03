<?php

declare(strict_types=1);

namespace Core\Services\Registry;

final class RegistryHttpResponse
{
    public readonly int $status;
    public readonly string $body;

    /**
     * @var array<string, string> Header names are stored in lowercase.
     */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(int $status, string $body, array $headers = [])
    {
        $this->status = $status;
        $this->body = $body;
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        $this->headers = $normalized;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
