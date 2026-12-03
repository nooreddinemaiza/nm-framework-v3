<?php

declare(strict_types=1);

namespace Core\Security;

final class Sanitizer
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    public static function clean(string $value): string
    {
        return htmlspecialchars(trim($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function stripTags(string $value, string $allowedTags = ''): string
    {
        return strip_tags($value, $allowedTags);
    }

    /**
     * Applique clean() récursivement à toutes les valeurs string d'un tableau,
     * en laissant les autres types (int, bool, null...) inchangés.
     *
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    public static function cleanArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result[$key] = match (true) {
                is_string($value) => self::clean($value),
                is_array($value)  => self::cleanArray($value),
                default            => $value,
            };
        }

        return $result;
    }
}