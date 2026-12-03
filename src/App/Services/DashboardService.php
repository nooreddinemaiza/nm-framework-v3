<?php

declare(strict_types=1);

namespace App\Services;

use NM\Services\InventoryService\Catalog\CatalogService;
use NM\Services\InventoryService\Inventory\InventoryBalanceService;
use NM\Services\SalesService\Sales\SalesOrderRepository;
use NM\Services\InventoryService\Models\CatalogBrand;
use NM\Services\InventoryService\Models\CatalogCategory;
use NM\Services\InventoryService\Models\CatalogProduct;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Models\UserSession;
use App\Models\UserStats;
use App\Services\Installation\ServiceInstallationService;
use App\Services\Settings\MailSettingsService;
use App\Services\WebsocketSettingsService;
use Core\Database\Connection;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Maintenance\MaintenanceMode;
use Core\Services\Registry\IndependentServiceManager;
use DateTimeImmutable;
use PDO;

final class DashboardService
{
    private readonly ?ServiceInstallationService $serviceInstallation;

    public function __construct(
        private readonly Connection $connection,
        private readonly ?CatalogService $catalog,
        private readonly ?InventoryBalanceService $inventory,
        private readonly ?SalesOrderRepository $salesOrders,
        private readonly EnvironmentInterface $environment,
        private readonly MaintenanceMode $maintenanceMode,
        private readonly ?IndependentServiceManager $serviceManager = null,
    ) {
        $this->serviceInstallation = (bool) env('DB_ON')
            ? new ServiceInstallationService($connection)
            : null;
    }

