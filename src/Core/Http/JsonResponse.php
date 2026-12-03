<?php

declare(strict_types=1);

namespace Core\Http;

use JsonException;
use RuntimeException;

final class JsonResponse extends Response
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(mixed $data = null, int $statusCode = 200, array $headers = [], int $jsonFlags = 0)
    {
        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR | $jsonFlags);
        } catch (JsonException $e) {
            throw new RuntimeException('Impossible d\'encoder les données en JSON : ' . $e->getMessage(), previous: $e);
        }

        parent::__construct($json, $statusCode, $headers);
        $this->asJson();
    }
}