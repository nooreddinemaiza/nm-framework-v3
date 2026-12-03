<?php

declare(strict_types=1);

namespace Core\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Core\Security\FileManager\SecureFileManager;
use Core\Security\FileManager\SecureFileManagerInterface;
use Core\Security\Hasher;
use Core\Security\HasherInterface;
use Core\Security\TokenGenerator;

final class SecureFileManagerServiceProvider extends AbstractServiceProvider
{
    /**
     * Ce provider n'est pas différé.
     */
    protected bool $defer = false;

    /**
     * Services fournis.
     *
     * @var string[]
     */
    protected array $provides = [
        HasherInterface::class,
        Hasher::class,
    ];

    public function register(): void
    {
        $this->registerSecureFileManagerInterface();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    /**
     * -----------------------------------------------------------------
     * SecureFileManager
     * -----------------------------------------------------------------
     */
    private function registerSecureFileManagerInterface(): void
    {
        // SecureFileManager
        $this->container->singleton(SecureFileManagerInterface::class, function () {
            $secureFileManager = new SecureFileManager(
                $this->get(FileWriterInterface::class),
                $this->get(FileReaderInterface::class),
                $this->get(TokenGenerator::class),
                $this->get(HasherInterface::class),
                $this->get(LoggerInterface::class),
            );
            return $secureFileManager;
        });
    }
}
