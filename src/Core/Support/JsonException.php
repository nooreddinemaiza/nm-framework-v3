<?php

declare(strict_types=1);

namespace Core\Support;

/**
 * Exception unique pour toutes les erreurs de Core\Support\Json.
 *
 * Étend \JsonException : un `catch (\JsonException)` attrape donc aussi
 * bien les erreurs natives que celles de la couche Support.
 */
class JsonException extends \JsonException
{
    public const CODE_EMPTY_INPUT   = 1001;
    public const CODE_TOO_LARGE     = 1002;
    public const CODE_INVALID_TYPE  = 1003;
    public const CODE_INVALID_PATH  = 1004;
    public const CODE_IO            = 1005;
    public const CODE_UNSAFE_PATH   = 1006;
    public const CODE_INVALID_DEPTH = 1007;

    public static function fromNative(\JsonException $e): self
    {
        return new self($e->getMessage(), $e->getCode(), $e);
    }

    public static function emptyInput(): self
    {
        return new self('Chaîne JSON vide.', self::CODE_EMPTY_INPUT);
    }

    public static function tooLarge(int $size, int $max): self
    {
        return new self(
            sprintf('Payload JSON trop volumineux (%d octets, maximum %d).', $size, $max),
            self::CODE_TOO_LARGE
        );
    }

    public static function invalidType(string $expected, string $actual): self
    {
        return new self(
            sprintf('Type JSON inattendu : %s attendu, %s reçu.', $expected, $actual),
            self::CODE_INVALID_TYPE
        );
    }

    public static function invalidPath(string $reason): self
    {
        return new self('Chemin JSON invalide : ' . $reason, self::CODE_INVALID_PATH);
    }

    public static function io(string $message, ?\Throwable $previous = null): self
    {
        return new self($message, self::CODE_IO, $previous);
    }

    public static function unsafePath(): self
    {
        // Message volontairement générique : ne jamais divulguer l'arborescence.
        return new self('Chemin de fichier non autorisé.', self::CODE_UNSAFE_PATH);
    }

    public static function invalidDepth(int $depth): self
    {
        return new self(
            sprintf('Profondeur invalide (%d) : doit être >= 1.', $depth),
            self::CODE_INVALID_DEPTH
        );
    }
}