    /**
     * @return array{
     *     role: string,
     *     actions: list<array{key: string, label: string}>,
     *     action_data: array{roles: list<array{value: string, label: string}>, categories: list<array{value: string, label: string}>, brands: list<array{value: string, label: string}>},
     *     users: array{count: int, latest: array{name: string, created_at: string}|null}|null,
     *     groups: array{count: int}|null,
     *     catalog: array{products: int, categories: int, brands: int, can_view_demand: bool, most_requested: array{product_name: string, quantity: string}|null}|null,
     *     inventory: array{last_movement: array<string, mixed>|null, last_receipt: array<string, mixed>|null, out_of_stock: array<string, mixed>|null}|null,
     *     sales: array{daily_orders: list<array{date: string, label: string, orders: int, revenue: list<string>, percent: int}>, max_orders: int, status_counts: array<string, int>, recent_orders: list<array{reference: string, status: string, total: string, created_at: string}>}|null,
     *     account: array{email_verified: bool, two_factor_enabled: bool, last_activity: string|null, active_sessions: int, active: bool},
     *     system: array{checks: list<array{label: string, status: string, detail: string, tone: string}>, services: list<array{name: string, status: string, detail: string, tone: string}>}|null
     * }
     */
    public function dataFor(User $user): array
    {
        $isSuper = $user->isSuper();
        $permissions = $user->effectivePermissions('string');
        $can = static fn(string $permission): bool => $isSuper || \in_array($permission, $permissions, true);
        $isAdmin = $user->highestRoleLevel() >= User::ADMIN_LEVEL;
        $now = new DateTimeImmutable('now');

        $actions = [];
        $actionData = ['roles' => [], 'categories' => [], 'brands' => []];
        if ($isAdmin && $can('users.manage') && $can('users.create')) {
            $assignableRoles = Role::belowLevel($user->highestRoleLevel());
            foreach ($assignableRoles as $role) {
                $actionData['roles'][] = [
                    'value' => $role->getSlug(),
                    'label' => $role->getName(),
                ];
            }
            if ($actionData['roles'] !== []) {
                $actions[] = ['key' => 'new-user', 'label' => 'Nouvel utilisateur'];
            }
        }

        $catalogEnabled = ($this->catalog !== null && $this->isSalesEnabledForCatalog())
            || ($this->catalog !== null && $this->serviceManager?->isEnabled('inventory-service') === true);
        $canSeeCatalog = $catalogEnabled
            && ($can('catalog.product.view') || $can('catalog.product.create'));
        $canManageCatalog = $can('catalog.product.create');
        if ($catalogEnabled && $canManageCatalog) {
            $actions[] = ['key' => 'new-product', 'label' => 'Nouveau produit / service'];
            $actionData['categories'] = $this->options($this->catalog->categories());
            $actionData['brands'] = $this->options($this->catalog->brands());
        }

        $canSeeGroups = $can('group.management');
        if ($canSeeGroups) {
            $actions[] = ['key' => 'new-group', 'label' => 'Nouveau groupe'];
        }

        $userStats = null;
        if ($can('users.view')) {
            $filters = $isSuper ? [] : ['viewer_id' => (int) $user->getKey()];
            $latest = $this->latestVisibleUser($user, $now);
            $userStats = [
                'count' => UserStats::total($filters),
                'latest' => $latest,
            ];
        }

        $groupStats = $canSeeGroups
            ? ['count' => $this->visibleGroupCount($user)]
            : null;

        $salesEnabled = $this->isSalesEnabled()
            && $this->salesOrders !== null;
        $canSeeSales = $salesEnabled
            && ($can('sales.orders.view') || $can('sales.orders.manage'));
        $salesStats = null;
        $mostRequested = null;
        if ($canSeeSales) {
            $from = $now->setTime(0, 0)->modify('-6 days');
            $dailyOrders = $this->salesOrders->dashboardDailySales($from, $now);
            $maxOrders = max(1, ...array_column($dailyOrders, 'orders'));
            foreach ($dailyOrders as &$day) {
                $day['percent'] = $day['orders'] === 0
                    ? 0
                    : max(4, (int) round(($day['orders'] / $maxOrders) * 100));
            }
            unset($day);
            $salesStats = [
                'daily_orders' => $dailyOrders,
                'max_orders' => $maxOrders,
                'status_counts' => $this->salesOrders->dashboardStatistics()['statuses'],
                'recent_orders' => $this->salesOrders->dashboardRecentOrders(),
            ];
            if ($canSeeCatalog) {
                $mostRequested = $this->salesOrders->mostRequestedProductForDashboard();
            }
        }

        $catalogStats = null;
        if ($catalogEnabled && $canSeeCatalog) {
            $catalogStats = [
                'products' => CatalogProduct::where('status', '=', 'active')->count(),
                'categories' => CatalogCategory::where('status', '=', 'active')->count(),
                'brands' => CatalogBrand::where('status', '=', 'active')->count(),
                'can_view_demand' => $canSeeSales,
                'most_requested' => $mostRequested,
            ];
        }

        $canSeeInventory = $catalogEnabled
            && $this->inventory !== null
            && $can('inventory.stock.view');
        $inventoryStats = $canSeeInventory ? $this->inventory->dashboardSnapshot($now) : null;

        $roles = $user->roles();
        $account = [
            'email_verified' => trim((string) $user->getAttribute('email_verified_at')) !== '',
            'two_factor_enabled' => (bool) $user->getAttribute('two_factor_enabled', false),
            'last_activity' => $user->getAttribute('last_seen_at') === null
                ? null
                : (string) $user->getAttribute('last_seen_at'),
            'active_sessions' => UserSession::countActiveFor((int) $user->getKey()),
            'active' => $user->is_active(),
        ];
        $system = $isSuper ? $this->superAdminSystemHealth($this->serviceInstallation) : null;

        return [
            'role' => $roles === [] ? 'Administrateur' : $roles[0]->getName(),
            'actions' => $actions,
            'action_data' => $actionData,
            'users' => $userStats,
            'groups' => $groupStats,
            'catalog' => $catalogStats,
            'inventory' => $inventoryStats,
            'sales' => $salesStats,
            'account' => $account,
            'system' => $system,
        ];
    }

