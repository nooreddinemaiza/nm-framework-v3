<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RespondsWithSettingsErrors;
use App\Controllers\Controller;
use App\Models\User;
use App\Services\Installation\ServiceInstallationService;
use Core\Database\Connection;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\RegistryException;
use Core\Services\Registry\ServicePackageInstaller;
use Throwable;

final class ServicesController extends Controller
{
    use RespondsWithSettingsErrors;

    private const LEGACY_APP_SERVICE_IDS = [
        'translation',
        'messaging',
        'sales-service',
        'online-payments',
        'social-auth',
        'articles',
        'page-management',
        'global-search',
    ];

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly Connection $connection,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(bool $discovery = false): Response
    {
        $user = $this->requireSuperAdmin();
        $this->register_csrf($this->session, 'token');
        $csrfManager = new \Core\Security\CsrfTokenManager($this->session, 'csrf_token');
        $independentServices = app()->get(IndependentServiceManager::class);
        $enabledIndependentIds = array_fill_keys($independentServices->enabledIds(), true);
        $catalog = app()->get(CatalogManager::class);
        $registrySettings = app()->config('service.registry', []);
        $registryEnabled = is_array($registrySettings)
            && filter_var($registrySettings['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $csrfToken = $csrfManager->generateToken();
        $configurationMessage = $this->session->getFlashMessages('service_configuration')[0] ?? '';
        $configurationVariant = $this->session->getFlashMessages('service_configuration_variant')[0] ?? 'success';
        $serviceConfigurationIds = [];
        $serviceConfigurationViews = [];
        foreach (array_keys($enabledIndependentIds) as $serviceId) {
            $viewName = 'partials.dashboard.service-configurations.' . $serviceId;
            if (!$this->factory->exists($viewName)) {
                continue;
            }

            $serviceConfigurationIds[] = $serviceId;
            $serviceConfigurationViews[] = $this->factory->render($viewName, [
                'csrf_token' => $csrfToken,
                'configuration_message' => $configurationMessage,
                'configuration_variant' => $configurationVariant,
            ]);
        }
        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => $discovery ? 'Découvrir des services' : 'Gestion des services',
            'service_discovery' => $discovery,
            'csrf_token' => $csrfToken,
            'service_configuration_ids' => $serviceConfigurationIds,
            'service_configuration_views' => $serviceConfigurationViews,
            'service_configuration_message' => $configurationMessage,
            'service_configuration_variant' => $configurationVariant,
            'services' => [],
            'registry_enabled' => $registryEnabled,
            'registry_last_sync' => $catalog->metadata()['last_successful_sync'] ?? null,
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.services',
            'activeNavTab' => 'services',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => $discovery ? 'Découvrir des services' : 'Gestion des services'],
            ],
        ]));
    }

    public function syncServiceRegistry(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $this->validatePost(
                $request->request->all(),
                only: [self::TOKEN_NAME],
                rules: [self::TOKEN_NAME => 'required'],
            );
            $snapshot = app()->get(CatalogManager::class)->synchronize();
            $this->session->addFlash(
                'message',
                sprintf('Catalogue synchronisé : %d service(s) disponible(s).', count($snapshot['index']['services']))
            );
            $this->session->addFlash('alertVariant', 'success');
        } catch (Throwable $exception) {
            $this->session->addFlash('message', $exception->getMessage());
            $this->session->addFlash('alertVariant', 'danger');
        }

        return Response::redirect('/dashboard/settings/services');
    }

    public function manageRegistryService(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $validated = $this->validatePost(
                $request->request->all(),
                only: ['action', 'service', self::TOKEN_NAME],
                rules: [
                    'action' => 'required|in:install,update,enable,disable,remove,migrate',
                    'service' => 'required|max:64|no_sql|no_html',
                    self::TOKEN_NAME => 'required',
                ],
            );
            $action = (string) $validated['action'];
            $serviceId = (string) $validated['service'];
            if (preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $serviceId) !== 1) {
                throw new RegistryException('L’identifiant du service est invalide.');
            }

            $services = app()->get(IndependentServiceManager::class);
            if ($action === 'enable') {
                $services->enable($serviceId);
            } elseif ($action === 'disable') {
                $services->disable($serviceId);
            } elseif ($action === 'remove') {
                $services->remove($serviceId);
            } elseif ($action === 'migrate') {
                $result = app()->get(\Core\Services\Registry\IndependentServiceMigrationManager::class)
                    ->migrate($serviceId);
                $this->session->addFlash(
                    'message',
                    sprintf(
                        'Service préparé : %d migration(s), %d seeder(s).',
                        count($result['migrations']),
                        count($result['seeders'])
                    )
                );
                $this->session->addFlash('alertVariant', 'success');

                return Response::redirect('/dashboard/settings/services');
            } else {
                $snapshot = app()->get(CatalogManager::class)->current();
                $manifest = $snapshot['manifests'][$serviceId] ?? null;
                if (!is_array($manifest)) {
                    throw new RegistryException('Le service est absent du catalogue local; synchronisez le registre.');
                }
                $installer = app()->get(ServicePackageInstaller::class);
                if ($action === 'install') {
                    $installer->install($manifest);
                } else {
                    $installer->upgrade($manifest, $services);
                }
            }

            $this->session->addFlash('message', 'L’opération sur le service a été exécutée.');
            $this->session->addFlash('alertVariant', 'success');
        } catch (Throwable $exception) {
            $this->session->addFlash('message', $exception->getMessage());
            $this->session->addFlash('alertVariant', 'danger');
        }

        return Response::redirect('/dashboard/settings/services');
    }

    public function update(Request $request): Response
    {
        $this->requireSuperAdmin();

        try {
            if (!$request->isJson()) {
                throw new \Core\Exceptions\Http\FailedProcessingException(
                    'Le type utilisé est non autorisé pour cette requête!'
                );
            }

            $this->register_csrf($this->session);
            $validated = $this->validatePost(
                data: $request->json(),
                only: ['service', 'enabled', 'delete_data', self::TOKEN_NAME],
                rules: [
                    'service' => 'required|max:80|no_sql|no_html',
                    'enabled' => 'required|in:0,1',
                    'delete_data' => 'required|in:0,1',
                    self::TOKEN_NAME => 'required',
                ],
            );

            $serviceId = (string) $validated['service'];
            $enabled = $validated['enabled'] === '1';
            if ($enabled && in_array($serviceId, self::LEGACY_APP_SERVICE_IDS, true)) {
                throw new RegistryException(
                    "Le service App historique [{$serviceId}] ne peut plus être activé; utilisez le catalogue distant."
                );
            }

            $service = (new ServiceInstallationService($this->connection))->update(
                $serviceId,
                $enabled,
                $validated['delete_data'] === '1',
            );

            return $this->settingsSuccess('Le service a été mis à jour.', ['service' => $service]);
        } catch (Throwable $e) {
            return $this->settingsFailure($e);
        }
    }

    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }

        return $user;
    }

}
