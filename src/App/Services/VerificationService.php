<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Notification;
use App\Models\User;
use App\Models\Verification;
use App\Services\Settings\MailSettingsService;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Logging\LoggerInterface;
use Core\Mail\MailException;
use Core\Security\CsrfTokenManager;
use Core\Security\Hasher;
use Core\Security\ValidationCodeFormat;
use Core\Security\ValidationCodeGenerator;
use Core\Support\Data\Data;
use Core\View\ViewFactory;

class VerificationService
{
    private const TOKEN_NAME = 'csrf_token';
    private const CODE_FIELD = 'email_verify_code';
    private const VERIFICATION_TYPE = 'account_verification_with_email';
    private const MAX_ATTEMPTS = 3;
    private const ATTEMPTS_WINDOW = 900;  // 15 minutes


    private CsrfTokenManager $csrfManager;
    private array $data = [];

    public function __construct(
        private readonly SessionInterface $session,
        private readonly ViewFactory $factory
    ) {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
    }

    public function demand(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->response(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }

            if (!$this->session->isAuthenticated()) {
                return $this->response(data: [
                    "sessionExpired" => true,
                ]);
            }
            $this->attempts(self::VERIFICATION_TYPE, error: "demand");
            $this->validatePost(
                $request,
                [self::TOKEN_NAME],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                ]
            );

            if (!(new MailSettingsService(app()->environment()))->isEnabled()) {
                return $this->response(data: [
                    "errors" => ['La messagerie est désactivée ou non configurée. Demandez une vérification manuelle à un administrateur après un contrôle indépendant de votre adresse.'],
                    "success" => false,
                ]);
            }

            $userId = $this->session->getUserId();
            if (User::find($userId)?->isEmailVerified()) {
                return $this->response(data: [
                    "errors" => ['Votre email est déjà vérifié, actualisez la page!'],
                    "success" => false,
                ]);
            }

            // Source de vérité: la base de données. Une seule demande active
            // (non utilisée, non expirée) est autorisée à la fois pour ce user.
            if (Verification::findActiveOne($userId, self::VERIFICATION_TYPE) !== null) {
                return $this->response([
                    "message" => 'Un lien et un code de vérification vous ont déjà été envoyés, veuillez consulter votre boite e-mail.',
                    "success" => true,
                ]);
            }

            /**
             * @var ValidationCodeGenerator $generator
             */
            $generator = new ValidationCodeGenerator();
            $code = $generator->generateNumeric();
            $token = $generator->generate(ValidationCodeFormat::ALPHA_MIXED, 32);
            /**
             * @var Hasher $hasher
             */
            $hasher = new Hasher();
            $secret = $hasher->hash($code);
            $token_hash = $hasher->hash($token);
            $vericator = new Verification();
            $vericator->user_id = $userId;
            $vericator->type = self::VERIFICATION_TYPE;
            $vericator->code_hash = $secret;
            $vericator->token_hash = $token_hash;
            $vericator->expires_at = date('Y-m-d H:i:s', strtotime('+900 seconds'));
            $vericator->created_at = date('Y-m-d H:i:s');
            $vericator->requested_ip = $request->getClientIp();
            $saved = $vericator->save();
            if ($saved) {
                $mail = new Mail($this->factory);
                $html = $mail->verifyMe($this->session->getUserData('email'), $code, $this->buildLink($token), $this->session->getUserData('name'));
                $emailForm = $mail->make(
                    from: env(Mail::userName()),
                    to: $this->session->getUserData('email'),
                    subject: 'Lien et code de vérification d\'email pour: ' . $this->session->getUserData('name'),
                    html: $html,
                    text: ""
                );
                try {
                    $mail->send($emailForm);
                } catch (MailException $exception) {
                    if (!$vericator->markAsUsed()) {
                        app()->get(LoggerInterface::class)->error(
                            'Impossible d’invalider une vérification e-mail après échec d’envoi.',
                            ['user_id' => $userId]
                        );
                    }
                    app()->get(LoggerInterface::class)?->error(
                        'Échec de l’envoi du courrier de vérification.',
                        ['user_id' => $userId, 'exception' => $exception->getMessage()]
                    );

                    return $this->response([
                        "errors" => ['L’envoi du courrier a échoué. Votre adresse reste non vérifiée; demandez une validation manuelle à un administrateur après contrôle indépendant.'],
                        "success" => false,
                    ]);
                }
                $this->attempts(key: self::CODE_FIELD, reset: true);
                $this->attempts(reset: true);

                return $this->response([
                    "message" => 'Un lien et un code de 6 chiffres ont été envoyé à votre boite e-mail',
                    "success" => true,
                ]);
            }

        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->response(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }

    public function verifyCode(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->response(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }

            if (!$this->session->isAuthenticated()) {
                return $this->response(data: [
                    "sessionExpired" => true,
                ]);
            }
            $post = $this->validatePost(
                $request,
                [self::TOKEN_NAME, self::CODE_FIELD],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    self::CODE_FIELD => 'required|no_sql|no_html',
                ]
            );