    /**
     * @param array{installed: bool, complete: bool, enabled: bool, id: string, name: string}|null $serviceInstallation
     * @return array{checks: list<array{label: string, status: string, detail: string, tone: string}>, services: list<array{name: string, status: string, detail: string, tone: string}>}
     */
    private function superAdminSystemHealth(?ServiceInstallationService $serviceInstallation): array
    {
        $environmentName = (string) $this->environment->get('APP_ENV', 'local');
        $debug = $this->environment->getBool('APP_DEBUG', false);
        $maintenance = $this->environment->getBool('MAINTENANCE_ON', false)
            && $this->maintenanceMode->isEffective();
        $databaseConfigured = $this->environment->getBool('DB_ON', false)
            && $this->environment->getBool('DATABASE_SET', false);
        $driver = (string) $this->connection->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
        $mailSettings = new MailSettingsService($this->environment);
        $mail = $mailSettings->viewData();
        $mailConfigured = $mailSettings->hasRequiredConfiguration();
        $websocket = new WebsocketSettingsService($this->environment);
        $websocketConfig = $websocket->current();
        $realtimeEnabled = $websocket->isEnabled();
        $realtimeConfigured = $websocket->isConfigured()
            && trim($websocketConfig['allowed_origins']) !== '';
        $realtimeReachable = $websocket->isReachable();

        $checks = [
            [
                'label' => 'Application',
                'status' => $maintenance ? 'Maintenance' : 'En service',
                'detail' => 'Environnement : ' . $environmentName,
                'tone' => $maintenance ? 'warning' : 'success',
            ],
            [
                'label' => 'Débogage',
                'status' => $debug ? 'Activé' : 'Désactivé',
                'detail' => $debug && strtolower($environmentName) === 'production'
                    ? 'À désactiver en production.'
                    : ($debug ? 'Les détails techniques sont activés.' : 'Aucun détail de débogage exposé.'),
                'tone' => $debug && strtolower($environmentName) === 'production'
                    ? 'danger'
                    : ($debug ? 'warning' : 'success'),
            ],
            [
                'label' => 'Base de données',
                'status' => $databaseConfigured ? 'Connectée' : 'Configuration incomplète',
                'detail' => 'Pilote : ' . $driver,
                'tone' => $databaseConfigured ? 'success' : 'warning',
            ],
            [
                'label' => 'Cache',
                'status' => 'Pilote déclaré',
                'detail' => 'Pilote déclaré : ' . (string) $this->environment->get('CACHE_DRIVER', 'file'),
                'tone' => 'neutral',
            ],
            [
                'label' => 'Messagerie e-mail',
                'status' => !$mail['mail']['use_mail']
                    ? 'Désactivée'
                    : (!$mailConfigured ? 'Configuration requise' : (!$mail['verified'] ? 'Test requis' : 'Configurée et testée')),
                'detail' => 'Pilote : ' . $mail['mail']['driver'],
                'tone' => !$mail['mail']['use_mail']
                    ? 'neutral'
                    : (!$mailConfigured || !$mail['verified'] ? 'warning' : 'success'),
            ],
            [
                'label' => 'Temps réel',
                'status' => !$realtimeEnabled
                    ? 'Désactivé'
                    : (!$realtimeConfigured ? 'Configuration requise' : ($realtimeReachable ? 'Disponible' : 'Serveur injoignable')),
                'detail' => !$realtimeEnabled
                    ? 'Le service WebSocket est désactivé.'
                    : ($realtimeConfigured ? 'État vérifié sur l’adresse locale configurée.' : 'Adresse, origine autorisée ou secret manquant.'),
                'tone' => !$realtimeEnabled
                    ? 'neutral'
                    : (!$realtimeConfigured || $realtimeReachable === false ? 'warning' : 'success'),
            ],
        ];

        $services = [];
        $installedServices = $this->serviceManager?->installed() ?? [];
        foreach ($installedServices as $service) {
            $isEnabled = $this->serviceManager?->isEnabled($service->id) ?? false;
            $status = $isEnabled
                ? 'Opérationnel'
                : 'Désactivé';
            $detail = $isEnabled
                ? 'Migrations complètes.'
                : 'Installation conservée, service désactivé.';
            $tone = $isEnabled ? 'success' : 'neutral';

            if (
                $service->id === 'sales-service'
                && $isEnabled
                && $this->salesOrders !== null
                && $this->salesOrders->activeDashboardApplications() === []
            ) {
                $status = 'Configuration requise';
                $detail = 'Aucune application de vente active n’est configurée.';
                $tone = 'warning';
            }

            $services[] = [
                'name' => $service->name,
                'status' => $status,
                'detail' => $detail,
                'tone' => $tone,
            ];
        }

        return ['checks' => $checks, 'services' => $services];
    }

