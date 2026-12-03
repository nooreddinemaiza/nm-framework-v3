<?php
declare(strict_types=1);

namespace Core\Support\PDF\Output;

use Core\Support\PDF\Exception\PdfException;

/** En-têtes HTTP durcis. headers() est pur (testable / utilisable avec PSR-7) ; send() les émet. */
final class HttpOutput
{
    /** @return array<string,string> */
    public static function headers(string $filename, int $length, bool $inline = false): array
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'document.pdf';
        $safe = substr(ltrim($safe, '.'), 0, 100);
        if (!str_ends_with(strtolower($safe), '.pdf')) {
            $safe = ($safe === '' ? 'document' : $safe) . '.pdf';
        }
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $safe . '"',
            'Content-Length' => (string) $length,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];
    }

    public static function send(string $pdf, string $filename = 'document.pdf', bool $inline = false): void
    {
        if (headers_sent()) {
            throw new PdfException('Les en-têtes HTTP ont déjà été envoyés.');
        }
        foreach (self::headers($filename, strlen($pdf), $inline) as $name => $value) {
            header("$name: $value");
        }
        echo $pdf;
    }
}
