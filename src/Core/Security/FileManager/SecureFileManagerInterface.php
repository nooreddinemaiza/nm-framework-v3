<?php

namespace Core\Security\FileManager;

/**
 * Interface pour SecureFileManager
 */
interface SecureFileManagerInterface
{
    public function createToken(string $name, string $value, array $metadata = [], int $ttl = 3600): Token;
    public function createSecret(string $name, string $value, array $metadata = [], bool $encrypt = true): Secret;
    public function createKey(string $name, string $value, array $permissions = [], array $metadata = [], ?int $ttl = null): ApiKey;
    
    public function getToken(string $name): ?Token;
    public function getSecret(string $name): ?Secret;
    public function getKey(string $name): ?ApiKey;
    
    public function deleteToken(string $name): bool;
    public function deleteSecret(string $name): bool;
    public function deleteKey(string $name): bool;
    
    public function getAllTokens(): array;
    public function getAllSecrets(bool $decrypt = true): array;
    public function getAllKeys(): array;
    
    public function cleanExpired(): int;
}