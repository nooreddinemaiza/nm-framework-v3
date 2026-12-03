<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class CreatePublicRegistrationAttemptsTable extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('public_registration_attempts', function (Blueprint $table): void {
            $table->id()->unsigned();
            $table->foreignId('user_id')->nullable();
            $table->ipAddress('ip_address');
            $table->string('email', 120);
            $table->boolean('successful')->default(false);
            $table->string('failure_reason', 100)->nullable();
            $table->dateTime('attempted_at');
            $table->timestamps();

            $table->index(['ip_address', 'successful', 'attempted_at'], 'public_registration_attempt_ip_index');
            $table->index(['email', 'attempted_at'], 'public_registration_attempt_email_index');
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('public_registration_attempts');
    }
}
