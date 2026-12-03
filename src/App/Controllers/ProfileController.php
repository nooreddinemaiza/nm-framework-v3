<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Notification;
use App\Models\User;
use App\Models\Verification;
use App\Services\Mail;
use App\Services\Settings\MailSettingsService;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReader;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Http\UploadedFile;
use Core\Security\Auth\TwoFactor\TotpVerificationService;
use Core\Security\Hasher;
use Core\Security\HasherInterface;
use Core\Security\ValidationCodeFormat;
use Core\Security\ValidationCodeGenerator;
use Core\Support\Asset\AssetServer;
use Core\Support\Data\Data;
use Core\View\ViewFactory;
use Core\Support\Date as SupportDate;

/**
 * Gère le profil de l'utilisateur connecté : édition des infos, changement
 * de mot de passe et désactivation du compte (avec confirmation 2FA).
 */

final class ProfileController extends Controller
{
    private const REST_TIME = 10;
    protected const TOKEN_NAME = 'csrf_token';
    private const VERIFICATION_TYPE = 'account_desactivation_verification';
    private const MAX_ATTEMPTS = 3;
    private const ATTEMPTS_WINDOW = 600;  // 10 minutes
    private const RECOVERY_TTL_DAYS = 30;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {}

    public function profile(Request $request)
    {
        $this->register_csrf($this->session);
        $user = $this->requireUser();
        $admin_permissions = $user->effectivePermissions('string');
        $role = $user->highestRole();
        $is_super = $role->is(User::SUPER_SLUG);
        $user->role = $role->getName();
        $mailEnabled = (new MailSettingsService(app()->environment()))->isEnabled();
        $socialAuthEnabled = (bool) env('DB_ON')
            && class_exists(\NM\Services\SocialAuth\Social\SocialAuth::class)
            && app()->get(\Core\Services\Registry\IndependentServiceManager::class)->isEnabled('social-auth');

        $this->data = ([
            self::TOKEN_NAME => $this->csrfManager->generateToken(),
            'title' => 'Profil - ' . $user->getAttribute('name'),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'activeNavTab' => 'profile',
            'admin_permissions' => $admin_permissions,
            'is_super' => $is_super,
            'errors' => $this->data['errors'] ?? [],
            'messages' => $this->session->getFlashMessages("message"),
            'variant' => $this->session->getFlashMessages("variant"),
            'oldData' => $this->data['oldData'] ?? [],
            'activeTab' => $this->data['activeTab'] ?? $request->query->get('a1') ?? 0,
            'securityActiveTab' => $this->data['securityActiveTab'] ?? $request->query->get('a2') ?? 0,
            'mail_enabled' => $mailEnabled,
            'social_auth_enabled' => $socialAuthEnabled,
            'content_name' => "dashboard.profile",
            'replaceUrl' => $this->data['replaceUrl'] ?? '',
            'avatarModal' => $this->data['avatarModal'] ?? false,
            'breadcrumbs' => [['label' => 'profil', 'icon' => '<i class="fas fa-user"></i>',]],
            'showHome' => true,
        ]);

        $this->session->removeFlash();
        return $this->factory->renderWithLayout('app', 'dashboard', $this->data);
    }

