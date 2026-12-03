<?php

declare(strict_types=1);

namespace App\Services\Installation;

final class InstallableServiceCatalog
{
    /**
     * Register future installable services here and assign their migrations.
     *
     * @return array<string, array{name: string, description: string, migrations: list<string>, seeders: list<class-string<\Core\Database\Seeder>>, dependencies?: list<string>}>
     */
    public static function all(): array
    {
        return [
            //Add services here, for example:
            'translation' => [
                'name' => 'Traduction',
                'description' => 'Traduction des interfaces en arabe marocain et en français de France, avec choix de langue par visiteur.',
                'migrations' => [],
                'seeders' => [],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function migrationNames(): array
    {
        $names = [];
        foreach (self::all() as $service) {
            array_push($names, ...$service['migrations']);
        }

        return $names;
    }
}