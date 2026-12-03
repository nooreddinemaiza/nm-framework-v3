<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\LoginLog;
use App\Models\Notification;
use App\Models\PasswordReset;
use App\Models\User;
use App\Services\Settings\MailSettingsService;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\Session\Session;
use Core\Mail\MailException;
use Core\Security\Auth\AuthManager;
use Core\Security\Auth\Concerns\ThrottlesAuthAttempts;
use Core\Security\Auth\TwoFactor\TotpVerificationService;
use Core\Security\Auth\UserProviderInterface;
use Core\Security\CsrfTokenManager;
use Core\Support\Data\Data;
use Core\Support\Date as SupportDate;
use Core\View\ViewFactory;
use Core\Logging\LoggerInterface;

/**
 * Réinitialisation du mot de passe pour un compte ACTIF (à ne pas confondre
 * avec AccountRecoveryService, qui réactive un compte inactif).
 *
 * Flux : identify() -> secret() -> resetPassword()
 *   1. identify()     : retrouve le compte par email, choisit la méthode de
 *                       vérification (code par e-mail ou TOTP) et déclenche
 *                       l'envoi / l'invite correspondante.
 *   2. secret()       : vérifie le code saisi (contre PasswordReset pour la
 *                       méthode "mail", contre le service TOTP sinon).
 *   3. resetPassword(): une fois le code validé, enregistre le nouveau mot
 *                       de passe et invalide tous les jetons en cours.
 */
final class Password extends \App\Controllers\Controller
{
    use ThrottlesAuthAttempts;

    protected const TOKEN_NAME = 'csrf_token';

    private const MAX_ATTEMPTS = 5;
    private const REST_TIME = 10;
    private const ATTEMPTS_WINDOW = 600; // 10 minutes

