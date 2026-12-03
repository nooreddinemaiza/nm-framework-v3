<?php

declare(strict_types=1);

namespace Core\Bridge\Adapters;

use Core\Bridge\Adapter;
use Core\Bridge\PackageDetector;
use Core\HttpClient\HttpClientInterface;
use GuzzleHttp\Client as GuzzleClient;

final class GuzzleAdapter extends Adapter
{
    public function isAvailable(): bool
    {
        return PackageDetector::classExists(GuzzleClient::class);
    }

    public function register(): void
    {
        $this->container->singleton(
            HttpClientInterface::class,
            static fn (): HttpClientInterface => new GuzzleHttpClientAdapter(new GuzzleClient())
        );
    }
}
