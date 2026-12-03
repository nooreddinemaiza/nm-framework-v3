<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Controller;
use App\Models\User;
use Core\Http\Request;
use Core\Http\Response;
use Core\Services\Registry\CatalogManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\Services\Registry\RegistryException;
use Core\Services\Registry\ServicePackageInstaller;
use Core\Services\Registry\IndependentServiceMigrationManager;

/**
 * API Controller for service registry management.
 * Provides JSON endpoints for listing and managing registry services (install, enable, disable, remove, migrate, rollback).
 */
final class ServicesController extends Controller
{
    public function __construct(
        private readonly CatalogManager $catalog,
        private readonly IndependentServiceManager $serviceManager,
        private readonly ServicePackageInstaller $installer,
        private readonly IndependentServiceMigrationManager $migrationManager,
        private readonly \Core\Http\Session\Session $session
    ) {
    }

    /**
     * List services with pagination and filtering.
     *
     * @param Request $request
     * @return Response JSON response with paginated services
     */
    public function index(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        $input = $request->all();

        // Pagination params
        $page = max(1, (int) ($input['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($input['per_page'] ?? 6)));

        // Filtering params
        $filter = (string) ($input['filter'] ?? '');
        $search = (string) ($input['search'] ?? '');
        $installedOnly = filter_var($input['installed_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $statusFilter = (string) (
            $input['status'] ?? ($installedOnly ? 'installed' : 'all')
        ); // all, installed, not_installed, enabled, disabled
        // Get catalog snapshot
        $snapshot = $this->catalog->current();
        if ($snapshot === null) {
            $snapshot = [
                'index' => ['services' => []],
                'manifests' => [],
            ];
        }

        // Get installed services
        $installedServices = $this->serviceManager->installed();
        $installedById = [];
        foreach ($installedServices as $service) {
            $installedById[$service->id] = $service;
        }
        $enabledIds = array_flip($this->serviceManager->enabledIds());

        // Build services list
        $catalogServiceIds = [];
        $services = [];

        // First, catalog services
        foreach ($snapshot['index']['services'] ?? [] as $entry) {
            $serviceId = $entry['id'];
            $catalogServiceIds[$serviceId] = true;
            $manifest = $snapshot['manifests'][$serviceId] ?? [];
            $installedService = $installedById[$serviceId] ?? null;

            $service = $this->buildServiceData(
                $serviceId,
                $manifest,
                $installedService,
                isset($enabledIds[$serviceId])
            );

            // Apply search filter
            if ($search !== '' && !$this->matchesSearch($service, $search)) {
                continue;
            }

            // Apply status filter
            if (!$this->matchesStatusFilter($service, $statusFilter)) {
                continue;
            }

            $services[] = $service;
        }

        // Then, installed services not in catalog (local only)
        foreach ($installedById as $id => $installedService) {
            if (isset($catalogServiceIds[$id])) {
                continue;
            }

            $service = [
                'id' => $id,
                'name' => $installedService->name,
                'description' => $installedService->manifest['description'] ?? '',
                'version' => $installedService->version,
                'installed_version' => $installedService->version,
                'enabled' => isset($enabledIds[$id]),
                'installed' => true,
                'update_available' => false,
                'has_migrations' => $installedService->components['migrations'] ?? false,
                'has_seeders' => $installedService->components['seeders'] ?? false,
                'repository' => $installedService->manifest['repository'] ?? null,
                'last_sync' => $snapshot['metadata']['last_successful_sync'] ?? null,
            ];

            // Apply search filter
            if ($search !== '' && !$this->matchesSearch($service, $search)) {
                continue;
            }

            // Apply status filter
            if (!$this->matchesStatusFilter($service, $statusFilter)) {
                continue;
            }

            $services[] = $service;
        }

        if ($installedOnly) {
            $services = array_filter($services, static fn(array $service): bool => $service['installed'] === true);
        }

        // Reset array keys after filtering
        $services = array_values($services);

        // Calculate pagination
        $total = count($services);
        $totalPages = (int) ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;
        $paginatedServices = array_slice($services, $offset, $perPage);

        // Get available status values for filters
        $statusValues = ['all', 'installed', 'not_installed', 'enabled', 'disabled'];
        return $this->jsonResponse([
            'success' => true,
            'data' => [
                'services' => $paginatedServices,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => $totalPages,
                ],
                'filters' => ['status' => $statusValues],
            ],
        ]);
    }
    private function requireSuperAdmin(): User
    {
        $user = app()->user();
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }

        return $user;
    }
    /**
     * Perform an action on a service (install, enable, disable, remove, update, migrate, rollback, view-on-github).
     */
    public function action(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $validated = $this->validatePost(
                data: $request->json(),
                only: ['action', 'service', self::TOKEN_NAME],
                rules: [
                    'action' => 'required|in:install,update,enable,disable,remove,migrate,rollback,view-on-github',
                    'service' => 'required|max:64|no_sql|no_html',
                    self::TOKEN_NAME => 'required',
                ],
            );

            $action = (string) $validated['action'];
            $serviceId = (string) $validated['service'];

            // Validate service ID format
            if (preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $serviceId) !== 1) {
                throw new RegistryException('L\'identifiant du service est invalide.');
            }

            $result = $this->executeAction($action, $serviceId, $user);

            return $this->jsonResponse([
                'success' => true,
                'message' => $result['message'],
                'data' => $result['data'] ?? [],
            ]);
        } catch (\Throwable $e) {
            return $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Synchronize the service registry catalog.
     */
    public function sync(Request $request): Response
    {
        $user = $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $validated = $this->validatePost(
                data: $request->json(),
                only: [self::TOKEN_NAME],
                rules: [
                    self::TOKEN_NAME => 'required',
                ],
            );

            $snapshot = $this->catalog->synchronize();
            $count = count($snapshot['index']['services'] ?? []);

            return $this->jsonResponse([
                'success' => true,
                'message' => "Catalogue synchronisé : {$count} service(s) disponible(s).",
                'data' => [
                    'service_count' => $count,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get detailed information about a specific service.
     */
    public function show(Request $request): Response
    {
        $user = $this->requireSuperAdmin();

        $input = $request->all();
        $serviceId = (string) ($request->attributes->get('id') ?? $input['id'] ?? '');

        if (!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $serviceId)) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'Identifiant de service invalide.',
            ], 400);
        }

        // Get catalog snapshot
        $snapshot = $this->catalog->current();
        if ($snapshot === null) {
            return $this->jsonResponse([
                'success' => true,
                'message' => 'Catalogue non disponible.',
                'data' => null,
            ]);
        }

        $manifest = $snapshot['manifests'][$serviceId] ?? [];
        if (empty($manifest)) {
            // Check if it's an installed local service
            $installedServices = $this->serviceManager->installed();
            foreach ($installedServices as $service) {
                if ($service->id === $serviceId) {
                    return $this->jsonResponse([
                        'success' => true,
                        'data' => [
                            'id' => $serviceId,
                            'name' => $service->name,
                            'description' => $service->manifest['description'] ?? '',
                            'version' => $service->version,
                            'enabled' => $this->serviceManager->isEnabled($serviceId),
                            'installed' => true,
                            'repository' => $service->manifest['repository'] ?? null,
                            'service_url' => $this->serviceUrl($service->manifest),
                            'update_available' => false,
                            'has_migrations' => $service->components['migrations'] ?? false,
                            'has_seeders' => $service->components['seeders'] ?? false,
                            'manifest' => $service->manifest,
                            'components' => $service->components,
                        ],
                    ]);
                }
            }

            return $this->jsonResponse([
                'success' => false,
                'message' => 'Service non trouvé.',
            ], 404);
        }

        $installedService = null;
        foreach ($this->serviceManager->installed() as $s) {
            if ($s->id === $serviceId) {
                $installedService = $s;
                break;
            }
        }

        $enabledIds = array_flip($this->serviceManager->enabledIds());

        return $this->jsonResponse([
            'success' => true,
            'data' => $this->buildServiceData(
                $serviceId,
                $manifest,
                $installedService,
                isset($enabledIds[$serviceId])
            ),
        ]);
    }

    /**
     * Migrate a service's database schema.
     */
    public function migrateService(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $validated = $this->validatePost(
                data: $request->json(),
                only: ['service', 'dry_run', self::TOKEN_NAME],
                rules: [
                    'service' => 'required|max:64|no_sql|no_html',
                    'dry_run' => 'nullable|in:0,1',
                    self::TOKEN_NAME => 'required',
                ],
            );

            $serviceId = (string) $validated['service'];
            $dryRun = ($validated['dry_run'] ?? '0') === '1';

            if (!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $serviceId)) {
                throw new RegistryException('L\'identifiant du service est invalide.');
            }

            if ($dryRun) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => 'Vérification des migrations…',
                    'data' => ['dry_run' => true],
                ]);
            }

            // Get migration count
            try {
                $result = $this->migrationManager->migrate($serviceId);
                return $this->jsonResponse([
                    'success' => true,
                    'message' => sprintf(
                        'Service préparé : %d migration(s), %d seeder(s).',
                        count($result['migrations']),
                        count($result['seeders'])
                    ),
                    'data' => [
                        'migrations' => $result['migrations'],
                        'seeders' => $result['seeders'],
                    ],
                ]);
            } catch (RegistryException $e) {
                return $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 400);
            }
        } catch (\Throwable $e) {
            return $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Rollback a service's database migrations.
     */
    public function rollbackService(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->register_csrf($this->session);

        try {
            $validated = $this->validatePost(
                data: $request->json(),
                only: ['service', self::TOKEN_NAME],
                rules: [
                    'service' => 'required|max:64|no_sql|no_html',
                    self::TOKEN_NAME => 'required',
                ],
            );

            $serviceId = (string) $validated['service'];

            if (!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $serviceId)) {
                throw new RegistryException('L\'identifiant du service est invalide.');
            }

            $migrations = $this->migrationManager->rollback($serviceId);

            return $this->jsonResponse([
                'success' => true,
                'message' => "Migrations annulées : " . count($migrations) . " fichier(s).",
                'data' => [
                    'migrations' => $migrations,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Build service data array with all relevant information.
     */
    private function buildServiceData(
        string $serviceId,
        array $manifest,
        ?\Core\Services\IndependentServiceDefinition $installedService,
        bool $isEnabled
    ): array {
        return [
            'id' => $serviceId,
            'name' => $manifest['name'] ?? '',
            'description' => $manifest['description'] ?? '',
            'version' => $manifest['version'] ?? '',
            'installed' => $installedService !== null,
            'installed_version' => $installedService?->version,
            'enabled' => $isEnabled,
            'update_available' => $installedService !== null
                && isset($manifest['version'])
                && version_compare($manifest['version'], $installedService->version, '>'),
            'has_migrations' => ($manifest['components']['migrations'] ?? false) === true,
            'has_seeders' => ($manifest['components']['seeders'] ?? false) === true,
            'repository' => $manifest['repository'] ?? null,
            'service_url' => $this->serviceUrl($manifest),
            'website' => $manifest['website'] ?? null,
            'author' => $manifest['author'] ?? null,
            'license' => $manifest['license'] ?? null,
            'tags' => $manifest['tags'] ?? [],
            'dependencies' => $manifest['dependencies'] ?? [],
            'components' => $manifest['components'] ?? [],
            'last_sync' => $this->catalog->metadata()['last_successful_sync'] ?? null,
        ];
    }

    /**
     * Resolve the service-specific GitHub release page from its package URL.
     */
    private function serviceUrl(array $manifest): ?string
    {
        $repository = $manifest['repository'] ?? null;
        $packageUrl = $manifest['package']['url'] ?? null;
        if (!is_string($repository) || !is_string($packageUrl)) {
            return is_string($repository) ? $repository : null;
        }

        $repositoryParts = parse_url($repository);
        $packageParts = parse_url($packageUrl);
        if (!is_array($repositoryParts)
            || !is_array($packageParts)
            || strtolower($repositoryParts['scheme'] ?? '') !== 'https'
            || strtolower($packageParts['scheme'] ?? '') !== 'https'
            || strtolower($repositoryParts['host'] ?? '') !== 'github.com'
            || strtolower($packageParts['host'] ?? '') !== 'github.com') {
            return $repository;
        }

        $repositoryPath = array_values(array_filter(explode('/', trim($repositoryParts['path'] ?? '', '/')), 'strlen'));
        $packagePath = array_values(array_filter(explode('/', trim($packageParts['path'] ?? '', '/')), 'strlen'));
        if (count($repositoryPath) !== 2
            || count($packagePath) < 6
            || array_slice($packagePath, 0, 2) !== $repositoryPath
            || ($packagePath[2] ?? null) !== 'releases'
            || ($packagePath[3] ?? null) !== 'download'
            || ($packagePath[4] ?? '') === '') {
            return $repository;
        }

        return 'https://github.com/' . $repositoryPath[0] . '/' . $repositoryPath[1]
            . '/releases/tag/' . rawurlencode(rawurldecode($packagePath[4]));
    }

    /**
     * Check if service matches search query.
     */
    private function matchesSearch(array $service, string $search): bool
    {
        $search = mb_strtolower($search);
        foreach (['id', 'name', 'description'] as $field) {
            if (mb_strpos(mb_strtolower((string) ($service[$field] ?? '')), $search) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if service matches status filter.
     */
    private function matchesStatusFilter(array $service, string $filter): bool
    {
        return match ($filter) {
            'installed' => $service['installed'] === true,
            'not_installed' => $service['installed'] === false,
            'enabled' => $service['enabled'] === true,
            'disabled' => $service['enabled'] === false,
            default => true,
        };
    }

    /**
     * Execute an action on a service.
     */
    private function executeAction(string $action, string $serviceId, User $user): array
    {
        $message = '';
        $data = [];

        match ($action) {
            'install' => $this->handleInstall($serviceId, $message, $data),
            'update' => $this->handleUpdate($serviceId, $message, $data),
            'enable' => $this->handleEnable($serviceId, $message),
            'disable' => $this->handleDisable($serviceId, $message),
            'remove' => $this->handleRemove($serviceId, $message),
            'migrate' => (($data = $this->migrationManager->migrate($serviceId)) !== [])
                && ($message = sprintf(
                    'Service préparé : %d migration(s), %d seeder(s).',
                    count($data['migrations']),
                    count($data['seeders'])
                )),
            'rollback' => ($data = $this->migrationManager->rollback($serviceId))
                && ($message = "Migrations annulées : " . count($data) . " fichier(s)."),
            'view-on-github' => throw new RegistryException('Utilisez plutôt le lien direct depuis l\'interface.'),
        };

        return [
            'message' => $message,
            'data' => $data,
        ];
    }

    private function handleInstall(string $serviceId, string &$message, array &$data): void
    {
        $snapshot = $this->catalog->current();
        $manifest = $snapshot['manifests'][$serviceId] ?? null;

        if (!is_array($manifest)) {
            throw new RegistryException('Le service est absent du catalogue local; synchronisez le registre.');
        }

        $this->installer->install($manifest);
        $message = "Service [{$serviceId}] installé avec succès.";
    }

    private function handleUpdate(string $serviceId, string &$message, array &$data): void
    {
        $snapshot = $this->catalog->current();
        $manifest = $snapshot['manifests'][$serviceId] ?? null;

        if (!is_array($manifest)) {
            throw new RegistryException('Le service est absent du catalogue local; synchronisez le registre.');
        }

        $this->installer->upgrade($manifest, $this->serviceManager);
        $message = "Service [{$serviceId}] mis à jour avec succès.";
    }

    private function handleEnable(string $serviceId, string &$message): void
    {
        $this->serviceManager->enable($serviceId);
        $message = "Service [{$serviceId}] activé.";
    }

    private function handleDisable(string $serviceId, string &$message): void
    {
        $this->serviceManager->disable($serviceId);
        $message = "Service [{$serviceId}] désactivé.";
    }

    private function handleRemove(string $serviceId, string &$message): void
    {
        $this->serviceManager->remove($serviceId);
        $message = "Service [{$serviceId}] supprimé.";
    }
}