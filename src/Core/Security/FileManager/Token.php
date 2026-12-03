<?php

namespace Core\Security\FileManager;

/**
 * Représente un token
 */
class Token
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public string $value,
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

    public function getRemainingTime(): ?int
    {
        if ($this->expiresAt === null) {
            return null;
        }
        $now = new \DateTimeImmutable();
        return $now < $this->expiresAt ? $this->expiresAt->getTimestamp() - $now->getTimestamp() : 0;
    }
}
