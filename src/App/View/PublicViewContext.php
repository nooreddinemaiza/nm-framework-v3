<?php

declare(strict_types=1);

namespace App\View;

final class PublicViewContext
{
    /**
     * The shared public layout also wraps dashboard and installation pages.
     * Keep those screens on their existing design.
     */
    public static function usesRevue(): bool
    {
        $version = (string) app()->environment()->get('PUBLIC_VIEWS_VERSION', 'v2');
        $path = app()->get(\Core\Http\Request::class)->getPathInfo();

        return self::usesRevueFor($version, $path);
    }

    public static function usesRevueFor(string $version, string $path): bool
    {
        if (strtolower(trim($version)) !== 'v2') {
            return false;
        }

        foreach (['/dashboard', '/install', '/api'] as $privatePrefix) {
            if ($path === $privatePrefix || str_starts_with($path, $privatePrefix . '/')) {
                return false;
            }
        }

        return true;
    }
}
