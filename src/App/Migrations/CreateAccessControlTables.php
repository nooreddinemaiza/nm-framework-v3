<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

/**
 * Contrôle d'accès : rôles, permissions et leurs tables pivot.
 */
final class CreateAccessControlTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        // ── roles ───────────────────────────────────────────────────────────
        $schema->create('roles', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            // Niveau hiérarchique (0 = le plus bas).
            $table->integer('level')->default(0);

            $table->timestamps();

            $table->index(['level'], 'roles_level_index');
        });

        // ── permissions ─────────────────────────────────────────────────────
        $schema->create('permissions', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('name')->unique();
            $table->text('description')->nullable();

            $table->timestamps();
        });

        // ── role_user ───────────────────────────────────────────────────────
        $schema->create('role_user', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('user_id')->index();
            $table->foreignId('role_id')->index();

            $table->timestamps();

            $table->uniqueCombo(['user_id', 'role_id']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
        });

        // ── permission_role ─────────────────────────────────────────────────
        $schema->create('permission_role', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('role_id')->index();
            $table->foreignId('permission_id')->index();

            $table->timestamps();

            $table->uniqueCombo(['role_id', 'permission_id']);

            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        // ── permission_user ─────────────────────────────────────────────────
        $schema->create('permission_user', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('user_id')->index();
            $table->foreignId('permission_id')->index();
            $table->enum('type', ['grant', 'deny'])->default('deny');
            $table->timestamps();

            $table->uniqueCombo(['user_id', 'permission_id']);

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('permission_user');
        $schema->dropIfExists('permission_role');
        $schema->dropIfExists('role_user');
        $schema->dropIfExists('permissions');
        $schema->dropIfExists('roles');
    }
}
