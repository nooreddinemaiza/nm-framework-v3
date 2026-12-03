<?php

declare(strict_types=1);

namespace Core\View\Component;

use Core\View\ViewFactory;

final class ComponentRegistry
{
    /** @var array<string, class-string<Component>> */
    private array $components = [];

    /** @var array<string, Component> */
    private array $instances = [];

    public function __construct(private readonly ViewFactory $factory)
    {
    }

    /**
     * Enregistre un composant
     */
    public function register(string $name, string $componentClass): void
    {
        if (!is_subclass_of($componentClass, Component::class)) {
            throw new \InvalidArgumentException("$componentClass must extend " . Component::class);
        }
        $this->components[$name] = $componentClass;
    }

    public function registerMany(array $components): void
    {
        if (!$components) {
            throw new \InvalidArgumentException('Expecting an array [$name => $class] ');
        }
        foreach ($components as $name => $class) {
            if (!$this->has($name))
                $this->register($name, $class);
        }
    }
    /**
     * Crée une instance de composant
     */
    public function make(string $name, array $data = []): Component
    {
        if (!isset($this->components[$name])) {
            throw new \InvalidArgumentException("Component '$name' not registered");
        }

        $class = $this->components[$name];
        return new $class($this->factory, $data);
    }

    /**
     * Rend un composant directement
     */
    public function render(string $name, array $data = []): string
    {
        return $this->make($name, $data)->render();
    }

    /**
     * Enregistre une instance de composant (singleton)
     */
    public function instance(string $name, Component $component): void
    {
        $this->instances[$name] = $component;
    }

    /**
     * Récupère une instance de composant
     */
    public function get(string $name): ?Component
    {
        return $this->instances[$name] ?? null;
    }
    public function getAll(): array
    {
        return $this->components;
    }
    /**
     * Récupère une instance de composant
     */
    public function has(string $name): bool
    {
        return in_array($name, $this->components);
    }

}
