<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Groupe : conteneur d'enfants (NavLink ou NavGroup).
 * Un groupe sans enfant visible est automatiquement filtré.
 */
final class NavGroup implements NavNode
{
    private ?NavBadge $badge = null;
    private bool $hidden = false;

    /**
     * @param list<NavNode> $children
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private array $children = [],
        private ?string $icon = null,
    ) {}

    public static function create(string $label, array $children = [], ?string $key = null): self
    {
        // Si aucune clé explicite, on dérive du label (stable).
        $key ??= self::slug($label);
        return new self($key, $label, $children);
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

    public function when(bool $condition): self
    {
        $this->hidden = !$condition;
        return $this;
    }

    public function add(NavNode ...$nodes): self
    {
        foreach ($nodes as $node) {
            $this->children[] = $node;
        }
        return $this;
    }

    /** @return list<NavNode> */
    public function children(): array { return $this->children; }

    public function key(): string { return $this->key; }
    public function label(): string { return $this->label; }
    public function icon(): ?string { return $this->icon; }
    public function isHidden(): bool { return $this->hidden; }
    public function badge(): ?NavBadge { return $this->badge; }

    public function isActive(?string $active): bool
    {
        // Un groupe est actif si un de ses enfants l'est.
        foreach ($this->children as $child) {
            if ($child->isActive($active)) {
                return true;
            }
        }
        return false;
    }

    /** Filtre récursivement et retire les groupes vides. */
    public function filtered(): ?self
    {
        if ($this->hidden) {
            return null;
        }
        $kept = [];
        foreach ($this->children as $child) {
            if ($child instanceof NavGroup) {
                $f = $child->filtered();
                if ($f !== null) {
                    $kept[] = $f;
                }
            } elseif (!$child->isHidden()) {
                $kept[] = $child;
            }
        }
        if ($kept === []) {
            return null;
        }
        $clone = clone $this;
        $clone->children = $kept;
        return $clone;
    }

    private static function slug(string $label): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $label), '-'));
        return $slug !== '' ? $slug : 'group';
    }
}