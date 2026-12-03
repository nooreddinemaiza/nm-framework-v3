<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

use Core\Validation\RuleInterface;
use SplFileInfo;

/**
 * Base des règles de fichier. Accepte un SplFileInfo ou une entrée de $_FILES.
 * Une valeur vide (null ou '') est ignorée : c'est à 'required' d'imposer la présence.
 */
abstract class AbstractFileRule implements RuleInterface
{
    final public function passes(string $field, mixed $value, array $data): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return self::isValidFile($value) && $this->checkFile($value);
    }

    abstract protected function checkFile(mixed $file): bool;

    protected static function isValidFile(mixed $value): bool
    {
        return $value instanceof SplFileInfo
            || (is_array($value) && isset($value['tmp_name']) && is_string($value['tmp_name']) && is_uploaded_file($value['tmp_name']));
    }

    protected static function path(mixed $file): string
    {
        return is_array($file) ? (string) $file['tmp_name'] : $file->getPathname();
    }

    protected static function sizeInBytes(mixed $file): int
    {
        return is_array($file) ? (int) ($file['size'] ?? 0) : (int) $file->getSize();
    }
}
