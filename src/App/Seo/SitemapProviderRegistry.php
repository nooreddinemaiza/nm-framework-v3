<?php

declare(strict_types=1);

namespace App\Seo;

use Closure;
use InvalidArgumentException;

final class SitemapProviderRegistry
{
    /** @var array<string, Closure(): (SitemapProviderInterface|null)> */
    private array $providers = [];

    /** @param callable(): (SitemapProviderInterface|null) $resolver */
    public function register(string $name, callable $resolver): void
    {
        if ($name === '' || isset($this->providers[$name])) {
            throw new InvalidArgumentException("La source sitemap « {$name} » est vide ou déjà enregistrée.");
        }

        $this->providers[$name] = Closure::fromCallable($resolver);
    }

    /**
     * @return iterable<array{path: string, lastmod?: string|null}>
     */
    public function entries(): iterable
    {
        foreach ($this->providers as $resolve) {
            $provider = $resolve();
            if ($provider === null) {
                continue;
            }
            if (!$provider instanceof SitemapProviderInterface) {
                throw new \LogicException('Une source sitemap doit implémenter SitemapProviderInterface.');
            }

            yield from $provider->entries();
        }
    }
}
