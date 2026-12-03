<?php

declare(strict_types=1);

namespace Core\Security;

interface ValidationCodeGeneratorInterface
{
    /**
     * Génère un code selon un format prédéfini.
     */
    public function generate(ValidationCodeFormat $format = ValidationCodeFormat::NUMERIC, int $length = 6): string;

    /**
     * Génère un code à partir d'un charset personnalisé (ex: sans caractères ambigus, avec symboles...).
     */
    public function generateFromCharset(string $charset, int $length): string;

    /**
     * Raccourci : code numérique (ex: OTP par SMS/email).
     */
    public function generateNumeric(int $length = 6): string;

    /**
     * Raccourci : code alphanumérique lisible (sans 0/O/1/I/l), utile pour saisie manuelle.
     */
    public function generateHumanReadable(int $length = 8): string;

    /**
     * Génère un code numérique formaté par groupes (ex: "123-456").
     */
    public function generateGrouped(int $length = 6, int $groupSize = 3, string $separator = '-', ValidationCodeFormat $format = ValidationCodeFormat::NUMERIC): string;
}