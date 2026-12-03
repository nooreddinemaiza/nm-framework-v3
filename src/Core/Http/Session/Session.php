<?php

declare(strict_types=1);

namespace Core\Http\Session;

use Core\Http\Request;
use RuntimeException;
use InvalidArgumentException;
use Core\Support\Data\Data;

final class Session implements \Core\Http\SessionInterface
{
    private const FLASH_KEY = '_flash';

    /**
     * Clé de session sous laquelle sont persistées les variables temporaires.
     */
    private const TEMP_KEY = '_temp';

    /**
     * Clés réservées de l'espace "_auth" : jamais écrasables via setUserData(),
     * pour empêcher qu'une donnée utilisateur mal filtrée (ex: venant d'un
     * formulaire de profil) ne modifie l'état d'authentification lui-même.
     */
    private const RESERVED_AUTH_KEYS = [
        'authenticated',
        'user_id',
        'user_type',
        'login_time',
        'ip_address',
        'user_agent',
        'ua_hash',
        'user_data',
        'remember_token',
        'session_token',
    ];

    private bool $started = false;
    private ?RememberMeStoreInterface $rememberMeStore = null;

    /**
     * Cache, pour la requête courante, du résultat de la validation de
     * l'enregistrement DB lié à cette session (voir validateSessionRecord()).
     * null = pas encore vérifié ; réinitialisé par login()/logout()/destroy().
     */
    private ?bool $sessionRecordValidated = null;

    private array $config = [
        'lifetime' => 3600,
        'idle_timeout' => 1800, // Timeout d'inactivité appliqué automatiquement au démarrage
        'absolute_lifetime' => 86400, // Âge max d'une session PHP, même active en continu (0 = désactivé)
        'bind_user_agent' => true, // Détruit l'authentification si le User-Agent change en cours de session
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Lax',
        'name' => 'APP_SESSION',
        'regenerate_interval' => 300, // Régénération ID toutes les 5 min
        'remember_me_duration' => 2592000, // 30 jours 60 * 60 * 24 * 30
    ];

    /**
     * Ne démarre PLUS la session : un session_start() natif ici s'exécutait
     * avant setConfig()/start(), donc avec le nom et les paramètres de cookie
     * par défaut de PHP, ignorant toute la configuration.
     */
    public static function fromGlobals(): self
    {
        return new self();
    }

    public function setConfig(array $config): void
    {
        $this->config = array_merge($this->config, $config);
    }

    public function setName(string $name): void
    {
        $this->config['name'] = $name;
    }

    public function setRememberMeStore(RememberMeStoreInterface $store): void
    {
        $this->rememberMeStore = $store;
    }

    public function getRememberMeStore(): ?RememberMeStoreInterface
    {
        return $this->rememberMeStore;
    }

    /**
     * Démarre la session avec une configuration personnalisée.
     *
     * Applique aussi, à chaque démarrage :
     *  - l'expiration par inactivité (idle_timeout) et l'expiration absolue
     *    (absolute_lifetime) : une session trop vieille est vidée et un nouvel
     *    ID est émis avant toute lecture ;
     *  - la rotation périodique de l'ID de session (regenerate_interval).
     *
     * Échec fermé : si session_start() échoue (ex: backend Redis indisponible),
     * une exception est levée plutôt que de poursuivre avec une session absente.
     */
    public function start(array $config = []): bool
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        $this->config = array_merge($this->config, $config);

        session_name($this->config['name']);

        session_set_cookie_params([
            'lifetime' => $this->config['lifetime'],
            'path' => $this->config['path'],
            'domain' => $this->config['domain'],
            'secure' => $this->config['secure'],
            'httponly' => $this->config['httponly'],
            'samesite' => $this->config['samesite']
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start the session (storage backend unavailable?).');
        }

        $this->started = true;

        if ($this->isIdleExpired() || $this->isAbsoluteExpired()) {
            $this->expireLocalSession();
        }

        if (!$this->has('_created_at')) {
            $this->set('_created_at', time());
        }

        if (!$this->has('_last_activity')) {
            $this->set('_last_activity', time());
        }

        if (!$this->has('_last_regenerate')) {
            $_SESSION['_last_regenerate'] = time();
        }

        $this->updateActivity();
        $this->regenerateIfNeeded();

        return $this->started;
    }

