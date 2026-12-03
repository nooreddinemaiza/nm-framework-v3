<?php

declare(strict_types=1);

namespace Core\Services;

final class IndependentServiceRegistry
{
    /** @var array<string, string> */
    private array $statuses = [];

    /**
     * @param array<string, IndependentServiceDefinition> $services
     */
    public function __construct(private readonly array $services)
    {
        foreach ($services as $id => $_service) {
            $this->statuses[$id] = 'discovered';
        }
    }

    public function get(string $id): ?IndependentServiceDefinition
    {
        return $this->services[$id] ?? null;
    }

    /**
     * @return array<string, IndependentServiceDefinition>
     */
    public function all(): array
    {
        return $this->services;
    }

    public function setStatus(string $id, string $status): void
    {
        if (isset($this->services[$id])) {
            $this->statuses[$id] = $status;
        }
    }

    public function status(string $id): ?string
    {
        return $this->statuses[$id] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function statuses(): array
    {
        return $this->statuses;
    }

    /**
     * @return array<string, string>
     */
    public function migrationDirectories(): array
    {
        $directories = [];
        foreach ($this->services as $id => $service) {
            if ($service->components['migrations']) {
                $directories[$id] = $service->componentPath('migrations');
            }
        }

        return $directories;
    }

    /**
     * @return array<string, string>
     */
    public function componentPaths(string $component): array
    {
        $paths = [];
        foreach ($this->services as $id => $service) {
            if (($service->components[$component] ?? false) === true) {
                $path = $service->componentPath($component);
                if ($path !== null) {
                    $paths[$id] = $path;
                }
            }
        }

        return $paths;
    }
}
