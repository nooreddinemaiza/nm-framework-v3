<?php

declare(strict_types=1);

namespace Core\Maintenance;

use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;

final class MaintenanceMode
{
    private const MAINTENANCE_TYPE = 'config';
    private const ALLOWED_KEYS = ['time', 'message', 'title', 'retry', 'status', 'secret', 'allowed', 'except', 'ends_at'];
    private const DEFAULT_MESSAGE = 'Application en maintenance, merci de revenir plus tard.';
    public function __construct(
        private readonly FileInterface $fileManager,
        private readonly FileReaderInterface $fileReader,
        private readonly FileWriterInterface $fileWriter,
        private readonly LoggerInterface $logger,
        private readonly bool $isActive = false,
        private readonly string $flagName = 'maintenance.php',
    ) {}


    /**
     * @return array{time?: int, message?: string, title?: string, retry?: int, status?: int, secret?: string, allowed?: list<string>, except?: list<string>, ends_at?: int}
     */
    public function data(): array
    {
        if (!$this->isActive()) {
            return [];
        }

        try {
            $data = $this->fileManager->require(self::MAINTENANCE_TYPE, $this->flagName);
            if (!is_array($data)) {
                return [];
            }

            return array_intersect_key($data, array_flip(self::ALLOWED_KEYS));
        } catch (\RuntimeException) {
            return [];
        }
    }

    /**
     * Options : message, title, retry, status, secret, allowed, except, time,
     *   - duration (secondes) : calcule ends_at à partir de maintenant ; 0 = durée indéterminée
     *   - ends_at (timestamp) : fin explicite (ignorée si duration est fourni)
     */
    public function activate(array $options = []): void
    {
        $this->fileManager->ensureDirectory(self::MAINTENANCE_TYPE, 0755);

        $now = time();
        $endsAt = isset($options['ends_at']) ? (int) $options['ends_at'] : null;

        if (array_key_exists('duration', $options)) {
            $duration = max(0, (int) $options['duration']);
            $endsAt = $duration > 0 ? $now + $duration : null;
        }

        if ($endsAt !== null && $endsAt <= $now) {
            throw new \InvalidArgumentException('La fin de maintenance doit être dans le futur.');
        }

        $status = (int) ($options['status'] ?? 503);
        if ($status < 500 || $status > 599) {
            $status = 503;
        }

        $payload = [
            'time' => (int) ($options['time'] ?? $now),
            'message' => (string) ($options['message'] ?? self::DEFAULT_MESSAGE),
            'title' => (string) ($options['title'] ?? 'Maintenance en cours'),
            'retry' => max(1, (int) ($options['retry'] ?? 60)),
            'status' => $status,
            'secret' => $options['secret'] ?? bin2hex(random_bytes(16)),
            'allowed' => array_values($options['allowed'] ?? []),
            'except' => array_values($options['except'] ?? []),
            'ends_at' => $endsAt,
        ];

        $content = '<?php return ' . var_export($payload, true) . ';' . PHP_EOL;

        if ($this->fileWriter->write(self::MAINTENANCE_TYPE, $this->flagName, $content)) {
            $this->logger->debug('file "' . $this->flagName . '" created');
        }
    }

    public function getEndsAt(): ?int
    {
        $endsAt = $this->data()['ends_at'] ?? null;

        return $endsAt === null ? null : (int) $endsAt;
    }

    /** Secondes restantes ; null = durée indéterminée. */
    public function getRemainingSeconds(): ?int
    {
        $endsAt = $this->getEndsAt();

        return $endsAt === null ? null : max(0, $endsAt - time());
    }

    public function isExpired(): bool
    {
        $endsAt = $this->getEndsAt();

        return $endsAt !== null && $endsAt <= time();
    }

    /** Active ET non expirée : c'est cette méthode que le middleware doit utiliser. */
    public function isEffective(): bool
    {
        return $this->isActive() && !$this->isExpired();
    }

    public function extend(int $seconds): void
    {
        if (!$this->isActive()) {
            throw new \LogicException('Cannot extend maintenance when it is not active');
        }

        $data = $this->data();
        if (!isset($data['ends_at'])) {
            throw new \LogicException('Cannot extend an open-ended maintenance');
        }

        $data['ends_at'] = max((int) $data['ends_at'], time()) + max(1, $seconds);
        $this->activate($data);
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }
    public function deactivate(): void
    {
        // Supprime le flag même si isActive (calculé à la construction) est false,
        // sinon un fichier resté sur disque ne peut plus être retiré.
        if ($this->fileManager->exists(self::MAINTENANCE_TYPE, $this->flagName))
            $this->fileManager->delete(self::MAINTENANCE_TYPE, $this->flagName);
    }

    /**
     * Récupère le temps de dernière activation
     */
    public function getActivationTime(): ?int
    {
        $data = $this->data();
        return $data['time'] ?? null;
    }

    /**
     * Vérifie si un IP est autorisé pendant la maintenance
     */
    public function isAllowed(string $ip): bool
    {
        $data = $this->data();
        return in_array($ip, $data['allowed'] ?? [], true);
    }

    /**
     * Vérifie si un chemin est excepté de la maintenance
     */
    public function isExcepted(string $path): bool
    {
        $data = $this->data();
        $exceptions = $data['except'] ?? [];

        foreach ($exceptions as $pattern) {
            if (str_starts_with($path, $pattern) || $path === $pattern) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vérifie si le secret est valide (pour accès temporaire)
     */
    public function isValidSecret(string $secret): bool
    {
        $data = $this->data();
        return isset($data['secret']) && hash_equals($data['secret'], $secret);
    }

    /**
     * Obtient le temps de retry recommandé
     */
    public function getRetryTime(): int
    {
        $data = $this->data();
        return $data['retry'] ?? 60;
    }

    /**
     * Obtient le message de maintenance
     */
    public function getMessage(): string
    {
        $data = $this->data();
        return $data['message'] ?? 'Application en maintenance, merci de revenir plus tard.';
    }

    /**
     * Met à jour le message de maintenance sans réactiver
     */
    public function setMessage(string $message): void
    {
        if (!$this->isActive()) {
            throw new \LogicException('Cannot set message when maintenance is not active');
        }

        $data = $this->data();
        $data['message'] = $message;
        $this->activate($data);
    }

    /**
     * Ajoute une IP autorisée
     */
    public function addAllowedIp(string $ip): void
    {
        if (!$this->isActive()) {
            throw new \LogicException('Cannot add allowed IP when maintenance is not active');
        }

        $data = $this->data();
        $allowed = $data['allowed'] ?? [];

        if (!in_array($ip, $allowed, true)) {
            $allowed[] = $ip;
            $data['allowed'] = $allowed;
            $this->activate($data);
        }
    }

    /**
     * Retire une IP autorisée
     */
    public function removeAllowedIp(string $ip): void
    {
        if (!$this->isActive()) {
            return;
        }

        $data = $this->data();
        $allowed = $data['allowed'] ?? [];
        $key = array_search($ip, $allowed, true);

        if ($key !== false) {
            unset($allowed[$key]);
            $data['allowed'] = array_values($allowed);
            $this->activate($data);
        }
    }

    /**
     * Ajoute une exception de chemin
     */
    public function addExceptPath(string $path): void
    {
        if (!$this->isActive()) {
            throw new \LogicException('Cannot add exception path when maintenance is not active');
        }

        $data = $this->data();
        $except = $data['except'] ?? [];

        if (!in_array($path, $except, true)) {
            $except[] = $path;
            $data['except'] = $except;
            $this->activate($data);
        }
    }
}
