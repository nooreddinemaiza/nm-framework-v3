<?php

namespace Core\Security\FileManager;

/**
 * Représente un secret
 */
class Secret
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public string $value,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt = null,
        public array $metadata = [],
        public bool $encrypted = false,
    ) {
    }
}
