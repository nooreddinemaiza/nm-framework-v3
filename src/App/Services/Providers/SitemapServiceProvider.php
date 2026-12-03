<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Seo\SitemapProviderRegistry;
use App\Seo\SitemapService;
use Core\Container\AbstractServiceProvider;
use InvalidArgumentException;

final class SitemapServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->singleton(SitemapProviderRegistry::class, static fn (): SitemapProviderRegistry => new SitemapProviderRegistry());
        $this->singleton(SitemapService::class, function (): SitemapService {
            $disallow = $this->app()->config('seo.robots.disallow', ['/dashboard/', '/install/']);
            if (!is_array($disallow)) {
                throw new InvalidArgumentException('La configuration seo.robots.disallow doit être un tableau.');
            }

            return new SitemapService(
                $this->app()->files(),
                $this->get(SitemapProviderRegistry::class),
                (string) $this->app()->env('APP_URL', $this->app()->config('APP.APP_URL', '')),
                array_values($disallow),
            );
        });
    }
}
