<?php

declare(strict_types=1);

namespace Core\Queue;

/**
 * Configuration immuable du Worker.
 *
 * Passée au constructeur du Worker ou construite depuis les arguments CLI.
 */
final class WorkerOptions
{
    public function __construct(
        public readonly string $queue,
        public readonly string $driver,
        public readonly int    $sleep,
        public readonly int    $maxJobs,
        public readonly int    $maxTime,
        public readonly int    $memory,
        public readonly int    $backoffOnError,
        public readonly bool   $verbose,
        public readonly bool   $stopWhenEmpty,
    ) {
        if ($sleep < 0 || $maxJobs < 0 || $maxTime < 0 || $memory <= 0 || $backoffOnError < 0) {
            throw new \InvalidArgumentException('Invalid worker option value.');
        }
    }

    /**
     * Construit les options depuis la config (clés kebab-case) et les arguments CLI.
     * Les arguments CLI priment sur la config.
     *
     * @param array<string, mixed> $config  config['job']
     * @param array<string, mixed> $cli
     */
    public static function fromConfig(array $config, array $cli = []): self
    {
        $w = $config['worker'] ?? [];

        return new self(
            queue:          (string) ($cli['queue']            ?? $w['default_queue'] ?? 'default'),
            driver:         (string) ($cli['driver']           ?? $config['default_driver'] ?? 'database'),
            sleep:          (int)    ($cli['sleep']            ?? $w['sleep'] ?? 3),
            maxJobs:        (int)    ($cli['max-jobs']         ?? $w['max-jobs'] ?? 0),
            maxTime:        (int)    ($cli['max-time']         ?? $w['max-time'] ?? 0),
            memory:         (int)    ($cli['memory']           ?? $w['memory'] ?? 128),
            backoffOnError: (int)    ($cli['backoff-on-error'] ?? $w['backoff-on-error'] ?? 5),
            verbose:        (bool)   ($cli['verbose']          ?? $w['verbose'] ?? false),
            stopWhenEmpty:  (bool)   ($cli['stop-when-empty']  ?? $w['stop-when-empty'] ?? false),
        );
    }
}