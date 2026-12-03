<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

final class GroupPermission extends Model
{
    protected static string $table = 'group_permission';
    protected static bool $timestamps = true;

    /**
     * @return list<int>
     */
    public static function permissionIdsForGroup(int $groupId): array
    {
        return array_values(array_unique(array_map(
            'intval',
            static::table()->where('group_id', '=', $groupId)->pluck('permission_id')
        )));
    }

    /**
     * @param list<int> $groupIds
     * @return list<Permission>
     */
    public static function permissionsForGroups(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $permissionIds = array_values(array_unique(array_map(
            'intval',
            static::table()->whereIn('group_id', $groupIds)->pluck('permission_id')
        )));

        if ($permissionIds === []) {
            return [];
        }

        /** @var list<Permission> $permissions */
        $permissions = Permission::table()
            ->whereIn('id', $permissionIds)
            ->get();

        return $permissions;
    }
}
