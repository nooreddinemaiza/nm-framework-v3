<?php

namespace Core\Filesystem;

use Core\Config\Config;
use Core\Container\ContainerInterface;
use Core\Logging\LoggerInterface;

/**
 * Point d'entrée unique : instancie File, FileReader et FileWriter
 * en cohérence, avec un seul logger partagé.
 *
 * $fs = Filesystem::create($basePath, $config, $logger);
 * $fs->writer()->writeLog('app.log', 'Démarrage');
 * $fs->reader()->tail('log', 'app.log', 20);
 */
final class Filesystem
{
    public function __construct(
        private readonly FileInterface $files,
        private readonly FileReaderInterface $reader,
        private readonly FileWriterInterface $writer,
    ) {
    }

    public static function create(
        string $basePath,
        array|Config|null $paths = null,
        ?LoggerInterface $logger = null,
        ?ContainerInterface $container = null
    ): self {
        $files = new File($basePath, $paths, $logger, $container);

        return new self($files, new FileReader($files, $logger), new FileWriter($files, $logger));
    }

    public function files(): FileInterface
    {
        return $this->files;
    }

    public function reader(): FileReaderInterface
    {
        return $this->reader;
    }

    public function writer(): FileWriterInterface
    {
        return $this->writer;
    }
}