    private function isIdleExpired(): bool
    {
        if (!isset($_SESSION['_last_activity'])) {
            return false;
        }

        $timeout = $this->config['idle_timeout'];

        return $timeout > 0 && (time() - $_SESSION['_last_activity']) > $timeout;
    }

    /**
     * Durée de vie absolue : une session activement utilisée en continu
     * finit quand même par expirer (limite l'exploitation d'une session volée
     * qui resterait "vivante" grâce à l'activité du voleur).
     */
    private function isAbsoluteExpired(): bool
    {
        $max = $this->config['absolute_lifetime'];

        if ($max <= 0 || !isset($_SESSION['_created_at'])) {
            return false;
        }

        return (time() - $_SESSION['_created_at']) > $max;
    }

    /**
     * Repart de zéro après une expiration locale (inactivité / âge absolu).
     *
     * L'enregistrement DB est révoqué SAUF si un cookie "remember me" est
     * présent : dans ce cas la session doit pouvoir être restaurée par
     * checkRememberMe(). Sans cookie, le jeton n'est plus atteignable (il
     * vivait dans la session PHP qu'on vide) et resterait sinon listé comme
     * "appareil actif" jusqu'à son expiration.
     */
    private function expireLocalSession(): void
    {
        if ($this->rememberMeStore !== null && !isset($_COOKIE['remember_me'])) {
            $token = $_SESSION['_auth']['session_token'] ?? null;
            if (is_string($token) && $token !== '') {
                $this->rememberMeStore->revoke($token, 'logout');
            }
        }

        $_SESSION = [];
        $this->sessionRecordValidated = null;
        session_regenerate_id(true);
        $_SESSION['_last_regenerate'] = time();
    }

    /**
     * Rotation périodique de l'ID de session (indépendante du login),
     * pilotée par config['regenerate_interval'].
     */
    private function regenerateIfNeeded(): void
    {
        $interval = $this->config['regenerate_interval'];

        if ($interval <= 0) {
            return;
        }

        $last = $_SESSION['_last_regenerate'] ?? 0;

        if ((time() - $last) > $interval) {
            session_regenerate_id(true);
            $_SESSION['_last_regenerate'] = time();
        }
    }

    public function isStarted(): bool
    {
        return $this->started || session_status() === PHP_SESSION_ACTIVE;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();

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

    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();

        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = $_SESSION;

            foreach ($keys as $k) {
                if (!is_array($current) || !isset($current[$k])) {
                    return $default;
                }
                $current = $current[$k];
            }

            return $current;
        }

        return $_SESSION[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        $this->start();

        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = $_SESSION;

            foreach ($keys as $k) {
                if (!is_array($current) || !isset($current[$k])) {
                    return false;
                }
                $current = $current[$k];
            }

            return true;
        }

