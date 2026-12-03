<?php

declare(strict_types=1);

namespace Core\Console;

abstract class Command
{
    abstract public function getName(): string;

    public function getDescription(): string
    {
        return '';
    }

    /**
     * @return int Code de sortie (0 = succès, non-zéro = échec), convention shell standard.
     */
    abstract public function handle(Input $input, Output $output): int;
}
