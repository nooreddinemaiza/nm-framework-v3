<?php

declare(strict_types=1);

namespace App\Services\Installation;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;

/**
 * Accès Web à l'installation. Distingue :
 *  - le déclencheur d'affichage (?stat=install, jamais une autorisation) ;
 *  - l'autorisation (session liée à l'époque des identifiants console).
 * N'ouvre JAMAIS l'accès à l'application normale.
 */
final class InstallationAccessManager
{
    private const SESSION_KEY = 'install.auth';
    private const LOGIN_TRIGGER_KEY = 'install.login.trigger';
    private const LOGIN_TRIGGER_TIMEOUT = 300;
    private const IDLE_TIMEOUT = 1800;
    public const COMPLETION_KEY = 'install.completion.pending';

    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly SessionInterface $session,
        private readonly ConsoleCredentialsManager $credentials,
        private readonly InstallationThrottle $throttle,
    ) {}

    public function isInstalled(): bool
    {
        return $this->environment->getBool('APP_INSTALLED', false);
    }

    public function isInitialized(): bool
    {
        return $this->environment->has(InstallationInitializationManager::KEY_INITIALIZED) && $this->credentials->exists();
    }

    public function isInstallationInProgress(): bool
    {
        return $this->environment->has(InstallationInitializationManager::KEY_INITIALIZED)
            && !$this->isInstalled();
    }

    public function canAuthenticate(): bool
    {
        return $this->isInitialized() && !$this->isInstalled();
    }

    /** À appeler sur `/` : renvoie l'URL propre du formulaire si `?stat=install` et conditions réunies. */
    public function loginRedirectFor(Request $request): ?string
    {
        if ($request->query('stat') !== 'install' || !$this->startLogin()) {
            return null;
        }

        return '/install/login';
    }

    public function startLogin(): bool
    {
        if (!$this->canAuthenticate()) {
            return false;
        }

        $this->session->setTemp(self::LOGIN_TRIGGER_KEY, true, self::LOGIN_TRIGGER_TIMEOUT);

        return true;
    }

    public function hasLoginTrigger(): bool
    {
        if (!$this->canAuthenticate() || !$this->session->hasTemp(self::LOGIN_TRIGGER_KEY)) {
            return false;
        }

        $this->session->touchTemp(self::LOGIN_TRIGGER_KEY, self::LOGIN_TRIGGER_TIMEOUT);

        return true;
    }

    public function isAuthorized(): bool
    {
        if (!$this->canAuthenticate() || !$this->session->hasTemp(self::SESSION_KEY)) {
            return false;
        }
        $epoch = $this->credentials->epoch();
        if ($epoch === '' || !hash_equals($epoch, (string) $this->session->getTemp(self::SESSION_KEY))) {
            return false; // identifiants renouvelés / passage CLI→Web : session révoquée
        }
        $this->session->setTemp(self::SESSION_KEY, $epoch, self::IDLE_TIMEOUT); // expiration glissante

        return true;
    }

    /** @throws InvalidCredentianlsException */
    public function authenticate(string $username, string $password, string $ip): void
    {
        if (!$this->canAuthenticate()) {
            throw new InvalidCredentianlsException(errors: ['error' => 'Identifiants invalides.']);
        }

        $keys = ['ip:' . $ip, 'id:' . strtolower($username)];
        $this->throttle->assertAllowed($keys);

        if (!$this->credentials->verify($username, $password)) {
            $this->throttle->recordFailure($keys);
            throw new InvalidCredentianlsException(errors: ['error' => 'Identifiants invalides.']); // message unique, pas d'énumération
        }

        if (!$this->session->regenerate()) {
            throw new \RuntimeException('Impossible de renouveler la session d’installation.');
        }
        $this->throttle->recordSuccess($keys);
        $this->session->pullTemp(self::LOGIN_TRIGGER_KEY);
        $this->session->setTemp(self::SESSION_KEY, $this->credentials->epoch(), self::IDLE_TIMEOUT);
    }

    public function revoke(): void
    {
        $this->session->pullTemp(self::SESSION_KEY);
    }
}
