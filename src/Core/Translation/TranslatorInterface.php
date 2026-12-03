<?php

declare(strict_types=1);

namespace Core\Translation;

interface TranslatorInterface
{
    /**
     * @param string $key Format "fichier.clé" (ex: "messages.welcome") — le premier
     *        segment désigne le fichier de langue, le reste la clé (dot-notation) à l'intérieur.
     * @param array<string, string|int|float> $replace Remplacements ":clé" -> valeur dans la ligne traduite.
     */
    public function get(string $key, array $replace = [], ?string $locale = null): string;

    public function has(string $key, ?string $locale = null): bool;

    /**
     * Retourne les messages d'une locale avec des clés en notation pointée,
     * utilisables notamment par les interfaces JavaScript.
     *
     * @return array<string, string>
     */
    public function all(?string $locale = null): array;

    public function setLocale(string $locale): void;

    public function getLocale(): string;
}
