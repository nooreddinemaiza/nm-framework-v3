<?php

declare(strict_types=1);

namespace Core\Support\Asset\Exception;

use Throwable;

final class AssetForbiddenException extends AssetException
{
    public function __construct(string $message = 'Ressource introuvable.', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, previous: $previous);
    }

    public static function disallowedExtension(string $extension): self
    {
        return new self("Extension d'asset non autorisée : [{$extension}].");
    }

    public static function pathTraversal(string $filename): self
    {
        return new self("Tentative de path traversal détectée : [{$filename}].");
    }
    public static function invalidUpload(string $reason): self
    {
        return new self("{$reason}");
    }
    public static function fileTooLarge(int $size, int $maxBytes): self
    {
        return new self("Fichier trop large '{$size} MB', max possible: '{$maxBytes} MB' .");
    }
    public function statusCode(): int
    {
        return 403;
    }
}
