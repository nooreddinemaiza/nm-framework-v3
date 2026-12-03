<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Installation\AdminAccountService;
use App\Services\Installation\InstallationAccessManager;
use App\Services\Installation\InstallationLock;
use App\Services\Installation\InstallationService;
use App\Services\Installation\MailVerificationService;
use App\Services\Installation\AttemptsGuard;
use Core\Config\Exceptions\EnvironmentException;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Support\Data\Data;
use Core\View\ViewFactory;
use Throwable;

/**
 * Ne fait plus que : valider les entrées HTTP, appeler le bon service,
 * construire la réponse. Toute la logique métier a été déplacée vers
 * InstallationService, MailVerificationService et AdminAccountService.
 */
final class InstallationController extends Controller
{
    private const MAX_ATTEMPTS = 3;
    private const ATTEMPTS_WINDOW = 600; // 10 minutes

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly InstallationService $installer,
        private readonly MailVerificationService $mailVerification,
        private readonly AdminAccountService $adminAccounts,
        private readonly AttemptsGuard $attemptsGuard,
        private readonly SessionInterface $session,
        private readonly InstallationLock $lock,
    ) {}

    public function view(): Response
    {
        if ($this->installer->isComplete()) {
            return $this->redirect('/');
        }

        $step = $this->installer->currentStep();

        if ($step === 'mail' && $this->mailVerification->hasPending()) {
            return $this->renderPendingMailVerification($step);
        }

        $this->data = array_merge([
            'step' => $step,
            'mailVerificationPending' => false,
            'title' => 'Configuration de la plateforme',
        ], $this->data);

        if ($step === 'websocket') {
            $this->data['default_origins'] = (string) $this->installer->environment()->get('APP_URL', '');
            $this->data['websocket_db_available'] = $this->installer->usesDatabase()
                && $this->installer->environment()->has('MIGRATION_DONE');
        }

        if ($step === 'administrator') {
            $this->data['app_name'] = $this->installer->environment()->get('APP_NAME');
            try {
                if ($this->installer->isDatabaseReady()) {
                    $email = $this->adminAccounts->existingSuperAdminEmail();
                    if ($email) {
                        $this->data['existingAdminMail'] = $email;
                    }
                } else {
                    if ($this->installer->environment()->has('DATABASE_SKIPED')) {
                        $this->data['database_skiped'] = true;
                        $this->data['migration_skiped'] = "database";
                    } elseif ($this->installer->environment()->has('MIGRATION_SKIPPED')) {
                        $this->data['migration_skiped'] = "migration";
                    }
                }
            } catch (Throwable $th) {
                $this->data['migration_skiped'] = "seeders";
            }
        }
        $this->register_csrf($this->session, 'token');
        return new Response($this->factory->render('install', $this->data));
    }

    public function application(Request $request): Response
    {
        $values = $request->all();
        try {
            $this->register_csrf($this->session);
            $post = $this->validatePost(
                $values,
                ['name', 'slogan', 'url', 'timezone', 'environment', 'debug', 'cache', self::TOKEN_NAME],
                [
                    'name' => 'required|min:3|max:150|no_sql|no_html',
                    'slogan' => 'required|min:3|max:200|no_sql|no_html',
                    'url' => 'required|url|no_sql|no_html',
                    'timezone' => 'required|timezone|no_sql|no_html',
                    'environment' => 'required|in:local,staging,production',
                    self::TOKEN_NAME => 'required',
                ],
                [
                    'name' => "Le nom de l'application",
                    'timezone' => 'Le Fuseau horaire',
                ]
            );
            $app_set = $this->installer->saveApplication($post->toArray());
            if ($app_set) {
                return $this->redirect('/install?step=database');
            }
            throw new FailedProcessingException();
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['application'] = $values;
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['application'] = $values;
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
            $this->data['application'] = $values;
            return $this->view();
        }
    }

    public function database(Request $request): Response
    {
        $values = Data::create($request->all());
        $this->register_csrf($this->session);
        try {
            $skip = $values->hasOnly([self::TOKEN_NAME]);
            if ($skip) {
                $this->validatePost(
                    data: $values,
                    only: [self::TOKEN_NAME],
                    rules: [self::TOKEN_NAME => 'required'],
                );
                $saved = $this->installer->environment()->set('DATABASE_SKIPED', 'true')->save();
                if ($saved) {
                    return $this->redirect('/install?step=migration');
                }
                throw new FailedProcessingException;
            }
            $this->register_csrf($this->session);
            $post = $this->validatePost(
                data: $values,
                only: ["use_database", "driver", "host", "port", "database", "username", "password", self::TOKEN_NAME],
                rules: $this->databaseValidationRules($values),
                labels: $this->databaseValidationLabels($values),
            );
            $database_set = $this->installer->saveDatabase($post->toArray());
            if ($database_set) {
                return $this->redirect('/install?step=migration');
            }
            throw new FailedProcessingException;
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['database'] = $values->except(['password']);
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['database'] = $values;
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
            $this->data['database'] = $values->except(['password']);
            return $this->view();
        }
    }

    private function databaseValidationRules(Data $values): array
    {
        $data = $values->toArray();
        $rules = [
            'driver' => 'required|in:mysql,pgsql,sqlite',
            self::TOKEN_NAME => 'required',
        ];

        if (($data['driver'] ?? '') !== 'sqlite') {
            $rules += [
                'host' => 'required|no_sql|no_html',
                'port' => 'required|numeric|no_sql|no_html',
                'database' => 'required|no_sql|no_html',
                'username' => 'required|username|no_sql|no_html',
                'password' => 'no_sql|no_html',
            ];
        }

        return $rules;
    }

    private function databaseValidationLabels(Data $values): array
    {
        if (($values->toArray()['driver'] ?? '') === 'sqlite') {
            return [];
        }

        return [
            'database' => 'Le nom de la base de données',
            'host' => "L'adresse de la base de données",
        ];
    }

    public function clearDatabase(Request $request): Response
    {
        $values = Data::create($request->all());
        $this->register_csrf($this->session);
        try {
            $skip = $values->hasOnly([self::TOKEN_NAME]);
            if (!$skip) {
                throw new FailedProcessingException();
            }
            $this->validatePost(
                data: $values,
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            $saved = $this->installer->environment()->has('DATABASE_SKIPED');
            if ($saved) {
                $this->reset(['database']);
            }
            return $this->redirect('/install', prefix: '');
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
            return $this->view();
        }
    }
    public function clearMigration(Request $request): Response
    {
        $values = Data::create($request->all());
        $this->register_csrf($this->session);
        try {
            $skip = $values->hasOnly([self::TOKEN_NAME]);
            if (!$skip) {
                throw new FailedProcessingException();
            }
            $this->validatePost(
                data: $values,
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );

            if (!$this->installer->environment()->has('DATABASE_SET')) {
                throw new FailedProcessingException("Aucune base de données n’a été configurée. Vous ne pouvez pas relancer l'étape sans base de données.");
            }

            $saved = $this->installer->environment()->has('MIGRATION_SKIPPED');
            if ($saved) {
                $this->reset(['migration']);
            }
            return $this->redirect('/install', prefix: '');
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
            return $this->view();
        }
    }
    public function clearSeeders(Request $request): Response
    {
        $values = Data::create($request->all());
        $this->register_csrf($this->session);
        try {
            $skip = $values->hasOnly([self::TOKEN_NAME]);
            if (!$skip) {
                throw new FailedProcessingException();
            }
            $this->validatePost(
                data: $values,
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );

            if (!$this->installer->environment()->has('DATABASE_SET')) {
                throw new FailedProcessingException("Aucune base de données n’a été configurée. Vous ne pouvez pas relancer l'étape sans base de données.");
            }

            if (!$this->installer->environment()->has('MIGRATION_DONE')) {
                throw new FailedProcessingException("Aucune migration n’a été configurée. Vous ne pouvez pas relancer cette étape tant que les tables requises ne sont pas disponibles.");
            }

            $has = $this->installer->environment()->has('SEEDING_SKIPPED');
            if ($has) {
                if ($this->reset(['seeders']))
                    return $this->redirect('/install', prefix: '');
            }
            throw new FailedProcessingException();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
            return $this->view();
        }
    }
    public function redirect(string $url, int $statusCode = 302, array $headers = [], string $prefix = ''): Response
    {
        return parent::redirect($url, $statusCode, $headers, $prefix);
    }

    public function finish(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $this->validatePost(
                data: $request->only([self::TOKEN_NAME]),
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            if (!$this->lock->run(fn (): bool => $this->completeInstallation())) {
                throw new FailedProcessingException("Impossible d'enregistrer la fin de l'installation.");
            }
            return $this->redirect('/install/complete');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = ['message' => $e->getMessage(), 'variant' => 'warning'];
        }
        return $this->view();
    }

    public function migrate(Request $request): Response
    {
        return $this->lock->run(fn (): Response => $this->migrateUnlocked($request));
    }

    private function migrateUnlocked(Request $request): Response
    {
        $values = $request->only([self::TOKEN_NAME]);
        try {

            if (!$this->installer->environment()->has('DATABASE_SET')) {
                throw new FailedProcessingException("Aucune base de données n’a été configurée. Vous ne pouvez pas exécuter les migrations sans base de données.");
            }

            if ($this->installer->environment()->has('MIGRATION_SKIPPED')) {
                throw new FailedProcessingException("Vous avez passé l’étape « Migrations ».");
            }
            if ($this->installer->environment()->has('MIGRATION_DONE')) {
                throw new FailedProcessingException("L’étape « Migrations » est enregistrée comme terminée. Sauf en cas d’erreur, les migrations ont déjà été exécutées précédemment.");
            }
            $this->register_csrf($this->session);
            $this->validatePost(
                data: $values,
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            if ($request->query->has('skip')) {
                // Sans migration, les tables attendues par les seeders n'existent pas :
                // on force aussi le skip de cette étape, comme pour l'admin existant.
                $saved = $this->installer->environment()->merge([
                    'MIGRATION_SKIPPED' => 'true',
                    'SEEDING_SKIPPED' => 'true',
                ])->save();
                if ($saved) {
                    return $this->redirect('/install?step=mailer');
                }
                throw new FailedProcessingException;
            }
            $migrated = $this->installer->migrate();
            if (!$migrated) {
                throw new FailedProcessingException(errors: [
                    'message' => 'Aucune migration en attente.',
                    'variant' => 'info',
                ]);
            }
            $saved = $this->installer->environment()->merge([
                'MIGRATION_DONE' => 'true',
            ])->save();
            return $this->redirect('/install?step=seeders');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['migrate'] = $values;
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = $this->errorsOrMessage($e);
            return $this->view();
        }
    }
    public function seed(Request $request): Response
    {
        return $this->lock->run(fn (): Response => $this->seedUnlocked($request));
    }

    private function seedUnlocked(Request $request): Response
    {
        $values = $request->only([self::TOKEN_NAME]);
        try {
            $this->register_csrf($this->session);
            $this->validatePost(
                data: $values,
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            if ($request->query->has('skip')) {
                $saved = $this->installer->environment()->set('SEEDING_SKIPPED', 'true')->save();
                if ($saved) {
                    return $this->redirect('/install?step=mailer');
                }
                throw new FailedProcessingException;
            }
            $seeded = $this->installer->seed();
            if (!$seeded) {
                throw new FailedProcessingException(errors: [
                    'message' => 'Aucun seeder à exécuter.',
                    'variant' => 'info',
                ]);
            }
            $saved = $this->installer->environment()->set('SEEDING_DONE', 'true')->save();
            if (!$saved) {
                throw new FailedProcessingException;
            }
            return $this->redirect('/install?step=mailer');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['seed'] = $values;
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = $this->errorsOrMessage($e);
            return $this->view();
        }
    }

    public function mail(Request $request): Response
    {
        $step = $this->installer->currentStep();
        if ($step === 'mail' && $this->mailVerification->hasPending()) {
            return $this->renderPendingMailVerification($step);
        }

        $values = $request->only(["use_mail", "driver", "host", "port", "encryption", 'auth', "client_id", 'client_secret', "refresh_token", "tenant_id", "mail_username", "mail_password", "verification_email", self::TOKEN_NAME]);
        try {
            $this->register_csrf($this->session);
            $skip = $values->hasOnly([self::TOKEN_NAME]);
            if ($skip) {
                $this->validatePost(
                    data: $values,
                    only: [self::TOKEN_NAME],
                    rules: [self::TOKEN_NAME => 'required'],
                );
                $saved = $this->installer->environment()->merge(['MAIL_SKIPED' => 'true'])->save();
                if ($saved) {
                    return $this->redirect('/install?step=websocket');
                }
                throw new FailedProcessingException;
            }
            if (!$values->has('driver')) {
                throw new FailedProcessingException;
            }

            $driver = $values['driver'] ?? 'smtp-custom';
            [$only, $rules, $labels] = $this->mailValidationSpec($driver);

            array_push($only, ...['driver', self::TOKEN_NAME, 'verification_email', 'use_mail']);
            $data = $this->validatePost(data: $values, only: $only, rules: $rules, labels: $labels)
                ->except([self::TOKEN_NAME]);

            $this->mailVerification->start(
                fromUsername: $data['mail_username'],
                toEmail: $data['verification_email'],
                driver: $driver,
                mailSettings: $data->toArray(),
                requestedIp: $request->getClientIp(),
            );

            $saved = $this->installer->saveMail($data->toArray());
            if (!$saved) {
                throw new FailedProcessingException;
            }
            return $this->redirect('/install');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['mail'] = $values->except(['client_secret', 'refresh_token', 'mail_password'])->toArray();
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['mail'] = $values->toArray();
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            $this->data['alerts'] = $this->errorsOrMessage($e);
            $this->data['mail'] = $values->except(['client_secret', 'refresh_token', 'mail_password'])->toArray();
            return $this->view();
        }
    }
    /**
     * Étape optionnelle : configuration du serveur WebSocket (temps réel).
     * Un POST avec uniquement le token CSRF signifie « ne pas utiliser ».
     */
    public function websocket(Request $request): Response
    {
        if ($this->installer->currentStep() !== 'websocket') {
            return $this->redirect('/install');
        }

        $values = $request->only(['use_websocket', 'host', 'port', 'allowed_origins', 'public_url', self::TOKEN_NAME]);
        try {
            $this->register_csrf($this->session);

            if ($values->hasOnly([self::TOKEN_NAME])) {
                $this->validatePost(
                    data: $values,
                    only: [self::TOKEN_NAME],
                    rules: [self::TOKEN_NAME => 'required'],
                );
                $saved = $this->installer->environment()->merge(['WEBSOCKET_SKIPPED' => 'true'])->save();
                if ($saved) {
                    return $this->redirect('/install?step=administrator');
                }
                throw new FailedProcessingException;
            }

            $post = $this->validatePost(
                data: $values,
                only: ['use_websocket', 'host', 'port', 'allowed_origins', 'public_url', self::TOKEN_NAME],
                rules: [
                    'host' => 'required|no_sql|no_html',
                    'port' => 'required|numeric|no_sql|no_html',
                    'allowed_origins' => 'no_sql|no_html',
                    'public_url' => 'no_sql|no_html',
                    self::TOKEN_NAME => 'required',
                ],
                labels: [
                    'host' => "L'adresse d'écoute",
                    'port' => 'Le port',
                    'allowed_origins' => 'Les origines autorisées',
                    'public_url' => "L'URL publique",
                ],
            );

            $saved = $this->installer->saveWebsocket($post->except([self::TOKEN_NAME])->toArray());
            if (!$saved) {
                throw new FailedProcessingException;
            }
            return $this->redirect('/install?step=administrator');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            $this->data['websocket'] = $values->toArray();
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            $this->data['websocket'] = $values->toArray();
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException $e) {
            $this->data['alerts'] = $this->errorsOrMessage($e);
            $this->data['websocket'] = $values->toArray();
            return $this->view();
        }
    }

    public function confirmMail(Request $request): Response
    {
        $step = $this->installer->currentStep();
        if (!($step === 'mail' && $this->mailVerification->hasPending())) {
            $this->register_csrf($this->session, 'token');
            return new Response($this->factory->render('install', $this->data));
        }

        $values = $request->only(["verification_code", self::TOKEN_NAME]);
        try {
            $this->register_csrf($this->session);
            $data = $this->validatePost(
                data: $values,
                rules: [
                    self::TOKEN_NAME => 'required',
                    'verification_code' => 'required|numeric',
                ],
                labels: ['verification_code' => 'Le code de vérification'],
            );

            $verified = $this->mailVerification->confirm((string) $data['verification_code']);
            if (!$verified) {
                throw new InputErrorException(errors: ['verification_code' => 'Le code saisi est incorrect.']);
            }

            $this->installer->environment()->set('MAIL_SET', 'true')->save();
            return $this->redirect('/install?step=websocket');
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
            return $this->view();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()[0], 'variant' => 'warning'];
            return $this->view();
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            $this->data['alerts'] = $this->errorsOrMessage($e);
            return $this->view();
        }
    }

    public function resendMailVerificationCode(Request $request): Response
    {
        if (!$request->isJson()) {
            throw new FailedProcessingException("La méthode utilisé est non autorisée pour cette requête!");
        }
        $step = $this->installer->currentStep();
        if (!($step === 'mail' && $this->mailVerification->hasPending())) {
            throw new FailedProcessingException("Aucune demande de vérification active.");
        }
        try {
            $this->register_csrf($this->session);
            $this->validatePost(data: $request->all());

            $from = $this->installer->mailFromAddress();
            if (!$from) {
                throw new InputErrorException();
            }

            $this->mailVerification->resend($from);
            $this->attemptsGuard->hit(
                self::TOKEN_NAME,
                self::MAX_ATTEMPTS,
                self::ATTEMPTS_WINDOW,
                'Trop de demandes, réessayer après %d minutes.',
            );

            return $this->jsonResponse([
                "message" => "Le code a été renvoyé et la durée d'expiration a été renouvlée",
                "success" => true,
            ]);
        } catch (InvalidCredentianlsException $e) {
            return $this->jsonResponse(["errors" => $e->getErrors(), "success" => false]);
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            return $this->jsonResponse(["errors" => $this->rawErrorsOrMessage($e), "success" => false]);
        }
    }

    public function ChangeVerificationMail(Request $request): Response
    {
        if (!$request->isJson()) {
            throw new FailedProcessingException("La méthode utilisé est non autorisée pour cette requête!");
        }
        $step = $this->installer->currentStep();
        if (!($step === 'mail' && $this->mailVerification->hasPending())) {
            throw new FailedProcessingException("Aucune demande de vérification active.");
        }

        $data = $request->json();
        $data[self::TOKEN_NAME] = $request->query('token');
        try {
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $data,
                only: ["verification_email", self::TOKEN_NAME],
                rules: ["verification_email" => 'required|email|no_sql|no_html'],
                labels: ["verification_email" => "l'adresse de verification"],
            );

            $from = $this->installer->mailFromAddress();
            if (!$from) {
                throw new InputErrorException();
            }

            $this->mailVerification->changeEmail($from, $validated['verification_email']);
            $this->attemptsGuard->hit(
                self::TOKEN_NAME,
                self::MAX_ATTEMPTS,
                self::ATTEMPTS_WINDOW,
                'Trop de demandes, réessayer après %d minutes.',
            );

            return $this->jsonResponse([
                "message" => "Le code a été envoyé vers la nouvelle adresse, la durée d'expiration a été renouvlée",
                "success" => true,
            ]);
        } catch (InvalidCredentianlsException $e) {
            return $this->jsonResponse(["errors" => $e->getErrors(), "success" => false]);
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            return $this->jsonResponse(["errors" => $this->rawErrorsOrMessage($e), "success" => false]);
        }
    }

    public function createAdministrator(Request $request): Response
    {
        return $this->lock->run(fn (): Response => $this->createAdministratorUnlocked($request));
    }

    private function createAdministratorUnlocked(Request $request): Response
    {
        try {
            $data = $request->json();
            $data[self::TOKEN_NAME] = $request->query('token');
            if (!$request->isJson()) {
                throw new FailedProcessingException("Le type utilisé est non autorisée pour cette requête!");
            }
            if (!$this->installer->isDatabaseReady()) {
                throw new FailedProcessingException("Vous devez configurer les étapes de 'Base de données' et 'Migration' avant de créer un compte!");
            }
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $data,
                only: ['confirm_password', 'email', 'name', 'password', 'phone', 'username', self::TOKEN_NAME],
                rules: [
                    "name" => 'required|string|no_sql|no_html',
                    "email" => 'required|email|no_sql|no_html',
                    "username" => 'required|username|no_sql|no_html',
                    "phone" => 'phone|no_sql|no_html',
                    'password' => 'required|strong_password|min:8|no_sql|no_html',
                    'confirm_password' => 'required|confirm:password|no_sql|no_html',
                ],
                labels: ["confirm_password" => 'Confirmation du mot de passe'],
            );

            if (!$this->installer->isDatabaseReady()) {
                throw new FailedProcessingException;
            }

            $this->adminAccounts->create($validated->except([self::TOKEN_NAME]));

            if (!$this->completeInstallation()) {
                throw new FailedProcessingException("Impossible d'enregistrer les données!");
            }

            return $this->jsonResponse([
                "message" => "Le compte administrateur a été créé avec succès",
                "success" => true,
                "redirect" => '/install/complete',
            ]);
        } catch (InvalidCredentianlsException $e) {
            return $this->jsonResponse(["errors" => ['general' => $e->getErrors()], "success" => false]);
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            return $this->jsonResponse(["errors" => $this->rawErrorsOrMessage($e, 'general'), "success" => false]);
        }
    }

    public function createAdminCredentials(Request $request): Response
    {
        return $this->lock->run(fn (): Response => $this->createAdminCredentialsUnlocked($request));
    }

    private function createAdminCredentialsUnlocked(Request $request): Response
    {
        if (!$request->isJson()) {
            throw new FailedProcessingException("Le type utilisé est non autorisée pour cette requête!");
        }
        $data = $request->json();
        $data[self::TOKEN_NAME] = $request->query('token');
        try {
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $data,
                only: ['email', 'password', self::TOKEN_NAME],
                rules: [
                    "email" => 'required|email|no_sql|no_html',
                    'password' => 'required|min:8|max:120|no_sql|no_html',
                ],
            );

            if (!$this->installer->isDatabaseReady()) {
                throw new FailedProcessingException;
            }

            $checked = $this->adminAccounts->verifyCredentials($validated['email'], $validated['password']);
            $this->attemptsGuard->hit(
                self::TOKEN_NAME,
                self::MAX_ATTEMPTS,
                self::ATTEMPTS_WINDOW,
                'Trop de tentatives invalides, réessayer après %d minutes. Vous pouvez toutefois recommencer la création du compte',
            );

            if (!$checked) {
                throw new FailedProcessingException('Mot de passe incorrect!');
            }

            if (!$this->completeInstallation()) {
                throw new FailedProcessingException("Impossible d'enregistrer les données!");
            }

            return $this->jsonResponse([
                "message" => "Vérification avec succès",
                "success" => true,
                "redirect" => '/install/complete',
            ]);
        } catch (InvalidCredentianlsException $e) {
            return $this->jsonResponse(["errors" => ['general' => $e->getErrors()], "success" => false]);
        } catch (EnvironmentException | FailedProcessingException | \RuntimeException | \Exception $e) {
            return $this->jsonResponse(["errors" => $this->rawErrorsOrMessage($e, 'general'), "success" => false]);
        }
    }
    public function clearAdministrator(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $this->validatePost(
                data: $request->only([self::TOKEN_NAME]),
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            if (!$this->installer->isDatabaseReady()) {
                throw new FailedProcessingException;
            }
            $this->lock->run(function (): void {
                $this->adminAccounts->clear();
            });
            return $this->jsonResponse(['success' => true, 'redirect' => '/install?step=administrator']);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(['success' => false, 'errors' => ['general' => $e instanceof InvalidCredentianlsException ? $e->getErrors()[0] : 'Jeton CSRF invalide.']], 403);
        } catch (Throwable $e) {
            return $this->jsonResponse(['success' => false, 'errors' => ['general' => $e->getMessage()]], 500);
        }
    }

    public function resetRequest(Request $request): Response
    {
        try {
            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $request->request->all(),
                only: [self::TOKEN_NAME, 'confirm_reset', 'independent_services'],
                rules: [
                    self::TOKEN_NAME => 'required',
                    'confirm_reset' => 'required|in:1',
                    'independent_services' => 'required|in:keep,remove',
                ],
            );
            if (!$this->reset(['database'], $validated['independent_services'] === 'remove')) {
                throw new FailedProcessingException("Impossible de réinitialiser la base de données.");
            }
            return $this->redirect('/install?step=database');
        } catch (Throwable $e) {
            $this->data['alerts'] = ['message' => [$e->getMessage()], 'variant' => 'warning'];
            return $this->view();
        }
    }
    public function reset(array $steps = [], bool $removeIndependentServices = false): bool
    {
        return $this->lock->run(function () use ($steps, $removeIndependentServices): bool {
            return $this->installer->reset($steps, $removeIndependentServices);
        });
    }

    private function completeInstallation(): bool
    {
        if (!$this->installer->complete()) {
            return false;
        }
        $this->session->setTemp(InstallationAccessManager::COMPLETION_KEY, true, 600);
        return true;
    }
    private function renderPendingMailVerification(string $step): Response
    {
        $this->data['step'] = $step;
        $this->data['mailVerificationPending'] = true;
        $this->data['verification_email'] = $this->mailVerification->pendingEmail();
        $this->register_csrf($this->session, 'token');
        return new Response($this->factory->render('install', $this->data));
    }

    /**
     * @return array{0: list<string>, 1: array<string,string>, 2: array<string,string>}
     */
    private function mailValidationSpec(string $driver): array
    {
        $only = match ($driver) {
            'smtp-custom' => ['host', 'port', 'mail_username', 'mail_password', 'encryption', 'auth'],
            'smtp-gmail' => ['mail_username', 'mail_password'],
            'smtp-gmail-oauth2' => ['mail_username', 'client_id', 'client_secret', 'refresh_token'],
            'smtp-outlook-oauth2' => ['mail_username', 'tenant_id', 'client_id', 'client_secret', 'refresh_token'],
            default => [],
        };

        $rules = match ($driver) {
            'smtp-custom' => [
                'host' => 'required|no_sql|no_html',
                'encryption' => 'in:tls,ssl,none|no_sql|no_html',
                'auth' => 'required|in:plain,login,none|no_sql|no_html',
                'port' => 'required|numeric|no_sql|no_html',
            ],
            'smtp-gmail' => ['mail_password' => 'required|no_sql|no_html'],
            'smtp-outlook-oauth2' => ['tenant_id' => 'required|no_sql|no_html'],
            default => [],
        };
        $rules += [
            'driver' => 'required|in:smtp-custom,smtp-gmail,smtp-gmail-oauth2,smtp-outlook-oauth2|no_sql|no_html',
            'mail_username' => 'required|no_sql|no_html',
            'verification_email' => 'required|email|no_sql|no_html',
        ];

        $labels = match ($driver) {
            'smtp-custom' => [
                'host' => "Le nom d'hôte",
                'port' => 'Le numéro de port',
                'encryption' => 'Le chiffrement',
                'auth' => "L'authentification",
            ],
            'smtp-gmail' => ['mail_password' => 'Mot de passe / secret '],
            'smtp-gmail-oauth2' => ['client_id' => '', 'client_secret' => '', 'refresh_token' => ''],
            'smtp-outlook-oauth2' => ['tenant_id' => '', 'client_id' => '', 'client_secret' => '', 'refresh_token' => ''],
            default => [],
        };
        $labels += [
            'driver' => 'Le service',
            'verification_email' => 'Email de vérification',
            'mail_username' => 'Utilisateur / adresse',
        ];

        if ($driver === 'smtp-gmail-oauth2' || $driver === 'smtp-outlook-oauth2') {
            $rules += [
                'client_secret' => 'required|no_sql|no_html',
                'refresh_token' => 'required|no_sql|no_html',
                'client_id' => 'required|no_sql|no_html',
            ];
            $labels += [
                'client_secret' => ' Client secret',
                'refresh_token' => 'Refresh token',
                'client_id' => 'Client ID',
            ];
        }
        if ($driver === 'smtp-outlook-oauth2') {
            $rules += ['tenant_id' => 'required'];
            $labels += ['tenant_id' => 'Tenant ID'];
        }

        return [$only, $rules, $labels];
    }

    /**
     * @return array{message: string, variant: string}
     */
    private function errorsOrMessage(Throwable $e): array
    {
        if (method_exists($e, 'getErrors') && !empty($e->getErrors())) {
            return $e->getErrors();
        }
        return ['message' => $e->getMessage(), 'variant' => 'warning'];
    }

    private function rawErrorsOrMessage(Throwable $e, ?string $fallbackKey = null): array
    {
        if (method_exists($e, 'getErrors') && !empty($e->getErrors())) {
            return $e->getErrors();
        }
        return $fallbackKey ? [$fallbackKey => $e->getMessage()] : [$e->getMessage()];
    }
}
