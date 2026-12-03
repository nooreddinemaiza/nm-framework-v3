<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;

/**
 * Assigne les permissions de base aux rôles existants. Dépend de RoleSeeder
 * et PermissionSeeder déjà exécutés (rôles et permissions doivent exister
 * en base avant ce seeder).
 *
 * Répartition :
 * - super-admin : toutes les permissions, sans exception.
 * - admin       : gestion des utilisateurs/groupes/contenu/paramètres courants,
 *                 mais pas la gestion des rôles/permissions eux-mêmes
 *                 (création, suppression, attribution de permissions),
 *                 réservée au super-admin.
 * - moderator   : modération du contenu et des messages uniquement.
 * - member      : aucune permission (utilisateur standard).
 */
final class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $this->assign(
            'super-admin',
            array_values(array_diff(
                array_map(
                    static fn(Permission $permission): string => $permission->getName(),
                    Permission::all()
                ),
                Permission::singleAdminOnlyNames()
            ))
        );

        $this->assign('admin', [
            // Propre compte
            'account.login',
            'account.suspend',
            'account.update',
            'account.image_update',
            'account.activity_view',
            'account.activity_delete',

            // Utilisateurs
            'users.manage',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.suspend',
            'users.forceLogout',
            'users.activity_view',
            'users.activity_delete',

            // Rôles et permissions
            'roles.view',
            'roles.assign',

            // Groupes Administrés
            'group.management',
            'group.edit',
            'group.join',
            'group.leave',
            'group.setAdmin',
            'group.setMember',
            'group.invite',

            // Notifications
            'notifications.send',
            'notifications.create',
            'notifications.recieve',

            // Statistiques
            'statistics.users',
        ]);

        $this->assign('moderator', [
            // Propre compte
            'account.login',
            'account.suspend',
            'account.update',
            'account.image_update',
            'account.activity_view',

            // Utilisateurs
            'users.manage',
            'users.view',
            'users.activity_view',

            // Groupes Administrés
            'group.management',
            'group.join',
            'group.leave',
            'group.setMember',
            'group.invite',

            // Notifications
            'notifications.recieve',

        ]);

        // MEMBER — usage personnel et participation de base
        $this->assign('member', [
            // Propre compte
            'account.login',
            'account.update',
            'account.image_update',

            // Groupes : quitter un groupe uniquement
            'group.leave',

            // Notifications : réception
            'notifications.recieve',
        ]);
    }

    /**
     * @param list<string> $permissionNames
     */
    private function assign(string $roleSlug, array $permissionNames): void
    {
        $role = Role::findBySlug($roleSlug);

        if ($role === null) {
            // Le rôle n'existe pas encore (RoleSeeder non exécuté, ou slug
            // différent) : on ignore plutôt que de faire échouer tout le seeder.
            return;
        }

        foreach ($permissionNames as $name) {
            $permission = Permission::findByName($name);

            if ($permission === null) {
                continue;
            }

            // grantTo() est idempotent : ne duplique rien si déjà accordée.
            $role->grantPermission($permission);
        }
    }
}