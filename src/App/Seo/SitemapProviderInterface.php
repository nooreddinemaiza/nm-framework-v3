<?php

declare(strict_types=1);

namespace App\Seo;

interface SitemapProviderInterface
{
    /**
     * @return iterable<array{path: string, lastmod?: string|null}>
     */
    public function entries(): iterable;
}
