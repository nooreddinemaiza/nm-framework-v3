<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Table pivot role_user. Pas de logique métier propre : sert uniquement
 * à insérer/supprimer/interroger les associations utilisateur <-> rôle.
 */
final class RoleUser extends Model
{
    protected static string $table = 'role_user';

    protected static bool $timestamps = true;
}