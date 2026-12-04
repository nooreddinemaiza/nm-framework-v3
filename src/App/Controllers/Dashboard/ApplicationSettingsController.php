<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RequiresSuperAdmin;
use App\Controllers\Concerns\RespondsWithSettingsErrors;
use App\Services\Settings\ApplicationSettingsService;
use App\Services\Installation\ConsoleCredentialsManager;
use App\Services\Installation\InstallationLock;
use App\Services\Installation\InstallationThrottle;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReader;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Http\UploadedFile;
use Core\Logging\LoggerInterface;
use Core\Support\Asset\AssetServer;
use Core\View\ViewFactory;
use Throwable;

/**
 * Page « Application » du tableau de bord : variables APP_* et SESSION_*.
 * Valide les entrées HTTP, délègue à ApplicationSettingsService.
 */
final class ApplicationSettingsController extends \App\Controllers\Controller
{
    use RespondsWithSettingsErrors;
    use RequiresSuperAdmin;

    private const VIEW = 'dashboard.app-settings';

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly ApplicationSettingsService $application,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(): Response
    {
        $this->register_csrf($this->session, 'token');

        $user = $this->requireSuperAdmin();
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');
        $credentials = new ConsoleCredentialsManager(app()->environment());
        $feedback = $this->session->pullTemp('console.credentials.feedback');
        $logoFeedback = $this->session->pullTemp('application.logo.feedback');

        $data = array_merge([
            'title' => "Configuration De L'Application",
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => self::VIEW,
            'activeNavTab' => 'application',
            'showHome' => true,
            'can_manage_console_credentials' => $user->isSuper(),
            'console_credentials' => [
                'username' => $credentials->username(),
                'updated_at' => $credentials->updatedAt(),
            ],
            'credentialFeedback' => is_array($feedback) ? $feedback : null,
            'application_logo_feedback' => is_array($logoFeedback) ? $logoFeedback : null,
            'breadcrumbs' => [
                ['label' => 'Application'],
            ],
        ], $this->application->viewData());

        return new Response($this->factory->renderWithLayout('app', 'dashboard', $data));
    }

    public function rotateConsoleCredentials(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        if (!$user->isSuper()) {
            throw new \RuntimeException('Cette opération est réservée au super administrateur.');
        }
        try {
            $this->register_csrf($this->session);
            $post = $this->validatePost(
                $request->request->all(),
                ['current_password', 'new_username', self::TOKEN_NAME],
                [
                    'current_password' => 'required',
                    'new_username' => 'max:120',
                    self::TOKEN_NAME => 'required',
                ],
            );
            if (!$user->verifyPassword((string) $post['current_password'])) {
                throw new \RuntimeException('Mot de passe super administrateur incorrect.');
            }

            $environment = app()->environment();
            $logger = app()->get(\Core\Logging\LoggerInterface::class);
            $credentials = new ConsoleCredentialsManager($environment, $logger);
            $lock = new InstallationLock(ROOT_DIR . '/storage/framework/install.lock');
            $throttle = new InstallationThrottle(ROOT_DIR . '/storage/framework/install_throttle.json', $logger);
            $result = $lock->run(function () use ($credentials, $throttle, $post): array {
                $newUsername = trim((string) ($post['new_username'] ?? ''));
                if ($newUsername !== '') {
                    $credentials->rename($newUsername);
                }
                $rotated = $credentials->rotate();
                $throttle->clear();
                return $rotated;
            });
            $this->session->setTemp('console.credentials.feedback', ['credentials' => $result], 600);
        } catch (\Throwable $e) {
            $this->session->setTemp('console.credentials.feedback', ['error' => $e->getMessage()], 600);
        }
        return $this->redirect('/dashboard/settings/application');
    }

