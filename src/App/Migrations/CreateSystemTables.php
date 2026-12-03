<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Queue\DatabaseQueue;

/**
 * Tables transverses : réglages, tags, médias, journal d'audit, file de jobs
 * et salons temps réel.
 */
final class CreateSystemTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        // ── settings ────────────────────────────────────────────────────────
        $schema->create('settings', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('key')->unique();
            $table->text('value')->nullable();

            // Comment recaster `value` côté applicatif (string/int/bool/json).
            $table->string('type', 20)->default('string');

            $table->timestamps();
        });

        // ── tags ────────────────────────────────────────────────────────────
        $schema->create('tags', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->string('name');
            $table->string('slug')->unique();

            $table->timestamps();

            $table->index(['name'], 'tags_name_index');
        });

        // ── taggables (relation polymorphique) ──────────────────────────────
        $schema->create('taggables', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->foreignId('tag_id')->index();
            $table->morphs('taggable');

            $table->timestamps();

            $table->uniqueCombo(['tag_id', 'taggable_type', 'taggable_id'], 'taggables_tag_entity_unique');
            // Recherche des tags d'une entité.
            $table->index(['taggable_type', 'taggable_id'], 'taggables_entity_index');

            $table->foreign('tag_id')->references('id')->on('tags')->cascadeOnDelete();
        });

        // ── media (relation polymorphique) ──────────────────────────────────
        $schema->create('media', function (Blueprint $table): void {
            $table->id()->unsigned();

            $table->morphs('mediable');

            $table->string('disk', 50)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->bigInteger('size_in_bytes')->nullable();

            $table->timestamps();

            $table->index(['mediable_type', 'mediable_id'], 'media_entity_index');
        });

        // ── activity_logs ───────────────────────────────────────────────────
        // Journal d'audit : qui a fait quoi, sur quelle entité, quand.
        $schema->create('activity_logs', function (Blueprint $table): void {
            $table->id()->unsigned();

            // Nullable : actions système (cron, import...).
            $table->foreignId('user_id')->nullable()->index();

            // Convention "ressource.action", ex : "post.updated".
            $table->string('action')->index();

            $table->morphs('subject', nullable: true);

            $table->text('properties')->nullable();

            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 512)->nullable();

            $table->timestamps();

            $table->index(['created_at']);
            $table->index(['user_id', 'created_at'], 'activity_logs_user_created_index');
            $table->index(['subject_type', 'subject_id'], 'activity_logs_subject_index');

            // L'audit survit à la suppression de l'utilisateur.
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });

        // ── jobs ────────────────────────────────────────────────────────────
        DatabaseQueue::createTable($schema);


    }

    public function down(SchemaBuilderInterface $schema): void
    {
        DatabaseQueue::dropTables($schema);
        $schema->dropIfExists('activity_logs');
        $schema->dropIfExists('media');
        $schema->dropIfExists('taggables');
        $schema->dropIfExists('tags');
        $schema->dropIfExists('settings');
    }
}
