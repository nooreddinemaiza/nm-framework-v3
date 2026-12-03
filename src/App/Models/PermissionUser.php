<?php
declare(strict_types=1);
namespace App\Models;
use Core\Database\Model;

final class PermissionUser extends Model
{
    protected static string $table = 'permission_user';
    protected static bool $timestamps = true;

    public const string TYPE_GRANT = 'grant';
    public const string TYPE_DENY = 'deny';
}