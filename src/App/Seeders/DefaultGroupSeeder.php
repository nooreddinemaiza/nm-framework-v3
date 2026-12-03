<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\Group;
use Core\Database\Seeder;

final class DefaultGroupSeeder extends Seeder
{
    public function run(): void
    {
        if (Group::findBySlug('default') !== null) {
            return;
        }

        Group::createWithOwner(null, [
            'name' => 'Default',
            'slug' => 'default',
            'description' => 'Groupe par défaut pour les nouveaux utilisateurs.',
            'is_private' => false,
            'is_system' => true,
        ]);
    }
}
