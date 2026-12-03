<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

/**
 * Groupes : groupes, membres, permissions de groupe, invitations par lien
 * et demandes d'adhésion.
 */
final class CreateGroupTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        // ── groups ──────────────────────────────────────────────────────────
        $schema->create('groups', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();

            $table->boolean('is_system')->default(false);
            // Le propriétaire administre le groupe ; il peut être absent.
            $table->foreignId('owner_id')->nullable()->index();
            // Conservé séparément afin d'exclure le créateur des candidats membres.
            $table->foreignId('created_by')->nullable()->index();

            $table->boolean('is_private')->default(false);
            $table->boolean('is_leaveable')->default(true);
            $table->boolean('is_joinable')->default(true);

            $table->timestamps();

            $table->index(['is_private', 'is_joinable'], 'groups_visibility_index');

            // Un groupe ne doit jamais disparaître parce que son propriétaire/créateur est supprimé.
            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // ── group_user ──────────────────────────────────────────────────────
        $schema->create('group_user', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('group_id')->index();
            $table->foreignId('user_id')->index();

            // Rôle au sein du groupe (ex : "member", "admin").
            $table->string('role_in_group', 50)->default('member');

            $table->dateTime('joined_at');

            $table->boolean('can_leave')->default(true);

            $table->timestamps();

            $table->uniqueCombo(['group_id', 'user_id']);
            $table->index(['group_id', 'role_in_group'], 'group_user_group_role_index');

            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // ── group_permission ────────────────────────────────────────────────
        $schema->create('group_permission', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('group_id')->index();
            $table->foreignId('permission_id')->index();
            $table->timestamps();
            $table->uniqueCombo(['group_id', 'permission_id']);

            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        // ── group_invitations ───────────────────────────────────────────────
        $schema->create('group_invitations', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('group_id');
            $table->foreignId('created_by')->nullable();

            // sha256 du jeton ; le jeton en clair n'est jamais stocké.
            $table->char('token_hash', 64);

            // ex. « Promo 2026 », visible des admins uniquement.
            $table->string('label', 100)->nullable();

            $table->enum('status', ['active', 'revoked', 'expired', 'exhausted'])
                ->default('active');

            // NULL = illimité.
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses_count')->default(0);

            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->uniqueCombo(['token_hash'], 'uq_gi_token');
            $table->index(['group_id', 'status'], 'idx_gi_group_status');
            $table->index(['status', 'expires_at'], 'idx_gi_expiry');
            $table->index(['created_by'], 'idx_gi_created_by');

            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // ── group_invitation_emails (liste blanche optionnelle) ─────────────
        $schema->create('group_invitation_emails', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('invitation_id');

            // Toujours en minuscules.
            $table->string('email', 190);

            // Renseigné à l'utilisation (ou si le compte existe déjà).
            $table->foreignId('user_id')->nullable();

            $table->dateTime('used_at')->nullable();

            // created_at est fourni par timestamps() (l'ancienne migration le déclarait deux fois).
            $table->timestamps();

            $table->uniqueCombo(['invitation_id', 'email'], 'uq_gie_invitation_email');
            $table->index(['email'], 'idx_gie_email');
            $table->index(['user_id'], 'idx_gie_user');

            $table->foreign('invitation_id')->references('id')->on('group_invitations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        // ── group_invitation_uses (journal d'utilisation / audit) ───────────
        $schema->create('group_invitation_uses', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('invitation_id');
            $table->foreignId('user_id');
            $table->dateTime('used_at');

            $table->timestamps();

            $table->uniqueCombo(['invitation_id', 'user_id'], 'uq_giu_invitation_user');
            $table->index(['user_id'], 'idx_giu_user');

            $table->foreign('invitation_id')->references('id')->on('group_invitations')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // ── group_join_requests ─────────────────────────────────────────────
        $schema->create('group_join_requests', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('group_id');
            $table->foreignId('user_id');
            $table->string('message', 500)->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'expired'])
                ->default('pending');

            $table->foreignId('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status'], 'idx_gjr_group_status');
            $table->index(['user_id', 'status'], 'idx_gjr_user_status');
            $table->index(['reviewed_by'], 'idx_gjr_reviewed_by');

            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('group_join_requests');
        $schema->dropIfExists('group_invitation_uses');
        $schema->dropIfExists('group_invitation_emails');
        $schema->dropIfExists('group_invitations');
        $schema->dropIfExists('group_permission');
        $schema->dropIfExists('group_user');
        $schema->dropIfExists('groups');
    }
}
