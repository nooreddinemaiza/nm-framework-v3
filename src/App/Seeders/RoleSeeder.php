<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\User;
use Core\Database\Seeder;

/**
 * Peuple les rôles applicatifs de base. `level` sert de niveau hiérarchique
 * rapide (0 = le plus bas), utilisé par exemple pour empêcher un admin de
 * modifier un compte ayant un rôle de niveau supérieur au sien.
 *
 * NOTE : les slugs ci-dessous sont considérés comme des identifiants stables
 * dans le code applicatif (vérifications de permissions, attribution du rôle
 * par défaut à l'inscription, etc.) — à ne pas renommer une fois en
 * production sans migration de données associée.
 */
final class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $roles = [
            [
                'name'        => 'Super Administrateur',
                'slug'        => User::SUPER_SLUG,
                'description' => 'Accès complet à toutes les fonctionnalités et paramètres du système.',
                'level'       => User::SUPER_LEVEL,
            ],
            [
                'name'        => 'Administrateur',
                'slug'        => User::ADMIN_SLUG,
                'description' => 'Gestion des utilisateurs, du contenu et des paramètres courants.',
                'level'       => User::ADMIN_LEVEL,
            ],
            [
                'name'        => 'Modérateur',
                'slug'        => User::MODERATOR_SLUG,
                'description' => 'Modération du contenu et des messages, sans accès aux paramètres système.',
                'level'       => User::MODERATOR_LEVEL,
            ],
            [
                'name'        => 'Membre',
                'slug'        => User::MEMBER_SLUG,
                'description' => 'Utilisateur standard, sans privilège d\'administration.',
                'level'       => User::MEMBER_LEVEL,
            ],
        ];

        foreach ($roles as $role) {
            // On évite de dupliquer un rôle si le seeder est relancé (ex : après
            // un rollback partiel) en vérifiant l'existence via le slug, unique en base.
            $exists = $this->table('roles')
                ->where('slug', '=', $role['slug'])
                ->first();

            if ($exists !== null) {
                continue;
            }

            $this->table('roles')->insert([
                ...$role,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
} 