    public function save(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            $data = $this->jsonInput($request);

            $validated = $this->validatePost(
                data: $data,
                only: [
                    'name', 'slogan', 'url', 'timezone', 'environment', 'debug', 'cache',
                    'session_lifetime', 'session_idle_timeout', 'session_same_site',
                    'session_secure_cookie', 'session_domain', 'public_views_version',
                ],
                rules: [
                    'name' => 'required|min:3|max:150|no_sql|no_html',
                    'slogan' => 'required|min:3|max:200|no_sql|no_html',
                    'url' => 'required|url|no_sql|no_html',
                    'timezone' => 'required|timezone|no_sql|no_html',
                    'environment' => 'required|in:local,staging,production',
                    'session_lifetime' => 'required|numeric',
                    'session_idle_timeout' => 'required|numeric',
                    'session_same_site' => 'required|in:Lax,Strict,None',
                    'session_domain' => 'max:253|no_sql|no_html',
                    'public_views_version' => 'required|in:v1,v2',
                ],
                labels: [
                    'name' => "Le nom de l'application",
                    'slogan' => 'Le slogan',
                    'url' => "L'URL",
                    'timezone' => 'Le fuseau horaire',
                    'environment' => "L'environnement",
                    'session_lifetime' => 'La durée de session',
                    'session_idle_timeout' => "Le délai d'inactivité",
                    'session_same_site' => 'SameSite',
                    'session_domain' => 'Le domaine de session',
                ],
            );

            $result = $this->application->save($validated->except([self::TOKEN_NAME])->toArray());

            return $this->settingsSuccess(
                "Les variables de l'application ont été enregistrées.",
                ['warnings' => $result['warnings']],
            );
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    public function uploadLogo(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        $filesInterface = null;
        $storedFilename = null;
        $logoSaved = false;

        try {
            $this->validatePost(
                $request->request->all(),
                [self::TOKEN_NAME],
                [self::TOKEN_NAME => 'required'],
            );

            $upload = $request->files->file('logo');
            if (is_array($upload) || !$upload instanceof UploadedFile || !$upload->isValid()) {
                throw new \Core\Exceptions\InputErrorException(errors: [
                    'logo' => 'Sélectionnez une image valide à téléverser.',
                ]);
            }
            if ($upload->getSize() <= 0 || $upload->getSize() > 5 * 1024 * 1024) {
                throw new \Core\Exceptions\InputErrorException(errors: [
                    'logo' => 'Le logo doit peser entre 1 octet et 5 Mo.',
                ]);
            }

            /** @var FileInterface $filesInterface */
            $filesInterface = app()->get(FileInterface::class);
            $filesInterface->setPath('image', 'public/assets/images');
            $assetServer = new AssetServer($filesInterface, app()->get(FileReader::class));
            $filename = 'application-logo-' . bin2hex(random_bytes(12));
            $stored = $assetServer->storeImage($upload, 'image', $filename);
            $storedFilename = (string) ($stored['stored_name'] ?? '');
            if ($storedFilename === '') {
                throw new \Core\Exceptions\Http\FailedProcessingException(
                    'Le fichier du logo n’a pas été enregistré correctement.'
                );
            }

            $previousFilename = $this->application->uploadedLogoFilename();
            $this->application->saveLogo('/assets/image/' . $storedFilename);
            $logoSaved = true;

            if ($previousFilename !== null && $previousFilename !== $storedFilename) {
                $this->removeLogoFile($filesInterface, $previousFilename);
            }
            $this->session->setTemp('application.logo.feedback', [
                'success' => 'Le logo de l’application a été mis à jour.',
            ], 600);
        } catch (Throwable $exception) {
            if (!$logoSaved && $storedFilename !== null && $filesInterface instanceof FileInterface) {
                $this->removeLogoFile($filesInterface, $storedFilename);
            }

            $message = $exception->getMessage();
            if ($exception instanceof \Core\Exceptions\InputErrorException) {
                $messages = [];
                foreach ($exception->getErrors() as $errors) {
                    foreach ((array) $errors as $error) {
                        if (is_string($error) && $error !== '') {
                            $messages[] = $error;
                        }
                    }
                }
                if ($messages !== []) {
                    $message = implode(' ', $messages);
                }
            }

            $this->session->setTemp('application.logo.feedback', ['error' => $message], 600);
        }

        return $this->redirect('settings/application');
    }

    private function removeLogoFile(FileInterface $files, string $filename): void
    {
        try {
            if (!$files->delete('image', $filename)) {
                app()->get(LoggerInterface::class)->warning(
                    'Impossible de supprimer un ancien fichier de logo.',
                    ['filename' => $filename],
                );
            }
        } catch (Throwable $exception) {
            app()->get(LoggerInterface::class)->warning(
                'Échec du nettoyage d’un fichier de logo.',
                ['filename' => $filename, 'error' => $exception->getMessage()],
            );
        }
    }
}