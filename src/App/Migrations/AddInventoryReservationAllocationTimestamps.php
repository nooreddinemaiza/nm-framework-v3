<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class AddInventoryReservationAllocationTimestamps extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('inventory_reservation_allocations')) {
            return;
        }

        if (!$schema->hasColumn('inventory_reservation_allocations', 'created_at')) {
            $schema->alter('inventory_reservation_allocations', add: static function (Blueprint $table): void {
                $table->dateTime('created_at')->nullable();
            });
        }

        if (!$schema->hasColumn('inventory_reservation_allocations', 'updated_at')) {
            $schema->alter('inventory_reservation_allocations', add: static function (Blueprint $table): void {
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('inventory_reservation_allocations')) {
            return;
        }

        $columns = array_values(array_filter(
            ['created_at', 'updated_at'],
            static fn(string $column): bool => $schema->hasColumn('inventory_reservation_allocations', $column)
        ));
        if ($columns === []) {
            return;
        }

        $schema->alter('inventory_reservation_allocations', drop: static function (Blueprint $table) use ($columns): void {
            $table->dropColumn(...$columns);
        });
    }
}
