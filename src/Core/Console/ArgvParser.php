<?php

declare(strict_types=1);

namespace Core\Console;

final class ArgvParser
{
    private function __construct()
    {
        // Classe utilitaire statique uniquement.
    }

    /**
     * @param list<string> $argv Sans le nom du script (déjà retiré par l'appelant, ex: $argv[0]).
     * @return array{0: string|null, 1: Input}
     */
    public static function parse(array $argv): array
    {
        if ($argv === []) {
            return [null, new Input()];
        }

        $commandName = array_shift($argv);
        $arguments   = [];
        $options     = [];

        foreach ($argv as $token) {
            if (!str_starts_with($token, '--')) {
                $arguments[] = $token;

                continue;
            }

            $token = substr($token, 2);

            if (str_contains($token, '=')) {
                [$key, $value] = explode('=', $token, 2);
                $options[$key] = $value;
            } else {
                $options[$token] = true;
            }
        }

        return [$commandName, new Input($arguments, $options)];
    }
}
