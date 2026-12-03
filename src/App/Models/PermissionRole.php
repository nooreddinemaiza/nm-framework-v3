<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Table pivot permission_role. Pas de logique métier propre : sert uniquement
 * à insérer/supprimer/interroger les associations rôle <-> permission.
 */
final class PermissionRole extends Model
{
    protected static string $table = 'permission_role';

    protected static bool $timestamps = true;
}