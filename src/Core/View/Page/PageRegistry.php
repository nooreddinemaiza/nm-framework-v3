<?php

declare(strict_types=1);

namespace Core\View\Page;

final class PageRegistry
{
    /** @var array<string, PageType> */
    private array $types = [];

    public function register(PageType $type): void
    {
        $this->types[$type->name()] = $type;
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    public function get(string $name): PageType
    {
        return $this->types[$name]
            ?? throw new PageException(
                "Type de page inconnu : [{$name}]. Types disponibles : " . implode(', ', $this->names())
            );
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->types);
    }
}
