<?php
declare(strict_types=1);

namespace Core\Support\PDF\Font;

/** Contrat d'une police : ajoutez vos propres implémentations sans toucher au cœur. */
interface FontInterface
{
    /** Nom PDF (BaseFont), caractères [A-Za-z0-9-] uniquement. */
    public function name(): string;

    /** UTF-8 → octets de l'encodage de la police. Lève PdfException si UTF-8 invalide. */
    public function encode(string $utf8): string;

    /** Largeur en 1/1000 d'em d'une chaîne déjà encodée. */
    public function width(string $encoded): float;
}
