<?php

declare(strict_types=1);

namespace Core\Bridge\Adapters;

use Core\Bridge\Adapter;
use Core\Bridge\PackageDetector;
use Core\Container\Container;
use Core\Logging\LoggerInterface;
use Monolog\Handler\StreamHandler;
use Monolog\Logger as MonologLogger;

final class MonologAdapter extends Adapter
{
    public function __construct(
        Container $container,
        private readonly string $channelName = 'app',
        private readonly string $streamTarget = 'php://stderr',
    ) {
        parent::__construct($container);
    }

    public function isAvailable(): bool
    {
        return PackageDetector::classExists(MonologLogger::class);
    }

    public function register(): void
    {
        $this->container->singleton(LoggerInterface::class, function (): LoggerInterface {
            $logger = new MonologLogger($this->channelName);
            $logger->pushHandler(new StreamHandler($this->streamTarget));

            return new MonologLoggerAdapter($logger);
        });
    }
}