            $submittedCode = (string) $post[self::CODE_FIELD];
            $user_id = $this->session->getUserId();
            // Source de vérité: la base de données, pas la session (qui peut expirer
            // indépendamment de la demande de vérification encore valide en base).
            $verification = Verification::findActiveOne($user_id, self::VERIFICATION_TYPE);

            if (User::find($user_id)?->isEmailVerified()) {
                return $this->response(data: [
                    "errors" => ['Votre email est déjà vérifié, actualisez la page!'],
                    "success" => false,
                ]);
            }
            if ($verification === null) {
                return $this->response([
                    "errors" => ['Aucune demande de vérification active. Veuillez en refaire une.'],
                    "success" => false,
                ]);
            }
            $this->attempts(self::CODE_FIELD);

            /**
             * @var Hasher $hasher
             */
            $hasher = new Hasher();

            if (!$hasher->verify($submittedCode, $verification->getAttribute('code_hash'))) {
                return $this->response([
                    "errors" => ['Le code saisi est incorrect.'],
                    "success" => false,
                ]);
            }

            $verification->markAsUsed();

            $saved = User::find($verification->user_id)?->setAttribute('email_verified_at', date('Y-m-d H:i:s'))->save();
            if (!$saved) {
                return $this->response([
                    "message" => 'Une erreur est survenue, Veuillez essayer ulterieurement!',
                    "success" => false,
                ]);
            }
            Activity::record(
                user_id: $user_id,
                action: 'Vérification de l\'adresse E-mail',
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );

            Notification::send('system', [
                'title' => 'Vérification de l\'adresse E-mail',
                'message' => 'Votre adresse e-mail a été vérifiée avec succès',
            ], [Audience::user($user_id)]);

            return $this->response([
                "message" => 'Votre adresse e-mail a été vérifiée avec succès.',
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->response([
                "errors" => $e->getErrors(),
                "success" => false,
            ]);
        }
    }

    public function verifyLink(Request $request)
    {
        try {
            $token = ($request->query('token'));
            if (!$token) {
                $this->data = [
                    "error" => 'Lien de vérification invalide.',
                    "success" => false,
                ];
                throw new InvalidCredentianlsException;
            }
            $user_id = $this->session->getUserId();

            $verification = Verification::findActiveOne($user_id, self::VERIFICATION_TYPE);
            $this->attempts();
            if ($verification === null) {
                $this->data = [
                    "error" => 'Ce lien de vérification est invalide, expiré ou a déjà été utilisé. Veuillez redemander un nouveau.',
                    "success" => false,
                ];
                throw new InvalidCredentianlsException;
            }
            /**
             * @var Hasher $hasher
             */
            $hasher = new Hasher();

            if (!$hasher->verify($token, $verification->getAttribute('token_hash'))) {
                $this->data = [
                    "error" => 'Ce lien de vérification est invalide.',
                    "success" => false,
                ];
                throw new InvalidCredentianlsException;
            }

            $verification->markAsUsed();

            $saved = User::find($verification->user_id)?->setAttribute('email_verified_at', date('Y-m-d H:i:s'))->save();
            if (!$saved) {
                $this->data = [
                    "error" => 'Une erreur est survenue, Veuillez essayer ulterieurement!',
                    "success" => false,
                ];
                throw new InvalidCredentianlsException;
            }
            Activity::record(
                user_id: $user_id,
                action: 'Vérification de l\'adresse E-mail',
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            Notification::send('system', [
                'title' => 'Vérification de l\'adresse E-mail',
                'message' => 'Votre adresse e-mail a été vérifiée avec succès',
            ], [Audience::user($user_id)]);

            $this->data = [
                "message" => 'Votre adresse e-mail a été vérifiée avec succès.',
                "success" => true,
            ];
            return $this->view();
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->view();
        }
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
    public function view()
    {
        $this->data = array_merge([
            'errors' => [],
            'title' => 'Vérification E-mail: ' . \Core\Support\Str::mask($this->session->getUserData('name'), start: 3, character: '.'),
            'user' => $this->session->getUserData(),
        ], $this->data);
        return $this->factory->renderWithLayout('app', 'dashboard.email-verify', $this->data);
    }
    private function validatePost(Request $request, array $only = [], array $rules = []): Data
    {
        $post = Data::create($request->json())->only($only)->removeEmpty()->removeNulls();

        $errors = $post
            ->validate($rules);
        if ($errors) {
            throw new InputErrorException(errors: $errors);
        }
        $verified = $this->csrfManager->validateToken($post[self::TOKEN_NAME]);
        if (!$verified) {
            throw new InvalidCredentianlsException(errors: [
                'Page expirée, recharger la page!',
            ]);
        }
        return $post;
    }

    /**
     * Construit l'URL du lien de vérification à partir du token en clair
     * (celui envoyé par email, avant hashage).
     */
    private function buildLink(string $token): string
    {
        $baseUrl = rtrim((string) env('APP_URL'), '/');

        return $baseUrl . '/dashboard/account/email/verify/link?token=' . urlencode($token);
    }

    private function response(
        mixed $data,
        int $status = 200,
        array $headers = []
    ) {
        return (new Response())->json($data, $status, $headers);
    }
}