<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Auto;

/**
 * Mémorise les valeurs déjà utilisées par chaque contrainte UNIQUE (simple ou
 * composite) pour détecter une collision AVANT l'INSERT. Les clés sont
 * normalisées (minuscules, espaces rognés) : une collation insensible à la
 * casse côté MySQL est donc couverte elle aussi.
 */
final class UniqueRegistry
{
    /** @var array<string, array<string, true>> */
    private array $seen = [];

    /** @var array<string, true> */
    private array $loaded = [];

    /**
     * @param list<string> $columns
     */
    public static function scope(string $table, array $columns): string
    {
        return $table . '|' . implode(',', $columns);
    }

    /**
     * @param list<mixed> $values
     */
    public static function keyFor(array $values): string
    {
        return implode("\x1F", array_map(
            static fn (mixed $value): string => mb_strtolower(trim((string) (is_bool($value) ? (int) $value : $value))),
            $values
        ));
    }

    public function isLoaded(string $scope): bool
    {
        return isset($this->loaded[$scope]);
    }

    public function markLoaded(string $scope): void
    {
        $this->loaded[$scope] = true;
    }

    public function has(string $scope, string $key): bool
    {
        return isset($this->seen[$scope][$key]);
    }

    /** Réserve la valeur : false si elle est déjà prise. */
    public function claim(string $scope, string $key): bool
    {
        if ($this->has($scope, $key)) {
            return false;
        }

        $this->seen[$scope][$key] = true;

        return true;
    }

    public function release(string $scope, string $key): void
    {
        unset($this->seen[$scope][$key]);
    }
}
