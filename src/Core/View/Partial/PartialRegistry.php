<?php
declare(strict_types=1);

namespace Core\View\Partial;

use Core\View\ViewFactory;

final class PartialRegistry
{
    /** @var array<string, array<string, mixed>> */
    private array $partials = [];

    public function __construct(private readonly ViewFactory $factory)
    {
    }

    /**
     * Crée une partie avec des données par défaut
     */
    public function make(string $name, array $data = []): Partial
    {
        $defaultData = $this->partials[$name] ?? [];
        return new Partial($this->factory, $name, array_merge($defaultData, $data));
    }

    /**
     * Enregistre des données par défaut pour une partie
     */
    public function register(string $name, array $defaultData): void
    {
        $this->partials[$name] = $defaultData;
    }

    /**
     * Rend une partie directement
     */
    public function render(string $name, array $data = []): string
    {
        return $this->make($name, $data)->render();
    }
}