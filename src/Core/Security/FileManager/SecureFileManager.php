<?php

namespace Core\Security\FileManager;

use Core\Filesystem\FileWriter;
use Core\Filesystem\FileReader;
use Core\Logging\LoggerInterface;
use Core\Security\Encrypter;
use Core\Security\TokenGenerator;
use Core\Security\HasherInterface;
use RuntimeException;

/**
 * SecureFileManager - Gestion sécurisée des tokens, secrets et clés
 * 
 * Utilise FileWriter et FileReader pour la persistance des données sensibles
 * avec chiffrement optionnel des valeurs stockées.
 */
class SecureFileManager implements SecureFileManagerInterface
{
    private const STORAGE_TYPES = ['token', 'secret', 'key'];
    private const CHUNK_SIZE = 1024;

    private ?Encrypter $encrypter = null;

    public function __construct(
        private readonly FileWriter $writer,
        private readonly FileReader $reader,
        private readonly TokenGenerator $tokenGenerator,
        private readonly HasherInterface $hasher,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Active le chiffrement des données stockées
     */
    public function enableEncryption(string $key): void
    {
        $this->encrypter = new Encrypter($key);
        $this->logger?->info("SecureFileManager: chiffrement activé");
    }

    /**
     * Désactive le chiffrement
     */
    public function disableEncryption(): void
    {
        $this->encrypter = null;
        $this->logger?->info("SecureFileManager: chiffrement désactivé");
    }

    /**
     * Vérifie si le chiffrement est actif
     */
    public function isEncryptionEnabled(): bool
    {
        return $this->encrypter !== null;
    }

    // -------------------------------------------------------------------------
    // Création/Écriture de données
    // -------------------------------------------------------------------------

    /**
     * Crée un token avec rotation automatique
     */
    public function createToken(
        string $name,
        string $value,
        array $metadata = [],
        int $ttl = 3600
    ): Token {
        $token = new Token(
            id: uniqid('tok_', true),
            name: $name,
            value: $value,
            metadata: $metadata,
            createdAt: new \DateTimeImmutable(),
            expiresAt: (new \DateTimeImmutable())->modify("+{$ttl} seconds"),
            ttl: $ttl
        );

        $this->saveToken($token);
        $this->logger?->info("SecureFileManager: token créé", ['name' => $name, 'id' => $token->id]);

        return $token;
    }

    /**
     * Crée un secret
     */
    public function createSecret(
        string $name,
        string $value,
        array $metadata = [],
        bool $encrypt = true
    ): Secret {
        $secret = new Secret(
            id: uniqid('sec_', true),
            name: $name,
            value: $encrypt && $this->encrypter !== null ? $this->encrypt($value) : $value,
            metadata: $metadata,
            encrypted: $encrypt && $this->encrypter !== null,
            createdAt: new \DateTimeImmutable()
        );

        $this->saveSecret($secret);
        $this->logger?->info("SecureFileManager: secret créé", ['name' => $name, 'encrypted' => $secret->encrypted]);

        return $secret;
    }

    /**
     * Crée une clé API ou autre type de clé
     */
    public function createKey(
        string $name,
        string $value,
        array $permissions = [],
        array $metadata = [],
        ?int $ttl = null
    ): ApiKey {
        $key = new ApiKey(
            id: uniqid('key_', true),
            name: $name,
            value: $value,
            permissions: $permissions,
            metadata: $metadata,
            createdAt: new \DateTimeImmutable(),
            expiresAt: $ttl ? (new \DateTimeImmutable())->modify("+{$ttl} seconds") : null,
            ttl: $ttl
        );

        $this->saveKey($key);
        $this->logger?->info("SecureFileManager: clé créée", ['name' => $name, 'id' => $key->id]);

        return $key;
    }

    /**
     * Sauvegarde un token
     */
    public function saveToken(Token $token): bool
    {
        $data = $this->serializeToken($token);
        return $this->writer->write('token', $token->name, $data);
    }

    /**
     * Sauvegarde un secret
     */
    public function saveSecret(Secret $secret): bool
    {
        $data = $this->serializeSecret($secret);
        return $this->writer->write('secret', $secret->name, $data);
    }

    /**
     * Sauvegarde une clé
     */
    public function saveKey(ApiKey $key): bool
    {
        $data = $this->serializeKey($key);
        return $this->writer->write('key', $key->name, $data);
    }

    // -------------------------------------------------------------------------
    // Lecture de données
    // -------------------------------------------------------------------------

    /**
     * Récupère un token par son nom
     */
    public function getToken(string $name): ?Token
    {
        try {
            $data = $this->reader->read('token', $name);
            $token = $this->deserializeToken($data);
            
            // Vérifie l'expiration
            if ($token->isExpired()) {
                $this->logger?->warning("SecureFileManager: token expiré", ['name' => $name]);
                return null;
            }
            
            return $token;
        } catch (RuntimeException $e) {
            $this->logger?->debug("SecureFileManager: token non trouvé", ['name' => $name]);
            return null;
        }
    }

    /**
     * Récupère un secret par son nom
     */
    public function getSecret(string $name): ?Secret
    {
        try {
            $data = $this->reader->read('secret', $name);
            $secret = $this->deserializeSecret($data);
            
            // Déchiffre si nécessaire
            if ($secret->encrypted && $this->encrypter !== null) {
                try {
                    $secret->value = $this->decrypt($secret->value);
                } catch (RuntimeException $e) {
                    $this->logger?->error("SecureFileManager: échec déchiffrement secret", [
                        'name' => $name,
                        'error' => $e->getMessage()
                    ]);
                    return null;
                }
            } elseif ($secret->encrypted && $this->encrypter === null) {
                $this->logger?->warning("SecureFileManager: secret chiffré mais chiffrement désactivé", ['name' => $name]);
                return null;
            }
            
            return $secret;
        } catch (RuntimeException $e) {
            $this->logger?->debug("SecureFileManager: secret non trouvé", ['name' => $name]);
            return null;
        }
    }

    /**
     * Récupère une clé par son nom
     */
    public function getKey(string $name): ?ApiKey
    {
        try {
            $data = $this->reader->read('key', $name);
            $key = $this->deserializeKey($data);
            
            // Vérifie l'expiration
            if ($key->isExpired()) {
                $this->logger?->warning("SecureFileManager: clé expirée", ['name' => $name]);
                return null;
            }
            
            return $key;
        } catch (RuntimeException $e) {
            $this->logger?->debug("SecureFileManager: clé non trouvée", ['name' => $name]);
            return null;
        }
    }

    /**
     * Récupère tous les tokens d'un type
     */
    public function getAllTokens(): array
    {
        $tokens = [];
        $files = $this->reader->filter('token', '.', fn($line) => true);
        
        foreach ($files as $fileName) {
            try {
                $data = $this->reader->read('token', $fileName);
                $token = $this->deserializeToken($data);
                if (!$token->isExpired()) {
                    $tokens[] = $token;
                }
            } catch (RuntimeException $e) {
                $this->logger?->warning("SecureFileManager: erreur lecture token", ['file' => $fileName]);
            }
        }
        
        return $tokens;
    }

    /**
     * Récupère tous les secrets
     */
    public function getAllSecrets(bool $decrypt = true): array
    {
        $secrets = [];
        $files = $this->reader->filter('secret', '.', fn($line) => true);
        
        foreach ($files as $fileName) {
            try {
                $data = $this->reader->read('secret', $fileName);
                $secret = $this->deserializeSecret($data);
                
                if ($decrypt && $secret->encrypted && $this->encrypter !== null) {
                    try {
                        $secret->value = $this->decrypt($secret->value);
                    } catch (RuntimeException $e) {
                        $this->logger?->error("SecureFileManager: échec déchiffrement secret", [
                            'file' => $fileName,
                            'error' => $e->getMessage()
                        ]);
                        continue;
                    }
                }
                
                $secrets[] = $secret;
            } catch (RuntimeException $e) {
                $this->logger?->warning("SecureFileManager: erreur lecture secret", ['file' => $fileName]);
            }
        }
        
        return $secrets;
    }

    /**
     * Récupère toutes les clés
     */
    public function getAllKeys(): array
    {
        $keys = [];
        $files = $this->reader->filter('key', '.', fn($line) => true);
        
        foreach ($files as $fileName) {
            try {
                $data = $this->reader->read('key', $fileName);
                $key = $this->deserializeKey($data);
                if (!$key->isExpired()) {
                    $keys[] = $key;
                }
            } catch (RuntimeException $e) {
                $this->logger?->warning("SecureFileManager: erreur lecture clé", ['file' => $fileName]);
            }
        }
        
        return $keys;
    }

    /**
     * Récupère tous les tokens expirés
     */
    public function getExpiredTokens(): array
    {
        $expired = [];
        $files = $this->reader->filter('token', '.', fn($line) => true);
        
        foreach ($files as $fileName) {
            try {
                $data = $this->reader->read('token', $fileName);
                $token = $this->deserializeToken($data);
                if ($token->isExpired()) {
                    $expired[] = $token;
                }
            } catch (RuntimeException $e) {
                $this->logger?->warning("SecureFileManager: erreur lecture token expiré", ['file' => $fileName]);
            }
        }
        
        return $expired;
    }

    /**
     * Récupère les tokens par métadonnées
     */
    public function findTokensByMetadata(array $criteria): array
    {
        $tokens = $this->getAllTokens();
        return array_filter($tokens, function(Token $token) use ($criteria) {
            foreach ($criteria as $key => $value) {
                if (!isset($token->metadata[$key]) || $token->metadata[$key] !== $value) {
                    return false;
                }
            }
            return true;
        });
    }

    // -------------------------------------------------------------------------
    // Mise à jour et suppression
    // -------------------------------------------------------------------------

    /**
     * Met à jour un token existant
     */
    public function updateToken(string $name, ?string $value = null, ?array $metadata = null): bool
    {
        $token = $this->getToken($name);
        if ($token === null) {
            return false;
        }

        if ($value !== null) {
            $token->value = $value;
        }
        if ($metadata !== null) {
            $token->metadata = array_merge($token->metadata, $metadata);
        }
        $token->updatedAt = new \DateTimeImmutable();

        return $this->saveToken($token);
    }

    /**
     * Met à jour un secret existant
     */
    public function updateSecret(string $name, ?string $value = null, ?array $metadata = null): bool
    {
        $secret = $this->getSecret($name);
        if ($secret === null) {
            return false;
        }

        if ($value !== null) {
            $secret->value = $this->encrypter !== null ? $this->encrypt($value) : $value;
            $secret->encrypted = $this->encrypter !== null;
        }
        if ($metadata !== null) {
            $secret->metadata = array_merge($secret->metadata, $metadata);
        }
        $secret->updatedAt = new \DateTimeImmutable();

        return $this->saveSecret($secret);
    }

    /**
     * Met à jour une clé existante
     */
    public function updateKey(string $name, ?string $value = null, ?array $permissions = null, ?array $metadata = null): bool
    {
        $key = $this->getKey($name);
        if ($key === null) {
            return false;
        }

        if ($value !== null) {
            $key->value = $value;
        }
        if ($permissions !== null) {
            $key->permissions = array_merge($key->permissions, $permissions);
        }
        if ($metadata !== null) {
            $key->metadata = array_merge($key->metadata, $metadata);
        }
        $key->updatedAt = new \DateTimeImmutable();

        return $this->saveKey($key);
    }

    /**
     * Supprime un token
     */
    public function deleteToken(string $name): bool
    {
        try {
            $this->writer->removeLines('token', $name, fn($line) => true);
            $this->logger?->info("SecureFileManager: token supprimé", ['name' => $name]);
            return true;
        } catch (RuntimeException $e) {
            $this->logger?->error("SecureFileManager: échec suppression token", ['name' => $name]);
            return false;
        }
    }

    /**
     * Supprime un secret
     */
    public function deleteSecret(string $name): bool
    {
        try {
            $this->writer->removeLines('secret', $name, fn($line) => true);
            $this->logger?->info("SecureFileManager: secret supprimé", ['name' => $name]);
            return true;
        } catch (RuntimeException $e) {
            $this->logger?->error("SecureFileManager: échec suppression secret", ['name' => $name]);
            return false;
        }
    }

    /**
     * Supprime une clé
     */
    public function deleteKey(string $name): bool
    {
        try {
            $this->writer->removeLines('key', $name, fn($line) => true);
            $this->logger?->info("SecureFileManager: clé supprimée", ['name' => $name]);
            return true;
        } catch (RuntimeException $e) {
            $this->logger?->error("SecureFileManager: échec suppression clé", ['name' => $name]);
            return false;
        }
    }

    /**
     * Nettoie les données expirées
     */
    public function cleanExpired(): int
    {
        $count = 0;
        
        // Nettoie les tokens expirés
        $expiredTokens = $this->getExpiredTokens();
        foreach ($expiredTokens as $token) {
            if ($this->deleteToken($token->name)) {
                $count++;
            }
        }

        // Nettoie les clés expirées
        $expiredKeys = array_filter($this->getAllKeys(), fn($key) => $key->isExpired());
        foreach ($expiredKeys as $key) {
            if ($this->deleteKey($key->name)) {
                $count++;
            }
        }

        $this->logger?->info("SecureFileManager: nettoyage effectué", ['deleted' => $count]);
        return $count;
    }

    // -------------------------------------------------------------------------
    // Utilitaires
    // -------------------------------------------------------------------------

    /**
     * Vérifie si un token existe et est valide
     */
    public function validateToken(string $name, string $value): bool
    {
        $token = $this->getToken($name);
        if ($token === null || $token->isExpired()) {
            return false;
        }

        // Utilise le hasher pour une comparaison sécurisée
        return $this->hasher->verify($value, $token->value);
    }

    /**
     * Vérifie si une clé a une permission spécifique
     */
    public function hasPermission(string $keyName, string $permission): bool
    {
        $key = $this->getKey($keyName);
        return $key !== null && in_array($permission, $key->permissions, true);
    }

    /**
     * Génère un token aléatoire sécurisé
     */
    public function generateSecureToken(int $length = 64): string
    {
        return $this->tokenGenerator->generate($length / 2);
    }

    /**
     * Génère une clé API aléatoire sécurisée
     */
    public function generateApiKey(int $length = 32): string
    {
        return 'api_' . $this->tokenGenerator->generateUrlSafe($length);
    }

    /**
     * Hash une valeur
     */
    public function hash(string $value): string
    {
        return $this->hasher->hash($value);
    }

    /**
     * Vérifie une valeur hashée
     */
    public function verifyHash(string $value, string $hash): bool
    {
        return $this->hasher->verify($value, $hash);
    }

    // -------------------------------------------------------------------------
    // Sérialisation / Désérialisation
    // -------------------------------------------------------------------------

    private function serializeToken(Token $token): string
    {
        return json_encode([
            'id' => $token->id,
            'name' => $token->name,
            'value' => $token->value,
            'metadata' => $token->metadata,
            'createdAt' => $token->createdAt->format('Y-m-d H:i:s'),
            'updatedAt' => $token->updatedAt?->format('Y-m-d H:i:s'),
            'expiresAt' => $token->expiresAt?->format('Y-m-d H:i:s'),
            'ttl' => $token->ttl,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function deserializeToken(string $data): Token
    {
        $data = json_decode($data, true);
        if ($data === null) {
            throw new RuntimeException("Token invalide: échec du décodage JSON");
        }

        return new Token(
            id: $data['id'],
            name: $data['name'],
            value: $data['value'],
            metadata: $data['metadata'] ?? [],
            createdAt: new \DateTimeImmutable($data['createdAt']),
            updatedAt: isset($data['updatedAt']) ? new \DateTimeImmutable($data['updatedAt']) : null,
            expiresAt: isset($data['expiresAt']) ? new \DateTimeImmutable($data['expiresAt']) : null,
            ttl: $data['ttl'] ?? null
        );
    }

    private function serializeSecret(Secret $secret): string
    {
        return json_encode([
            'id' => $secret->id,
            'name' => $secret->name,
            'value' => $secret->value,
            'metadata' => $secret->metadata,
            'encrypted' => $secret->encrypted,
            'createdAt' => $secret->createdAt->format('Y-m-d H:i:s'),
            'updatedAt' => $secret->updatedAt?->format('Y-m-d H:i:s'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function deserializeSecret(string $data): Secret
    {
        $data = json_decode($data, true);
        if ($data === null) {
            throw new RuntimeException("Secret invalide: échec du décodage JSON");
        }

        return new Secret(
            id: $data['id'],
            name: $data['name'],
            value: $data['value'],
            metadata: $data['metadata'] ?? [],
            encrypted: $data['encrypted'] ?? false,
            createdAt: new \DateTimeImmutable($data['createdAt']),
            updatedAt: isset($data['updatedAt']) ? new \DateTimeImmutable($data['updatedAt']) : null
        );
    }

    private function serializeKey(ApiKey $key): string
    {
        return json_encode([
            'id' => $key->id,
            'name' => $key->name,
            'value' => $key->value,
            'permissions' => $key->permissions,
            'metadata' => $key->metadata,
            'createdAt' => $key->createdAt->format('Y-m-d H:i:s'),
            'updatedAt' => $key->updatedAt?->format('Y-m-d H:i:s'),
            'expiresAt' => $key->expiresAt?->format('Y-m-d H:i:s'),
            'ttl' => $key->ttl,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function deserializeKey(string $data): ApiKey
    {
        $data = json_decode($data, true);
        if ($data === null) {
            throw new RuntimeException("Clé invalide: échec du décodage JSON");
        }

        return new ApiKey(
            id: $data['id'],
            name: $data['name'],
            value: $data['value'],
            permissions: $data['permissions'] ?? [],
            metadata: $data['metadata'] ?? [],
            createdAt: new \DateTimeImmutable($data['createdAt']),
            updatedAt: isset($data['updatedAt']) ? new \DateTimeImmutable($data['updatedAt']) : null,
            expiresAt: isset($data['expiresAt']) ? new \DateTimeImmutable($data['expiresAt']) : null,
            ttl: $data['ttl'] ?? null
        );
    }

    // -------------------------------------------------------------------------
    // Chiffrement utilisant Encrypter
    // -------------------------------------------------------------------------

    private function encrypt(string $data): string
    {
        if ($this->encrypter === null) {
            return $data;
        }

        try {
            return $this->encrypter->encrypt($data);
        } catch (RuntimeException $e) {
            throw new RuntimeException("Échec du chiffrement: " . $e->getMessage(), 0, $e);
        }
    }

    private function decrypt(string $data): string
    {
        if ($this->encrypter === null) {
            return $data;
        }

        try {
            return $this->encrypter->decrypt($data);
        } catch (RuntimeException $e) {
            throw new RuntimeException("Échec du déchiffrement: " . $e->getMessage(), 0, $e);
        }
    }
}