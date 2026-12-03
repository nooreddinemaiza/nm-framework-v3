<?php

declare(strict_types=1);

namespace Core\Queue\Security;

use Core\Queue\Contracts\JobInterface;
use Core\Queue\Exceptions\QueueException;

/**
 * Scelle un Job en enveloppe signée et rouvre une enveloppe après vérification.
 *
 * Format : base64( json({ "body": "<json {name, data}>", "sig": "<hmac>" }) )
 */
final class JobEnvelope
{
    public function __construct(
        private readonly JobRegistry $registry,
        private readonly PayloadSigner $signer,
    ) {}

    /**
     * @return array{0: string, 1: string} [nom court du job, enveloppe]
     *
     * @throws QueueException
     */
    public function seal(JobInterface $job): array
    {
        $name = $this->registry->nameFor($job);
        $body = json_encode(
            ['name' => $name, 'data' => $this->extract($job)],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        );

        $outer = json_encode(
            ['body' => $body, 'sig' => $this->signer->sign($body)],
            JSON_THROW_ON_ERROR,
        );

        return [$name, base64_encode($outer)];
    }

    /**
     * @throws QueueException si la signature est invalide ou le job inconnu
     */
    public function open(string $envelope): JobInterface
    {
        $raw   = base64_decode($envelope, true);
        $outer = $raw === false ? null : json_decode($raw, true);

        if (!is_array($outer) || !isset($outer['body'], $outer['sig'])) {
            throw new QueueException('Malformed job envelope.');
        }

        if (!$this->signer->verify($outer['body'], $outer['sig'])) {
            throw new QueueException('Invalid job envelope signature: payload rejected.');
        }

        $inner = json_decode($outer['body'], true, flags: JSON_THROW_ON_ERROR);
        $class = $this->registry->classFor($inner['name']);

        return $this->instantiate($class, $inner['data']);
    }

    /**
     * Lit les propriétés du constructeur dans le scope de la classe concrète,
     * donc y compris private et protected.
     *
     * @return array<string, mixed>
     */
    private function extract(JobInterface $job): array
    {
        $ctor = (new \ReflectionClass($job))->getConstructor();

        if ($ctor === null) {
            return [];
        }

        $names = array_map(static fn (\ReflectionParameter $p) => $p->getName(), $ctor->getParameters());

        $reader = \Closure::bind(
            static function (object $o, array $names): array {
                $out = [];
                foreach ($names as $n) {
                    $out[$n] = $o->$n;
                }
                return $out;
            },
            null,
            get_class($job),
        );

        return $reader($job, $names);
    }

    /**
     * @param class-string<JobInterface> $class
     * @param array<string, mixed>       $data
     *
     * @throws QueueException
     */
    private function instantiate(string $class, array $data): JobInterface
    {
        $ref  = new \ReflectionClass($class);
        $ctor = $ref->getConstructor();

        if ($ctor === null) {
            return $ref->newInstance();
        }

        $allowed = array_map(static fn (\ReflectionParameter $p) => $p->getName(), $ctor->getParameters());
        $unknown = array_diff(array_keys($data), $allowed);

        if ($unknown !== []) {
            throw new QueueException(sprintf(
                'Unexpected fields in payload for "%s": %s.',
                $class,
                implode(', ', $unknown),
            ));
        }

        try {
            // Arguments nommés (PHP 8.1+) : newInstanceArgs accepte des clés string.
            return $ref->newInstanceArgs($data);
        } catch (\Throwable $e) {
            throw new QueueException(
                sprintf('Cannot reconstruct job "%s": %s', $class, $e->getMessage()),
                0,
                $e,
            );
        }
    }
}