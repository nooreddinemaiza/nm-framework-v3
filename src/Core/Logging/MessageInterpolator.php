<?php

declare(strict_types=1);

namespace Core\Logging;

final class MessageInterpolator
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    /**
     * Remplace chaque "{clé}" du message par context[clé], si sa valeur est
     * convertible en chaîne (scalaire ou objet Stringable). Les autres entrées
     * du contexte (tableaux, objets non convertibles) sont ignorées ici — elles
     * restent disponibles telles quelles pour un logger qui voudrait les sérialiser
     * à part (voir FileLogger, qui les affiche en JSON à la suite du message).
     *
     * @param array<string, mixed> $context
     */
    public static function interpolate(string $message, array $context = []): string
    {
        if (!str_contains($message, '{')) {
            return $message;
        }

        $replacements = [];

        foreach ($context as $key => $value) {
            if (is_array($value)) {
                continue;
            }

            if (is_object($value) && !method_exists($value, '__toString')) {
                continue;
            }

            $replacements['{' . $key . '}'] = (string) $value;
        }

        return strtr($message, $replacements);
    }
}