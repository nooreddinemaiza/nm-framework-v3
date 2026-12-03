<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\QueueProcessManager;
use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Queue\QueueManager;

final class QueueLifecycleCommand extends Command
{
    public function __construct(
        private readonly string $name,
        private readonly QueueProcessManager $process,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return match ($this->name) {
            'queue:start' => 'Démarre le worker Queue en arrière-plan.',
            'queue:status' => 'Affiche l’état du worker Queue.',
            'queue:stop' => 'Arrête le worker Queue après le travail en cours.',
            'queue:worker' => 'Exécute le worker Queue au premier plan.',
            default => '',
        };
    }

    public function handle(Input $input, Output $output): int
    {
        if ($this->name === 'queue:start') {
            $pid = $this->process->start();
            $output->info(sprintf('Worker Queue démarré (PID %d).', $pid));

            return 0;
        }

        if ($this->name === 'queue:status') {
            $pid = $this->process->runningPid();
            $output->line($pid === null
                ? 'Worker Queue arrêté.'
                : sprintf('Worker Queue actif (PID %d).', $pid));

            return 0;
        }

        if ($this->name === 'queue:stop') {
            if (!$this->process->stop()) {
                $output->line('Worker Queue déjà arrêté.');

                return 0;
            }

            $output->info('Worker Queue arrêté.');

            return 0;
        }

        if ($this->name === 'queue:worker') {
            $environment = app()->get(EnvironmentInterface::class);
            $workerConfig = [
                'default_driver' => (string) $environment->get('QUEUE_DRIVER', 'database'),
                'worker' => [
                    'default_queue' => (string) $environment->get('QUEUE_DEFAULT_QUEUE', 'default'),
                    'sleep' => $environment->getInt('QUEUE_SLEEP', 3),
                    'max-jobs' => $environment->getInt('QUEUE_MAX_JOBS', 0),
                    'max-time' => $environment->getInt('QUEUE_MAX_TIME', 0),
                    'memory' => $environment->getInt('QUEUE_MEMORY', 128),
                    'backoff-on-error' => $environment->getInt('QUEUE_BACKOFF_ON_ERROR', 5),
                    'verbose' => false,
                    'stop-when-empty' => false,
                ],
            ];
            $this->process->runWorker(
                app()->get(QueueManager::class),
                $this->process->workerLogger(),
                $workerConfig,
                $input->options(),
            );

            return 0;
        }

        return 1;
    }
}
