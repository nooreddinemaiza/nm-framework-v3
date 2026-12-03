<?php

declare(strict_types=1);

namespace App\Seeders;

use Core\Database\Seeder;

final class InventorySettingsSeeder extends Seeder
{
    /**
     * @var array<string, array{value: string, type: string}>
     */
    private const DEFAULTS = [
        'inventory.simple_dashboard.enabled' => ['value' => 'true', 'type' => 'boolean'],
        'inventory.default_min_qty' => ['value' => '5', 'type' => 'decimal'],
        'inventory.default_movement_quantity' => ['value' => '1', 'type' => 'decimal'],
    ];

    public function run(): void
    {
        $this->seedCatalogDefaults();
        $this->seedInventoryDefaults();

        foreach (self::DEFAULTS as $key => $default) {
            if ($this->connection->selectOne('SELECT id FROM settings WHERE `key` = ? LIMIT 1', [$key]) !== null) {
                continue;
            }

            $now = date('Y-m-d H:i:s');
            $this->connection->insert(
                'INSERT INTO settings (`key`, value, type, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                [$key, $default['value'], $default['type'], $now, $now]
            );
        }
    }

    private function seedCatalogDefaults(): void
    {
        $now = date('Y-m-d H:i:s');
        if ($this->connection->selectOne('SELECT id FROM catalog_categories WHERE name = ? LIMIT 1', ['Général']) === null) {
            $this->connection->statement(
                'INSERT INTO catalog_categories (parent_id, name, status, sort_order, creation_token, created_at, updated_at)
                 VALUES (NULL, ?, ?, 0, NULL, ?, ?)',
                ['Général', 'active', $now, $now]
            );
        }

        if ($this->connection->selectOne('SELECT id FROM catalog_brands WHERE name = ? LIMIT 1', ['Sans marque']) === null) {
            $this->connection->statement(
                'INSERT INTO catalog_brands (name, status, created_at, updated_at) VALUES (?, ?, ?, ?)',
                ['Sans marque', 'active', $now, $now]
            );
        }
    }

    private function seedInventoryDefaults(): void
    {
        $now = date('Y-m-d H:i:s');
        if ($this->connection->selectOne('SELECT id FROM inventory_units WHERE code = ? LIMIT 1', ['PCS']) === null) {
            $this->connection->statement(
                'INSERT INTO inventory_units (code, name, precision_scale, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?)',
                ['PCS', 'Pièce', 6, $now, $now]
            );
        }

        $warehouse = $this->connection->selectOne(
            'SELECT id, default_location_id FROM inventory_warehouses WHERE code = ? LIMIT 1',
            ['DEFAULT']
        );
        if ($warehouse === null) {
            $this->connection->statement(
                'INSERT INTO inventory_warehouses (code, name, default_location_id, is_active, created_at, updated_at)
                 VALUES (?, ?, NULL, 1, ?, ?)',
                ['DEFAULT', 'Entrepôt principal', $now, $now]
            );
            $warehouse = [
                'id' => (int) $this->connection->lastInsertId(),
                'default_location_id' => null,
            ];
        }

        $location = $this->connection->selectOne(
            'SELECT id FROM inventory_locations WHERE warehouse_id = ? AND code = ? LIMIT 1',
            [(int) $warehouse['id'], 'STOCK']
        );
        if ($location === null) {
            $this->connection->statement(
                'INSERT INTO inventory_locations
                    (warehouse_id, parent_id, code, name, location_type, is_available, is_active, created_at, updated_at)
                 VALUES (?, NULL, ?, ?, ?, 1, 1, ?, ?)',
                [(int) $warehouse['id'], 'STOCK', 'Stock principal', 'storage', $now, $now]
            );
            $location = ['id' => (int) $this->connection->lastInsertId()];
        }

        if ($warehouse['default_location_id'] === null) {
            $this->connection->statement(
                'UPDATE inventory_warehouses SET default_location_id = ?, updated_at = ? WHERE id = ?',
                [(int) $location['id'], $now, (int) $warehouse['id']]
            );
        }
    }
}
