<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;
use Core\Database\Schema\Migration;
use Core\Database\Schema\Migrator;

final class MigrateRollbackCommand extends Command
{
    /**
     * @param array<string, Migration> $migrations
     */
    public function __construct(
        private readonly Migrator $migrator,
        private readonly array $migrations,
    ) {
    }

    public function getName(): string
    {
        return 'migrate:rollback';
    }

    public function getDescription(): string
    {
        return 'Annule les dernières migrations exécutées (--step=N, défaut 1).';
    }

    public function handle(Input $input, Output $output): int
    {
        $steps = (int) ($input->option('step', '1') ?: '1');

        $rolledBack = $this->migrator->rollback($this->migrations, $steps);

        if ($rolledBack === []) {
            $output->line('Rien à annuler.');

            return 0;
        }

        foreach ($rolledBack as $name) {
            $output->warn("Annulé : {$name}");
        }

        return 0;
    }
}
