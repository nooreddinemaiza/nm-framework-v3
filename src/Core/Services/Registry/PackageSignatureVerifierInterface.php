<?php

declare(strict_types=1);

namespace Core\Services\Registry;

interface PackageSignatureVerifierInterface
{
    public function verify(
        string $serviceId,
        string $version,
        string $sha256,
        string $keyId,
        string $signature
    ): void;
}
