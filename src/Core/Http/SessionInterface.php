<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Http\Session\RememberMeStoreInterface;
use Core\Support\Data\Data;

interface SessionInterface
{
    // ---- Cycle de vie / config ----
    public function setConfig(array $config): void;
    public function setName(string $name): void;
    public function start(array $config = []): bool;
    public function isStarted(): bool;
    public function save(): void;
    public function destroy(): bool;
    public function clear(): void;
    public function regenerate(bool $deleteOldSession = true): bool;
    public function getId(): string;
    public function setId(string $id): void;
    public function getName(): string;
    public function hasExpired(int $timeout = 1800): bool;
    public function getAge(): int;
    public function info(): array;

    // ---- Accès aux données ----
    public function set(string $key, mixed $value): void;
    public function get(string $key, mixed $default = null): mixed;
    public function has(string $key): bool;
    public function delete(string $key): void;
    public function all(): array;

    /** Données de session hors clés internes (préfixées "_"). Sûr à exposer/logguer. */
    public function publicData(): array;

    // ---- Flash ----
    public function flash(string $key, $value = null);
    public function hasFlash(string $key): bool;
    public function removeFlash(?string $key = null): void;
    public function addFlash(string $type, string $message): void;
    public function getFlashMessages(string $type): array;
    public function ageFlashData(): void;
    public function toStorage(): array;

    // ---- Variables temporaires (TTL) ----
    public function setTemp(string $key, mixed $value, int $ttl = 300): void;
    public function hasTemp(string $key): bool;
    public function getTemp(string $key, mixed $default = null);
    public function pullTemp(string $key, mixed $default = null): mixed;
    public function touchTemp(string $key, ?int $ttl = null): bool;
    public function tempRemaining(string $key): ?int;
    public function tempData(): Data;
    public function cleanTempData(): void;
    public function clearTempData(): void;
    public function getTempAsInt(string $key, int $default = 0): int;
    public function getTempAsFloat(string $key, float $default = 0.0): float;
    public function getTempAsBool(string $key, bool $default = false): bool;
    public function getTempAsString(string $key, string $default = ''): string;
    public function getTempAsArray(string $key, array $default = []): array;

    // ---- Anti-bruteforce (protection légère, côté session) ----
    public function incrementAttempt(string $key, int $maxAttempts = 5, int $window = 900): array;
    public function resetAttempts(string $key): void;

    // ---- Authentification ----
    public function login(int|string $userId, array $userData = [], bool $remember = false, string $client_ip = "", string $client_agent = "", ?string $sessionToken = null): void;
    public function logout(): void;
    public function isAuthenticated(): bool;
    public function getUserId(): int|string|null;
    public function getUserType(): int|string|null;
    public function getUserData(?string $key = null, $default = null): mixed;
    public function setUserData(array $data): void;
    public function checkRememberMe(callable $getUserCallback): bool;

    /**
     * Sessions actives de l'utilisateur courant (voir RememberMeStoreInterface::listForUser).
     * Tableau vide si non authentifié ou si aucun store n'est branché.
     */
    public function listActiveDevices(): array;

    /** Déconnecte tous les appareils SAUF la session courante. */
    public function revokeOtherDevices(): void;

    /** Déconnecte tous les appareils, y compris la session courante. */
    public function revokeAllDevices(): void;

    /**
     * Branche un stockage persistant (multi-appareils, rotation, révocation)
     * pour le "remember me", à la place du mécanisme de repli intégré.
     */
    public function setRememberMeStore(RememberMeStoreInterface $store): void;
    public function getRememberMeStore(): ?RememberMeStoreInterface;

    // ---- Sécurité complémentaire ----
    /** Fingerprint (IP/UA) enregistré au login, pour détection de détournement. */
    public function getAuthIp(): ?string;
    public function getAuthUserAgent(): ?string;

    /** Jeton CSRF courant, créé au besoin. */
    public function csrfToken(): string;
    public function verifyCsrfToken(string $token): bool;
    // public function regenerateCsrfToken(): string;
}