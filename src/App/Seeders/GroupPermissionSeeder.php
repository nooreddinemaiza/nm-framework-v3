<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\Group;
use App\Models\Permission;
use Core\Database\Seeder;
use RuntimeException;

final class GroupPermissionSeeder extends Seeder
{
    /**
     * The default group is intentionally unprivileged because it contains
     * ordinary users. Add explicit default-group grants here only when needed.
     *
     * @var list<string>
     */
    private const DEFAULT_GROUP_PERMISSIONS = [];

    public function run(): void
    {
        $group = Group::findBySlug('default');
        if ($group === null) {
            throw new RuntimeException('The default group must be seeded before group permissions.');
        }

        foreach (self::DEFAULT_GROUP_PERMISSIONS as $permissionName) {
            $permission = Permission::findByName($permissionName);
            if ($permission !== null) {
                $permission->grantToGroup($group);
            }
        }
    }
}
