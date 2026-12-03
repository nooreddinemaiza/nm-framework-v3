<?php

declare(strict_types=1);

namespace Core\Database\Stats\Export;

final class JsonExporter
{
    /** @param array<string, mixed> $result */
    public function encode(array $result): string
    {
        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
