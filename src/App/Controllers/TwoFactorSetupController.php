<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Notification;
use App\Models\User;
use App\Services\Settings\MailSettingsService;
use Core\Debug\Debug;
use Core\Http\Request;
use Core\Security\Auth\TwoFactor\TotpVerificationService;
use Core\Support\Data\Data;
use Core\QrCode\QrCode;
use Core\View\ViewFactory;
use Core\View\Component\Alert;
use Core\Http\SessionInterface;
use App\Models\UserTwoFactorAuth;
use Core\Security\Auth\AuthManager;
use Core\Security\CsrfTokenManager;
use Core\Security\Auth\TwoFactor\Totp;
use Core\Exceptions\InputErrorException;
use Core\QrCode\ErrorCorrection\EccLevel;
use Core\Exceptions\InvalidCredentianlsException;

/**
 * Active/désactive la 2FA TOTP pour un utilisateur déjà authentifié
 * (paramètres du account — nécessite d'être connecté).
 */
final class TwoFactorSetupController extends Controller
{
    protected CsrfTokenManager $csrfManager;
    protected array $data = [];

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly AuthManager $auth,
        private readonly SessionInterface $session,
        private readonly TotpVerificationService $totpVerification,
    ) {
    }

    /**
     * Affiche le secret + l'URI otpauth à encoder en QR côté front, puis
     * demande confirmation par un premier code avant d'activer réellement.
     */
    public function setup()
    {
        $user = $this->requireUser();
        $existing = UserTwoFactorAuth::findByUserId($user->getAuthIdentifier());

        if ($existing !== null && $existing->isConfirmed()) {
            $this->session->addFlash('message', 'La double authentification est déjà activée.');
            return $this->redirect('account/profile');
        }
        return $this->setupView();

    }
    public function setupView()
    {
        $user = $this->requireUser();
        // Un secret est généré (ou réutilisé s'il existait déjà mais non confirmé)
        // et stocké en session le temps de la confirmation, pour ne pas polluer
        // la table avec des secrets jamais confirmés à chaque rechargement de page.
        $secret = $this->session->getTemp('totp_setup_secret');

        if ($secret === null) {
            $secret = Totp::generateSecret();
            $this->session->setTemp('totp_setup_secret', $secret, 600);
        }
        $uri = Totp::provisioningUri($secret, $user->getEmail(), env('APP_NAME', 'NM Application'));
        $qr = QrCode::for($uri)->withEcc(EccLevel::M);

        $this->data['secret'] = $secret;
        $this->data['uri'] = $uri;
        $this->data['action'] = '/dashboard/account/securite/2fa/totp/confirm';
        $this->data['qrcode_data_uri'] = $qr->toDataUri();
        return $this->view('partials.dashboard.two-factor-setup');
    }

    public function confirm(Request $request)
    {
        $user = $this->requireUser();
        $post = Data::create($request->all())->only(['csrf_token', 'code']);

        try {
            $errors = $post->validate(['csrf_token' => 'required', 'code' => 'required|numeric']);
            $this->register_csrf($this->session);
            $verified = $this->csrfManager->validateToken($post['csrf_token']);
            if (!$verified) {
                throw new InvalidCredentianlsException(errors: ['credentials' => 'Page expirée, recharger la page!']);
            }
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }

            $secret = $this->session->getTemp('totp_setup_secret');

            if ($secret === null) {
                throw new InvalidCredentianlsException(errors: ['credentials' => 'Session de configuration expirée, recommencez.']);
            }

            if (!Totp::verify($secret, (string) $post['code'])) {
                throw new InvalidCredentianlsException(errors: ['code' => 'Code invalide.']);
            }

            $record = UserTwoFactorAuth::findByUserId($user->getAuthIdentifier())
                ?? new UserTwoFactorAuth(['user_id' => $user->getAuthIdentifier()]);

            $record->setAttribute('secret', $secret);
            $record->setAttribute('confirmed_at', date('Y-m-d H:i:s'));
            $record->save();

            $recoveryCodes = $record->generateRecoveryCodes();
            $title = 'Activation de la 2FA';
            $message = "L'activation de la 2FA est faite avec succès, la méthode que vous avez choisit est TOTP";
            if ($user->isTwoFactorEnabled() && $user->isTwoFactorMethod('email')) {
                $title = 'Changement de la méthode 2FA';
                $message = "Double authentification a été changée vers : TOTP";
            }
            $user->setAttribute('two_factor_enabled', 1);
            $user->setAttribute('two_factor_method', 'totp');
            $user->save();
            $user_id = $user->getKey();
            Activity::record(
                user_id: $user_id,
                action: $title,
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            Notification::send(
                'system',
                [
                    'title' => $title,
                    'message' => $message,
                ],
                [Audience::user($user_id)]
            );
            $this->session->delete('_temp.totp_setup_secret');

            // Affichés une seule fois : à l'utilisateur de les sauvegarder.
            $this->data['recoveryCodes'] = json_encode($recoveryCodes);
            $this->data['continueUrl'] = "/dashboard/account/profile?a1=1&a2=1";
            return $this->view('partials.dashboard.two-factor-recovery-codes');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->setupView();
        }
    }

    public function enable(Request $request)
    {
        $post = Data::create($request->all())
            ->only(['csrf_token', 'two_factor_method'])
            ->sanitize();
        try {
            $rules = [
                'csrf_token' => 'required',
                'two_factor_method' => 'required|in:email,totp',
            ];
            Data::addLabel([
                "two_factor_method" => 'La méthode d\'authentification à deux facteurs',
            ]);
            $this->register_csrf($this->session);

            if (!$this->csrfManager->validateToken($post['csrf_token'])) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'variant' => 'warning',
                            'message' => "Page expirée et rechargée automatiquement!"
                        ]
                    ]
                );
            }
            $errors = $post->validate($rules);
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            $user = $this->requireUser();
            if ($user->isTwoFactorEnabled()) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'variant' => 'infos',
                            'message' => "La double authentification est déjà activée."
                        ]
                    ]
                );
            }
            switch ($post['two_factor_method']) {
                case 'email':
                    if (!$this->mailAvailable()) {
                        throw new InputErrorException(errors: [
                            'two_factor_method' => ['La messagerie est désactivée ou non configurée, impossible d\'utiliser la double authentification par email.']
                        ]);
                    }
                    if (!$user->email_verified_at) {
                        throw new InputErrorException(errors: [
                            'two_factor_method' => ['Votre e-mail n\'est pas vérifié, vous devez le vérifier avant d\'utiliser la méthode email!']
                        ]);
                    }
                    $user->setAttribute('two_factor_method', 'email');
                    $user->setAttribute('two_factor_enabled', 1);
                    $save = $user->save();
                    $user_id = $user->getKey();
                    if ($save) {
                        Activity::record(
                            user_id: $user_id,
                            action: "Activation de la 2FA",
                            ip_address: $request->getClientIp(),
                            user_agent: $request->header("User-Agent")
                        );
                        Notification::send('system', [
                            'title' => "Activation de la 2FA",
                            'message' => "L'activation de la 2FA est faite avec succès, la méthode que vous avez choisit est {$post['two_factor_method']}",
                        ], [Audience::user($user_id)]);
                    }
                    $this->session->setUserData(['two_factor_enabled' => 1]);
                    throw new InputErrorException(
                        errors: [
                            'warnings' => [
                                'variant' => 'success',
                                'message' => "Double authentification activée."
                            ]
                        ]
                    );
                case 'totp':
                    return $this->redirect('account/securite/2fa/totp/setup');
            }
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'variant' => 'infos',
                        'message' => "Double authentification désactivée."
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->replaceUrl();
            return $this->profile();
        }
    }

    public function disable(Request $request)
    {
        $post = Data::create($request->all())
            ->only(['csrf_token', 'confirm2fa_desactivation'])
            ->sanitize();
        try {
            $rules = [
                'csrf_token' => 'required',
                'confirm2fa_desactivation' => 'required',
            ];
            Data::addLabel([
                "confirm2fa_desactivation" => 'La confirmation de désactivation',
            ]);

            $errors = $post->validate($rules);
            $this->register_csrf($this->session);
            if (!$this->csrfManager->validateToken($post['csrf_token'])) {
                $this->session->addFlash('message', 'Page expirée et rechargée automatiquement!');
                return $this->redirect('account/profile');
            }

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            $user = $this->requireUser();
            if (!$user->isTwoFactorEnabled()) {
                $this->session->addFlash('message', 'La double authentification est déjà désactivée.');
                return $this->redirect('account/profile');
            }

            if ($user->isTwoFactorMethod('totp')) {
                $record = UserTwoFactorAuth::findByUserId($user->getAuthIdentifier());
                $record?->delete();
            }

            $val = $user->toggleTwoFactor();
            $user_id = $user->getKey();
            Activity::record(
                user_id: $user_id,
                action: "Désactivation de la 2FA",
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            Notification::send('system', [
                'title' => "Désactivation de la 2FA",
                'message' => "La désactivation de la 2FA est faite avec succès",
            ], [Audience::user($user_id)]);
            $this->session->setUserData(['two_factor_enabled' => $val]);

            $this->session->addFlash('message', 'Double authentification désactivée.');
            return $this->redirect('account/profile');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->profile();
        }
    }
    public function change(Request $request)
    {
        $post = Data::create($request->all())
            ->only(['csrf_token', 'two_factor_method'])
            ->sanitize();
        try {

            $rules = [
                'csrf_token' => 'required',
                'two_factor_method' => 'required|in:email,totp',
            ];
            Data::addLabel([
                "two_factor_method" => 'La méthode d\'authentification à deux facteurs',
            ]);
            $errors = $post->validate($rules);
            $this->register_csrf($this->session);
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }
            if (!$this->csrfManager->validateToken($post['csrf_token'])) {
                $this->session->addFlash('message', 'Page expirée, recharger la page!');
                return $this->redirect('account/profile');
            }

            $user = $this->requireUser();
            if (!$user->isTwoFactorEnabled()) {
                $this->session->addFlash('message', 'Double authentification désactivée.');
                return $this->redirect('account/profile');
            }
            if ($user->isTwoFactorMethod($post['two_factor_method'])) {
                throw new InputErrorException(errors: [
                    'two_factor_method' => ['La méthode que vous avez choisi est votre méthode 2FA actuelle. Veuillez choisir une autre méthode pour changer!']
                ]);
            }
            switch ($post['two_factor_method']) {
                case 'email':
                    if (!$this->mailAvailable()) {
                        throw new InputErrorException(errors: [
                            'two_factor_method' => ['La messagerie est désactivée ou non configurée, impossible d\'utiliser la double authentification par email.']
                        ]);
                    }

                    if (!$user->email_verified_at) {
                        throw new InputErrorException(errors: [
                            'two_factor_method' => ['Votre e-mail n\'est pas vérifié, vous devez le vérifier avant d\'utiliser la méthode email!']
                        ]);
                    }
                    $user->setAttribute('two_factor_method', 'email');
                    $user->setAttribute('two_factor_enabled', 1);
                    $save = $user->save();
                    if (!$save) {
                        throw new InputErrorException(errors: [
                            'two_factor_method' => ['Une erreur est survenue lors de l\'enregistement des données']
                        ]);
                    }
                    $user_id = $user->getkey();
                    Activity::record(
                        user_id: $user_id,
                        action: "Changement de la méthode 2FA",
                        ip_address: $request->getClientIp(),
                        user_agent: $request->header("User-Agent")
                    );
                    Notification::send('system', [
                        'title' => "Changement de la méthode 2FA",
                        'message' => "Double authentification a été changée vers : EMAIL",
                    ], [Audience::user($user_id)]);
                    $record = UserTwoFactorAuth::findByUserId($user->getAuthIdentifier());
                    $record?->delete();
                    $this->session->addFlash('message', 'Double authentification a été changée vers : EMAIL');
                    return $this->redirect('account/profile');
                case 'totp':
                    return $this->setupView();
            }

            $this->session->addFlash('message', 'Double authentification désactivée.');
            return $this->redirect('account/profile');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->profile();
        }
    }

    /**
     * Vérifie un code TOTP (ou un code de récupération) pour un utilisateur
     * qui a déjà une 2FA confirmée. Réutilisable pour toute action sensible
     * hors login — ne modifie pas l'état d'activation, contrairement à confirm().
     */
    public function verify(Request $request)
    {
        $post = Data::create($request->all())->only(['csrf_token', 'code']);

        try {
            $this->register_csrf($this->session);

            if (!$this->csrfManager->validateToken($post['csrf_token'])) {
                throw new InvalidCredentianlsException(errors: ['credentials' => 'Page expirée, recharger la page!']);
            }
            $errors = $post->validate(['csrf_token' => 'required', 'code' => 'required']);
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }

            $user = $this->requireUser();

            if (!$this->totpVerification->verify($user->getAuthIdentifier(), (string) $post['code'])) {
                throw new InvalidCredentianlsException(errors: ['code' => 'Code invalide.']);
            }

            $this->session->setUserData(['two_factor_verified' => true]);
            $this->session->addFlash('message', 'Vérification réussie.');

            return $this->redirect('account/profile');
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->replaceUrl();
            return $this->profile();
        }
    }
    public function profile(string $viewName = 'dashboard.profile', string $title = 'Profil')
    {
        $this->data = array_merge([
            'csrf_token' => $this->csrfManager->generateToken(),
            'title' => $title,
            'errors' => $this->data['errors'] ?? [],
            'messages' => $this->session->getFlashMessages("message"),
            'variant' => $this->session->getFlashMessages("variant"),
            'mail_enabled' => $this->mailAvailable(),
            'oldData' => $this->data['oldData'] ?? [],
            'activeTab' => $this->data['activeTab'] ?? 1,
            'securityActiveTab' => $this->data['securityActiveTab'] ?? 1,
            'content_name' => $viewName,
            'replaceUrl' => $this->data['replaceUrl'] ?? '',
        ], $this->data);
        $this->setProfile();
        $this->session->removeFlash();
        return $this->factory->renderWithLayout('app', 'dashboard', $this->data);
    }
    private function setProfile()
    {
        $user = $this->requireUser();
        $admin_permissions = $user->effectivePermissions('string');
        $role = $user->highestRole();
        $is_super = $role->is(User::SUPER_SLUG);
        $user->role = $role->getName();
        $this->data = array_merge([
            'user' => $user->toArray(),
            'is_super' => $is_super,
            'admin_permissions' => $admin_permissions,
            'breadcrumbs' => [['label' => 'profil']],
            'showHome' => true,
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'activeNavTab' => 'profile',
        ], $this->data);
    }
    private function requireUser(): User
    {
        if (!$this->auth->check()) {
            $this->redirect(url: '/connexion', prefix: '');
        }

        /** @var User $user */
        $user = $this->auth->user();
        return $user;
    }
    private function view(string $name)
    {
        $this->register_csrf($this->session);
        return $this->profile($name);
    }
    private function replaceUrl(string $url = '/dashboard/account/profile')
    {
        $this->data['replaceUrl'] = $url;

    }

    private function mailAvailable(): bool
    {
        return (new MailSettingsService(app()->environment()))->isEnabled();
    }
}
