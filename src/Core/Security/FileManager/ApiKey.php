<?php

namespace Core\Security\FileManager;

/**
 * Représente une clé API
 */
class ApiKey
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public string $value,
        public array $permissions = [],
        public array $metadata = [],
        public readonly \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public ?int $ttl = null,
    ) {
    }

    public function isExpired(): bool
    {
        if ($this->expiresAt === null) {
            return false;
        }
        return new \DateTimeImmutable() > $this->expiresAt;
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
