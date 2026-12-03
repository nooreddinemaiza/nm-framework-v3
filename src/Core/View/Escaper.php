<?php

declare(strict_types=1);

namespace Core\View;

use Stringable;
use Throwable;

final class Escaper
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    public static function escape(mixed $value): string
    {
        if (is_array($value)) {
            throw new ViewException(
                "Impossible d'échapper un tableau directement avec {{ }} ; utilisez {!! !!} avec une sérialisation explicite si nécessaire."
            );
        }

        if (is_object($value) && !($value instanceof Stringable) && !method_exists($value, '__toString')) {
            throw new ViewException(
                "Impossible d'échapper un objet de type [" . get_class($value) . "] : il ne peut pas être converti en chaîne (pas de __toString)."
            );
        }

        try {
            $string = (string) $value;
        } catch (Throwable $e) {
            throw new ViewException(
                "Impossible de convertir la valeur en chaîne pour l'échappement : " . $e->getMessage(),
                previous: $e
            );
        }
        return htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}