    private function requireUser(): User
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            throw new \RuntimeException('Utilisateur non authentifié.');
        }
        $user = User::find($userId);
        if ($user === null) {
            throw new \RuntimeException('Utilisateur introuvable.');
        }
        return $user;
    }
    public function edit(Request $request)
    {
        $post = Data::create($request->all())
            ->only([self::TOKEN_NAME, 'email', 'username', 'name', 'phone'])
            ->sanitize();
        try {
            $invalid_usernames = "admin,administrateur,administrator,root,superuser,webmaster,moderator,manager,director,ceo,cto,cfo,president,owner,founder,developer,support,helpdesk,info,contact";
            $rules = [
                self::TOKEN_NAME => 'required',
                'email' => 'required|min:10|max:120|email|no_sql|no_html',
                'username' => "required|username|min:6|max:120|not_in:{$invalid_usernames}|no_sql|no_html",
                'name' => "required|min:6|max:120|not_in:{$invalid_usernames}|no_sql|no_html",
                'phone' => 'phone|no_sql|no_html',
            ];

            $this->register_csrf($this->session);

            $errors = $post->validate($rules);
            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => 'Page expirée, recharger la page!'
                        ]
                    ]
                );
            }

            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }

            $user = $this->requireUser();
            if (!$user->hasPermission("account.update")) {
                throw new GateException;
            }
            $changes = [];
            foreach ($post->except([self::TOKEN_NAME]) as $key => $value) {
                if ($user->$key != $value) {
                    $changes[$key] = $value;
                }
            }
            if (!$changes) {
                throw new InputErrorException(
                    errors: [
                        'infos_edit' => [
                            'message' => 'Pas de changement détécté!'
                        ]
                    ]
                );
            }
            if (array_key_exists('email', $changes)) {
                if ($user->getEmail() !== $changes['email']) {
                    $newMail = $changes['email'];
                    if (User::alreadyExists($newMail, 'email')) {
                        throw new InputErrorException(
                            errors: [
                                'email' => [
                                    "Cette adresse email est déjà utilisée par un autre compte!"
                                ]
                            ]
                        );
                    }
                }
                if ($user->email_verified_at) {
                    if ($user->isTwoFactorEnabled() && $user->isTwoFactorMethod('email')) {
                        throw new InvalidCredentianlsException(
                            errors: [
                                'infos_edit' => [
                                    'variant' => 'danger',
                                    'message' => 'Attention: Vous ne pouvez pas modifier votre adresse email, essayer de changer la méthode 2FA avant changer votre email'
                                ]
                            ]
                        );
                    }
                    Activity::record(
                        user_id: $this->session->getUserId(),
                        action: "Changement de l'adresse email",
                        ip_address: (Request::fromGlobals())->getClientIp(),
                        user_agent: (Request::fromGlobals())->header("User-Agent")
                    );
                    Notification::send(
                        'system',
                        [
                            'title' => "Changement de l'adresse email",
                            'message' => "Votre avez changez votre adresse email, pensez à la vérifier.",
                            'url' => "/dashboard/account/profile/?a1=1&a2=2",
                        ],
                        [Audience::user($this->session->getUserId())],
                    );
                    $changes['email_verified_at'] = null;
                }

                $verifications = Verification::where('user_id', '=', $this->session->getUserId())
                    ->whereNull('used_at')
                    ->orderBy('id', 'DESC')->get();
                array_map(fn(Verification $verification) => $verification->delete(), $verifications ?? []);
                $this->session->resetAttempts('account_verification_with_email');
            }
            $saved = $user->update($changes);
            if ($saved) {
                $this->data['errors']['infos_edit'] = [
                    'variant' => 'success',
                    'message' => 'Changements enregistrés avec succès!'
                ];
                $this->replaceUrl();
                return $this->profile($request);
            }
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard."
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['oldData'] = $post;
            $this->data['activeTab'] = 0;
            $this->replaceUrl();
            return $this->profile($request);
        } catch (GateException $e) {
            $this->data['errors']['infos_edit']['message'] = $e->getMessage();
            $this->data['oldData'] = $post;
            $this->data['activeTab'] = 0;
            $this->replaceUrl();
            return $this->profile($request);
        }
    }
    public function editProfileImage(Request $request)
    {
        try {
            $files = $request->files;
            if (!$files->has('avatar')) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => 'Pas de fichier à traiter!'
                        ]
                    ]
                );
            }
            if (is_array($files->get('avatar')) || !$files->get('avatar') instanceof UploadedFile) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => 'Trop de fichiers envoyés, une seule image est acceptée!'
                        ]
                    ]
                );
            }

            $this->register_csrf($this->session);
            $csrfVerified = $this->csrfManager->validateToken($request->input((self::TOKEN_NAME)));

            if (!$csrfVerified) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => 'Page expirée, recharger la page!'
                        ]
                    ]
                );
            }

            $user = $this->requireUser();
            if (!$user->hasAllPermissions(["account.image_update", "account.update"])) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => "Vous n’êtes pas autorisé à effectuer cette action."
                        ]
                    ]
                );
            }
            /**
             * @var FileInterface $filesInterface
             */
            $filesInterface = app()->get(FileInterface::class);

            $filesInterface->setPath('profile', 'storage/images/profile');

            $assetServer = new AssetServer(
                $filesInterface,
                app()->get(FileReader::class),
            );
            /**
             * @var UploadedFile $file
             */
            $file = $files->file('avatar');

            $sourceExtension = strtolower(pathinfo($file->getOriginalName(), PATHINFO_EXTENSION));

            $baseFilename = 'profile_id' . $this->session->getUserId() . '.' . $sourceExtension;
            $uploadResponse = $assetServer->uploadImage($file, 'profile', $baseFilename);
            if ($uploadResponse->getStatusCode() == 201) {
                $user = $this->requireUser();
                $old = $user->getAttribute('profile_image');
                if ($old && $old !== $baseFilename) {
                    $filesInterface->delete('profile', $old);
                }
                $user->setAttribute('profile_image', $baseFilename);
                if ($user->save()) {
                    $this->data['errors']['avatarModal'] = [
                        'variant' => 'success',
                        'message' => 'Image enregistrée avec succès!'
                    ];
                    $this->replaceUrl();
                    return $this->profile($request);
                }
            }
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard."
                    ]
                ]
            );
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['avatarModal'] = true;
            $this->replaceUrl();
            return $this->profile($request);
        } catch (\Core\Support\Asset\Exception\AssetForbiddenException $e) {
            $this->data['errors'] = [
                'warnings' => [
                    'message' => $e->getMessage()
                ]
            ];
            $this->data['avatarModal'] = true;
            $this->replaceUrl();
            return $this->profile($request);
        }
    }
    public function passwordChange(Request $request)
    {
        $post = Data::create($request->all())
            ->only([self::TOKEN_NAME, 'current_password', 'new_password', 'confirm_password', 'disconnect_others'])
            ->sanitize();
        try {
            $rules = [
                self::TOKEN_NAME => 'required',
                'current_password' => 'required|min:8|max:120|no_sql|no_html',
                'new_password' => 'required|different:current_password|strong_password|min:8|max:120|no_sql|no_html',
                'confirm_password' => 'required|confirm:new_password|no_sql|no_html',
                'disconnect_others' => 'no_sql|no_html',
            ];
            Data::addLabel([
                "current_password" => 'Mot de passe actuel',
                "new_password" => 'Nouveau mot de passe',
                "confirm_password" => 'Confirmation du nouveau mot de passe',
            ]);
            $this->register_csrf($this->session);

            $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);

            if (!$verified) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => 'Page expirée, recharger la page!'
                        ]
                    ]
                );
            }

            $errors = $post->validate($rules);
            if ($errors) {
                throw new InputErrorException(errors: $errors);
            }

            $user = $this->requireUser();
            if (!is_null($user->password_changed) && !$user->passed(type: 'i', number: self::REST_TIME, entry: 'password_changed')) {
                $waitFor = self::REST_TIME - SupportDate::minutesBetween(SupportDate::now(), $user->password_changed);
                $waitFor = SupportDate::humanizeDuration(SupportDate::minutesToSeconds($waitFor));
                throw new InvalidCredentianlsException(errors: [
                    'warnings' => [
                        'message' => "Vous devez attendre {$waitFor} avant de changer à nouveau votre mot de passe."
                    ]
                ]);
            }
            /**
             * @var HasherInterface $hasher
             */
            $hasher = app()->get('hasher');

            // On vérifie le mot de passe ACTUEL contre le hash stocké, pas le nouveau.
            $verified = $hasher->verify($post['current_password'], $user->getAuthPassword());
            if (!$verified) {
                throw new InvalidCredentianlsException(errors: [
                    'current_password' => "Mot de passe actuel incorrect!",
                ]);
            }
            $saved = $user->update([
                'password' => $hasher->hash($post['new_password']),
                'password_changed' => SupportDate::now()->format('Y-m-d H:i:s'),
            ]);
            $user_id = $user->getKey();
            if (!$saved) {
                throw new InputErrorException(
                    errors: [
                        'warnings' => [
                            'message' => "Une erreur est survenue lors de l'enregistrement des données! Réessayer plutard."
                        ]
                    ]
                );
            }
            if ($post->has('disconnect_others')) {
                $this->session->revokeOtherDevices();
            }
            Activity::record(
                user_id: $user_id,
                action: 'Changement de mot de pass',
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            Notification::send(
                'system',
                [
                    'title' => 'Changement de mot de passe',
                    'message' => 'Vous avez changé votre mot de passe',
                ],
                [Audience::user($user_id)],
            );
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'variant' => 'success',
                        'message' => "Mot de passe mis à jour avec succès!"
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['oldData'] = $post;
            $this->data['activeTab'] = 1;
            $this->data['securityActiveTab'] = 0;
            $this->replaceUrl();
            return $this->profile($request);
        }
    }

    /**
     * Étape de validation : l'utilisateur confirme la désactivation via son
     * code TOTP ou le code reçu par e-mail (demandé au préalable via
     * desactivationDemand()).
     */
    public function desactivate(Request $request)
    {
        $post = $request->all();
        try {
            $this->attempts();
            Data::addLabel([
                "desactivation_code" => 'La confirmation de désactivation',
            ]);
            $this->register_csrf($this->session);
            $post = $this->validatePost(
                $post,
                [self::TOKEN_NAME, 'desactivation_code'],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'desactivation_code' => 'required|no_sql|no_html',
                ]
            );
            $user = $this->requireUser();
            if (!$user->hasPermission('account.suspend') || $user->isSuper()) {
                throw new GateException;
            }
            if (!$user->isTwoFactorEnabled()) {
                throw new InputErrorException(
                    errors: [
                        'account_desactivation' => [
                            'variant' => 'warning',
                            'message' => "Un utilisateur ne peut désactiver lui-même son compte que si la 2FA est activée"
                        ]
                    ]
                );
            }

            switch ($user->getTwoFactorMethod()) {
                case 'totp':
                    $totpservice = new TotpVerificationService();
                    $verified = $totpservice->verify($this->session->getUserId(), $post['desactivation_code']);
                    if (!$verified) {
                        $this->attempts();
                        throw new InputErrorException(
                            errors: [
                                'warnings' => [
                                    'message' => "Le code entré est invalide",
                                    'formLink' => "/dashboard/account/desactivate"
                                ]
                            ]
                        );
                    }

                    // À partir d'ici l'utilisateur est déconnecté par finalizeDeactivation().
                    $code = $this->finalizeDeactivation($user);
                    return $this->desactivationSuccessResponse($code);

                case 'email':
                    $verification = Verification::findActiveOne($this->session->getUserId(), self::VERIFICATION_TYPE);
                    if ($verification === null) {
                        throw new InputErrorException(
                            errors: [
                                'warnings' => [
                                    'message' => "Aucune demande de vérification active. Veuillez en refaire une.",
                                    'formLink' => "/dashboard/account/desactivate"
                                ]
                            ]
                        );
                    }
                    $this->attempts(self::VERIFICATION_TYPE);

                    /**
                     * @var Hasher $hasher
                     */
                    $hasher = app()->get(Hasher::class);

                    if (!$hasher->verify($post['desactivation_code'], $verification->getAttribute('code_hash'))) {
                        throw new InputErrorException(
                            errors: [
                                'warnings' => [
                                    'message' => "Le code saisi est incorrect.",
                                    'formLink' => "/dashboard/account/desactivate"
                                ]
                            ]
                        );
                    }

                    $verification->markAsUsed();
                    $this->attempts(key: self::VERIFICATION_TYPE, reset: true);

                    // Même remarque : plus d'utilisateur authentifié après finalizeDeactivation().
                    $code = $this->finalizeDeactivation($user);
                    return $this->desactivationSuccessResponse($code);
            }

            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard."
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['activeTab'] = 1;
            $this->data['securityActiveTab'] = 3;
            return $this->profile($request);
        } catch (GateException $e) {
            $this->data['errors']['warnings']['message'] = $e->getMessage();
            $this->data['oldData'] = $post;
            $this->data['activeTab'] = 1;
            $this->data['securityActiveTab'] = 3;
            $this->replaceUrl();
        }
    }

    /**
     * Étape de demande : déclenche l'envoi du code de désactivation
     * (par e-mail) ou renvoie l'utilisateur vers l'app TOTP.
     */
    public function desactivationDemand(Request $request)
    {
        try {
            Data::addLabel([
                "confirm_desactivation" => 'La confirmation de désactivation',
            ]);
            $this->register_csrf($this->session);
            $this->validatePost(
                $request->all(),
                [self::TOKEN_NAME, 'confirm_desactivation'],
                [
                    self::TOKEN_NAME => 'required',
                    'confirm_desactivation' => 'required',
                ]
            );
            $user = $this->requireUser();

            if (!$user->hasPermission('account.suspend') || $user->isSuper()) {
                throw new GateException;
            }
            if (!$user->isTwoFactorEnabled()) {
                throw new InputErrorException(
                    errors: [
                        'account_desactivation' => [
                            'variant' => 'warning',
                            'message' => "Un utilisateur ne peut désactiver lui-même son compte que si la 2FA est activée"
                        ]
                    ]
                );
            }

            switch ($user->getTwoFactorMethod()) {
                case 'totp':
                    throw new InputErrorException(
                        errors: [
                            'account_desactivation' => [
                                'message' => "Veuillez saisir votre code de validation 2FA généré par votre application double authentification",
                                'variant' => "infos",
                                'formLink' => "/dashboard/account/desactivate/validate"
                            ]
                        ]
                    );

                case 'email':
                    $existing = Verification::getLastOne($this->session->getUserId(), self::VERIFICATION_TYPE);
                    if ($existing !== null && !$existing->passed('d', self::RECOVERY_TTL_DAYS)) {
                        $waitFor = self::RECOVERY_TTL_DAYS - $existing->created_at('d');
                        throw new InputErrorException(
                            errors: [
                                'account_desactivation' => [
                                    'message' => "Vous devez attendre {$waitFor} jours pour demander à nouveau de désactiver votre compte!",
                                    'variant' => "infos",
                                ]
                            ]
                        );
                    }
                    if ($existing !== null && $existing->is_active()) {
                        throw new InputErrorException(
                            errors: [
                                'account_desactivation' => [
                                    'message' => "Une demande de vérification est déjà en cours, veuillez consulter votre boite e-mail.",
                                    'variant' => "infos",
                                    'formLink' => "/dashboard/account/desactivate/validate"
                                ]
                            ]
                        );
                    }

                    // Limite le nombre de demandes d'envoi (anti-spam).
                    $this->attempts(key: self::VERIFICATION_TYPE, error: 'demand');

                    /**
                     * @var ValidationCodeGenerator $generator
                     */
                    $generator = new ValidationCodeGenerator();
                    $code = $generator->generateNumeric();

                    /**
                     * @var Hasher $hasher
                     */
                    $hasher = app()->get(Hasher::class);
                    $hashed = $hasher->hash($code);

                    $vericator = new Verification();
                    $vericator->user_id = $this->session->getUserId();
                    $vericator->type = self::VERIFICATION_TYPE;
                    $vericator->code_hash = $hashed;
                    $vericator->token_hash = $hashed;
                    $vericator->expires_at = date('Y-m-d H:i:s', strtotime('+' . self::ATTEMPTS_WINDOW . ' seconds'));
                    $vericator->created_at = date('Y-m-d H:i:s');
                    $vericator->requested_ip = $request->getClientIp();
                    $saved = $vericator->save();

                    if (!$saved) {
                        throw new InputErrorException(
                            errors: [
                                'account_desactivation' => [
                                    'message' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard.",
                                    'variant' => "warning",
                                ]
                            ]
                        );
                    }

                    $mail = new Mail($this->factory);
                    $html = $mail->desactivateCode(
                        $this->session->getUserData('email'),
                        $code,
                        $this->session->getUserData('name')
                    );
                    $emailForm = $mail->make(
                        from: env(Mail::userName()),
                        to: $this->session->getUserData('email'),
                        subject: 'Code de vérification de désactivation pour: ' . $this->session->getUserData('name'),
                        html: $html,
                        text: ""
                    );
                    $mail->send($emailForm);

                    throw new InputErrorException(
                        errors: [
                            'account_desactivation' => [
                                'message' => "Un code de vérification vous a été envoyé, veuillez consulter votre boite e-mail.",
                                'variant' => "success",
                                'formLink' => "/dashboard/account/desactivate/validate"
                            ]
                        ]
                    );
            }

            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors de l'enregistrement des données! Réssayer plutard."
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['securityActiveTab'] = 3;
            $this->data['activeTab'] = 1;
            $this->replaceUrl();
            return $this->profile($request);
        } catch (GateException $e) {
            $this->data['errors']['warnings']['message'] = $e->getMessage();
            $this->data['activeTab'] = 1;
            $this->data['securityActiveTab'] = 3;
            $this->replaceUrl();
            return $this->profile($request);
        }
    }
    public function listActivities(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            $admin = $this->requireUser();
            if (!$admin->hasPermission('account.activity_view')) {
                throw new GateException;
            }
            $this->register_csrf($this->session);

            $body = $request->json();

            $body = $this->validatePost(
                $body,
                [self::TOKEN_NAME, 'page', 'per_page', 'search', 'date_from', 'date_to', 'sort_by', 'sort_dir', 'last_id'],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'page' => 'nullable|integer|min:1',
                    'per_page' => 'nullable|integer|min:1|max:100',
                    'search' => 'nullable|string|max:100|no_sql|no_html',
                    'date_from' => 'nullable|date',
                    'date_to' => 'nullable|date',
                    'sort_by' => 'nullable|in:created_at,action,ip_address',
                    'sort_dir' => 'nullable|in:asc,desc',
                    'last_id' => 'nullable|integer|min:1',
                ]
            );
            $paginated = Activity::paginate($body, $admin->getKey());

            if (!$paginated) {
                throw new InputErrorException(
                    errors: [
                        "Aucun résultat est trouvé!"
                    ]
                );
            }

            $activities = array_map(function ($activitie) {
                return [
                    'id' => $activitie->id,
                    'action' => $activitie->action,
                    'created_at' => $activitie->created_at ?? date(''),
                    'ip' => $activitie->ip_address,
                    'agent' => $activitie->user_agent,
                ];
            }, $paginated->items());

            return $this->jsonResponse(data: [
                "data" => $activities,
                "meta" => [
                    "total" => $paginated->total(),
                    "per_page" => $paginated->perPage(),
                    "current_page" => $paginated->currentPage(),
                    "last_page" => $paginated->lastPage(),
                ],
                "no_change" => false,
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }
    public function removeAllActivites(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $admin = $this->requireUser();
            if (!$admin->hasPermission('account.activity_delete')) {
                throw new GateException;
            }
            $this->register_csrf($this->session);

            $body = $request->json();

            $this->validatePost(
                data: $body,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                ]
            );

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            $deleted = Activity::where('user_id', '=', $admin->getKey())->delete();
            if (!$deleted) {
                throw new InputErrorException(
                    errors: [
                        'message' => "Une erreur est survenue lors du traitement de la demande! Réessayer plutard.",
                    ]
                );
            }
            return $this->jsonResponse(data: [
                "message" => "Les activitées sont supprimées",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }
    public function redirect(string $url, int $statusCode = 302, array $headers = [], string $prefix = '/dashboard/account/'): Response
    {
        return parent::redirect($url, $statusCode, $headers, $prefix);
    }
    private function replaceUrl(string $url = '/dashboard/account/profile')
    {
        $this->data['replaceUrl'] = $url;
    }

    /**
     * Construit la réponse finale une fois le compte désactivé.
     *
     * IMPORTANT: à ce stade $this->session->logout() a déjà été appelé par
     * finalizeDeactivation(), donc il n'y a plus d'utilisateur authentifié.
     * On ne peut PAS retourner $this->profile() (requireUser() lèverait une
     * \RuntimeException non interceptée et la requête s'arrêterait sans
     * rien afficher — c'est exactement le bug rencontré). On pousse donc le
     * secret en flash et on redirige vers une route publique.
     *
     */
    private function desactivationSuccessResponse(string $code)
    {
        Activity::record(
            user_id: $this->session->getUserId(),
            action: 'Désactivation du compte',
            ip_address: (Request::fromGlobals())->getClientIp(),
            user_agent: (Request::fromGlobals())->header("User-Agent")
        );
        Notification::send('system', [
            'title' => 'Désactivation du compte',
            'message' => 'Votre demande de désactivation est accepté',
        ], [Audience::user($this->session->getUserId())]);

        $this->data = array_merge([
            'errors' => [],
            'title' => 'Compte désactivé',
            'alertTitle' => 'Secret de réstauration de compte',
            'message' => "Votre compte a été désactivé avec succès. Pour le restaurer, utilisez ce secret : "
                . "<b class=\"text-red\">{$code}</b>, valable " . self::RECOVERY_TTL_DAYS . " jours à compter de maintenant.",
        ], $this->data);
        return $this->factory->renderWithLayout('app', 'dashboard.email-verify', $this->data);
    }

    /**
     * Génère un code de récupération, désactive le compte et déconnecte
     * l'utilisateur. Utilisé par les deux méthodes 2FA (totp / email) une
     * fois le code de désactivation validé, pour éviter la duplication.
     *
     * @return string Le code de récupération en clair (à afficher une seule fois).
     */
    private function finalizeDeactivation(User $user): string
    {
        $generator = new ValidationCodeGenerator();
        $code = $generator->generateGrouped(length: 12, format: ValidationCodeFormat::ALPHANUMERIC_SAFE);

        /**
         * @var Hasher $hasher
         */
        $hasher = app()->get(Hasher::class);
        $hashed = $hasher->hash($code);


        $user->recovery_token = $hashed;
        $user->recovery_expires_at = date('Y-m-d H:i:s', strtotime('+' . self::RECOVERY_TTL_DAYS . ' days'));
        $recovery_set = $user->save();
        if (!$recovery_set) {
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors du traitement de la demande! Réessayer plutard.",
                    ]
                ]
            );
        }

        $desactivated = $user->activate(false);
        if (!$desactivated) {
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Une erreur est survenue lors du traitement de la demande! Réessayer plutard.",
                    ]
                ]
            );
        }

        $this->session->logout();
        $this->attempts(reset: true);

        return $code;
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
}
