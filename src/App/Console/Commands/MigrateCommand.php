<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Database\Schema\Migration;
use Core\Database\Schema\Migrator;

final class MigrateCommand extends Command
{
    /**
     * @param array<string, Migration> $migrations Nom => instance, dans l'ordre d'exécution voulu.
     */
    public function __construct(
        private readonly Migrator $migrator,
        private readonly array $migrations,
    ) {
    }

    public function getName(): string
    {
        return 'migrate';
    }

    public function getDescription(): string
    {
        return 'Exécute les migrations en attente.';
    }

    public function handle(Input $input, Output $output): int
    {
        $ran = $this->migrator->run($this->migrations);

        if ($ran === []) {
            $output->line('Rien à migrer.');

            return 0;
        }

        foreach ($ran as $name) {
            $output->info("Migré : {$name}");
        }

        return 0;
    }
}
