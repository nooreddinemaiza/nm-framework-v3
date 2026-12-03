<?php

declare(strict_types=1);

namespace Core\QrCode\ErrorCorrection;

/**
 * Niveau de correction d'erreur Reed-Solomon (ISO/IEC 18004 §6.5.1).
 * Plus le niveau est élevé, plus le QR code peut être endommagé/masqué
 * (logo au centre, salissure, etc.) tout en restant lisible — au prix
 * d'une capacité de données réduite pour une version donnée.
 *
 *  - L : ~7%  de codewords récupérables
 *  - M : ~15% (par défaut : bon compromis lisibilité/capacité)
 *  - Q : ~25%
 *  - H : ~30% (recommandé si un logo est superposé au centre)
 */
enum EccLevel: string
{
    case L = 'L';
    case M = 'M';
    case Q = 'Q';
    case H = 'H';

    /**
     * Valeur des 2 bits utilisés dans le champ "format information"
     * (ISO/IEC 18004 §7.9.1 — attention, l'ordre n'est PAS L=0,M=1,Q=2,H=3).
     */
    public function formatBits(): int
    {
        return match ($this) {
            self::L => 0b01,
            self::M => 0b00,
            self::Q => 0b11,
            self::H => 0b10,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::L => 'Low (~7%)',
            self::M => 'Medium (~15%)',
            self::Q => 'Quartile (~25%)',
            self::H => 'High (~30%)',
        };
    }
}