<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Vérifie le type MIME RÉEL du fichier (fileinfo) plutôt que le champ 'type' de
 * $_FILES, entièrement contrôlé par le client et donc falsifiable (ex. : un .php
 * renommé en .jpg avec un en-tête Content-Type mensonger).
 */
final class MimesRule extends AbstractFileRule
{
    /**
     * @param list<string> $mimes Types MIME autorisés (ex. ['image/png', 'image/jpeg']).
     */
    public function __construct(private readonly array $mimes)
    {
    }

    protected function checkFile(mixed $file): bool
    {
        $path = self::path($file);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            // Repli sur mime_content_type si l'extension fileinfo est indisponible.
            $realMime = @mime_content_type($path) ?: null;
        } else {
            $realMime = finfo_file($finfo, $path) ?: null;
            finfo_close($finfo);
        }

        return $realMime !== null && in_array($realMime, $this->mimes, true);
    }

    public function message(string $field): string
    {
        return "Le champ {$field} doit être de type : " . implode(', ', $this->mimes) . '.';
    }
}
