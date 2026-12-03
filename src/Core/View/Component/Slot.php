<?php

declare(strict_types=1);

namespace Core\View\Component;

use ArrayAccess;
use LogicException;
use Stringable;

/**
 * Représente un slot nommé compilé depuis <x-slot:nom attr="...">contenu</x-slot:nom>
 * (ou sa forme auto-fermante <x-slot:nom attr="..." />).
 *
 * Immuable. Implémente Stringable pour que le cas le plus courant — un slot
 * sans attribut particulier, simple "sous-élément" de contenu — reste
 * utilisable exactement comme une chaîne : {!! $header !!} fonctionne que
 * $header soit un Slot ou une chaîne brute (voir Component::render(), qui
 * fait la même chose pour le slot par défaut).
 *
 * Implémente également ArrayAccess afin que les attributs du slot soient
 * lisibles avec la syntaxe tableau ($slot['label'] ?? 'Accueil'), en plus
 * de attr()/has(). Le slot reste immuable : toute tentative d'écriture ou
 * de suppression via la syntaxe tableau lève une exception.
 *
 * Quand le slot porte ses propres attributs (<x-slot:tab label="Accueil">),
 * ceux-ci restent accessibles via attr()/has()/[] sans jamais interférer
 * avec les attributs déclarés directement sur la balise du composant parent —
 * les deux mécanismes (attributs du composant, attributs du slot) coexistent
 * simplement comme deux sources de données distinctes.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class Slot implements Stringable, ArrayAccess
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly string $content,
        public readonly array $attributes = [],
    ) {
    }

    public function __toString(): string
    {
        return $this->content;
    }

    public function attr(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->attributes);
    }

    public function isEmpty(): bool
    {
        return trim($this->content) === '';
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->has((string) $offset);
    }
    public function isPassed(): bool
    {
        return (bool) $this->attr('passed', false);
    }
    public function offsetGet(mixed $offset): mixed
    {
        return $this->attr((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException(sprintf('%s est immuable : impossible de définir un attribut.', self::class));
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException(sprintf('%s est immuable : impossible de supprimer un attribut.', self::class));
    }
}