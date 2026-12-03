<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Exceptions\Http\FailedProcessingException;

/** Verrou inter-processus (CLI + Web) : empêche deux opérations d'installation simultanées. */
final class InstallationLock
{
    public function __construct(private readonly string $file) {}

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function run(callable $fn): mixed
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $fh = fopen($this->file, 'c');
        if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
            throw new FailedProcessingException('Une opération d\'installation est déjà en cours (CLI ou Web).');
        }
        try {
            return $fn();
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
