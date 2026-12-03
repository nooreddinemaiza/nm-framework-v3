<?php

declare(strict_types=1);

namespace Core\Http;

use RuntimeException;

/**
 * @deprecated Une nouvelle version est dans Core\Http\Session\Session
 */
final class Session //implements SessionInterface
{
    private array $data = [];

    private const FLASH_KEY = '_flash';

    private bool $started = false;
    private array $config = [
        'lifetime' => 3600,
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Lax',
        'name' => 'APP_SESSION',
        'regenerate_interval' => 300, // Régénération ID toutes les 5 min
        'remember_me_duration' => 2592000, // 30 jours
    ];
    public static function fromGlobals(): self
    {
        if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_start();
        }

        return new self();
    }

    /**
     * Démarre la session avec une configuration personnalisée
     */
    public function start(array $config = []): bool
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        $this->config = array_merge($this->config, $config);

        // Définir le nom de session
        session_name($this->config['name']);

        // Configuration des cookies de session
        session_set_cookie_params([
            'lifetime' => $this->config['lifetime'],
            'path' => $this->config['path'],
            'domain' => $this->config['domain'],
            'secure' => $this->config['secure'],
            'httponly' => $this->config['httponly'],
            'samesite' => $this->config['samesite']
        ]);

        $this->started = session_start();

        // Initialiser le timestamp de création si nécessaire
        if (!$this->has('_created_at')) {
            $this->set('_created_at', time());
        }

        // Initialiser le timestamp de dernière activité
        if (!$this->has('_last_activity')) {
            $this->set('_last_activity', time());
        }

        return $this->started;
    }

    /**
     * Vérifie si la session est démarrée
     */
    public function isStarted(): bool
    {
        return $this->started || session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Définit une valeur en session
     */
    public function set(string $key, mixed $value): void
    {
        $this->start();

        // Gestion des clés avec notation pointée (ex: user.name)
        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = &$_SESSION;

            foreach ($keys as $i => $k) {
                if ($i === count($keys) - 1) {
                    $current[$k] = $value;
                } else {
                    if (!isset($current[$k]) || !is_array($current[$k])) {
                        $current[$k] = [];
                    }
                    $current = &$current[$k];
                }
            }
        } else {
            $_SESSION[$key] = $value;
        }

        $this->updateActivity();
    }

    /**
     * Récupère une valeur de la session
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();

        // Gestion des clés avec notation pointée
        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = $_SESSION;

            foreach ($keys as $k) {
                if (!isset($current[$k])) {
                    return $default;
                }
                $current = $current[$k];
            }

            return $current;
        }

        return $_SESSION[$key] ?? $default;
    }

    /**
     * Vérifie si une clé existe en session
     */
    public function has(string $key): bool
    {
        $this->start();

        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = $_SESSION;

            foreach ($keys as $k) {
                if (!isset($current[$k])) {
                    return false;
                }
                $current = $current[$k];
            }

            return true;
        }

        return isset($_SESSION[$key]);
    }

    /**
     * Supprime une valeur de la session
     */
    public function delete(string $key): void
    {
        $this->start();

        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = &$_SESSION;
            $lastKey = array_pop($keys);

            foreach ($keys as $k) {
                if (!isset($current[$k])) {
                    return;
                }
                $current = &$current[$k];
            }

            unset($current[$lastKey]);
        } else {
            unset($_SESSION[$key]);
        }
    }

    /**
     * Récupère toutes les données de session
     */
    public function all(): array
    {
        $this->start();
        return $_SESSION;
    }

    /**
     * Vide complètement la session
     */
    public function clear(): void
    {
        $this->start();
        $_SESSION = [];
    }

    /**
     * Détruit complètement la session
     */
    public function destroy(): bool
    {
        $this->start();
        $_SESSION = [];

        if (isset($_COOKIE[session_name()])) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        $this->started = false;
        return session_destroy();
    }

    /**
     * Régénère l'ID de session (sécurité)
     */
    public function regenerate(bool $deleteOldSession = true): bool
    {
        $this->start();
        return session_regenerate_id($deleteOldSession);
    }

    /**
     * Messages flash (affichés une seule fois)
     */
    public function flash(string $key, $value = null)
    {
        $this->start();

        if ($value === null) {
            $flash = $this->get('_flash.' . $key);
            $this->delete('_flash.' . $key);
            return $flash;
        }

        $this->set('_flash.' . $key, $value);
    }

    /**
     * Vérifie si un message flash existe
     */
    public function hasFlash(string $key): bool
    {
        $this->start();
        return $this->has('_flash.' . $key);
    }

    /**
     * Supprime un message flash ou tous les messages flash
     */
    public function removeFlash(?string $key = null): void
    {
        $this->start();

        if ($key === null) {
            $this->delete('_flash');
            $this->delete('_flash_messages');
            return;
        }

        $this->delete('_flash.' . $key);
        $this->delete('_flash_messages.' . $key);
    }

    /**
     * Ajoute un message flash au tableau de messages
     */
    public function addFlash(string $type, string $message): void
    {
        $this->start();
        $messages = $this->get('_flash_messages.' . $type, []);
        $messages[] = $message;
        $this->set('_flash_messages.' . $type, $messages);
    }

    /**
     * Récupère tous les messages flash d'un type
     */
    public function getFlashMessages(string $type): array
    {
        $this->start();
        $messages = $this->get('_flash_messages.' . $type, []);
        $this->delete('_flash_messages.' . $type);
        return $messages;
    }

    /**
     * Récupère l'ID de session actuel
     */
    public function getId(): string
    {
        $this->start();
        return session_id();
    }

    /**
     * Définit un ID de session personnalisé
     */
    public function setId(string $id): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Cannot set session ID when session is active');
        }
        session_id($id);
    }

    /**
     * Récupère le nom de la session
     */
    public function getName(): string
    {
        return session_name();
    }

    /**
     * Met à jour le timestamp de dernière activité
     */
    private function updateActivity(): void
    {
        $_SESSION['_last_activity'] = time();
    }

    /**
     * Vérifie si la session a expiré (timeout d'inactivité)
     */
    public function hasExpired(int $timeout = 1800): bool
    {
        $this->start();

        $lastActivity = $this->get('_last_activity', 0);

        if ($lastActivity === 0) {
            return false;
        }

        return (time() - $lastActivity) > $timeout;
    }

    /**
     * Récupère l'âge de la session en secondes
     */
    public function getAge(): int
    {
        $this->start();
        $createdAt = $this->get('_created_at', time());
        return time() - $createdAt;
    }

    /**
     * Sauvegarde des données temporaires avec expiration
     */
    public function setTemp(string $key, mixed $value, int $ttl = 300): void
    {
        $this->start();
        $this->set('_temp.' . $key, [
            'value' => $value,
            'expires_at' => time() + $ttl
        ]);
    }

    /**
     * Récupère une donnée temporaire
     */
    public function getTemp(string $key, mixed $default = null)
    {
        $this->start();

        $temp = $this->get('_temp.' . $key);

        if ($temp === null) {
            return $default;
        }

        if (time() > $temp['expires_at']) {
            $this->delete('_temp.' . $key);
            return $default;
        }

        return $temp['value'];
    }

    public function hasTemp(string $key): bool
    {
        $this->start();

        $temp = $this->get('_temp.' . $key);

        if ($temp === null) {
            return false;
        }

        if (time() > $temp['expires_at']) {
            $this->delete('_temp.' . $key);
            return false;
        }

        return true;
    }

    /**
     * Nettoie les données temporaires expirées
     */
    public function cleanTempData(): void
    {
        $this->start();

        $tempData = $this->get('_temp', []);

        foreach ($tempData as $key => $data) {
            if (isset($data['expires_at']) && time() > $data['expires_at']) {
                $this->delete('_temp.' . $key);
            }
        }
    }

    /**
     * Récupère les informations de la session
     */
    public function info(): array
    {
        $this->start();

        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'age' => $this->getAge(),
            'created_at' => $this->get('_created_at'),
            'last_activity' => $this->get('_last_activity'),
            'cookie_params' => session_get_cookie_params()
        ];
    }

    /**
     * Sauvegarde et ferme la session (libère le fichier de session)
     */
    public function save(): void
    {
        if ($this->isStarted()) {
            session_write_close();
            $this->started = false;
        }
    }

    /**
     * Vérifie et restaure une session depuis le cookie "Remember Me"
     */
    public function checkRememberMe(callable $getUserCallback): bool
    {
        $this->start();

        if ($this->isAuthenticated()) {
            return true;
        }

        if (!isset($_COOKIE['remember_me'])) {
            return false;
        }

        $parts = explode(':', $_COOKIE['remember_me'], 2);
        if (count($parts) !== 2) {
            $this->deleteRememberMeCookie();
            return false;
        }

        [$userId, $token] = $parts;
        $hashedToken = hash('sha256', $token);

        // Récupérer l'utilisateur via le callback fourni
        $user = $getUserCallback($userId);

        if (!$user) {
            $this->deleteRememberMeCookie();
            return false;
        }

        // Valider le token stocké
        $storedToken = $user['remember_token'] ?? null;
        if (!$storedToken || !hash_equals($storedToken, $hashedToken)) {
            $this->deleteRememberMeCookie();
            return false;
        }

        // Restaurer la session
        $this->login($userId, $user, true);
        return true;
    }

    /**
     * Connecte un utilisateur
     */
    public function login(
        int|string $userId,
        array $userData = [],
        bool $remember = false,
        string $client_ip = "",
        string $client_agent = ""
    ): void {
        $this->start();

        // Régénérer l'ID de session pour prévenir la fixation de session
        $this->regenerate(true);

        // Stocker les informations d'authentification
        $this->set('_auth.authenticated', true);
        $this->set('_auth.user_id', $userId);
        $this->set('_auth.user_type', $userData['type']);
        $this->set('_auth.login_time', time());
        $this->set('_auth.ip_address', $client_ip);
        $this->set('_auth.user_agent', $client_agent);

        // Stocker les données utilisateur
        if (!empty($userData)) {
            $this->set('_auth.user_data', $userData);
        }

        // Gestion du "Se souvenir de moi"
        if ($remember) {
            $this->setRememberMeCookie($userId);
        }
    }

    /**
     * Déconnecte l'utilisateur
     */
    public function logout(): void
    {
        $this->start();

        // Supprimer le cookie "Remember Me"
        $this->deleteRememberMeCookie();

        // Supprimer toutes les données d'authentification
        $this->delete('_auth');

        // Régénérer l'ID de session
        $this->regenerate(true);
    }
    /**
     * Vérifie si l'utilisateur est authentifié
     */
    public function getUserType(): int|string|null
    {
        $this->start();
        return $this->get('_auth.user_type');
    }

    /**
     * Vérifie si l'utilisateur est authentifié
     */
    public function isAuthenticated(): bool
    {
        $this->start();
        return $this->get('_auth.authenticated', false) === true;
    }

    /**
     * Récupère l'ID de l'utilisateur connecté
     */
    public function getUserId(): int|string|null
    {
        $this->start();
        return $this->get('_auth.user_id');
    }

    /**
     * Récupère les données de l'utilisateur connecté
     */
    public function getUserData(?string $key = null, $default = null): mixed
    {
        $this->start();

        if ($key === null) {
            return $this->get('_auth.user_data', []);
        }

        return $this->get('_auth.user_data.' . $key, $default);
    }
    public function setUserData(array $data): void
    {
        $this->start();

        if (!$data) {
            return;
        }

        // Vérifier si l'utilisateur est authentifié
        if (!$this->isAuthenticated()) {
            throw new RuntimeException('Cannot set user data for unauthenticated user');
        }

        // Récupérer les données utilisateur existantes
        $currentUserData = $this->get('_auth.user_data', []);

        // Fusionner les nouvelles données avec les existantes
        $mergedData = array_merge($currentUserData, $data);

        // Stocker les données fusionnées
        $this->set('_auth.user_data', $mergedData);
        foreach ($data as $key => $value) {
            $key = "_auth.{$key}";

            $this->set($key, $value);
        }
    }
    /**
     * Définit un cookie "Remember Me"
     */
    private function setRememberMeCookie(int|string $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);

        // Stocker le token haché en session pour validation ultérieure
        $this->set('_auth.remember_token', $hashedToken);

        // Définir le cookie avec le token
        setcookie(
            'remember_me',
            $userId . ':' . $token,
            time() + $this->config['remember_me_duration'],
            $this->config['path'],
            $this->config['domain'],
            $this->config['secure'],
            true // httponly
        );
    }
    /**
     * Supprime le cookie "Remember Me"
     */
    private function deleteRememberMeCookie(): void
    {
        if (isset($_COOKIE['remember_me'])) {
            setcookie(
                'remember_me',
                '',
                time() - 3600,
                $this->config['path'],
                $this->config['domain'],
                $this->config['secure'],
                true
            );
        }
        $this->delete('_auth.remember_token');
    }
    /**
     * Incrémente un compteur de tentatives (limitation)
     */
    public function incrementAttempt(string $key, int $maxAttempts = 5, int $window = 900): array
    {
        $this->start();

        $attempts = $this->get('_attempts.' . $key, [
            'count' => 0,
            'first_attempt' => time(),
            'blocked_until' => 0
        ]);

        // Vérifier si le blocage est actif
        if ($attempts['blocked_until'] > time()) {
            return [
                'blocked' => true,
                'remaining_time' => $attempts['blocked_until'] - time(),
                'attempts' => $attempts['count']
            ];
        }

        // Réinitialiser si la fenêtre de temps est dépassée
        if ((time() - $attempts['first_attempt']) > $window) {
            $attempts = [
                'count' => 1,
                'first_attempt' => time(),
                'blocked_until' => 0
            ];
        } else {
            $attempts['count']++;

            // Bloquer si le maximum de tentatives est atteint
            if ($attempts['count'] >= $maxAttempts) {
                $attempts['blocked_until'] = time() + $window;
            }
        }

        $this->set('_attempts.' . $key, $attempts);

        return [
            'blocked' => $attempts['blocked_until'] > time(),
            'remaining_time' => max(0, $attempts['blocked_until'] - time()),
            'attempts' => $attempts['count']
        ];
    }

    /**
     * Réinitialise un compteur de tentatives
     */
    public function resetAttempts(string $key): void
    {
        $this->start();
        $this->delete('_attempts.' . $key);
    }
    public function ageFlashData(): void
    {
        foreach ($this->data[self::FLASH_KEY]['old'] as $key) {
            $this->delete($key);
        }

        $this->data[self::FLASH_KEY]['old'] = $this->data[self::FLASH_KEY]['new'];
        $this->data[self::FLASH_KEY]['new'] = [];
    }
    public function toStorage(): array
    {
        return [...$this->all(), self::FLASH_KEY => $this->data[self::FLASH_KEY]];
    }
}
