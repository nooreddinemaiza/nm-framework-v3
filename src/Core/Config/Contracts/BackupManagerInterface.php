<?php

declare(strict_types=1);

namespace Core\Config\Contracts;

/**
 * Contrat de sauvegarde/restauration du fichier .env.
 * Permet de remplacer le stockage local par un backup distant
 * (S3, base de données, etc.) sans modifier Environment.
 */
interface BackupManagerInterface
{
    public function backup(): void;

    public function restore(): void;

    public function delete(): void;

    public function exists(): bool;
}