        return isset($_SESSION[$key]);
    }

    public function delete(string $key): void
    {
        $this->start();

        if (strpos($key, '.') !== false) {
            $keys = explode('.', $key);
            $current = &$_SESSION;
            $lastKey = array_pop($keys);

            foreach ($keys as $k) {
                if (!isset($current[$k]) || !is_array($current[$k])) {
                    return;
                }
                $current = &$current[$k];
            }

            unset($current[$lastKey]);
        } else {
            unset($_SESSION[$key]);
        }
    }

    public function all(): array
    {
        $this->start();
        return $_SESSION;
    }

    /**
     * Données de session hors clés internes (celles préfixées "_" :
     * _auth, _temp, _flash*, _attempts, _csrf_token...). À utiliser pour
     * tout ce qui pourrait finir dans une réponse, un log ou un export,
     * plutôt que all() qui expose l'état interne du framework.
     */
    public function publicData(): array
    {
        $this->start();

        return array_filter(
            $_SESSION,
            static fn(string $key) => !str_starts_with($key, '_'),
            ARRAY_FILTER_USE_KEY
        );
    }

    public function clear(): void
    {
        $this->start();
        $_SESSION = [];
    }

    /**
     * Détruit complètement la session, en révoquant aussi l'enregistrement
     * DB (et le cookie "remember me") pour que l'utilisateur ne soit pas
     * reconnecté automatiquement à la requête suivante.
     */
    public function destroy(): bool
    {
        $this->start();

        if ($this->rememberMeStore !== null) {
            $token = $this->get('_auth.session_token');
            if ($token !== null) {
                $this->rememberMeStore->revoke($token);
            }
        } elseif (isset($_COOKIE['remember_me'])) {
            $this->delete('_auth.remember_token');
        }

        if (isset($_COOKIE['remember_me'])) {
            $this->deleteRememberMeCookie();
        }

        $this->sessionRecordValidated = null;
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

    public function regenerate(bool $deleteOldSession = true): bool
    {
        $this->start();
        $result = session_regenerate_id($deleteOldSession);

        if ($result) {
            $_SESSION['_last_regenerate'] = time();
        }

        return $result;
    }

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

    public function hasFlash(string $key): bool
    {
        $this->start();
        return $this->has('_flash.' . $key);
    }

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

    public function addFlash(string $type, string $message): void
    {
        $this->start();
        $messages = $this->get('_flash_messages.' . $type, []);
        $messages[] = $message;
        $this->set('_flash_messages.' . $type, $messages);
    }

    public function getFlashMessages(string $type): array
    {
        $this->start();
        $messages = $this->get('_flash_messages.' . $type, []);
        $this->delete('_flash_messages.' . $type);
        return $messages;
    }

    /**
     * Le système flash fonctionne en mode "pull" (chaque lecture supprime
     * la donnée) : rien à "faire vieillir". Conservée pour compatibilité
     * d'interface ; purge toute donnée flash orpheline.
     */
    public function ageFlashData(): void
    {
        $this->start();
        $this->delete(self::FLASH_KEY);
        $this->delete('_flash_messages');
    }

    public function getId(): string
    {
        $this->start();
        return session_id();
    }

    /**
     * Accepte uniquement un identifiant conforme au format standard des IDs
     * de session PHP (anti-fixation).
     */
    public function setId(string $id): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Cannot set session ID when session is active');
        }

        if (!preg_match('/^[a-zA-Z0-9,\-]{22,250}$/', $id)) {
            throw new InvalidArgumentException('Invalid session ID format');
        }

        session_id($id);
    }

    public function getName(): string
    {
        return session_name();
    }

    private function updateActivity(): void
    {
        $_SESSION['_last_activity'] = time();
    }

    public function hasExpired(int $timeout = 1800): bool
    {
        $this->start();

        $lastActivity = $this->get('_last_activity', 0);

        if ($lastActivity === 0) {
            return false;
        }

        return (time() - $lastActivity) > $timeout;
    }

    public function getAge(): int
    {
        $this->start();
        $createdAt = $this->get('_created_at', time());
        return time() - $createdAt;
    }

    private function tempStore(): SessionTempStore
    {
        $this->start();
        return SessionTempStore::fromRaw($_SESSION[self::TEMP_KEY] ?? []);
    }

    private function syncTempStore(SessionTempStore $store): void
    {
        $_SESSION[self::TEMP_KEY] = $store->raw();
        $this->updateActivity();
    }

    public function setTemp(string $key, mixed $value, int $ttl = 300): void
    {
        $store = $this->tempStore();
        $store->set($key, $value, $ttl);
        $this->syncTempStore($store);
    }

    public function getTemp(string $key, mixed $default = null)
    {
        $store = $this->tempStore();
        $value = $store->get($key, $default);
        $this->syncTempStore($store);

        return $value;
    }

    public function hasTemp(string $key): bool
    {
        $store = $this->tempStore();
        $exists = $store->has($key);
        $this->syncTempStore($store);

        return $exists;
    }

    public function cleanTempData(): void
    {
        $store = $this->tempStore();
        $store->purgeExpired();
        $this->syncTempStore($store);
    }

    public function clearTempData(): void
    {
        $store = $this->tempStore();
        $store->clear();
        $this->syncTempStore($store);
    }

    public function pullTemp(string $key, mixed $default = null): mixed
    {
        $store = $this->tempStore();
        $value = $store->pull($key, $default);
        $this->syncTempStore($store);

        return $value;
    }

    public function touchTemp(string $key, ?int $ttl = null): bool
    {
        $store = $this->tempStore();
        $touched = $store->touch($key, $ttl);
        $this->syncTempStore($store);

        return $touched;
    }

    public function tempRemaining(string $key): ?int
    {
        return $this->tempStore()->remaining($key);
    }

    public function tempData(): Data
    {
        return $this->tempStore()->values();
    }

    public function getTempAsInt(string $key, int $default = 0): int
    {
        return $this->tempData()->asInt($key, $default);
    }

    public function getTempAsFloat(string $key, float $default = 0.0): float
    {
        return $this->tempData()->asFloat($key, $default);
    }

    public function getTempAsBool(string $key, bool $default = false): bool
    {
        return $this->tempData()->asBool($key, $default);
    }

    public function getTempAsString(string $key, string $default = ''): string
    {
        return $this->tempData()->asString($key, $default);
    }

    public function getTempAsArray(string $key, array $default = []): array
    {
        return $this->tempData()->asArray($key, $default);
    }

    public function info(): array
    {
        $this->start();

        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'age' => $this->getAge(),
            'created_at' => $this->get('_created_at'),
            'last_activity' => $this->get('_last_activity'),
            'last_regenerate' => $this->get('_last_regenerate'),
            'cookie_params' => session_get_cookie_params()
        ];
    }

    public function save(): void
    {
        if ($this->isStarted()) {
            session_write_close();
            $this->started = false;
        }
    }

    /**
     * Vérifie et restaure une session depuis le cookie "Remember Me".
     *
     * Avec un RememberMeStoreInterface (recommandé), le jeton est validé PUIS
     * immédiatement tourné (rotate). Un jeton déjà tourné présenté à nouveau
     * est un signal fort de vol : revokeIfReplayed() retrouve le propriétaire
     * EN BASE (jamais via l'ID du cookie, contrôlé par le client) et révoque
     * toutes ses sessions.
     *
     * Durcissement : l'ID utilisateur du cookie doit correspondre à celui
     * retrouvé en base pour le jeton, sinon le cookie est rejeté.
     *
     * Sans store, repli legacy (jeton unique sur l'utilisateur), déconseillé.
     */
    public function checkRememberMe(callable $getUserCallback): bool
    {
        $this->start();

        if ($this->isAuthenticated()) {
            return true;
        }

        if (!isset($_COOKIE['remember_me']) || !is_string($_COOKIE['remember_me'])) {
            return false;
        }

        $parts = explode(':', $_COOKIE['remember_me'], 2);
        if (count($parts) !== 2) {
            $this->deleteRememberMeCookie();
            return false;
        }

        [$userId, $token] = $parts;

        if ($this->rememberMeStore !== null) {
            $validatedUserId = $this->rememberMeStore->validate($token);

            if ($validatedUserId === null) {
                // Le propriétaire est retrouvé en base, et seulement si le jeton
                // a réellement été tourné auparavant (rejeu = vol probable).
                $this->rememberMeStore->revokeIfReplayed($token);
                $this->deleteRememberMeCookie();
                return false;
            }

            if ((string) $validatedUserId !== (string) $userId) {
                $this->deleteRememberMeCookie();
                return false;
            }

            $user = $getUserCallback($validatedUserId);
            if (!$user) {
                $this->deleteRememberMeCookie();
                return false;
            }

            $newToken = $this->rememberMeStore->rotate($token);
            if ($newToken !== null) {
                $this->writeRememberMeCookie($validatedUserId . ':' . $newToken);
            } else {
                $this->deleteRememberMeCookie();
            }

            $this->login(
                $validatedUserId,
                $user,
                $newToken !== null,
                $_SERVER['REMOTE_ADDR'] ?? '',
                $_SERVER['HTTP_USER_AGENT'] ?? '',
                $newToken
            );

            return true;
        }

        // --- Repli legacy (déconseillé) ---
        $hashedToken = hash('sha256', $token);
        $user = $getUserCallback($userId);

        if (!$user) {
            $this->deleteRememberMeCookie();
            return false;
        }

        $storedToken = $user['remember_token'] ?? null;
        if (!$storedToken || !hash_equals($storedToken, $hashedToken)) {
            $this->deleteRememberMeCookie();
            return false;
        }

        $this->login(
            userId: $userId,
            userData: $user,
            remember: true
        );
        return true;
    }

    /**
     * Connecte un utilisateur.
     *
     * - IP et User-Agent retombent sur ceux de la requête courante quand ils
     *   ne sont pas fournis (avant : le repli ne se déclenchait jamais car les
     *   paramètres valent "" et non null, l'IP stockée était donc vide) ;
     *   ce repli est résolu AVANT l'émission du jeton en base ;
     * - l'âge de la session est réinitialisé (absolute_lifetime repart de zéro) ;
     * - le jeton CSRF est régénéré (il ne doit pas survivre au changement
     *   de niveau d'authentification) ;
     * - un hash du User-Agent est mémorisé pour détecter un vol de session
     *   rejouée depuis un autre navigateur (bind_user_agent).
     */
    public function login(
        int|string $userId,
        array $userData = [],
        bool $remember = false,
        string $client_ip = "",
        string $client_agent = "",
        ?string $sessionToken = null
    ): void {
        $this->start();

        if ($client_ip === '' || $client_agent === '') {
            $request = Request::fromGlobals();

            if ($client_ip === '') {
                $client_ip = (string) ($request->getClientIp() ?? '');
            }
            if ($client_agent === '') {
                $client_agent = (string) ($request->header('User-Agent') ?? '');
            }
        }

        $this->regenerate(true);
        $this->sessionRecordValidated = null;

        // Si un store est branché, CHAQUE connexion émet un enregistrement en
        // base : la session devient listable et révocable à distance.
        // $sessionToken permet de réutiliser un jeton déjà émis (rotate() dans
        // checkRememberMe()) au lieu d'en créer un second.
        if ($sessionToken === null && $this->rememberMeStore !== null) {
            $sessionToken = $this->rememberMeStore->issue(
                $userId,
                $client_ip ?: null,
                $client_agent ?: null,
                $remember
            );
        }

        // Écriture en un seul appel : remplace intégralement l'ancien sous-arbre
        // "_auth" (aucun reliquat d'une session précédente).
        $this->set('_auth', [
            'authenticated' => true,
            'user_id' => $userId,
            'user_type' => $userData['type'] ?? null,
            'login_time' => time(),
            'ip_address' => $client_ip,
            'user_agent' => $client_agent,
            'ua_hash' => hash('sha256', $client_agent),
            'user_data' => $userData,
            'session_token' => $sessionToken,
        ]);

        $this->set('_created_at', time());
        $this->regenerateCsrfToken();

        if ($remember && $sessionToken !== null) {
            $this->writeRememberMeCookie($userId . ':' . $sessionToken);
        }
    }

    /**
     * Déconnecte l'utilisateur : révoque le jeton côté store persistant (pas
     * seulement le cookie local), supprime l'état d'authentification, change
     * l'ID de session et le jeton CSRF.
     */
    public function logout(): void
    {
        $this->start();

        if ($this->rememberMeStore !== null) {
            $token = $this->get('_auth.session_token');
            if ($token !== null) {
                $this->rememberMeStore->revoke($token);
            }
        }

        $this->deleteRememberMeCookie();
        $this->delete('_auth');
        $this->sessionRecordValidated = null;
        $this->regenerate(true);
        $this->regenerateCsrfToken();
    }

    /**
     * @return list<array{id: string, ip_address: string|null, last_ip_address: string|null, user_agent: string|null, device_name: string|null, device_type: string|null, browser: string|null, platform: string|null, is_remembered: bool, created_at: string, last_activity_at: string, expires_at: string, current: bool}>
     */
    public function listActiveDevices(): array
    {
        $this->start();
        $userId = $this->getUserId();

        if ($userId === null || $this->rememberMeStore === null) {
            return [];
        }

        return $this->rememberMeStore->listForUser($userId, $this->get('_auth.session_token'));
    }

    /**
     * Déconnecte tous les appareils SAUF la session courante.
     */
    public function revokeOtherDevices(): void
    {
        $this->start();
        $userId = $this->getUserId();

        if ($userId === null || $this->rememberMeStore === null) {
            return;
        }

        $this->rememberMeStore->revokeAllForUser($userId, $this->get('_auth.session_token'));
    }

    /**
     * Déconnecte TOUS les appareils, y compris la session courante.
     */
    public function revokeAllDevices(): void
    {
        $this->start();
        $userId = $this->getUserId();

        if ($userId !== null && $this->rememberMeStore !== null) {
            $this->rememberMeStore->revokeAllForUser($userId);
        }

        $this->logout();
    }

    public function getUserType(): int|string|null
    {
        $this->start();
        return $this->get('_auth.user_type');
    }

    /**
     * Authentifié = drapeau en session ET empreinte User-Agent cohérente ET
     * enregistrement DB toujours valide (voir validateSessionRecord()).
     */
    public function isAuthenticated(): bool
    {
        return $this->getUserId() !== null;
    }

    public function getUserId(): int|string|null
    {
        $this->start();

        if ($this->get('_auth.authenticated', false) !== true) {
            return null;
        }

        if (!$this->matchesBoundUserAgent()) {
            return null;
        }

        if (!$this->validateSessionRecord()) {
            return null;
        }

        return $this->get('_auth.user_id');
    }

    /**
     * Si bind_user_agent est actif, le User-Agent de la requête doit avoir le
     * même hash que celui mémorisé au login. Une différence en cours de
     * session est quasi toujours un ID de session rejoué depuis un autre
     * client : on révoque côté base, on détruit l'authentification locale.
     *
     * (On ne lie volontairement PAS à l'IP : les IP mobiles/NAT changent
     * légitimement en cours de session.)
     */
    private function matchesBoundUserAgent(): bool
    {
        if (!$this->config['bind_user_agent'] || PHP_SAPI === 'cli') {
            return true;
        }

        $expected = $this->get('_auth.ua_hash');
        if (!is_string($expected) || $expected === '') {
            return true; // session antérieure à cette protection : on ne bloque pas
        }

        $current = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));

        if (hash_equals($expected, $current)) {
            return true;
        }

        $token = $this->get('_auth.session_token');
        if ($this->rememberMeStore !== null && is_string($token) && $token !== '') {
            $this->rememberMeStore->revoke($token, 'security');
        }

        $this->delete('_auth');
        $this->deleteRememberMeCookie();
        $this->sessionRecordValidated = false;

        return false;
    }

    /**
     * Vérifie, au plus une fois par requête, que le jeton de session
     * (_auth.session_token) correspond toujours à un enregistrement DB
     * valide. Sans store branché ou sans jeton en session, ne bloque pas.
     */
    private function validateSessionRecord(): bool
    {
        if ($this->rememberMeStore === null) {
            return true;
        }

        if ($this->sessionRecordValidated !== null) {
            return $this->sessionRecordValidated;
        }

        $token = $this->get('_auth.session_token');
        if ($token === null) {
            return $this->sessionRecordValidated = true;
        }

        $userId = $this->rememberMeStore->validate(
            $token,
            Request::fromGlobals()->getClientIp()
        );
        $valid = $userId !== null && (string) $userId === (string) $this->get('_auth.user_id');

        if (!$valid) {
            // La session a été révoquée/a expiré côté base alors que la session
            // PHP était encore "active" : on aligne immédiatement l'état local.
            $this->delete('_auth');
            $this->deleteRememberMeCookie();
        }

        return $this->sessionRecordValidated = $valid;
    }

    public function getAuthIp(): ?string
    {
        $this->start();
        return $this->get('_auth.ip_address');
    }

    public function getAuthUserAgent(): ?string
    {
        $this->start();
        return $this->get('_auth.user_agent');
    }

    public function getUserData(?string $key = null, $default = null): mixed
    {
        $this->start();

        if ($key === null) {
            return $this->get('_auth.user_data', []);
        }

        return $this->get('_auth.user_data.' . $key, $default);
    }

    /**
     * Fusionne $data dans "_auth.user_data" uniquement.
     *
     * Les clés réservées (authenticated, user_id, session_token...) sont
     * filtrées. L'ancienne boucle qui recopiait aussi chaque clé à la racine
     * de "_auth" est supprimée : elle permettait d'injecter des clés
     * arbitraires (et des sous-arbres via les points) dans l'état d'auth.
     */
    public function setUserData(array $data): void
    {
        $this->start();

        if (!$data) {
            return;
        }

        if (!$this->isAuthenticated()) {
            throw new RuntimeException('Cannot set user data for unauthenticated user');
        }

        $safeData = array_diff_key($data, array_flip(self::RESERVED_AUTH_KEYS));

        $currentUserData = $this->get('_auth.user_data', []);
        $this->set('_auth.user_data', array_merge($currentUserData, $safeData));
    }

    /**
     * Cookie "Remember Me" : mêmes attributs de sécurité que le cookie de
     * session (SameSite inclus, absent de l'ancienne version).
     */
    private function writeRememberMeCookie(string $value): void
    {
        setcookie('remember_me', $value, [
            'expires' => time() + $this->config['remember_me_duration'],
            'path' => $this->config['path'],
            'domain' => $this->config['domain'],
            'secure' => $this->config['secure'],
            'httponly' => true,
            'samesite' => $this->config['samesite'],
        ]);
    }

    private function deleteRememberMeCookie(): void
    {
        if (isset($_COOKIE['remember_me'])) {
            setcookie('remember_me', '', [
                'expires' => time() - 3600,
                'path' => $this->config['path'],
                'domain' => $this->config['domain'],
                'secure' => $this->config['secure'],
                'httponly' => true,
                'samesite' => $this->config['samesite'],
            ]);
            unset($_COOKIE['remember_me']);
        }

        $this->delete('_auth.remember_token');
    }

    /**
     * Incrémente un compteur de tentatives (limitation).
     *
     * ATTENTION : ce compteur vit dans la session, donc côté client. Un
     * attaquant qui supprime son cookie repart à zéro — ce n'est PAS une
     * protection anti-bruteforce fiable. Pour une vraie protection, limitez
     * par IP et/ou identifiant dans un store partagé (Redis/DB).
     */
    public function incrementAttempt(string $key, int $maxAttempts = 5, int $window = 900): array
    {
        $this->start();

        $attempts = $this->get('_attempts.' . $key, [
            'count' => 0,
            'first_attempt' => time(),
            'blocked_until' => 0
        ]);

        if ($attempts['blocked_until'] > time()) {
            return [
                'blocked' => true,
                'remaining_time' => $attempts['blocked_until'] - time(),
                'attempts' => $attempts['count']
            ];
        }

        if ((time() - $attempts['first_attempt']) > $window) {
            $attempts = [
                'count' => 1,
                'first_attempt' => time(),
                'blocked_until' => 0
            ];
        } else {
            $attempts['count']++;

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

    public function resetAttempts(string $key): void
    {
        $this->start();
        $this->delete('_attempts.' . $key);
    }

    // ---- CSRF ----

    public function csrfToken(): string
    {
        $this->start();

        if (!$this->has('_csrf_token')) {
            $this->set('_csrf_token', bin2hex(random_bytes(32)));
        }

        return $this->get('_csrf_token');
    }

    public function verifyCsrfToken(string $token): bool
    {
        $this->start();
        $stored = $this->get('_csrf_token', '');

        return $stored !== '' && hash_equals($stored, $token);
    }

    public function regenerateCsrfToken(): string
    {
        $this->start();
        $token = bin2hex(random_bytes(32));
        $this->set('_csrf_token', $token);

        return $token;
    }

    public function toStorage(): array
    {
        return $this->all();
    }
}