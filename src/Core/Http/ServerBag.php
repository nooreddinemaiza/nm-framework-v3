<?php

declare(strict_types=1);

namespace Core\Http;

/**
 * Encapsule $_SERVER et sait en extraire les headers HTTP (préfixe HTTP_ + quelques
 * clés spéciales sans préfixe comme CONTENT_TYPE).
 */
final class ServerBag extends ParameterBag
{
    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        $headers = [];

        $withoutPrefix = [
            'CONTENT_TYPE'   => true,
            'CONTENT_LENGTH' => true,
            'CONTENT_MD5'    => true,
        ];

        foreach ($this->all() as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $headers[substr($key, 5)] = (string) $value;
            } elseif (isset($withoutPrefix[$key])) {
                $headers[$key] = (string) $value;
            }
        }

        return $headers;
    }
}