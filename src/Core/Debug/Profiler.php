<?php

declare(strict_types=1);

namespace Core\Debug;

use Closure;
use RuntimeException;

final class Profiler
{
    /** @var array<string, float> */
    private array $starts = [];

    /** @var list<array{name: string, duration: float}> */
    private array $measurements = [];

    public function start(string $name): void
    {
        $this->starts[$name] = microtime(true);
    }

    public function stop(string $name): float
    {
        if (!isset($this->starts[$name])) {
            throw new RuntimeException("Aucune mesure démarrée pour [{$name}] (appeler start() d'abord).");
        }

        $duration = microtime(true) - $this->starts[$name];
        unset($this->starts[$name]);

        $this->measurements[] = ['name' => $name, 'duration' => $duration];

        return $duration;
    }

    /**
     * @param Closure(): mixed $callback
     */
    public function measure(string $name, Closure $callback): mixed
    {
        $this->start($name);

        try {
            return $callback();
        } finally {
            $this->stop($name);
        }
    }

    /**
     * @return list<array{name: string, duration: float}>
     */
    public function getMeasurements(): array
    {
        return $this->measurements;
    }

    public function totalDuration(): float
    {
        return array_sum(array_column($this->measurements, 'duration'));
    }

    public function reset(): void
    {
        $this->starts       = [];
        $this->measurements = [];
    }
}