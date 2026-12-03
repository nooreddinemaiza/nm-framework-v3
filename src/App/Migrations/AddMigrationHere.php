<?php
// migrations.php
namespace App\Migrations;

/**
 * L'ordre compte : les clés étrangères exigent que les tables parentes
 * existent déjà (users -> rôles -> groupes -> messagerie -> notifications).
 */
$migrations = [
    // users, user_two_factor_auth, user_sessions, login_logs, verifications, password_resets
    'auth' => new CreateAuthTables(),
    'public_registration_attempts' => new CreatePublicRegistrationAttemptsTable(),
    // roles, permissions, role_user, permission_role, permission_user
    'access_control' => new CreateAccessControlTables(),
    // groups, group_user, group_permission, group_invitations, group_invitation_emails,
    // group_invitation_uses, group_join_requests
    'groups' => new CreateGroupTables(),
    'group_invitation_registration_role' => new AddRegistrationRoleToGroupInvitations(),
    // conversations, conversation_user, messages, conversation_message_receipts,
    // conversation_role_policies, conversation_group_policies
    'messaging' => new CreateMessagingTables(),
    // notifications, notification_audiences, notification_receivers
    'notifications' => new CreateNotificationTables(),
    // settings, tags, taggables, media, activity_logs, jobs
    'system' => new CreateSystemTables(),
   
    /**
     * 'migration_name' => new MigrationClasseName(),
     */
];
$seeders = [
    '\App\Seeders\RoleSeeder',
    '\App\Seeders\PermissionSeeder',
    '\App\Seeders\RolePermissionSeeder',
    '\App\Seeders\DefaultGroupSeeder',
    '\App\Seeders\GroupPermissionSeeder',

];

return [
    'migrations' => $migrations,
    'seeders' => $seeders,
];