<?php

declare(strict_types=1);

namespace Core\Services\Registry;

interface RegistryHttpClientInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function get(string $url, array $headers = []): RegistryHttpResponse;
}
