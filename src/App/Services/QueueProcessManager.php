<?php

declare(strict_types=1);

namespace App\Services;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Filesystem\FileInterface;
use Core\Logging\FileLogger;
use Core\Logging\LoggerInterface;
use Core\Queue\QueueManager;
use Core\Queue\WorkerOptions;
use RuntimeException;

final class QueueProcessManager
{
    private string $directory;
    private string $pidPath;
    private string $lockPath;
    private string $logPath;

    public function __construct(
        private readonly FileInterface $files,
        private readonly EnvironmentInterface $environment,
    ) {
        $this->directory = $files->getPath('storage', 'framework');
        $this->files->ensureDirectory($this->directory);
        $this->pidPath = $this->directory . DIRECTORY_SEPARATOR . 'queue-worker.pid';
        $this->lockPath = $this->directory . DIRECTORY_SEPARATOR . 'queue-worker.lock';
        $this->files->ensureDirectory($this->files->getDirectoryPath('log'));
        $this->logPath = $this->files->getPath('log', 'queue-worker.log');
    }

    public function workerLogger(): LoggerInterface
    {
        return new FileLogger($this->logPath);
    }

    public function isRunning(): bool
    {
        return $this->runningPid() !== null;
    }

    public function runningPid(): ?int
    {
        if (!is_file($this->pidPath)) {
            return null;
        }

        $rawPid = trim((string) file_get_contents($this->pidPath));
        if ($rawPid === '' || !ctype_digit($rawPid) || (int) $rawPid < 2) {
            return null;
        }

        $pid = (int) $rawPid;
        if (!$this->isQueueWorkerProcess($pid)) {
            return null;
        }

        return $pid;
    }

    public function start(): int
    {
        if (!$this->environment->getBool('QUEUE_ON', false)) {
            throw new RuntimeException('Activez le service Queue dans l’administration avant de démarrer le worker.');
        }
        if (!function_exists('proc_open') || DIRECTORY_SEPARATOR !== '/') {
            throw new RuntimeException('Le démarrage en arrière-plan du worker est disponible sur Ubuntu/Linux uniquement.');
        }
        if ($pid = $this->runningPid()) {
            return $pid;
        }

        $phpBinary = $this->resolvePhpCliBinary();
        $this->assertWorkerExtensions($phpBinary);
        $consolePath = ROOT_DIR . 'bin/console';
        $command = sprintf(
            'nohup %s %s queue:worker >> %s 2>&1 < /dev/null & echo $!',
            escapeshellarg($phpBinary),
            escapeshellarg($consolePath),
            escapeshellarg($this->logPath),
        );
        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, ROOT_DIR);
        if (!is_resource($process)) {
            throw new RuntimeException('Impossible de créer le processus worker Queue.');
        }

        $pid = (int) trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        if ($pid < 2) {
            throw new RuntimeException('Le démarrage du worker Queue a échoué.');
        }

        for ($attempt = 0; $attempt < 30; $attempt++) {
            if ($this->runningPid() === $pid) {
                return $pid;
            }
            usleep(100000);
        }

        throw new RuntimeException('Le worker Queue ne s’est pas lancé.');
    }

    public function stop(): bool
    {
        $pid = $this->runningPid();
        if ($pid === null) {
            return false;
        }
        $stopped = function_exists('posix_kill')
            ? posix_kill($pid, 15)
            : $this->sendTerminationSignal($pid);
        if (!$stopped) {
            throw new RuntimeException(sprintf('Impossible d’envoyer SIGTERM au worker Queue (PID %d).', $pid));
        }

        for ($attempt = 0; $attempt < 100; $attempt++) {
            if ($this->runningPid() === null) {
                return true;
            }
            usleep(100000);
        }

        throw new RuntimeException(sprintf('Le worker Queue (PID %d) ne s’est pas arrêté dans le délai prévu.', $pid));
    }

    public function runWorker(
        QueueManager $queue,
        LoggerInterface $logger,
        array $workerConfig,
        array $cliOptions = [],
    ): void
    {
        if (!$this->environment->getBool('QUEUE_ON', false)) {
            throw new RuntimeException('Le service Queue est désactivé dans sa configuration.');
        }
        if (!function_exists('pcntl_signal')) {
            throw new RuntimeException('Le worker CLI nécessite l’extension PHP pcntl.');
        }

        $lock = fopen($this->lockPath, 'c+');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Un worker Queue est déjà en cours d’exécution.');
        }

        $pid = getmypid();
        if ($pid === false || file_put_contents($this->pidPath, (string) $pid, LOCK_EX) === false) {
            flock($lock, LOCK_UN);
            fclose($lock);
            throw new RuntimeException('Impossible d’enregistrer le PID du worker Queue.');
        }

        try {
            $options = WorkerOptions::fromConfig($workerConfig, $cliOptions);
            $queue->createWorker($options, $logger)->run();
        } finally {
            if ($this->runningPid() === $pid) {
                @unlink($this->pidPath);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function isQueueWorkerProcess(int $pid): bool
    {
        $commandLine = @file_get_contents('/proc/' . $pid . '/cmdline');
        if (!is_string($commandLine) || $commandLine === '') {
            return false;
        }

        $commandLine = str_replace("\0", ' ', $commandLine);

        return str_contains($commandLine, 'bin/console')
            && str_contains($commandLine, 'queue:worker');
    }

    private function resolvePhpCliBinary(): string
    {
        $candidates = [];
        $configuredBinary = trim((string) $this->environment->get('QUEUE_PHP_BINARY', ''));
        if ($configuredBinary !== '') {
            $candidates[] = $configuredBinary;
        }
        if (PHP_SAPI === 'cli') {
            $candidates[] = PHP_BINARY;
        }
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
        $candidates[] = '/usr/bin/php';

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(
            'Impossible de trouver PHP CLI. Définissez QUEUE_PHP_BINARY avec le chemin du binaire PHP CLI.'
        );
    }

    private function assertWorkerExtensions(string $phpBinary): void
    {
        $process = proc_open(
            [$phpBinary, '-m'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            ROOT_DIR,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Impossible de vérifier les extensions du binaire PHP CLI du worker.');
        }

        $modules = strtolower((string) stream_get_contents($pipes[1]));
        $error = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException(sprintf(
                'Impossible de vérifier PHP CLI (%s): %s',
                $phpBinary,
                $error !== '' ? $error : 'la commande php -m a échoué.',
            ));
        }

        $loadedModules = array_map('trim', preg_split('/\R/', $modules) ?: []);
        $missing = array_values(array_diff(['pcntl', 'posix'], $loadedModules));
        if ($missing !== []) {
            throw new RuntimeException(sprintf(
                'Le PHP CLI du worker (%s) ne charge pas les extensions requises: %s.',
                $phpBinary,
                implode(', ', $missing),
            ));
        }
    }

    private function sendTerminationSignal(int $pid): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }

        $process = proc_open(
            ['/bin/kill', '-TERM', (string) $pid],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
        );
        if (!is_resource($process)) {
            return false;
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0;
    }
}
