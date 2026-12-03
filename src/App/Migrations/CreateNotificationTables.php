<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

/**
 * Notifications : contenu, audiences visées et destinataires réels.
 */
final class CreateNotificationTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        // ── notifications ───────────────────────────────────────────────────
        // data : JSON (title, message, url…) ; created_by NULL = système.
        $schema->create('notifications', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('type', 100)->index();
            $table->text('data');

            $table->foreignId('created_by')->nullable()->index();

            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('sent_at')->nullable()->index();
            $table->dateTime('expires_at')->nullable();

            $table->timestamps();

            // Envoi différé : notifications planifiées non encore envoyées.
            $table->index(['sent_at', 'scheduled_at'], 'notifications_dispatch_index');
            $table->index(['expires_at'], 'notifications_expires_at_index');

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        // ── notification_audiences ──────────────────────────────────────────
        // audience_id référence users / roles / groups selon audience_type
        // (relation polymorphique : pas de clé étrangère possible).
        $schema->create('notification_audiences', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('notification_id')->index();
            $table->enum('audience_type', ['user', 'role', 'group', 'broadcast']);
            $table->foreignId('audience_id')->nullable();

            $table->index(['audience_type', 'audience_id']);

            $table->foreign('notification_id')->references('id')->on('notifications')->cascadeOnDelete();
        });

        // ── notification_receivers ──────────────────────────────────────────
        $schema->create('notification_receivers', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('notification_id');
            $table->foreignId('user_id');

            $table->dateTime('read_at')->nullable();

            $table->timestamps(); // created_at, updated_at, deleted_at

            $table->uniqueCombo(['notification_id', 'user_id']);
            $table->index(['user_id', 'deleted_at', 'read_at']);
            $table->index(['user_id', 'created_at']);

            $table->foreign('notification_id')->references('id')->on('notifications')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('notification_receivers');
        $schema->dropIfExists('notification_audiences');
        $schema->dropIfExists('notifications');
    }
}
