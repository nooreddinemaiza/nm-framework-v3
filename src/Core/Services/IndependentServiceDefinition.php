<?php

declare(strict_types=1);

namespace Core\Services;

final class IndependentServiceDefinition
{
    /**
     * @param list<string> $dependencies
     * @param array<string, bool> $components
     * @param array<string, mixed> $manifest
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $namespace,
        public readonly string $provider,
        public readonly string $rootPath,
        public readonly string $sourcePath,
        public readonly array $dependencies,
        public readonly array $components,
        public readonly array $manifest,
    ) {
    }

    public function componentPath(string $component): ?string
    {
        return match ($component) {
            'routes' => $this->rootPath . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'web.php',
            'migrations' => $this->rootPath . DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR . 'Migrations',
            'seeders' => $this->rootPath . DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR . 'Seeders',
            'views' => $this->rootPath . DIRECTORY_SEPARATOR . 'Views',
            'config' => $this->rootPath . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'config.php',
            'resources' => $this->rootPath . DIRECTORY_SEPARATOR . 'Resources',
            default => null,
        };
    }
}
