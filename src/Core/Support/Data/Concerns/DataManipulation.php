<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

use InvalidArgumentException;

/**
 * @property array $data
 */
trait DataManipulation
{
    public function push(string $key, mixed $value): static
    {
        $existing = $this->get($key, []);
        if (!is_array($existing)) {
            throw new InvalidArgumentException("Clé {$key} n'est pas un tableau");
        }
        $existing[] = $value;

        return $this->set($key, $existing);
    }

    public function merge(string $key, array $values): static
    {
        $existing = $this->get($key, []);

        return $this->set($key, array_merge((array) $existing, $values));
    }

    public function increment(string $key, int|float $amount = 1): static
    {
        $current = $this->get($key, 0);

        return $this->set($key, $current + $amount);
    }

    public function decrement(string $key, int|float $amount = 1): static
    {
        return $this->increment($key, -$amount);
    }
}
