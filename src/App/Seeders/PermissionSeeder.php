<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\Permission;
use Core\Database\Seeder;

/**
 * Peuple les permissions générales du framework, convention "ressource.action".
 *
 * Ce seeder crée uniquement les permissions elles-mêmes. L'attribution aux
 * rôles (super-admin, admin, moderator, member) se fait dans un seeder séparé
 * (ex: RolePermissionSeeder), afin de garder chaque seeder responsable d'une
 * seule table et de pouvoir les rejouer indépendamment.
 */
final class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::permissions() as $name => $description) {
            // Idempotent : ne recrée pas une permission déjà présente (par nom,
            // unique en base) si le seeder est rejoué.
            if (Permission::findByName($name) !== null) {
                continue;
            }

            Permission::create([
                'name' => $name,
                'description' => $description,
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public static function permissions(): array
    {
        return [

            // Propre compte
            'account.login' => 'Accèder au tableau de bord personnel.',
            'account.suspend' => 'Suspendre ou réactiver votre compte.',
            'account.update' => 'Mettre à jour les informations de votre compte.',
            'account.image_update' => 'Mettre à jour l\'image de profil de votre compte.',
            'account.activity_view' => 'Consulter le journal d\'activité.',
            'account.activity_delete' => 'Vider le journal d\'activité.',

            // Utilisateurs
            'users.manage' => 'Gestion des utilisateurs.',
            'users.view' => 'Consulter la liste et les détails des utilisateurs.',
            'users.create' => 'Créer un nouvel utilisateur.',
            'users.update' => 'Modifier les informations d\'un utilisateur.',
            'users.delete' => 'Supprimer un utilisateur.',
            'users.suspend' => 'Suspendre ou réactiver un compte utilisateur.',
            'users.forceLogout' => 'Forcer la déconnexion immédiate un compte utilisateur.',
            'users.activity_view' => 'Consulter le journal d\'activité.',
            'users.activity_delete' => 'Vider le journal d\'activité.',

            // Rôles et permissions
            'roles.view' => 'Consulter la liste des rôles.',
            'roles.create' => 'Créer un nouveau rôle.',
            'roles.update' => 'Modifier un rôle existant.',
            'roles.delete' => 'Supprimer un rôle.',
            'roles.assign' => 'Attribuer ou retirer un rôle à un utilisateur.',

            'permissions.manage' => 'Accorder ou retirer des permissions à un rôle ou utilisateur.',
            'permissions.management' => 'Accéder à la gestion du catalogue des permissions.',
            'permissions.create' => 'Créer une permission dans le catalogue.',
            'permissions.edit' => 'Modifier une permission du catalogue.',
            'permissions.delete' => 'Supprimer une permission du catalogue.',
            'console.credentials.manage' => 'Gérer les identifiants console d’installation.',

            // Gestion des Groups
            'groups.manage' => 'Gérer les groupes.',
            'groups.create' => 'Créer un groupe.',
            'groups.edit' => 'Modifier les groupes.',
            'groups.delete' => 'Supprimer les groupes.',
            'groups.permissions' => 'Accorder ou retirer des permissions aux groupes.',
            Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP => 'Choisir le groupe d’inscription publique (permission individuelle exclusive à un administrateur).',

            // Groupes Administrés
            'group.management' => 'Accéder à la gestion des groupes administrés.',
            'group.edit' => 'Modifier les groupes administrés.',
            'group.join' => 'Joindre un groupe.',
            'group.leave' => 'Quitter un groupe.',
            'group.setAdmin' => 'Ajouter ou promouvoir un administrateur de groupe.',
            'group.setMember' => 'Ajouter, modifier ou retirer un membre de groupe.',
            'group.invite' => 'lien pour inviter des utilisateurs à joindre groupe.',

            // Notifications
            'notifications.send' => 'Envoyer une notification à un ou plusieurs utilisateurs.',
            'notifications.toAll' => 'Envoyer une notification à tous les utilisateurs.',
            'notifications.sendSystem' => 'Créer des notifications système.',
            'notifications.create' => 'Créer des notifications.',
            'notifications.manage' => 'Gérer les notifications créées : modifier et supprimer.',
            'notifications.recieve' => 'Recevoir des notifications.',

            // Statistiques
            'statistics.users' => 'Consulter les statistiques des utilisateurs.',
        ];
    }
}