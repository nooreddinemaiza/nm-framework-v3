<?php

declare(strict_types=1);

namespace Core\Support;

use ArrayAccess;
use ArrayIterator;
use Closure;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * @implements IteratorAggregate<int|string, mixed>
 * @implements ArrayAccess<int|string, mixed>
 */
final class Collection implements Countable, IteratorAggregate, ArrayAccess
{
    /**
     * @param array<int|string, mixed> $items
     */
    public function __construct(private array $items = [])
    {
    }

    /**
     * @param array<int|string, mixed> $items
     */
    public static function make(array $items = []): self
    {
        return new self($items);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function isNotEmpty(): bool
    {
        return !$this->isEmpty();
    }

    public function first(?Closure $callback = null, mixed $default = null): mixed
    {
        if ($callback === null) {
            foreach ($this->items as $item) {
                return $item;
            }

            return $default;
        }

        foreach ($this->items as $key => $item) {
            if ($callback($item, $key)) {
                return $item;
            }
        }

        return $default;
    }

    public function last(?Closure $callback = null, mixed $default = null): mixed
    {
        $items = $callback === null
            ? $this->items
            : array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH);

        return $items === [] ? $default : end($items);
    }

    /**
     * @param Closure(mixed, int|string): mixed $callback
     */
    public function map(Closure $callback): self
    {
        $keys   = array_keys($this->items);
        $mapped = array_map($callback, $this->items, $keys);

        return new self(array_combine($keys, $mapped));
    }

    /**
     * @param Closure(mixed, int|string): bool|null $callback
     */
    public function filter(?Closure $callback = null): self
    {
        return new self(
            $callback === null
                ? array_filter($this->items)
                : array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH)
        );
    }

    /**
     * @param Closure(mixed, int|string): bool $callback
     */
    public function reject(Closure $callback): self
    {
        return $this->filter(static fn (mixed $item, int|string $key): bool => !$callback($item, $key));
    }

    /**
     * @param Closure(mixed, int|string): (bool|void) $callback Retourner false arrête l'itération.
     */
    public function each(Closure $callback): static
    {
        foreach ($this->items as $key => $item) {
            if ($callback($item, $key) === false) {
                break;
            }
        }

        return $this;
    }

    public function reduce(Closure $callback, mixed $initial = null): mixed
    {
        return array_reduce($this->items, $callback, $initial);
    }

    public function sum(?string $key = null): int|float
    {
        if ($key === null) {
            return array_sum($this->items);
        }

        return array_sum(array_map(
            fn (mixed $item): int|float => (float) ($this->extractValue($item, $key) ?? 0),
            $this->items
        ));
    }

    public function pluck(string $key): self
    {
        return new self(array_map(fn (mixed $item): mixed => $this->extractValue($item, $key), $this->items));
    }

    public function unique(): self
    {
        return new self(array_values(array_unique($this->items, SORT_REGULAR)));
    }

    public function values(): self
    {
        return new self(array_values($this->items));
    }

    public function keys(): self
    {
        return new self(array_keys($this->items));
    }

    public function sort(?Closure $callback = null): self
    {
        $items = $this->items;

        if ($callback === null) {
            sort($items);
        } else {
            usort($items, $callback);
        }

        return new self($items);
    }

    public function sortBy(string $key, bool $descending = false): self
    {
        $items = $this->items;

        usort($items, function (mixed $a, mixed $b) use ($key, $descending): int {
            $result = $this->extractValue($a, $key) <=> $this->extractValue($b, $key);

            return $descending ? -$result : $result;
        });

        return new self($items);
    }

    public function slice(int $offset, ?int $length = null): self
    {
        return new self(array_slice($this->items, $offset, $length, true));
    }

    public function take(int $count): self
    {
        return $count >= 0 ? $this->slice(0, $count) : $this->slice($count);
    }

    /**
     * @return self<int, self>
     */
    public function chunk(int $size): self
    {
        return new self(array_map(
            static fn (array $chunk): self => new self($chunk),
            array_chunk($this->items, max(1, $size), true)
        ));
    }

    public function contains(mixed $value): bool
    {
        return in_array($value, $this->items, true);
    }

    public function implode(string $glue, ?string $key = null): string
    {
        $values = $key === null ? $this->items : $this->pluck($key)->all();

        return implode($glue, array_map(static fn (mixed $v): string => (string) $v, $values));
    }

    /**
     * @param array<int|string, mixed>|self $items
     */
    public function merge(array|self $items): self
    {
        $other = $items instanceof self ? $items->all() : $items;

        return new self([...$this->items, ...$other]);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        return array_map(
            static fn (mixed $item): mixed => $item instanceof self ? $item->toArray() : $item,
            $this->items
        );
    }

    private function extractValue(mixed $item, string $key): mixed
    {
        if (is_array($item)) {
            return $item[$key] ?? null;
        }

        if (is_object($item)) {
            return $item->{$key} ?? null;
        }

        return null;
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->items[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            $this->items[] = $value;
        } else {
            $this->items[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->items[$offset]);
    }
}