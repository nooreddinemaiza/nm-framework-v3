<?php

declare(strict_types=1);

namespace Core\Config\Enum;

/**
 * Types de fichiers connus du module de configuration.
 * Étendre ce enum (ou passer une string brute compatible FileInterface)
 * pour supporter de nouveaux emplacements sans casser l'API publique.
 */
enum FileType: string
{
    case Config = 'config';
    case Backup = 'backup';
    case Log = 'log';
}
