<?php

declare(strict_types=1);

namespace Core\Config\Contracts;

/**
 * Contrat de parsing d'une ligne de fichier .env.
 * Implémenter cette interface permet de supporter d'autres syntaxes
 * (YAML-like, JSON par ligne, etc.) sans modifier Environment.
 */
interface EnvValueParserInterface
{
    /**
     * Indique si la ligne doit être traitée comme un commentaire (ou une ligne vide).
     */
    public function isComment(string $line): bool;

    /**
     * Parse une ligne "clé=valeur" et retourne ['name' => ..., 'value' => ...],
     * ou null si la ligne ne contient pas d'assignation exploitable.
     *
     * @return array{name: string, value: string}|null
     */
    public function parseLine(string $line): ?array;

    /**
     * Valide le format d'un nom de variable.
     */
    public function isValidVariableName(string $name): bool;
}
