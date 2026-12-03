<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class AddRegistrationRoleToGroupInvitations extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->alter('group_invitations', add: static function (Blueprint $table): void {
            $table->string('registration_role', 100)->nullable();
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->alter('group_invitations', drop: static function (Blueprint $table): void {
            $table->dropColumn('registration_role');
        });
    }
}
