<?php

declare(strict_types=1);

namespace Core\View\Cache;

final class FileTemplateCache implements TemplateCacheInterface
{
    public function __construct(
        private readonly string $directory,
        private readonly bool $enabled = true,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function path(string $template): string
    {
        return rtrim($this->directory, '/')
            . '/'
            . sha1(realpath($template) ?: $template)
            . '.php';
    }

    public function isFresh(string $template): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $compiled = $this->path($template);

        return is_file($compiled)
            && is_file($template)
            && filemtime($compiled) >= filemtime($template);
    }

    /**
     * Si le cache est désactivé, on n'écrit RIEN sur disque : on renvoie un
     * fichier temporaire jetable (comportement identique à NullTemplateCache).
     * Cela évite d'accumuler des fichiers .php orphelins quand l'utilisateur
     * a explicitement désactivé le cache en développement.
     */
    public function store(string $template, string $compiled): string
    {
        if (!$this->enabled) {
            $path = $this->temporaryPath();
            $this->write($path, $compiled);
            register_shutdown_function(static function () use ($path): void {
                if (is_file($path)) {
                    @unlink($path);
                }
            });
            return $path;
        }

        $this->ensureDirectoryExists();

        $path = $this->path($template);
        $this->write($path, $compiled);

        return $path;
    }

    public function forget(string $template): bool
    {
        $path = $this->path($template);

        return !is_file($path) || unlink($path);
    }

    public function clear(): bool
    {
        if (!is_dir($this->directory)) {
            return true;
        }

        foreach (glob(rtrim($this->directory, '/') . '/*.php') ?: [] as $file) {
            unlink($file);
        }

        return true;
    }

    private function temporaryPath(): string
    {
        return tempnam(sys_get_temp_dir(), 'view_') . '.php';
    }

    private function write(string $path, string $compiled): void
    {
        if (file_put_contents($path, $compiled) === false) {
            throw new TemplateCacheException(
                500,
                "Impossible d'écrire [$path]."
            );
        }
    }

    private function ensureDirectoryExists(): void
    {
        if (
            !is_dir($this->directory)
            && !mkdir($this->directory, 0755, true)
            && !is_dir($this->directory)
        ) {
            throw new TemplateCacheException(
                500,
                "Impossible de créer {$this->directory}"
            );
        }
    }
}
