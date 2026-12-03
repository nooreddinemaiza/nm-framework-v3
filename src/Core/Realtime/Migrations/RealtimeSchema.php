<?php

declare(strict_types=1);

namespace Core\Realtime\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

/**
 * Schéma du temps réel : organisations, puis règles. Plus aucune table de queues.
 * Remplace DatabaseRuleRepository::createTable() (à supprimer du dépôt).
 */
final class RealtimeSchema  extends Migration
{
    public const EVENTS_LOG = 'realtime_events';
    public const ORGANIZATIONS = 'realtime_organizations';
    public const RULES = 'realtime_channel_rules';

    public function up(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable(self::ORGANIZATIONS)) {
            $schema->create(self::ORGANIZATIONS, function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->boolean('is_system')->default(false);
                $table->timestamps();
            });
        }
        if (!$schema->hasTable(self::RULES)) {
            $schema->create(self::RULES, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->index();
                $table->string('name');
                $table->string('pattern');
                $table->string('action');
                $table->string('effect');
                $table->string('subject_type');
                $table->string('subject_value')->nullable();
                $table->string('subject_param')->nullable();
                $table->integer('auto_subscribe')->default(0);
                $table->boolean('is_system')->default(false);
                $table->integer('enabled')->default(1);
                // timestamps() (et non integer) : paginate() compare created_at à 'Y-m-d H:i:s'
                $table->timestamps();
            });
        }
        if (!$schema->hasTable(self::EVENTS_LOG)) {
            $schema->create(self::EVENTS_LOG, function (Blueprint $table): void {
                $table->id();
                $table->string('channel');
                $table->text('payload');
                $table->integer('created_at'); // timestamp UNIX : purge portable
            });
        }
    }
    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists(self::ORGANIZATIONS);
        $schema->dropIfExists(self::RULES);
        $schema->dropIfExists(self::EVENTS_LOG);
    }
}
