<?php

namespace App\Services;

use App\Models\LoginLog;
use App\Models\User;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use App\Services\Mail;
use App\Services\Settings\MailSettingsService;
use Core\Middleware\AuthMiddleware;
use Core\Security\Auth\AuthManager;
use Core\Security\Auth\TwoFactor\TotpVerificationService;
use Core\Security\Auth\TwoFactor\TwoFactorAuthenticator;
use Core\Security\Auth\TwoFactor\TwoFactorUnavailableException;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\CsrfTokenManager;
use Core\Support\Data\Data;
use Core\View\ViewFactory;
use Core\View\Component\Alert;

class Authentication
{
    private const TOKEN_NAME = 'csrf_token';
    private const string RESTORATION_KEY = "RESTORATION_KEY";
    private const MAX_ATTEMPTS = 5;
    private CsrfTokenManager $csrfManager;
    private array $data = [];

    private TwoFactorAuthenticator $twoFactor;
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly AuthManager $auth,
        private readonly UserProviderInterface $userProvider,
        private readonly SessionInterface $session,
    ) {
        $mailEnabled = $this->mailAvailable();
        $this->twoFactor = new TwoFactorAuthenticator(
            $session,
            new TotpVerificationService(),
            $mailEnabled ? new Mail($factory) : null,
            env(Mail::userName())
        );
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
    }
    public function loginView()
    {
        if ($this->auth->check()) {
            return $this->redirect('/dashboard');
        }
        $this->data = [
            'forgot' => $this->mailAvailable(),
            'action' => '/connexion',
            'errors' => [
                'credentials' => $this->session->getFlashMessages('message')[0] ?? '',
                'alertVariant' => $this->session->getFlashMessages('alertVariant')[0] ?? '',
            ],
        ];
        return $this->view();
    }

    private function mailAvailable(): bool
    {
        return (new MailSettingsService(app()->environment()))->isEnabled();
    }


    public function loginPost(Request $request)
    {
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'email', 'password', 'remember']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        try {
            $rules = [
                self::TOKEN_NAME => 'required|no_sql|no_html',
                'email' => 'required|email|no_sql|no_html',
                'password' => 'required|no_sql|no_html',
            ];

            $errors = $post->validate($rules);
            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, recharger la page!',
                ]);
            }

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            // --- Limiteur par IP, avant toute requête sur les identifiants ---
            $ipFailures = LoginLog::countRecentFailuresByIp($ip, 15);
            if ($ipFailures >= self::MAX_ATTEMPTS) {
                LoginLog::record(
                    userId: null,
                    email: (string) $post['email'],
                    successful: false,
                    failureReason: 'ip_rate_limited',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );

                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Trop de tentatives depuis cette adresse. Réessayez plus tard.',
                ]);
            }
            $user = $this->userProvider->retrieveByCredentials([
                'email' => $post['email'],
            ]);

            // --- Verrouillage de compte ---
            if ($user instanceof User) {
                if ($user->isLocked()) {
                    $minutes = (int) ceil($user->lockedRemainingSeconds() / 60);
                    LoginLog::record(
                        userId: $user->getKey(),
                        email: (string) $post['email'],
                        successful: false,
                        failureReason: 'account_locked',
                        ipAddress: $ip,
                        userAgent: $userAgent,
                    );

                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "Compte temporairement bloqué. Réessayez dans {$minutes} min.",
                    ]);
                }
                if (!$user->hasPermission('account.login')) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "<h3 class='h'>Ce compte a été bloqué par l’administrateur.</h3>Veuillez contacter l’administrateur pour plus d’informations.",
                    ]);
                }
                if (!$user->is_active()) {
                    LoginLog::record(
                        userId: $user->getKey(),
                        email: (string) $post['email'],
                        successful: false,
                        failureReason: 'account_non_active',
                        ipAddress: $ip,
                        userAgent: $userAgent,
                    );

                    if (!$user->hasPermission('account.restore')) {
                        throw new \Core\Exceptions\Http\GateException(errors: [
                            'credentials' => "<h3 class='h'>Compte bloqué par l’administrateur.</h3>La restauration de ce compte n’est pas autorisée. Veuillez contacter l’administrateur pour plus d’informations.",
                        ]);
                    }
                    $this->session->setTemp(self::RESTORATION_KEY, true, 600);
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "Compte bloqué. Voulez-vous <a class='btn-link' href='/restore/account/identify'>restaurer</a> votre compte?",
                    ]);
                }
            }
            $valid = $user !== null && $this->userProvider->validateCredentials($user, [
                'password' => $post['password'],
            ]);

            if (!$valid) {
                LoginLog::record(
                    userId: null,
                    email: (string) $post['email'],
                    successful: false,
                    failureReason: 'invalid_credentials',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );

                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Identifiants incorrects',
                ]);
            }
            // Succès : on réinitialise les compteurs du compte.
            if ($user instanceof User) {
                $user->resetFailedAttempts();
            }

            $remember = (bool) ($post['remember'] ?? false);

            if ($user instanceof User && $user->isTwoFactorEnabled()) {
                LoginLog::record(
                    userId: $user->getKey(),
                    email: (string) $post['email'],
                    successful: false,
                    failureReason: 'two_factor_pending',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );

                $this->twoFactor->challenge($user, $remember);
                $this->twoFactor->rememberContext($ip, $userAgent);
                $this->csrfManager->regenerateToken();
                return $this->redirect('/connexion/2fa');
            }

            // Pas de 2FA : on ouvre la session maintenant seulement.
            $this->csrfManager->regenerateToken();
            $this->auth->guard('session')->login($user, $remember);

            LoginLog::record(
                userId: $user->getAuthIdentifier(),
                email: (string) $post['email'],
                successful: true,
                failureReason: null,
                ipAddress: $ip,
                userAgent: $userAgent,
            );

            return $this->redirectAfterLogin();
        } catch (TwoFactorUnavailableException $e) {
            $this->session->addFlash('message', $e->getMessage());
            $this->session->addFlash('alertVariant', 'error');
            return $this->redirect('/connexion');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['oldEmail'] = $post['email'];
            $this->data['action'] = '/connexion';
            return $this->view();
        }
    }
    public function twoFactorView()
    {
        if ($this->auth->check()) {
            return $this->redirect('/dashboard');
        }

        if (!$this->twoFactor->pending()) {
            return $this->redirect('/connexion');
        }

        $this->data['action'] = '/connexion/2fa';
        return $this->viewTwoFactor();
    }

    public function beginTwoFactorChallenge(int|string $userId, Request $request): Response
    {
        $user = $this->userProvider->retrieveById($userId);
        if ($user === null) {
            $this->session->addFlash('message', 'Impossible de poursuivre la connexion. Veuillez réessayer.');
            $this->session->addFlash('alertVariant', 'error');

            return $this->redirect('/connexion');
        }

        try {
            $this->twoFactor->challenge($user);
            $this->twoFactor->rememberContext(
                $request->getClientIp() ?? '0.0.0.0',
                $request->header('User-Agent'),
            );
            $this->csrfManager->regenerateToken();

            return $this->redirect('/connexion/2fa');
        } catch (TwoFactorUnavailableException $e) {
            $this->session->addFlash('message', $e->getMessage());
            $this->session->addFlash('alertVariant', 'error');

            return $this->redirect('/connexion');
        }
    }

    public function twoFactorPost(Request $request)
    {
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'code']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        try {
            if (!$this->twoFactor->pending()) {
                return $this->redirect('/connexion');
            }

            $errors = $post->validate([self::TOKEN_NAME => 'required|no_sql|no_html', 'code' => 'required']);
            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, recharger la page!',
                ]);
            }

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }

            $pendingUserId = $this->twoFactor->pendingUserId();
            $pendingUser = $this->userProvider->retrieveById($pendingUserId);
            if ($pendingUser instanceof User) {
                $pendingUser->incrementFailedAttempts();
            }
            $userId = $this->twoFactor->attempt((string) $post['code']);
            if ($userId === null) {
                LoginLog::record(
                    userId: $pendingUserId,
                    email: '',
                    successful: false,
                    failureReason: 'two_factor_invalid_code',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );

                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Code invalide ou expiré.',
                ]);
            }

            $authUser = $this->userProvider->retrieveById($userId);

            if ($authUser === null) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Utilisateur introuvable.',
                ]);
            }

            $this->twoFactor->clear();
            $this->csrfManager->regenerateToken();
            $this->auth->guard('session')->login($authUser);
            $this->auth->guard('session')->login($authUser, $this->twoFactor->shouldRemember());
            LoginLog::record(
                userId: $authUser->getAuthIdentifier(),
                email: $authUser->getEmail(),
                successful: true,
                failureReason: null,
                ipAddress: $ip,
                userAgent: $userAgent,
            );

            return $this->redirectAfterLogin();
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            if (!$this->twoFactor->pending()) {
                $this->session->addFlash('trop_totp', 'Trop de tentatives invalides. Veuillez reconnecter!');
                return $this->redirect('/connexion');
            }
            $this->data['errors'] = $e->getErrors();
            $this->data['action'] = '/connexion/2fa';
            return $this->viewTwoFactor();
        }
    }
    public function twoFactorResend()
    {
        if (!$this->twoFactor->pending() || $this->twoFactor->method() !== 'email') {
            return $this->redirect('/connexion/2fa');
        }

        $user = $this->userProvider->retrieveById($this->twoFactor->pendingUserId());

        if ($user !== null) {
            $this->twoFactor->resend($user);
        }

        return $this->redirect('/connexion/2fa');
    }
    public function logout()
    {
        $userId = $this->auth->id();

        $this->auth->logout();
        $this->csrfManager->regenerateToken();

        // if ($userId !== null) {
        //     LoginLog::closeActiveSession($userId);
        // }

        return $this->redirect('/connexion');
    }
    private function redirect(string $url, int $statusCode = 302, array $headers = [])
    {
        return Response::redirect($url);
    }

    /**
     * Redirige vers l'URL que l'utilisateur essayait d'atteindre avant d'être
     * bloqué par AuthMiddleware (ex: /dashboard/account/profile), si elle a
     * été mémorisée en session. Sinon, retombe sur /dashboard par défaut.
     *
     * La clé est consommée (delete) qu'elle soit utilisée ou non, pour ne
     * jamais la réutiliser sur une connexion future sans rapport.
     */
    private function redirectAfterLogin()
    {
        $intended = $this->session->get(AuthMiddleware::INTENDED_URL_SESSION_KEY);
        $this->session->delete(AuthMiddleware::INTENDED_URL_SESSION_KEY);

        $safeIntended = $this->sanitizeIntendedUrl($intended);

        return $this->redirect($safeIntended ?? '/dashboard');
    }

    /**
     * N'accepte que des chemins relatifs internes ("/xxx"). Rejette tout ce qui
     * pourrait être interprété par le navigateur comme pointant vers un autre
     * host ("//evil.com", "/\evil.com", "https://evil.com", ...), pour éviter
     * qu'une valeur de session corrompue ou mal formée n'ouvre une redirection
     * ouverte (open redirect).
     */
    private function sanitizeIntendedUrl(mixed $url): ?string
    {
        if (!is_string($url) || $url === '') {
            return null;
        }

        if ($url[0] !== '/' || (isset($url[1]) && ($url[1] === '/' || $url[1] === '\\'))) {
            return null;
        }

        return $url;
    }
    private function view()
    {
        $this->register_csrf();
        $messages = $this->session->getFlashMessages('trop_totp');
        if ($messages) {
            $this->data['trop_totp'] = $messages[0];
        }

        return $this->factory->renderWithLayout('app', 'login', $this->data);
    }
    private function register_csrf()
    {
        $this->data['csrf_token'] = $this->csrfManager->generateToken();
    }
    private function viewTwoFactor()
    {
        $this->register_csrf();
        $this->data['method'] = $this->twoFactor->method(); // 'totp' | 'email'
        if ($this->twoFactor->usedMailFallback()) {
            $this->data['errors']['credentials'] = "Le courrier est indisponible; la vérification bascule sur votre application TOTP ou un code de récupération.";
            $this->data['errors']['alertVariant'] = 'warning';
        }
        $this->factory->components()->registerMany([
            'alert' => Alert::class
        ]);

        return $this->factory->renderWithLayout('app', 'two-factor', $this->data);
    }
}