<?php

declare(strict_types=1);

namespace Core\Services\Registry;

final class GitHubPagesRegistryProvider implements RegistryProviderInterface
{
    private readonly string $baseUrl;

    public function __construct(
        string $baseUrl,
        private readonly RegistryHttpClientInterface $http,
    ) {
        $parts = parse_url($baseUrl);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('L’URL de base du registre doit être HTTPS et ne contenir ni identifiants ni paramètres.');
        }

        $this->baseUrl = rtrim($baseUrl, '/') . '/';
    }

    public function fetchIndex(?string $etag = null): RegistryHttpResponse
    {
        $headers = [];
        if ($etag !== null) {
            if (strlen($etag) > 512 || preg_match('/[\r\n\x00-\x1F\x7F]/', $etag) === 1) {
                throw new \InvalidArgumentException('L’ETag du registre est invalide.');
            }
            $headers['If-None-Match'] = $etag;
        }

        return $this->http->get($this->baseUrl . 'catalog/index.json', $headers);
    }

    public function fetchManifest(string $reference): RegistryHttpResponse
    {
        $this->assertSafeReference($reference);

        return $this->http->get($this->baseUrl . $reference);
    }

    private function assertSafeReference(string $reference): void
    {
        if ($reference === ''
            || str_starts_with($reference, '/')
            || str_contains($reference, '\\')
            || str_contains($reference, '%')
            || str_contains($reference, ':')
            || str_contains($reference, '?')
            || str_contains($reference, '#')
            || preg_match('/^[A-Za-z0-9._\/-]+$/', $reference) !== 1) {
            throw new \InvalidArgumentException('La référence du manifeste doit être un chemin relatif sûr.');
        }

        foreach (explode('/', $reference) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \InvalidArgumentException('La référence du manifeste contient un segment interdit.');
            }
        }
    }
}
