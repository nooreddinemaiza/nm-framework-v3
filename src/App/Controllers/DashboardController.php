<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Services\DashboardService;
use NM\Services\InventoryService\Catalog\CatalogService;
use NM\Services\InventoryService\Inventory\InventoryBalanceService;
use NM\Services\SalesService\Sales\SalesOrderRepository;
use Core\Database\ConnectionManager;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use App\Helpers\NavbarFactory;
use Core\Services\Registry\IndependentServiceManager;

/**
 * Controlleur générale du Tableau de bord
 */
final class DashboardController extends Controller
{
    protected CsrfTokenManager $csrfManager;
    protected array $data = [];
    protected const TOKEN_NAME = 'csrf_token';

    public function __construct(
        protected readonly ViewFactory $factory,
        protected readonly SessionInterface $session,
    ) {
    }
    public function dashboard()
    {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
        $user = $this->user(true);

        $nav = NavbarFactory::navbar($user);
        $connection = app()->get(ConnectionManager::class)->connection();

        $serviceManager = app()->has(IndependentServiceManager::class)
            ? app()->get(IndependentServiceManager::class)
            : null;

        $catalogEnabled = $serviceManager?->isEnabled('inventory-service') ?? false;
        $salesEnabled = $serviceManager?->isEnabled('sales-service') ?? false;

        $dashboard = (new DashboardService(
            $connection,
            $catalogEnabled ? app()->get(CatalogService::class) : null,
            $catalogEnabled ? app()->get(InventoryBalanceService::class) : null,
            $salesEnabled ? app()->get(SalesOrderRepository::class) : null,
            app()->environment(),
            app()->maintenance(),
            $serviceManager,
        ))->dataFor($user);
        $this->data = [
            'csrf_token' => $this->csrfManager->generateToken(),
            'errors' => [],
            'title' => 'Tableau de bord',
            'user' => $user,
            'dashboard' => $dashboard,
            'content_name' => "partials.dashboard.content",
            'navelements' => $nav,
            'activeNavTab' => 'dashboard',
            'isSuperAdmin' => $user->isSuper(),
        ];
        return $this->factory->renderWithLayout('app', 'dashboard', $this->data);
    }
    private function user(bool $asUser = false): array|User
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            return [];
        }
        $user = User::table()
            ->where('id', '=', $userId)
            ->select(
                "id",
                "name",
                "email",
                "username",
                "profile_image",
                "is_active",
                "two_factor_method",
                "two_factor_enabled",
                "email_verified_at",
                "phone",
                "last_seen_at",
            )->first();
        if (!$user) {
            return [];
        }
        if ($asUser)
            return $user;
        return $user->toArray();
    }
}
