<?php

declare(strict_types=1);

namespace Core\Console;

use Throwable;

final class ConsoleApplication
{
    /** @var array<string, Command> */
    private array $commands = [];

    public function register(Command $command): void
    {
        $this->commands[$command->getName()] = $command;
    }

    /**
     * @param list<string> $argv argv SANS le nom du script (typiquement array_slice($argv, 1)).
     */
    public function run(array $argv): int
    {
        [$commandName, $input] = ArgvParser::parse($argv);
        $output = new Output();

        if ($commandName === null || $commandName === 'list') {
            $this->listCommands($output);

            return 0;
        }

        if (!isset($this->commands[$commandName])) {
            $output->error("Commande introuvable : [{$commandName}].");
            $this->listCommands($output);

            return 1;
        }

        try {
            return $this->commands[$commandName]->handle($input, $output);
        } catch (Throwable $e) {
            $output->error('Erreur : ' . $e->getMessage());

            return 1;
        }
    }

    /**
     * @return list<string>
     */
    public function getCommandNames(): array
    {
        return array_keys($this->commands);
    }

    private function listCommands(Output $output): void
    {
        $output->line('Commandes disponibles :');

        foreach ($this->commands as $name => $command) {
            $description = $command->getDescription();
            $output->line('  ' . $name . ($description !== '' ? " - {$description}" : ''));
        }
    }
}
