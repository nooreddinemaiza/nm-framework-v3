<?php

declare(strict_types=1);

namespace App;

use App\Models\User;
use App\Support\Auth\UserSessionRememberMeStore;
use Core\Events\EventDispatcher;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\Auth\AuthenticatableInterface;

/**
 * Extension de la classe principale de l'application.
 */
final class Application extends \Core\Application\Application
{
    public function __construct(
        ?string $basePath = null,
        array $config = []
    ) {
        try {
            $inventoryConfig = $config['inventory'] ?? [];

            if (!is_array($inventoryConfig)) {
                throw new \InvalidArgumentException('Inventory configuration must be an array.');
            }

            $config['inventory'] = array_replace([
                'enabled' => true,
                'multi_warehouse' => false,
                'quantity_scale' => 6,
                'allow_backdating' => false,
                'concurrent_movement_mode' => 'snapshot_adjust',
                'transaction_mode' => 'join',
            ], $inventoryConfig);

            $catalogConfig = $config['catalog'] ?? [];
            if (!is_array($catalogConfig)) {
                throw new \InvalidArgumentException('La configuration du catalogue doit être un tableau.');
            }
            $config['catalog'] = array_replace([
                'default_status' => 'active',
                'category_max_depth' => 10,
                'sku_prefix' => 'CAT',
                'sku_padding' => 8,
            ], $catalogConfig);

            $salesConfig = $config['sales'] ?? [];
            if (!is_array($salesConfig)) {
                throw new \InvalidArgumentException('La configuration Sales doit être un tableau.');
            }
            $config['sales'] = array_replace([
                'enabled' => true,
                'anonymous_cart_ttl' => 86400,
                'max_cart_items' => 100,
                'max_quantity' => 1000,
                'storefront_code' => 'storefront',
            ], $salesConfig);

            $this->serviceProviders = array_merge($this->serviceProviders, [
                \App\Services\Providers\SessionServiceProvider::class,
                \App\Services\Providers\QueueServiceProvider::class,
                \App\Services\Providers\GateServiceProvider::class,
                \App\Services\Providers\SitemapServiceProvider::class,
                \Core\Providers\GuardServiceProvider::class,
                \Core\Providers\JwtServiceProvider::class,
                \App\Services\Providers\RealtimeTicketServiceProvider::class,
            ]);
            parent::__construct(true, $basePath, $config);
        } catch (\Throwable | \Exception $th) {
            $this->exceptionHandler?->render(
                $this->has(Request::class) ? $this->get(Request::class) : Request::fromGlobals(),
                $th
            )->send();
            exit(1);
        }
    }
    /**
     * Retourne l'instance de session
     */
    public function session(): SessionInterface
    {
        /**
         * @var SessionInterface $session
         */
        $session = $this->get(SessionInterface::class);
        if ($this->environment()->getBool('DATABASE_SET') && $this->environment()->getBool('APP_INSTALLED')) {
            $ttl = (int) $this->environment()->getInt('SESSION_IDLE_TIMEOUT', 1800);
            $session->setRememberMeStore(new UserSessionRememberMeStore($ttl));
        }
        return $session;
    }
    //helpers
    public function user(): ?AuthenticatableInterface
    {
        $userId = $this->session()->getUserId();
        if ($userId === null) {
            return null;
        }
        $user = User::find($userId);
        if ($user === null) {
            return null;
        }
        return $user;
    }
    public function dispatcher(): EventDispatcher
    {
        return $this->get(EventDispatcher::class);
    }
}
