<?php

declare(strict_types=1);

namespace Core\Database\Stats\Admin;

use Closure;
use Core\Database\Model;
use Core\Database\Stats\UnknownWidget;
use InvalidArgumentException;

final class StatsResource
{
    private string $singular;
    private string $plural;
    /** @var list<StatsWidget> */
    private array $widgets = [];
    /** @var list<string> */
    private array $enabled = ['view', 'export', 'api', 'refresh', 'compare'];
    /** @var array<string, string> */
    private array $permissions = [];
    private ?Closure $configure = null;

    /** @param class-string<Model> $model */
    private function __construct(private readonly string $slug, private readonly string $model)
    {
        $this->singular = $this->plural = ucfirst($slug);
    }

    /** @param class-string<Model> $model */
    public static function make(string $slug, string $model): self
    {
        if (preg_match('/^[a-z][a-z0-9_-]*$/', $slug) !== 1) {
            throw new InvalidArgumentException("Identifiant de ressource invalide : {$slug}.");
        }
        if (!is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Le modèle {$model} doit étendre " . Model::class . '.');
        }

        return new self($slug, $model);
    }

    public function label(string $singular, ?string $plural = null): self
    {
        $this->singular = $singular;
        $this->plural = $plural ?? $singular;

        return $this;
    }

    public function widgets(StatsWidget ...$widgets): self
    {
        $keys = array_fill_keys(array_map(static fn(StatsWidget $widget): string => $widget->key(), $this->widgets), true);
        foreach ($widgets as $widget) {
            if (isset($keys[$widget->key()])) {
                throw new InvalidArgumentException("Widget dupliqué : {$widget->key()}.");
            }
            $keys[$widget->key()] = true;
            $this->widgets[] = $widget;
        }

        return $this;
    }

    public function configure(Closure $configure): self
    {
        $this->configure = $configure;

        return $this;
    }

    public function enable(string ...$capabilities): self
    {
        $this->enabled = array_values(array_unique([...$this->enabled, ...$this->validated($capabilities)]));

        return $this;
    }

    public function disable(string ...$capabilities): self
    {
        $this->enabled = array_values(array_diff($this->enabled, $this->validated($capabilities)));

        return $this;
    }

    /** @param array<string, string> $permissions */
    public function permissions(array $permissions): self
    {
        foreach (array_keys($permissions) as $capability) {
            if (!in_array($capability, ['view', 'export', 'api', 'refresh', 'compare'], true)) {
                throw new InvalidArgumentException("Capacité Stats inconnue : {$capability}.");
            }
        }
        $this->permissions = [...$this->permissions, ...$permissions];

        return $this;
    }

    public function slug(): string { return $this->slug; }
    public function model(): string { return $this->model; }
    public function singular(): string { return $this->singular; }
    public function plural(): string { return $this->plural; }
    /** @return list<StatsWidget> */
    public function widgetsList(): array { return $this->widgets; }
    public function enabled(string $capability): bool { return in_array($capability, $this->enabled, true); }
    public function permissionFor(string $capability): string { return $this->permissions[$capability] ?? "{$this->slug}.{$capability}"; }
    public function configureCallback(): ?Closure { return $this->configure; }

    public function widget(string $key): StatsWidget
    {
        foreach ($this->widgets as $widget) {
            if ($widget->key() === $key) {
                return $widget;
            }
        }

        throw new UnknownWidget("Widget inconnu : {$key}.");
    }

    /** @return list<string> */
    private function validated(array $capabilities): array
    {
        $known = ['view', 'export', 'api', 'refresh', 'compare'];
        foreach ($capabilities as $capability) {
            if (!in_array($capability, $known, true)) {
                throw new InvalidArgumentException("Capacité Stats inconnue : {$capability}.");
            }
        }

        return $capabilities;
    }
}
