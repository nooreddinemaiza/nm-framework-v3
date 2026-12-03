<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

use Traversable;
use ArrayIterator;

/**
 * Implémente les interfaces standard PHP pour une classe qui expose
 * une propriété protégée `array $data`.
 *
 * @property array $data
 */
trait ArrayAccessible
{
    public function jsonSerialize(): mixed
    {
        return $this->data;
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->has((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $offset === null ? $this->data[] = $value : $this->set((string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->remove((string) $offset);
    }
}
