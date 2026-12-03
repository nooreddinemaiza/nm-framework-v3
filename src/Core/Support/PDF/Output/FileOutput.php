<?php
declare(strict_types=1);

namespace Core\Support\PDF\Output;

use Core\Support\PDF\Exception\PdfException;

/** Écriture sur disque confinée dans un dossier, atomique, sans suivre de lien symbolique. */
final class FileOutput
{
    private readonly string $baseDir;

    public function __construct(string $baseDir)
    {
        $real = realpath($baseDir);
        if ($real === false || !is_dir($real) || !is_writable($real)) {
            throw new PdfException('Dossier de sortie invalide ou non inscriptible.');
        }
        $this->baseDir = $real;
    }

    public function write(string $filename, string $pdf): string
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf$/D', $filename) || str_contains($filename, '..')) {
            throw new PdfException('Nom de fichier refusé (a-z, 0-9, . _ - ; extension .pdf).');
        }
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new PdfException('Le contenu n\'est pas un PDF.');
        }
        $target = $this->baseDir . DIRECTORY_SEPARATOR . $filename;
        if (is_link($target) || is_dir($target)) {
            throw new PdfException('Cible de sortie refusée.');
        }
        $tmp = tempnam($this->baseDir, '.pdf-');
        if ($tmp === false) {
            throw new PdfException('Impossible de créer le fichier temporaire.');
        }
        try {
            if (file_put_contents($tmp, $pdf, LOCK_EX) !== strlen($pdf) || !chmod($tmp, 0640) || !rename($tmp, $target)) {
                throw new PdfException('Échec de l\'écriture du PDF.');
            }
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e instanceof PdfException ? $e : new PdfException('Échec de l\'écriture du PDF.', 0, $e);
        }
        return $target;
    }
}
