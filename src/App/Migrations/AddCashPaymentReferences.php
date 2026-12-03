<?php

declare(strict_types=1);

namespace App\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;

final class AddCashPaymentReferences extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->table('cash_movements', function (Blueprint $table): void {
            $table->string('sales_order_id', 20)->nullable();
            $table->string('sales_payment_id', 20)->nullable();
            $table->index(['sales_order_id', 'movement_type'], 'cash_movements_sales_order_index');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->table('cash_movements', function (Blueprint $table): void {
            $table->dropIndex('cash_movements_sales_order_index');
            $table->dropColumn('sales_order_id', 'sales_payment_id');
        });
    }
}
