<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Core\Console\Command;
use Core\Console\Input;
use Core\Console\Output;

final class HelloCommand extends Command
{
    public function getName(): string
    {
        return 'hello';
    }

    public function getDescription(): string
    {
        return 'Dit bonjour (--name=... ou argument positionnel).';
    }

    public function handle(Input $input, Output $output): int
    {
        $name = $input->option('name', $input->argument(0, 'world'));
        $upper = $input->flag('upper');

        $message = "Hello, {$name}!";

        if ($upper) {
            $message = strtoupper($message);
        }

        $output->info($message);

        return 0;
    }
}