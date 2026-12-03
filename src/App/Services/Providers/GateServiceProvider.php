<?php

declare(strict_types=1);

namespace App\Services\Providers;

use Core\Container\AbstractServiceProvider;
use App\Models\User;
use App\Models\Permission;
use Core\Security\Auth\AuthManager;
use Core\Security\Authorization\Gate;

final class GateServiceProvider extends AbstractServiceProvider
{
    protected bool $defer = true;

    /** @var string[] */
    protected array $provides = [
        Gate::class,
    ];

    private const array RESERVED_ABILITY_NAMES = [
        'access-admin',
        'super-admin',
        'manage-user',
        'grant-permission-to-user',
        'deny-permission-to-user',
        'clear-user-permission-override',
    ];
    public function register(): void
    {
        $this->registerGateServiceProvider();
    }

    public function boot(): void
    {
        // Rien pour le moment.
    }

    public static function setFor(AuthManager $auth): Gate
    {
        $gate = new Gate(static fn() => $auth->user());

        self::registerPermissionAbilities($gate);
        self::registerCoreAbilities($gate);
        self::registerPermissionManagementAbilities($gate);

        return $gate;
    }

    private function registerGateServiceProvider(): void
    {
        $this->container->singleton(Gate::class, function () {
            $auth = $this->get(AuthManager::class);
            return self::setFor($auth);
        });
    }

    /**
     * Une ability par permission en base (slug -> User::hasPermission).
     * hasPermission() applique déjà la priorité deny utilisateur > grant
     * utilisateur > grants de groupe/rôle, donc les
     * exceptions individuelles (grantToUser/denyToUser) sont automatiquement
     * respectées ici, sans rien à faire de plus.
     *
     * Seule exception volontaire : le super-admin outrepasse tout, y compris
     * un deny individuel. C'est un rôle d'urgence/bypass ; si tu ne veux PAS
     * que le super-admin ignore les deny explicites, retire ce court-circuit.
     */

    private static function registerPermissionAbilities(Gate $gate): void
    {
        foreach (Permission::all() as $permission) {
            $name = $permission->getName();
            if ($name === null || $name === '') {
                continue;
            }

            if (in_array($name, self::RESERVED_ABILITY_NAMES, true)) {
                throw new \LogicException(
                    "La permission [{$name}] utilise un nom réservé aux abilities "
                    . "système. Renomme cette permission en base (ex: préfixe "
                    . "'perm.' ou domaine métier explicite)."
                );
            }

            $gate->define($name, static function (?User $user) use ($name): bool {
                if ($user === null) {
                    return false;
                }
                if ($user->isSuper()) {
                    return true;
                }
                return $user->hasPermission($name);
            });
        }
    }
    private static function registerCoreAbilities(Gate $gate): void
    {
        $gate->define('access-admin', static function (?User $user): bool {
            return $user !== null && $user->highestRoleLevel() > 0;
        });

        $gate->define('super-admin', static function (?User $user): bool {
            return $user?->isSuper() ?? false;
        });

        $gate->define('manage-user', static function (?User $user, User $target): bool {
            if ($user === null) {
                return false;
            }

            if ($user->isSuper()) {
                return true;
            }

            return $user->highestRoleLevel() > $target->highestRoleLevel();
        });
    }

    /**
     * Abilities encadrant la gestion des permissions individuelles
     * (grantToUser / denyToUser / clearUserOverride sur Permission).
     *
     * Règle : il faut surpasser strictement la cible en niveau de rôle (ou
     * être super-admin) pour modifier ses permissions individuelles — sinon
     * n'importe quel utilisateur ayant accès au code pourrait s'accorder ou
     * accorder à un pair une permission arbitraire.
     *
     * On distingue grant et deny : un rôle peut avoir le droit d'accorder
     * sans avoir celui de refuser (ou inversement), selon ta politique.
     */
    private static function registerPermissionManagementAbilities(Gate $gate): void
    {
        $canManage = static function (?User $user, User $target): bool {
            if ($user === null) {
                return false;
            }

            if ($user->isSuper()) {
                return true;
            }

            // On ne peut pas toucher aux permissions individuelles de
            // quelqu'un de niveau égal ou supérieur au sien.
            return $user->outranks($target);
        };

        $gate->define('grant-permission-to-user', static function (?User $user, User $target, Permission $permission) use ($canManage): bool {
            return $canManage($user, $target);
        });

        $gate->define('grant-permission-to-user', static function (?User $user, User $target, Permission $permission) use ($canManage): bool {
            if (!$canManage($user, $target)) {
                return false;
            }

            return $permission->isGrantableToLevel($target->highestRoleLevel());
        });

        $gate->define('clear-user-permission-override', static function (?User $user, User $target, Permission $permission) use ($canManage): bool {
            return $canManage($user, $target);
        });
    }
}