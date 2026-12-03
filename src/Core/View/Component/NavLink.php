<?php

declare(strict_types=1);

namespace Core\View\Component;

final class NavLink implements NavNode
{
    private ?NavBadge $badge = null;
    private bool $hidden = false;

    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $url,
        private ?string $icon = null,
        private bool $enabled = true,
    ) {}

    public static function create(string $label, string $url, string $key): self
    {
        return new self($key, $label, $url);
    }

    public function withIcon(string $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function withBadge(NavBadge $badge): self
    {
        $this->badge = $badge;
        return $this;
    }

    /** Ancien ->when() : masque le lien si la condition est fausse. */
    public function when(bool $condition): self
    {
        $this->hidden = !$condition;
        return $this;
    }

    /** Désactive le clic (utile pour un parent cliquable remplacé par groupe). */
    public function disabled(): self
    {
        $this->enabled = false;
        return $this;
    }

    public function key(): string { return $this->key; }
    public function label(): string { return $this->label; }
    public function url(): string { return $this->url; }
    public function icon(): ?string { return $this->icon; }
    public function isEnabled(): bool { return $this->enabled; }
    public function isHidden(): bool { return $this->hidden; }
    public function badge(): ?NavBadge { return $this->badge; }

    public function isActive(?string $active): bool
    {
        return $active !== null && $this->key === $active;
    }
}