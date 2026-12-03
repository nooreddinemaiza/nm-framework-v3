<?php

declare(strict_types=1);

namespace Core\Console;

final class Input
{
    /**
     * @param list<string>          $arguments Arguments positionnels (sans les options).
     * @param array<string, mixed>  $options   Options --clé=valeur ou --flag (true).
     */
    public function __construct(
        private readonly array $arguments = [],
        private readonly array $options = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }

    public function argument(int $index, ?string $default = null): ?string
    {
        return $this->arguments[$index] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->options;
    }

    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name] ?? $default;
    }

    public function hasOption(string $name): bool
    {
        return array_key_exists($name, $this->options);
    }

    public function flag(string $name): bool
    {
        return ($this->options[$name] ?? false) === true;
    }
}