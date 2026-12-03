<?php

declare(strict_types=1);

namespace Core\Database\Seeder\Faker;

use InvalidArgumentException;

/**
 * Source d'aléa unique du générateur.
 *
 * - Sans graine : random_int() (cryptographiquement sûr).
 * - Avec graine : mt_rand() initialisé par mt_srand(), donc reproductible
 *   (même jeu de données à chaque exécution).
 *
 * Attention : mt_srand() est global au processus, une graine fixée ici
 * influence aussi les autres appels à mt_rand()/rand() de la requête.
 */
final class Randomizer
{
    private bool $seeded = false;

    public function __construct(?int $seed = null)
    {
        if ($seed !== null) {
            mt_srand($seed);
            $this->seeded = true;
        }
    }

    public function isSeeded(): bool
    {
        return $this->seeded;
    }

    public function int(int $min, int $max): int
    {
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }

        if ($min === $max) {
            return $min;
        }

        return $this->seeded ? mt_rand($min, $max) : random_int($min, $max);
    }

    /** Flottant dans [0, 1). */
    public function float(): float
    {
        return $this->int(0, 999_999_999) / 1_000_000_000;
    }

    /** @param float $probability Entre 0 (jamais) et 1 (toujours). */
    public function chance(float $probability): bool
    {
        if ($probability <= 0.0) {
            return false;
        }

        if ($probability >= 1.0) {
            return true;
        }

        return $this->float() < $probability;
    }

    /**
     * @param array<array-key, mixed> $items
     */
    public function pick(array $items): mixed
    {
        if ($items === []) {
            throw new InvalidArgumentException('Impossible de tirer un élément dans une liste vide.');
        }

        $items = array_values($items);

        return $items[$this->int(0, count($items) - 1)];
    }

    public function digits(int $length): string
    {
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= (string) $this->int(0, 9);
        }

        return $out;
    }

    public function hex(int $length): string
    {
        $chars = '0123456789abcdef';
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[$this->int(0, 15)];
        }

        return $out;
    }

    /** Lettres majuscules A-Z. */
    public function letters(int $length): string
    {
        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= chr($this->int(65, 90));
        }

        return $out;
    }
}
