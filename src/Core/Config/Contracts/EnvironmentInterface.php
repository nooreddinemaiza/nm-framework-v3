<?php

declare(strict_types=1);

namespace Core\Config\Contracts;

interface EnvironmentInterface
{
    public function load(): static;

    public function reload(): static;

    public function get(string $key, mixed $default = null): mixed;

    public function getBool(string $key, bool $default = false): bool;

    public function getInt(string $key, int $default = 0): int;

    public function set(string $key, string $value): static;

    public function has(string $key): bool;

    public function delete(string $key): static;

    /**
     * @return array<string, string>
     */
    public function all(): array;

    public function save(): bool;

    /**
     * @param array<string, string> $variables
     */
    public function merge(array $variables): static;

    /**
     * @return array<string, string>
     */
    public function toArray(): array;

    public function clear(): static;

    public function exists(): bool;

    public function isLoaded(): bool;
    public function deleteKeys(array $keys = []): static;
}
