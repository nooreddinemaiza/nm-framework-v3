<?php

declare(strict_types=1);

namespace Core\Config\Contracts;


interface SensitiveKeyDetectorInterface
{
    public function isSensitive(string $key): bool;
}
