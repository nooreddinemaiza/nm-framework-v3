<?php

declare(strict_types=1);

namespace Core\Application;

use Core\Config\Config;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Container\ContainerInterface;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Logging\LoggerInterface;
use Core\Routing\Router;

interface ApplicationInterface
{
    // Container
    public function getContainer(): ContainerInterface;
    public function get(string $id): mixed;
    public function has(string $id): bool;
    public function make(string $abstract, array $parameters = []): mixed;
    public function call(callable|array|string $callback, array $parameters = []): mixed;

    // Configuration
    public function config(string $key, mixed $default = null): mixed;
    public function setConfig(array|string $key, mixed $value = null): self;
    public function getConfig(): Config;

    // Logger
    public function logger(): LoggerInterface;
    public function loggerPath(): string;
    public function log(string $level, string $message, array $context = []): void;
    public function debug(string $message, array $context = []): void;
    public function info(string $message, array $context = []): void;
    public function error(string $message, array $context = []): void;

    // Router
    public function router(): Router;
    public function routes(callable $routes): self;

    // Request/Response
    public function request(): Request;
    public function response(): ?Response;
    public function handle(?Request $request = null): Response;
    public function send(): self;
    public function run(?Request $request = null): void;

    // Paths
    public function getBasePath(): string;
    public function basePath(string $path = ''): string;
    public function configPath(string $path = ''): string;
    public function storagePath(string $path = ''): string;
    public function publicPath(string $path = ''): string;

    // Système de fichier
    public function files(): FileInterface;

    public function fileReader(): FileReaderInterface;

    public function fileWriter(): FileWriterInterface;

    // Environment
    public function environment(): EnvironmentInterface;

    // Session
    public function session(): SessionInterface;

    // Lifecycle
    public function boot(): void;
    public function isBooted(): bool;

}
