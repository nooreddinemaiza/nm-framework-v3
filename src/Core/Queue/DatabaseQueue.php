<?php

declare(strict_types=1);

namespace Core\Queue;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\SchemaBuilderInterface;

final class DatabaseQueue
{
    public static function createTable(SchemaBuilderInterface $schema): void
    {
        $schema->create('jobs', static function (Blueprint $table): void {
            $table->string('id', 64)->unique();
            $table->string('queue', 100);
            $table->string('job_class', 255);
            $table->mediumText('encoded_data');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('max_attempts')->default(3);
            $table->unsignedInteger('timeout')->default(60);
            $table->unsignedBigInteger('available_at');
            $table->unsignedBigInteger('created_at');
            $table->string('status', 16)->default(JobPayload::STATUS_PENDING);
            $table->unsignedBigInteger('reserved_at')->nullable();
            $table->index(['queue', 'status', 'available_at'], 'jobs_queue_status_available_index');
        });

        $schema->create('failed_jobs', static function (Blueprint $table): void {
            $table->string('id', 64)->unique();
            $table->string('queue', 100);
            $table->string('job_class', 255);
            $table->mediumText('encoded_data');
            $table->unsignedInteger('attempts');
            $table->string('status', 16)->default(JobPayload::STATUS_FAILED);
            $table->unsignedBigInteger('failed_at');
            $table->mediumText('failed_reason');
            $table->index(['queue', 'failed_at'], 'failed_jobs_queue_failed_at_index');
        });
    }

    public static function dropTables(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('failed_jobs');
        $schema->dropIfExists('jobs');
    }
}
