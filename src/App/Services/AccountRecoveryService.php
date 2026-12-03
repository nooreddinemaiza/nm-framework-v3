<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\LoginLog;
use App\Models\Notification;
use App\Models\User;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Http\Response;
use Core\Security\Auth\AuthManager;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\CsrfTokenManager;
use Core\Security\Hasher;
use Core\Support\Data\Data;
use Core\View\ViewFactory;

class AccountRecoveryService
{
    private const TOKEN_NAME = 'csrf_token';
    private const MAX_ATTEMPTS = 3;
    private const ATTEMPTS_WINDOW = 900;  // 15 minutes
    private const GENERIC_REQUEST_MESSAGE = 'La demande a été prise en compte.';
    private const GENERIC_VERIFICATION_ERROR = 'La vérification n’a pas abouti. Réessayez ou recommencez la demande.';
    private CsrfTokenManager $csrfManager;
    private array $data = [];
    private int $restoration_session = 0;
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly AuthManager $auth,
        private readonly UserProviderInterface $userProvider,
        private readonly SessionInterface $session,
    ) {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
        $this->restoration_session = (int) ceil(($this->session->get('_temp.RESTORATION_KEY.expires_at') - time()) / 60);
    }
    public function view()
    {
        $this->data = array_merge([
            'forgot' => false,
            'passe_remember' => true,
            'action' => '/restore/account/identify',
            'title' => 'Cherchez votre compte',
            'subtitle' => '',
            'session_ttl' => $this->restoration_session,
            'pageTitle' => 'Réactivation de compte',
            'btnText' => 'Chercher',
        ], $this->data);
        $this->register_csrf();
        return $this->factory->renderWithLayout('app', 'login', $this->data);
    }

    public function identify(Request $request)
    {
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'email', 'password']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        $credentialsValidated = false;
        try {
            $rules = [
                self::TOKEN_NAME => 'required|no_sql|no_html',
                'email' => 'required|email|no_sql|no_html',
                'password' => 'required|no_sql|no_html',
            ];

            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, recharger la page!',
                ]);
            }

            $errors = $post->validate($rules);

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            $credentialsValidated = true;
            $this->session->setTemp('authenticated.id', null, $this->restoration_session + 1);
            $this->session->setTemp('authenticated.email', null, $this->restoration_session + 1);
            $this->session->setTemp('recoveryPending', true, $this->restoration_session + 1);
            // --- Limiteur par IP, avant toute requête sur les identifiants ---
            $this->attempts(key: 'recovery_identification');
            $ipFailures = LoginLog::countRecentFailuresByIp($ip, 15);
            LoginLog::record(
                userId: null,
                email: (string) $post['email'],
                successful: false,
                failureReason: 'ip_rate_limited',
                ipAddress: $ip,
                userAgent: $userAgent,
            );
            if ($ipFailures >= 10) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Trop de tentatives depuis cette adresse. Réessayez plus tard.',
                ]);
            }
            $user = $this->userProvider->retrieveByCredentials([
                'email' => $post['email'],
            ]);

            $valid = $user !== null && ($user instanceof User) && $this->userProvider->validateCredentials($user, [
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
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
            if (!$user->hasPermission('account.restore')) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
            if ($user->is_active()) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }

            if (!$user->isTwoFactorEnabled()) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
            $this->session->setTemp('authenticated.id', $user['id'], $this->restoration_session + 1);
            $this->session->setTemp('authenticated.email', $user['email'], $this->restoration_session + 1);
            $this->data['action'] = '/restore/account/secret';
            $this->data['secret'] = true;
            $this->attempts(key: 'recovery_identification', reset: true);
            $this->prepareGenericRequestView();
            return $this->view();
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            if ($credentialsValidated) {
                $this->prepareGenericRequestView();
            } else {
                $this->data['errors'] = $e->getErrors();
            }
            $this->data['oldEmail'] = $post['email'];
            return $this->view();
        }
    }
    public function secret(Request $request)
    {
        $userId = $this->session->getTemp('authenticated.id');
        $hasAuthenticatedUser = is_numeric($userId);
        $pending = $this->session->has('_temp.recoveryPending');
        if (!$hasAuthenticatedUser && !$pending) {
            $this->session->cleanTempData();
            return $this->redirect('/connexion');
        }
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'secret']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        try {
            $rules = [
                self::TOKEN_NAME => 'required|no_sql|no_html',
                'secret' => 'required|no_sql|no_html',
            ];

            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, recharger la page!',
                ]);
            }

            $errors = $post->validate($rules);

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            // --- Limiteur par IP, avant toute requête sur les identifiants ---
            $this->attempts();
            $ipFailures = LoginLog::countRecentFailuresByIp($ip, 15);
            LoginLog::record(
                userId: null,
                email: (string) $this->session->getTemp('authenticated.email', ''),
                successful: false,
                failureReason: 'ip_rate_limited',
                ipAddress: $ip,
                userAgent: $userAgent,
            );

            if ($ipFailures >= 10) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Trop de tentatives depuis cette adresse. Réessayez plus tard.',
                ]);
            }

            $user = $hasAuthenticatedUser
                ? $this->userProvider->retrieveById((int) $userId)
                : null;

            if ($user !== null && $user instanceof User) {
                if ($user->is_active()) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => self::GENERIC_VERIFICATION_ERROR,
                    ]);
                }

                if (!$user->hasPermission('account.restore')) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => self::GENERIC_VERIFICATION_ERROR,
                    ]);
                }
                if (!$user->isTwoFactorEnabled()) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => self::GENERIC_VERIFICATION_ERROR,
                    ]);
                }

                $code = $post['secret'];
                /**
                 * @var Hasher $hasher
                 */
                $hasher = new Hasher();
                $recoveryToken = $user->recoveryToken();
                $verified = $user->recoveryTtl() > 0
                    && $recoveryToken !== null
                    && $hasher->verify($code, $recoveryToken);
                if (!$verified) {
                    $this->data['action'] = '/restore/account/secret';
                    $this->data['secret'] = true;
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => self::GENERIC_VERIFICATION_ERROR,
                    ]);
                }
                $activated = $user->activate();
                if (!$activated) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard."
                    ]);
                }
                $user_id = $user->getkey();
                Activity::record(
                    user_id: $user_id,
                    action: 'Réactivation de compte',
                    ip_address: $request->getClientIp(),
                    user_agent: $request->header("User-Agent")
                );

                Notification::send('success', [
                    'title' => 'Vérification de l\'adresse E-mail',
                    'message' => 'Votre adresse e-mail a été vérifiée avec succès',
                ], $user_id);
                $this->attempts(reset: true);
                $this->session->pullTemp('authenticated.id');
                $this->session->pullTemp('authenticated.email');
                $this->session->pullTemp('recoveryPending');

                $this->session->addFlash('message', 'Votre compte a été réactivé avec succès, vous pouvez se connecter!');
                $this->session->addFlash('alertVariant', 'success');

                return $this->redirect('/connexion');
            } else {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['action'] = '/restore/account/secret';
            $this->data['secret'] = true;
            return $this->view();
        }
    }

    private function prepareGenericRequestView(): void
    {
        $this->data['action'] = '/restore/account/secret';
        $this->data['secret'] = true;
        $this->data['btnText'] = 'Vérifier';
        $this->data['errors'] = [
            'credentials' => self::GENERIC_REQUEST_MESSAGE,
            'alertVariant' => 'infos',
        ];
    }
    private function attempts(
        string $key = self::TOKEN_NAME,
        int $max_attempts = self::MAX_ATTEMPTS,
        int $attempts_window = self::ATTEMPTS_WINDOW,
        string $error = "verify",
        bool $reset = false
    ) {
        if (!$reset) {
            $attempts = $this->session->incrementAttempt($key, $max_attempts, $attempts_window);
            if ($attempts['blocked']) {
                $minutes = (int) ceil($attempts['remaining_time'] / 60);
                $errorMessage = match ($error) {
                    'verify' => "Trop de tentatives invalides, réessayer après {$minutes} minutes",
                    'demand' => "Trop de demandes, réessayer après {$minutes} minutes",
                };
                $this->data = [
                    "error" => $errorMessage,
                    "success" => false,
                ];
                throw new InvalidCredentianlsException(errors: [
                    "error" => $errorMessage
                ]);
            }
        } else {
            $this->session->resetAttempts($key);

        }
    }
    private function register_csrf()
    {
        $this->data['csrf_token'] = $this->csrfManager->generateToken();
    }
    private function redirect(string $url, int $statusCode = 302, array $headers = [])
    {
        return Response::redirect($url);
    }
}