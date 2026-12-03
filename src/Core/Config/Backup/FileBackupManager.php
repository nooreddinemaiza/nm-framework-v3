<?php

declare(strict_types=1);

namespace Core\Config\Backup;

use Core\Config\Contracts\BackupManagerInterface;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Throwable;

final class FileBackupManager implements BackupManagerInterface
{
    public function __construct(
        private readonly FileInterface $files,
        private readonly FileReaderInterface $reader,
        private readonly FileWriterInterface $writer,
        private readonly string $sourceFileType,
        private readonly string $sourceFileName,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $backupFileType = 'backup',
        private readonly string $backupFileName = '.env.backup',
    ) {
    }

    public function backup(): void
    {
        if (!$this->files->exists($this->sourceFileType, $this->sourceFileName)) {
            return;
        }

        try {
            $content = $this->reader->read($this->sourceFileType, $this->sourceFileName);
            $this->writer->write($this->backupFileType, $this->backupFileName, $content);
            $this->logger?->debug('Backup du .env créé');
        } catch (Throwable $e) {
            $this->logger?->warning('Impossible de créer le backup du .env', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function restore(): void
    {
        if (!$this->exists()) {
            return;
        }

        try {
            $content = $this->reader->read($this->backupFileType, $this->backupFileName);
            $this->writer->write($this->sourceFileType, $this->sourceFileName, $content);
            $this->logger?->info('Backup du .env restauré');
        } catch (Throwable $e) {
            $this->logger?->error('Impossible de restaurer le backup du .env', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function delete(): void
    {
        if ($this->exists()) {
            $this->files->delete($this->backupFileType, $this->backupFileName);
            $this->logger?->debug('Backup du .env supprimé');
        }
    }

    public function exists(): bool
    {
        return $this->files->exists($this->backupFileType, $this->backupFileName);
    }
}
