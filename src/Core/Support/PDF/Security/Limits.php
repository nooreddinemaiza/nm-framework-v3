<?php
declare(strict_types=1);

namespace Core\Support\PDF\Security;

use Core\Support\PDF\Exception\PdfException;

/** Plafonds anti-abus (déni de service mémoire/CPU si le contenu vient d'un utilisateur). */
final class Limits
{
    public function __construct(
        public readonly int $maxPages = 500,
        public readonly int $maxOperatorsPerPage = 50_000,
        public readonly int $maxInputBytes = 1_000_000,
        public readonly int $maxOutputBytes = 50_000_000,
    ) {
        foreach ([$maxPages, $maxOperatorsPerPage, $maxInputBytes, $maxOutputBytes] as $v) {
            if ($v < 1) {
                throw new PdfException('Les limites doivent être strictement positives.');
            }
        }
    }
}
