<?php

declare(strict_types=1);

namespace Core\Config\Contracts;

/**
 * Contrat de sérialisation d'une paire clé/valeur vers une ligne de fichier .env.
 */
interface EnvValueFormatterInterface
{
    /**
     * Formate une paire clé/valeur en une ligne "KEY=value\n".
     */
    public function formatLine(string $key, mixed $value): string;
}
