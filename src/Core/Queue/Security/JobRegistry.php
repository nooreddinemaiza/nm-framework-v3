<?php

declare(strict_types=1);

namespace Core\Queue\Security;

use Core\Queue\Contracts\JobInterface;
use Core\Queue\Exceptions\QueueException;

/**
 * Registre explicite des jobs autorisés. Refus par défaut :
 * un job absent du registre ne peut être ni dispatché ni instancié.
 */
final class JobRegistry
{
    private const NAME_PATTERN = '/^[a-z][a-z0-9_.-]{0,63}$/';

    /** @var array<string, class-string<JobInterface>> */
    private array $map = [];

    /**
     * @param array<string, class-string<JobInterface>> $jobs
     */
    public function __construct(array $jobs = [])
    {
        foreach ($jobs as $name => $class) {
            $this->register($name, $class);
        }
    }

    /**
     * @param class-string<JobInterface> $class
     */
    public function register(string $name, string $class): void
    {
        if (!preg_match(self::NAME_PATTERN, $name)) {
            throw new QueueException(sprintf('Invalid job name "%s".', $name));
        }

        if (!class_exists($class) || !is_subclass_of($class, JobInterface::class)) {
            throw new QueueException(sprintf('"%s" is not a valid JobInterface class.', $class));
        }

        if (isset($this->map[$name]) && $this->map[$name] !== $class) {
            throw new QueueException(sprintf('Job name "%s" is already registered.', $name));
        }

        $this->map[$name] = $class;
    }

    public function nameFor(JobInterface $job): string
    {
        $name = array_search(get_class($job), $this->map, true);

        if ($name === false) {
            throw new QueueException(sprintf('Job "%s" is not registered.', get_class($job)));
        }

        return $name;
    }

    /**
     * @return class-string<JobInterface>
     */
    public function classFor(string $name): string
    {
        if (!isset($this->map[$name])) {
            throw new QueueException(sprintf('Unknown job name "%s".', $name));
        }

        return $this->map[$name];
    }
}