    /**
     * Check if sales is enabled (either via legacy installation or new service manager).
     */
    private function isSalesEnabled(): bool
    {
        // Prefer new service manager if available
        if ($this->serviceManager !== null) {
            return $this->serviceManager->isEnabled('sales-service');
        }

        // Fallback to legacy installation check
        $installation = $this->serviceInstallation;
        return $installation?->isEnabled('sales') ?? false;
    }

    /**
     * Check if catalog/inventory is enabled (either via legacy installation or new service manager).
     */
    private function isSalesEnabledForCatalog(): bool
    {
        // Prefer new service manager if available (inventory-service provides catalog)
        if ($this->serviceManager !== null) {
            return $this->serviceManager->isEnabled('inventory-service');
        }

        // Fallback to legacy installation check
        $installation = $this->serviceInstallation;
        return $installation?->isEnabled('products_inventory') ?? false;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array{value: string, label: string}>
     */
    private function options(array $rows): array
    {
        return array_map(
            static fn(array $row): array => [
                'value' => (string) $row['id'],
                'label' => (string) $row['name'],
            ],
            $rows
        );
    }

    /**
     * @return array{name: string, created_at: string}|null
     */
    private function latestVisibleUser(User $viewer, DateTimeImmutable $now): ?array
    {
        $query = User::table(User::getTable() . ' as u')
            ->select('u.name', 'u.created_at');

        if (!$viewer->isSuper()) {
            $query->where('u.id', '!=', $viewer->getKey())
                ->whereNotExists(static function (\Core\Database\QueryBuilder $hiddenRoles) use ($viewer): void {
                    $hiddenRoles->table(RoleUser::getTable() . ' as visible_ru')
                        ->join(Role::getTable() . ' as visible_role', 'visible_role.id', '=', 'visible_ru.role_id')
                        ->whereColumn('visible_ru.user_id', '=', 'u.id')
                        ->where('visible_role.level', '>=', $viewer->highestRoleLevel());
                });
        }

        $latest = $query
            ->orderBy('u.created_at', 'DESC')
            ->first();

        if ($latest === null || trim((string) $latest->getAttribute('created_at')) === '') {
            return null;
        }

        $createdAt = new DateTimeImmutable((string) $latest->getAttribute('created_at'));
        if ($createdAt < $now->modify('-1 day') || $createdAt > $now) {
            return null;
        }

        return [
            'name' => (string) $latest->getAttribute('name'),
            'created_at' => $createdAt->format(DATE_ATOM),
        ];
    }

    private function visibleGroupCount(User $user): int
    {
        if ($user->isSuper()) {
            return Group::table()->count();
        }

        $groupIds = array_map(
            static fn(Group $group): int => (int) $group->getKey(),
            $user->ownedGroups()
        );
        $adminGroupIds = GroupUser::where('user_id', '=', (int) $user->getKey())
            ->where('role_in_group', '=', GroupUser::ROLE_ADMIN)
            ->pluck('group_id');
        $groupIds = array_values(array_unique([...$groupIds, ...array_map('intval', $adminGroupIds)]));

        return $groupIds === []
            ? 0
            : Group::table()->whereIn('id', $groupIds)->count();
    }
}
