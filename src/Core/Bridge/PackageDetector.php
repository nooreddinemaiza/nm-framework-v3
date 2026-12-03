<?php

declare(strict_types=1);

namespace Core\Bridge;

final class PackageDetector
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    /**
     * @param class-string $class Utiliser Vendor\Classe::class (jamais une chaîne
     *        littérale) : ::class ne résout qu'un nom pleinement qualifié à la
     *        compilation, sans déclencher l'autoload ni exiger que la classe existe.
     */
    public static function classExists(string $class): bool
    {
        return class_exists($class) || interface_exists($class);
    }
}
