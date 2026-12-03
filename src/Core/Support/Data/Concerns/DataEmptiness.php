<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

/**
 * @property array $data
 */
trait DataEmptiness
{
    public function removeNulls(): static
    {
        $this->data = $this->removeNullsRecursive($this->data);

        return $this;
    }

    public function removeEmpty(): static
    {
        $this->data = $this->removeEmptyRecursive($this->data);

        return $this;
    }

    public function removeWhere(callable $callback): static
    {
        $this->data = $this->removeWhereRecursive($this->data, $callback);

        return $this;
    }

    public function fillEmpty(mixed $defaultValue): static
    {
        $this->data = $this->fillEmptyRecursive($this->data, $defaultValue);

        return $this;
    }

    public function isCompletelyEmpty(): bool
    {
        return $this->isCompletelyEmptyRecursive($this->data);
    }

    public function hasEmptyFields(): bool
    {
        return $this->hasEmptyFieldsRecursive($this->data);
    }

    public function countEmpty(): int
    {
        return $this->countEmptyRecursive($this->data);
    }

    public function countFilled(): int
    {
        return $this->countFilledRecursive($this->data);
    }

    protected function isEmptyValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private function removeNullsRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_null($value)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->removeNullsRecursive($value);
            }
        }

        return $data;
    }

    private function removeEmptyRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->removeEmptyRecursive($value);
                if (!is_bool($data[$key]) && empty($data[$key])) {
                    unset($data[$key]);
                }
            } elseif ($this->isEmptyValue($value)) {
                unset($data[$key]);
            }
        }

        return $data;
    }

    private function removeWhereRecursive(array $data, callable $callback): array
    {
        foreach ($data as $key => $value) {
            if ($callback($value, $key)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->removeWhereRecursive($value, $callback);
            }
        }

        return $data;
    }

    private function fillEmptyRecursive(array $data, mixed $defaultValue): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->fillEmptyRecursive($value, $defaultValue);
            } elseif ($this->isEmptyValue($value)) {
                $data[$key] = $defaultValue;
            }
        }

        return $data;
    }

    private function isCompletelyEmptyRecursive(mixed $data): bool
    {
        if (!is_array($data)) {
            return $this->isEmptyValue($data);
        }

        if (empty($data)) {
            return true;
        }

        foreach ($data as $value) {
            if (!$this->isCompletelyEmptyRecursive($value)) {
                return false;
            }
        }

        return true;
    }

    private function hasEmptyFieldsRecursive(mixed $data): bool
    {
        if (!is_array($data)) {
            return $this->isEmptyValue($data);
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                if ($this->hasEmptyFieldsRecursive($value)) {
                    return true;
                }
            } elseif ($this->isEmptyValue($value)) {
                return true;
            }
        }

        return false;
    }

    private function countEmptyRecursive(array $data): int
    {
        $count = 0;
        foreach ($data as $value) {
            if (is_array($value)) {
                $count += $this->countEmptyRecursive($value);
            } elseif ($this->isEmptyValue($value)) {
                $count++;
            }
        }

        return $count;
    }

    private function countFilledRecursive(array $data): int
    {
        $count = 0;
        foreach ($data as $value) {
            if (is_array($value)) {
                $count += $this->countFilledRecursive($value);
            } elseif (!$this->isEmptyValue($value)) {
                $count++;
            }
        }

        return $count;
    }
}
