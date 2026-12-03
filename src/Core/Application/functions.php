<?php

use App\Application;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Config\Environment;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Core\Security\Auth\AuthenticatableInterface;
use Core\Security\Authorization\Gate;

if (!function_exists('app')) {
    /**
     * Récupère l'instance de l'application.
     *
     * @return Application|mixed
     */
    function app()
    {
        /** @var Application $app */
        static $app = null;
        global $application;
        if (isset($application) && $application instanceof Application) {
            $app = $application;
        } else
            throw new Exception("Erreur lors de la récupération de l'instance de l'application.", 1);

        return $app;
    }
}
if (!function_exists('environment')) {
    /**
     * Résout et met en cache l'instance partagée d'Environment.
     *
     * Point d'entrée UNIQUE utilisé par toutes les fonctions env_* ci-dessous :
     * ça garantit qu'elles opèrent toutes sur la même instance, contrairement
     * à l'ancienne version où env() en créait une séparément du conteneur.
     *
     * Priorité de résolution :
     *   1. Binding EnvironmentInterface déjà présent dans le conteneur.
     *   2. Construction manuelle avec logger.
     *   3. Construction manuelle sans logger (dernier recours).
     */
    function environment(): EnvironmentInterface
    {
        static $environment = null;
        if ($environment instanceof EnvironmentInterface) {
            return $environment;
        }

        try {
            $resolved = app()->get(EnvironmentInterface::class);

            if ($resolved instanceof EnvironmentInterface) {
                return $environment = $resolved;
            }
        } catch (Throwable) {
            // Rien n'est bindé dans le conteneur : on construit manuellement ci-dessous.
        }

        try {
            return $environment = new Environment(
                files: app()->get(FileInterface::class),
                reader: app()->get(FileReaderInterface::class),
                writer: app()->get(FileWriterInterface::class),
                logger: app()->get(LoggerInterface::class),
            );
        } catch (Throwable $e) {
            try {
                app()->get(LoggerInterface::class)?->error("Erreur lors de l'initialisation de l'environnement", [
                    'error' => $e->getMessage(),
                ]);
            } catch (Throwable) {
                // Ignorer les erreurs de logging.
            }

            return $environment = new Environment(
                files: app()->get(FileInterface::class),
                reader: app()->get(FileReaderInterface::class),
                writer: app()->get(FileWriterInterface::class),
            );
        }
    }
}
if (!function_exists('env')) {
    /**
     * Récupère une variable d'environnement.
     */
    function env(string $key, mixed $default = null): mixed
    {
        try {
            return environment()->get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }
}

if (!function_exists('trans')) {
    /**
     * Traduit une clé depuis les catalogues PHP du service de traduction.
     *
     * @param array<string, string|int|float> $replace
     */
    function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        return app()->translator()->get($key, $replace, $locale);
    }
}

if (!function_exists('__')) {
    /**
     * Alias concis de trans(), utilisable dans les contrôleurs et les vues PHP.
     *
     * @param array<string, string|int|float> $replace
     */
    function __(string $key, array $replace = [], ?string $locale = null): string
    {
        return trans($key, $replace, $locale);
    }
}

/**
 * À inclure une fois au bootstrap (là où sont déjà vos autres helpers globaux),
 * après avoir enregistré le Gate dans le container.
 *
 * Usage dans un contrôleur ou une vue :
 *   if (can('users.edit')) { ... }
 *   if (can('manage-user', $targetUser)) { ... }
 */
if (!function_exists('can')) {
    function can(string $ability, mixed ...$arguments): bool
    {
        /** @var Gate $gate */
        $gate = app()->get(Gate::class);

        if (!$gate->has($ability)) {
            if (function_exists('app') && app()->has('env') && app()->get('env') === 'local') {
                trigger_error("Ability [{$ability}] non définie.", E_USER_WARNING);
            }
            return false;
        }

        return $gate->allows($ability, ...$arguments);
    }
}

if (!function_exists('cannot')) {
    function cannot(string $ability, mixed ...$arguments): bool
    {
        return !can($ability, ...$arguments);
    }
}
if (!function_exists('can_as')) {
    function can_as(AuthenticatableInterface $actor, string $ability, mixed ...$arguments): bool
    {
        /** @var Gate $gate */
        $gate = app()->get(Gate::class);

        return $gate->has($ability) && $gate->forUser($actor)->allows($ability, ...$arguments);
    }
}