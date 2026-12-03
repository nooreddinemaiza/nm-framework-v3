<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\Model;

/**
 * Point d'entrée de l'extension CRUD : un CrudService unique par modèle.
 *
 * Configuration à la volée (le service est conservé pour les appels suivants) :
 *
 *   Crud::for(User::class)
 *       ->exclude(['password', 'remember_token'])
 *       ->fillable(['name', 'email', 'password', 'role'])
 *       ->required(['name', 'email'])
 *       ->searchable(['name', 'email']);
 *
 *   $user = Crud::for(User::class)->create([...]);
 *
 * Ou une fois pour toutes au bootstrap (appliquée au premier Crud::for()) :
 *
 *   Crud::define(User::class, fn (CrudService $crud) => $crud
 *       ->exclude(['password'])
 *       ->fillable(['name', 'email', 'password']));
 *
 * Model::setConnection() doit avoir été appelé avant toute opération.
 */
final class Crud
{
    /** @var array<class-string<Model>, CrudService> */
    private static array $services = [];

    /** @var array<class-string<Model>, Closure(CrudService): mixed> */
    private static array $definitions = [];

    private function __construct()
    {
    }

    /**
     * @param class-string<Model> $model
     */
    public static function for(string $model): CrudService
    {
        $model = ltrim($model, '\\');

        if (isset(self::$services[$model])) {
            return self::$services[$model];
        }

        $service = new CrudService(new CrudConfig($model));

        if (isset(self::$definitions[$model])) {
            (self::$definitions[$model])($service);
        }

        return self::$services[$model] = $service;
    }

    /**
     * Déclare la configuration d'un modèle sans l'instancier : appliquée au
     * premier Crud::for(). Remplace une définition précédente et invalide le
     * service déjà créé.
     *
     * @param class-string<Model> $model
     * @param Closure(CrudService): mixed $configure
     */
    public static function define(string $model, Closure $configure): void
    {
        $model = ltrim($model, '\\');
        self::$definitions[$model] = $configure;
        unset(self::$services[$model]);
    }

    /**
     * Service neuf, non mis en cache (configuration isolée : tests, cas particuliers).
     *
     * @param class-string<Model> $model
     */
    public static function fresh(string $model): CrudService
    {
        $model = ltrim($model, '\\');
        $service = new CrudService(new CrudConfig($model));

        if (isset(self::$definitions[$model])) {
            (self::$definitions[$model])($service);
        }

        return $service;
    }

    /**
     * @param class-string<Model> $model
     */
    public static function has(string $model): bool
    {
        return isset(self::$services[ltrim($model, '\\')]);
    }

    /**
     * Oublie le service (et sa définition) d'un modèle, ou tous si null.
     *
     * @param class-string<Model>|null $model
     */
    public static function forget(?string $model = null): void
    {
        if ($model === null) {
            self::$services = [];
            self::$definitions = [];

            return;
        }

        $model = ltrim($model, '\\');
        unset(self::$services[$model], self::$definitions[$model]);
    }
}