    // Clés de throttling dédiées par étape, pour ne pas partager un même
    // compteur entre identify/secret/resetPassword (bug de l'original, qui
    // utilisait la clé par défaut self::TOKEN_NAME pour l'étape "secret").
    private const KEY_IDENTIFY = 'password_reset.identify';
    private const KEY_SECRET = 'password_reset.secret';
    private const KEY_FINALIZE = 'password_reset.finalize';
    private const GENERIC_REQUEST_MESSAGE = 'La demande a été prise en compte.';
    private const GENERIC_VERIFICATION_ERROR = 'La vérification n’a pas abouti. Réessayez ou recommencez la demande.';

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly AuthManager $auth,
        private readonly UserProviderInterface $userProvider,
        private readonly Session $session,
    ) {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
    }

    public function view()
    {
        // Un seul point de génération du token CSRF (l'original en générait
        // un une première fois ici puis un second, jeté, dans array_merge).
        $this->register_csrf($this->session, 'token');
        $this->data = array_merge([
            'subtitle' => '',
            'title' => 'Réinitialisez votre mot de passe',
            'pageTitle' => 'Réinitialisation du mot de passe',
            'errors' => $this->data['errors'] ?? [],
            'oldEmail' => $this->data['oldEmail'] ?? '',
            'action' => '/password/identify',
            'btnText' => 'Chercher',
            'method' => 'none',
            'secret' => false,
            'canSetPassword' => false,
        ], $this->data);
        if ($this->session->has('_temp.canSetPassword')) {
            $this->data['canSetPassword'] = true;
        }
        $this->checkActiveStep();
        return $this->factory->render('password-resset', $this->data);
    }
    private function checkActiveStep()
    {
        if ($this->session->has('_temp.canSetPassword'))
            return;

        $hasResetIdentity = $this->session->has('_temp.passwordResetId')
            && $this->session->has('_temp.passwordResetEmail')
            && $this->session->has('_temp.passwordResetMethod');
        $secret = $hasResetIdentity || $this->session->has('_temp.passwordResetPending');

        if ($secret) {
            $method = (string) ($this->session->getTemp('passwordResetMethod') ?? 'email');

            if ($hasResetIdentity && $method === 'email') {
                $userId = $this->session->getTemp('passwordResetId');
                $hasActive = PasswordReset::getLastOne($userId);
                if (!$hasActive || !$hasActive->isActive()) {
                    $this->clearedSession();
                    return;
                }
            }

            $this->data['method'] = $method;
            $this->data['secret'] = true;
            if (empty($this->data['errors'])) {
                $this->data['errors'] = [
                    'credentials' => self::GENERIC_REQUEST_MESSAGE,
                    'alertVariant' => 'infos',
                ];
            }
            $this->data['action'] = '/password/secret';
            $this->data['btnText'] = 'Vérifier';
        } else {
            $this->session->clearTempData();
        }
    }
    private function clearedSession()
    {
        $this->session->clearTempData();
        $this->session->setTemp('passwordResetPending', true, self::ATTEMPTS_WINDOW);
        $this->data['errors'] = [
            'credentials' => self::GENERIC_REQUEST_MESSAGE,
            'alertVariant' => 'infos',
        ];
        $this->data['action'] = '/password/secret';
        $this->data['btnText'] = 'Vérifier';
        $this->data['method'] = 'email';
        $this->data['secret'] = true;
    }
    public function restart()
    {
        $this->session->clearTempData();
        return $this->redirect('identify');
    }
    public function identify(Request $request)
    {
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'email']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        $emailValidated = false;

        try {
            $rules = [
                self::TOKEN_NAME => 'required|no_sql|no_html',
                'email' => 'required|email|no_sql|no_html',
            ];

            if (!$this->csrfManager->validateToken($post[self::TOKEN_NAME])) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, réessayer!',
                ]);
            }

            if ($errors = $post->validate($rules)) {
                throw new InputErrorException(errors: $errors);
            }
            $emailValidated = true;
            $this->clearResetState();
            $this->session->setTemp('passwordResetPending', true, self::ATTEMPTS_WINDOW);

            $this->throttleByKey($this->session, self::KEY_IDENTIFY, self::MAX_ATTEMPTS, self::ATTEMPTS_WINDOW);
            $this->guardIpThrottle($ip, SupportDate::secondsToMinutes(self::ATTEMPTS_WINDOW), self::MAX_ATTEMPTS);

            /** @var User|null $user */
            $user = $this->userProvider->retrieveByCredentials(['email' => $post['email']]);

            if (!$user || !($user instanceof User)) {
                LoginLog::record(
                    userId: null,
                    email: (string) $post['email'],
                    successful: false,
                    failureReason: 'unknown_email',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_REQUEST_MESSAGE,
                ]);
            }

            if (!$user->is_active()) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_REQUEST_MESSAGE,
                ]);
            }

            if (!$user->hasPermission('account.login')) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_REQUEST_MESSAGE,
                ]);
            }

            if (!$user->isTwoFactorEnabled() && !$user->isEmailVerified()) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => "Aucune méthode de réinitialisation du mot de passe n'est configurée pour ce compte.<br>Veuillez contacter votre administrateur.",
                ]);
            }

            $mailEnabled = (new MailSettingsService(app()->environment()))->isEnabled();
            $totp = new TotpVerificationService();
            $totpAvailable = $user->isTwoFactorEnabled()
                && $totp->hasConfirmedTotp($user->getKey());
            $method = $user->isTwoFactorEnabled() ? ($user->getTwoFactorMethod() ?: 'email') : 'email';

            if ($method === 'email' && !$mailEnabled) {
                if ($totpAvailable) {
                    $method = 'totp';
                } else {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "La messagerie est indisponible et aucun authentificateur de secours n'est configuré. Contactez un administrateur pour une vérification d'identité manuelle.",
                    ]);
                }
            } elseif ($method === 'totp' && !$totpAvailable) {
                if ($mailEnabled) {
                    $method = 'email';
                } else {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "Aucun moyen de réinitialisation hors ligne n'est configuré. Contactez un administrateur pour une vérification d'identité manuelle.",
                    ]);
                }
            }

            // Requête légitime : on ne garde pas ce compteur contre le compte.
            $this->resetKeyThrottle($this->session, self::KEY_IDENTIFY);
            $this->beginResetSession($user, $method);

            if ($method === 'totp') {
                $this->data['action'] = '/password/secret';
                $this->data['method'] = 'totp';
                $this->data['secret'] = true;
                $this->data['btnText'] = 'Vérifier';
                throw new InputErrorException(errors: [
                    'credentials' => "Saisissez le code de votre application d'authentification ou un code de récupération.",
                    'alertVariant' => 'infos',
                ]);
            }

            try {
                $this->sendMailCode($user, $ip);
            } catch (MailException $exception) {
                app()->get(LoggerInterface::class)?->error(
                    'Échec de l’envoi du code de réinitialisation.',
                    ['user_id' => $user->getKey(), 'exception' => $exception->getMessage()]
                );
                PasswordReset::invalidateAllFor((int) $user->getKey());

                if (!$totpAvailable) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => "L'envoi du courrier a échoué et aucun authentificateur de secours n'est configuré. Contactez un administrateur pour une vérification d'identité manuelle.",
                    ]);
                }

                $this->beginResetSession($user, 'totp');
                $this->data['action'] = '/password/secret';
                $this->data['method'] = 'totp';
                $this->data['secret'] = true;
                $this->data['btnText'] = 'Vérifier';
                throw new InputErrorException(errors: [
                    'credentials' => "L'envoi du courrier a échoué. Utilisez votre application d'authentification ou un code de récupération.",
                    'alertVariant' => 'warning',
                ]);
            }
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            if ($emailValidated) {
                $this->prepareGenericRequestView();
            } else {
                $this->data['errors'] = $e->getErrors();
            }
            $this->data['oldEmail'] = (string) ($post['email'] ?? '');
            return $this->view();
        }
    }

    /**
     * GET direct sur l'étape "nouveau mot de passe" (ex: rafraîchissement
     * de la page après que secret() ait déjà validé le code).
     */
    public function viewReset()
    {
        if (
            !$this->session->has('_temp.passwordResetId')
            || !$this->session->getTemp('passwordResetVerified')
        ) {
            return $this->redirect('identify');
        }

        $this->data['action'] = '/password/reset';
        $this->data['secret'] = false;
        $this->data['btnText'] = "Vérifier";

        return $this->view();
    }

    public function secret(Request $request)
    {
        $hasResetIdentity = $this->session->has('_temp.passwordResetId')
            && $this->session->has('_temp.passwordResetEmail')
            && $this->session->has('_temp.passwordResetMethod');
        if (!$hasResetIdentity && !$this->session->has('_temp.passwordResetPending')) {
            $this->session->clearTempData();
            return $this->redirect('identify');
        }
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'secret']);
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $userAgent = $request->header('User-Agent');
        $method = (string) $this->session->getTemp('passwordResetMethod', 'email');
        try {
            $rules = [
                self::TOKEN_NAME => 'required|no_sql|no_html',
                'secret' => $method === 'totp'
                    ? 'required|min:6|max:32|no_sql|no_html'
                    : 'required|numeric|no_sql|no_html',
            ];

            if (!$this->csrfManager->validateToken($post[self::TOKEN_NAME])) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, réessayer!',
                ]);
            }
            Data::addLabel(['secret' => 'Code de réinitialisation']);
            if ($errors = $post->validate($rules)) {
                throw new InputErrorException(errors: $errors);
            }

            $this->throttleByKey($this->session, self::KEY_SECRET, self::MAX_ATTEMPTS, self::ATTEMPTS_WINDOW);
            $this->guardIpThrottle($ip, SupportDate::secondsToMinutes(self::ATTEMPTS_WINDOW), self::MAX_ATTEMPTS);

            $userId = $hasResetIdentity ? $this->session->getTemp('passwordResetId') : null;
            $user = is_numeric($userId) ? $this->userProvider->retrieveById((int) $userId) : null;

            if ($user === null || !($user instanceof User)) {
                $this->data['action'] = '/password/secret';
                $this->data['method'] = 'email';
                $this->data['secret'] = true;
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }

            if (!$user->is_active()) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }

            $code = (string) $post['secret'];
            $usedReset = null;
            $verified = match ($method) {
                'totp' => (new TotpVerificationService())->verify($user->getKey(), $code),
                'email' => (bool) ($usedReset = PasswordReset::verifyCode((int) $user->getKey(), $code)),
                default => false,
            };

            if (!$verified) {
                LoginLog::record(
                    userId: (int) $user->getKey(),
                    email: $user->getEmail(),
                    successful: false,
                    failureReason: 'invalid_reset_code',
                    ipAddress: $ip,
                    userAgent: $userAgent,
                );
                $this->data['action'] = '/password/secret';
                $this->data['method'] = $method;
                $this->data['secret'] = true;

                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
            if ($method == 'email') {
                $used = $usedReset?->markAsUsed();
                if (!$used) {
                    throw new InvalidCredentianlsException(errors: [
                        'credentials' => 'Une erreur est survenue lors du traitement de la demande, réessayez plus tard!',
                    ]);
                }
            }
            $this->resetKeyThrottle($this->session, self::KEY_SECRET);
            $this->canChangePassword($user);

            $this->session->setTemp('passwordResetVerified', true, self::ATTEMPTS_WINDOW);

            $this->data['action'] = '/password/reset';
            $this->data['secret'] = false;
            $this->data['canSetPassword'] = true;
            $this->session->setTemp('canSetPassword', true, self::ATTEMPTS_WINDOW);
            return $this->view();
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->view();
        }
    }

    public function resetPassword(Request $request)
    {
        if (!$this->session->has('_temp.passwordResetId') || !$this->session->getTemp('passwordResetVerified')) {
            $this->session->clearTempData();
            return $this->redirect('identify');
        }
        $post = Data::create($request->all())->only([self::TOKEN_NAME, 'password', 'password_confirmation']);
        try {
            $rules = [
                self::TOKEN_NAME => 'required',
                'password' => 'required|strong_password|min:8|max:120|no_sql|no_html',
                'password_confirmation' => 'required|confirm:password|no_sql|no_html',
            ];
            Data::addLabel([
                "password" => 'Le nouveau mot de passe',
            ]);
            if (!$this->csrfManager->validateToken($post[self::TOKEN_NAME])) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => 'Page expirée, réessayer!',
                ]);
            }
            $errors = $post->validate($rules);
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            $this->throttleByKey($this->session, self::KEY_FINALIZE, self::MAX_ATTEMPTS, self::ATTEMPTS_WINDOW);

            $userId = $this->session->getTemp('passwordResetId');
            $user = $this->userProvider->retrieveById($userId);

            if ($user === null || !($user instanceof User) || !$user->is_active()) {
                $this->session->clearTempData();
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => self::GENERIC_VERIFICATION_ERROR,
                ]);
            }
            $this->canChangePassword($user);
            // On vérifie le mot de passe ACTUEL contre le hash stocké, pas le nouveau.
            $verified = $user->verifyPassword($post['password']);
            if ($verified) {
                throw new InvalidCredentianlsException(errors: [
                    'credentials' => '<div><p class="font-medium">Mot de passe déjà utilisé</p><p class="mt-1 text-amber-700 dark:text-amber-300">Ce mot de passe a été utilisé récemment. Veuillez choisir un mot de passe différent pour continuer.</p></div>',
                ]);
            }
            $saved = $user->updatePassword($post['password']);
            if (!$saved) {
                throw new InputErrorException(
                    errors: [
                        'credentials' => "Une erreur est survenue lors de l'enregistrement des données! Réessayer plus tard."
                    ]
                );
            }

            PasswordReset::invalidateAllFor((int) $user->getKey());
            $this->resetKeyThrottle($this->session, self::KEY_FINALIZE);
            $user_id = $user->getKey();
            Activity::record(
                user_id: (int) $user_id,
                action: 'Réinitialisation du mot de passe',
                ip_address: $request->getClientIp(),
                user_agent: $request->header('User-Agent'),
            );
            Notification::send('system', [
                'title' => 'Mot de passe modifié',
                'message' => 'Votre mot de passe a été réinitialisé avec succès.',
            ], [Audience::user($user_id)]);
            
            $this->session->clearTempData();
            $this->session->addFlash('message', 'Votre mot de passe a été réinitialisé, vous pouvez vous connecter!');
            $this->session->addFlash('alertVariant', 'success');

            return $this->redirect('/connexion');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['action'] = '/password/reset';
            $this->data['secret'] = false;
            return $this->view();
        }
    }
    private function canChangePassword(User $user): void
    {
        if (!$user->canChangePassword()) {
            $waitFor = self::REST_TIME - SupportDate::minutesBetween(SupportDate::now(), $user->password_changed);
            $waitFor = SupportDate::humanizeDuration(SupportDate::minutesToSeconds($waitFor));
            throw new InvalidCredentianlsException(errors: [
                'credentials' => "Vous devez attendre <b>{$waitFor}</b> avant de changer à nouveau votre mot de passe."
            ]);
        }
    }
    private function beginResetSession(User $user, string $method): void
    {
        $this->session->setTemp('passwordResetId', $user['id'], self::ATTEMPTS_WINDOW);
        $this->session->setTemp('passwordResetEmail', $user['email'], self::ATTEMPTS_WINDOW);
        $this->session->setTemp('passwordResetMethod', $method, self::ATTEMPTS_WINDOW);
        $this->session->setTemp('passwordResetPending', true, self::ATTEMPTS_WINDOW);
    }

    private function clearResetState(): void
    {
        foreach ([
            'passwordResetId',
            'passwordResetEmail',
            'passwordResetMethod',
            'passwordResetVerified',
            'canSetPassword',
            'passwordResetPending',
        ] as $key) {
            $this->session->pullTemp($key);
        }
    }

    private function prepareGenericRequestView(): void
    {
        $this->data['action'] = '/password/secret';
        $this->data['method'] = (string) ($this->session->getTemp('passwordResetMethod') ?? 'email');
        $this->data['secret'] = true;
        $this->data['btnText'] = 'Vérifier';
        $this->data['errors'] = [
            'credentials' => self::GENERIC_REQUEST_MESSAGE,
            'alertVariant' => 'infos',
        ];
    }

    private function sendMailCode(User $user, string $ip): void
    {
        $existing = PasswordReset::getLastOne($user->getKey());
        if ($existing !== null && $existing->isActive()) {
            $this->data['action'] = '/password/secret';
            $this->data['method'] = 'email';
            $this->data['secret'] = true;
            $this->data['btnText'] = "Vérifier";

            throw new InputErrorException(errors: [
                'credentials' => self::GENERIC_REQUEST_MESSAGE,
                'alertVariant' => 'warning',
            ]);
        }

        $code = PasswordReset::issue($user->getKey(), $ip, SupportDate::secondsToMinutes(self::ATTEMPTS_WINDOW));
        if (!$code) {
            throw new InputErrorException(errors: [
                'credentials' => 'Une erreur est survenue lors du traitement de la demande, réessayez plus tard!',
                'alertVariant' => 'warning',
            ]);
        }

        $mail = new Mail($this->factory);
        $html = $mail->passwordReset($user->getEmail(), '', $code, $user->getName());
        $emailForm = $mail->make(
            from: env(Mail::userName()),
            to: $user->getEmail(),
            subject: 'Réinitialisation de votre mot de passe',
            html: $html,
            text: ''
        );
        $mail->send($emailForm);

        throw new InputErrorException(errors: [
            'credentials' => self::GENERIC_REQUEST_MESSAGE,
            'alertVariant' => 'infos',
        ]);
    }

    public function redirect(string $url, int $statusCode = 302, array $headers = [], string $prefix = '/password/'): Response
    {
        // Corrigé : un chemin absolu ("/connexion") ne doit pas être préfixé
        // par "/password/" (l'original produisait "/password//connexion").
        if (str_starts_with($url, '/')) {
            $prefix = '';
        }

        return parent::redirect($url, $statusCode, $headers, $prefix);
    }
}