<?php

declare(strict_types=1);

namespace Core\QrCode\Exception;

use RuntimeException;

/**
 * Exception levée par le système de génération de QR codes.
 *
 * Regroupe toutes les erreurs métier : données trop longues pour la version
 * maximale, paramètres de rendu invalides, mode d'encodage incohérent, etc.
 * Permet un catch ciblé ( catch (QrCodeException $e) ) sans intercepter les
 * erreurs internes non prévues (TypeError, etc.).
 */
final class QrCodeException extends RuntimeException
{
    public static function dataTooLong(int $length, int $capacity, string $eccLevel): self
    {
        return new self(sprintf(
            "Les données (%d octets encodés) dépassent la capacité maximale d'un QR code "
                . "en niveau de correction '%s' (%d octets, version 40). "
                . "Réduisez les données ou choisissez un niveau de correction plus faible.",
            $length,
            $eccLevel,
            $capacity
        ));
    }

    public static function invalidVersion(int $version): self
    {
        return new self(sprintf('Version de QR code invalide : %d (attendu : 1 à 40).', $version));
    }

    public static function invalidEccLevel(string $level): self
    {
        return new self(sprintf("Niveau de correction d'erreur invalide : '%s' (attendu : L, M, Q, H).", $level));
    }

    public static function invalidCharacterForMode(string $char, string $mode): self
    {
        return new self(sprintf(
            "Le caractère '%s' n'est pas autorisé en mode d'encodage '%s'.",
            $char,
            $mode
        ));
    }

    public static function emptyData(): self
    {
        return new self('Impossible de générer un QR code à partir de données vides.');
    }

    public static function invalidRenderOption(string $message): self
    {
        return new self("Option de rendu invalide : {$message}");
    }
}