<?php

declare(strict_types=1);

namespace Core\Services\Registry;

interface PackageDownloaderInterface
{
    public function download(string $url, string $destination, int $maxBytes): void;
}
