<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

/**
 * Authentification : users, 2FA, sessions, historique de connexion,
 * vérifications email et réinitialisations de mot de passe.
 */
final class CreateAuthTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        // ── users ───────────────────────────────────────────────────────────
        $schema->create('users', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->unique();
            $table->string('phone')->nullable();
            $table->string('profile_image')->nullable();

            $table->timestamp('email_verified_at')->nullable();

            // Hash du mot de passe (password_hash / Argon2id) — jamais en clair.
            $table->string('password');
            $table->dateTime('password_changed')->nullable();

            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_system')->default(false);
            $table->boolean('can_recover')->default(true);
            $table->string('recovery_token')->nullable();
            $table->dateTime('recovery_expires_at')->nullable();

            $table->boolean('two_factor_enabled')->default(false);
            $table->enum('two_factor_method', ['email', 'totp'])->default('totp');

            $table->dateTime('last_login_at')->nullable();
            $table->ipAddress('last_login_ip')->nullable();

            // Présence : dernière activité réelle (heartbeat throttlé).
            $table->dateTime('last_seen_at')->nullable()->index();

            // Déconnexion forcée O(1) : toute session créée avant cette date est invalide.
            $table->dateTime('force_logout_at')->nullable();

            // Throttling des connexions.
            $table->integer('failed_login_attempts')->default(0);
            $table->dateTime('last_failed_login_at')->nullable();
            $table->dateTime('locked_until')->nullable();

            $table->timestamps();

            // Index de robustesse.
            $table->index(['recovery_token'], 'users_recovery_token_index');
            $table->index(['locked_until'], 'users_locked_until_index');
            $table->index(['last_login_at'], 'users_last_login_at_index');
            $table->index(['is_active', 'last_seen_at'], 'users_active_last_seen_index');
        });

        // ── user_two_factor_auth ────────────────────────────────────────────
        $schema->create('user_two_factor_auth', function (Blueprint $table): void {
            $table->id()->unsigned();

            // Relation 1-1 avec users.
            $table->foreignId('user_id')->unique();

            // Secret TOTP chiffré applicativement.
            $table->string('secret');

            // JSON de hashs de codes de récupération.
            $table->text('recovery_codes')->nullable();

            $table->dateTime('confirmed_at')->nullable();

            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // ── user_sessions ───────────────────────────────────────────────────
        $schema->create('user_sessions', function (Blueprint $table): void {
            $table->id()->unsigned();

            // Identifiant opaque exposé au front.
            $table->string('public_id', 36)->unique();

            $table->foreignId('user_id');

            // Hash SHA-256 du jeton de session.
            $table->string('token_hash', 64)->unique();

            $table->ipAddress('ip_address')->nullable();
            $table->ipAddress('last_ip_address')->nullable();
            $table->string('user_agent', 512)->nullable();

            $table->string('device_name', 100)->nullable();
            $table->string('device_type', 20)->default('unknown');
            $table->string('browser', 50)->nullable();
            $table->string('platform', 50)->nullable();

            $table->boolean('is_remembered')->default(false);

            $table->timestamps();
            $table->dateTime('last_activity_at');
            $table->dateTime('expires_at');

            $table->dateTime('revoked_at')->nullable();
            $table->string('revoked_reason', 30)->nullable();
            // NULL = l'utilisateur lui-même (ou le système).
            $table->foreignId('revoked_by')->nullable()->index();

            // Sessions actives d'un utilisateur.
            $table->index(['user_id', 'revoked_at', 'expires_at']);
            // Tri « récemment utilisée ».
            $table->index(['user_id', 'last_activity_at']);
            // Purge planifiée.
            $table->index(['expires_at', 'revoked_at']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            // L'admin qui a révoqué peut être supprimé sans détruire la session.
            $table->foreign('revoked_by')->references('id')->on('users')->nullOnDelete();
        });

        // ── login_logs ──────────────────────────────────────────────────────
        $schema->create('login_logs', function (Blueprint $table): void {
            $table->id()->unsigned();

            // Nullable : tentative sur un email inexistant.
            $table->foreignId('user_id')->nullable();
            // Session créée par cette connexion réussie (NULL si échec).
            $table->foreignId('user_session_id')->nullable();

            $table->string('email');
            $table->boolean('successful')->default(false);
            $table->string('failure_reason', 100)->nullable();

            $table->ipAddress('ip_address');
            $table->string('user_agent', 512)->nullable();

            $table->dateTime('attempted_at');

            $table->timestamps();

            $table->index(['ip_address', 'attempted_at']);
            $table->index(['email', 'attempted_at']);
            $table->index(['user_id', 'attempted_at']);
            $table->index(['successful', 'attempted_at']);
            $table->index(['user_session_id'], 'login_logs_user_session_id_index');
            $table->index(['attempted_at'], 'login_logs_attempted_at_index');

            // L'historique de sécurité survit à la suppression de l'utilisateur / de la session.
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('user_session_id')->references('id')->on('user_sessions')->nullOnDelete();
        });

        // ── verifications ───────────────────────────────────────────────────
        $schema->create('verifications', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('user_id');

            // email_verification, email_change, two_factor_email, etc.
            $table->string('type');

            // Hash des secrets envoyés par email — jamais en clair.
            $table->string('token_hash');
            $table->string('code_hash');

            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();

            $table->ipAddress('requested_ip')->nullable();

            $table->string('extra')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'type', 'used_at'], 'verifications_user_type_used_index');
            $table->index(['token_hash'], 'verifications_token_hash_index');
            $table->index(['expires_at', 'used_at', 'updated_at']);

            // $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // ── password_resets ─────────────────────────────────────────────────
        $schema->create('password_resets', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('user_id');

            // Hash du jeton envoyé par email.
            $table->string('token');

            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();

            $table->ipAddress('requested_ip')->nullable();

            $table->string('extra')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'used_at'], 'password_resets_user_used_index');
            $table->index(['token'], 'password_resets_token_index');
            $table->index(['expires_at', 'used_at', 'updated_at']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('password_resets');
        $schema->dropIfExists('verifications');
        $schema->dropIfExists('login_logs');
        $schema->dropIfExists('user_sessions');
        $schema->dropIfExists('user_two_factor_auth');
        $schema->dropIfExists('users');
    }
}
