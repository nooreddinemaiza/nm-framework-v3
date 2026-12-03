<?php

declare(strict_types=1);

namespace Core\Support\Data\Concerns;

use InvalidArgumentException;

/**
 * @property array $data
 */
trait DataExport
{
    public const JSON_JS_SAFE = JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT;
    public function load(mixed $input): static
    {
        if (is_string($input)) {
            $input = trim($input);
            if ($this->isJson($input)) {
                $this->data = json_decode($input, true, 512, JSON_THROW_ON_ERROR);
            } elseif ($this->isSerializedData($input)) {
                $this->data = unserialize($input);
            } else {
                throw new InvalidArgumentException('Chaîne invalide (JSON ou serialized attendu)');
            }
        } elseif (is_array($input)) {
            $this->data = $input;
        } elseif (is_object($input)) {
            $this->data = $input instanceof static ? $input->all() : get_object_vars($input);
        } else {
            $this->data = [];
        }

        return $this;
    }

    public function all(): array
    {
        return $this->data;
    }

    public function keys(): array
    {
        return array_keys($this->data);
    }

    public function values(): array
    {
        return array_values($this->data);
    }

    /**
     * @deprecated Utilisez isCompletelyEmpty() pour tester si tous les champs sont vides
     */
    public function isEmpty(): bool
    {
        return empty($this->data);
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function toJson(int $options = self::JSON_JS_SAFE): string
    {
        return json_encode($this->data, $options | JSON_THROW_ON_ERROR);
    }

    public function serialize(): string
    {
        return serialize($this->data);
    }

    public function toObject(): object
    {
        $obj = new \stdClass();
        foreach ($this->data as $key => $value) {
            $obj->$key = $value;
        }

        return $obj;
    }

    public function __toString(): string
    {
        return $this->toJson();
    }

    public function __debugInfo(): array
    {
        return ['data' => $this->data, 'count' => $this->count()];
    }

    private function isJson(string $string): bool
    {
        if ($string === '' || (!str_starts_with($string, '{') && !str_starts_with($string, '['))) {
            return false;
        }
        try {
            json_decode($string, true, 512, JSON_THROW_ON_ERROR);

            return true;
        } catch (\JsonException) {
            return false;
        }
    }

    private function isSerializedData(string $string): bool
    {
        return $string !== '' && (@unserialize($string) !== false || $string === 'b:0;');
    }
}
