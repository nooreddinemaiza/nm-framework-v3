<?php

declare(strict_types=1);

namespace Core\Services\Registry;

interface RegistryProviderInterface
{
    public function fetchIndex(?string $etag = null): RegistryHttpResponse;

    public function fetchManifest(string $reference): RegistryHttpResponse;
}
