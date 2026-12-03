<?php

declare(strict_types=1);

namespace Core\View\Cache;

final class NullTemplateCache implements TemplateCacheInterface
{
    public function enabled(): bool
    {
        return false;
    }

    public function path(string $template): string
    {
        return rtrim(sys_get_temp_dir(), '/') . '/' . uniqid('view_', true) . '.php';
    }

    public function isFresh(string $template): bool
    {
        return false;
    }

    public function store(string $template, string $compiled): string
    {
        $path = $this->path($template);

        if (file_put_contents($path, $compiled) === false) {
            throw new TemplateCacheException(
                500,
                "Impossible d'écrire [$path]."
            );
        }

        return $path;
    }

    public function forget(string $template): bool
    {
        return true;
    }

    public function clear(): bool
    {
        return true;
    }
}
