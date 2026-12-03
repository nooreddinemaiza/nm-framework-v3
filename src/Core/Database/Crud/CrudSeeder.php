<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\Seeder\Auto\AutoSeeder;
use Core\Database\Seeder\Auto\SeedReport;
use Core\Database\Seeder\Faker\Faker;

/**
 * Seed d'un modèle, construit sur votre AutoSeeder (schéma lu en base, clés
 * étrangères, unicité) et votre Faker. Cette classe ajoute le lien avec le
 * modèle : table déduite, defaults CRUD, soft delete, lignes explicites.
 *
 *   $seed = Crud::for(User::class)->seeder();
 *
 *   $seed->with(['role' => 'member', 'password' => $hash])->seed(50);
 *   $seed->trashedRate(0.1)->seed(100);            // ~10 % de lignes en corbeille
 *   $seed->override('posts', ['status' => 'published'])->seedMany(['users' => 20, 'posts' => 100]);
 *   $seed->insert([['name' => 'Admin', 'email' => 'admin@example.com']]);   // lignes connues
 *   $seed->using(30, fn (Faker $f, int $i) => ['name' => "User {$i}", 'email' => "u{$i}@example.com"]);
 *   $seed->reseed(50, confirm: true);              // vide puis régénère
 *
 * Remarques :
 *  - Un AutoSeeder neuf est construit à chaque exécution (registre d'unicité
 *    rechargé depuis la base : pas d'état périmé).
 *  - La colonne système (is_system) vaut toujours 0 pour les lignes générées : les comptes
 *    protégés se créent explicitement (insert() avec systemField dans fillable(), ou with()).
 *  - Les champs exclus (ex. password) reçoivent une valeur Faker quelconque :
 *    fixez-les avec with(['password' => $hashCalculéUneFois]).
 *  - insert() et using() passent par CrudService::createMany() : fillable(),
 *    required() et defaults() s'appliquent, un champ exclu absent de fillable()
 *    est ignoré.
 */
final class CrudSeeder
{
    private ?Faker $faker = null;

    private ?string $locale = null;

    private float $nullRate = 0.1;

    private bool $useSqlDefaults = true;

    private bool $useConfigDefaults = true;

    private int $parentRows = 10;

    private float $trashedRate = 0.0;

    /** @var array<string, array<string, mixed>> Surcharges par table. */
    private array $overrides = [];

    /** @var list<string> */
    private array $excludedTables = [];

    public function __construct(private readonly CrudConfig $config)
    {
    }

    // --- Configuration ----------------------------------------------------------------------------------

    public function locale(string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    public function faker(Faker $faker): self
    {
        $this->faker = $faker;

        return $this;
    }

    /** Probabilité (0 à 1) qu'une colonne nullable reçoive NULL. */
    public function nullRate(float $rate): self
    {
        $this->nullRate = $rate;

        return $this;
    }

    /** true : les colonnes ayant un DEFAULT SQL sont laissées à leur défaut. */
    public function useSqlDefaults(bool $use = true): self
    {
        $this->useSqlDefaults = $use;

        return $this;
    }

    /** true : les valeurs de CrudConfig::defaults() sont imposées aux lignes générées. */
    public function useConfigDefaults(bool $use = true): self
    {
        $this->useConfigDefaults = $use;

        return $this;
    }

    /** Nombre de lignes générées dans une table parente vide. */
    public function parentRows(int $rows): self
    {
        $this->parentRows = $rows;

        return $this;
    }

    /**
     * Part (0 à 1) des lignes générées placées en corbeille (modèle avec soft delete).
     * Par défaut 0 : aucune ligne n'est créée déjà supprimée.
     */
    public function trashedRate(float $rate): self
    {
        $this->trashedRate = max(0.0, min(1.0, $rate));

        return $this;
    }

    /**
     * Impose des valeurs (ou fn (Faker $faker, array $rowSoFar): mixed) sur les
     * colonnes de la table du modèle.
     *
     * @param array<string, mixed> $columns
     */
    public function with(array $columns): self
    {
        return $this->override($this->config->table(), $columns);
    }

    /**
     * Idem pour une autre table (parente ou enfant) incluse dans seedMany().
     *
     * @param array<string, mixed> $columns
     */
    public function override(string $table, array $columns): self
    {
        $this->overrides[$table] = [...($this->overrides[$table] ?? []), ...$columns];

        return $this;
    }

    /** Tables jamais alimentées (« migrations » est déjà exclue par AutoSeeder). */
    public function excludeTables(string ...$tables): self
    {
        $this->excludedTables = array_values(array_unique([...$this->excludedTables, ...$tables]));

        return $this;
    }

    // --- Exécution -------------------------------------------------------------------------------------------

    /**
     * Génère $count lignes aléatoires pour la table du modèle (tables parentes
     * vides remplies automatiquement par AutoSeeder).
     */
    public function seed(int $count = 10): SeedReport
    {
        return $this->auto()->seed($this->config->table(), $count);
    }

    /**
     * @param array<string, int> $plan Nombre de lignes par table.
     */
    public function seedMany(array $plan): SeedReport
    {
        return $this->auto()->seedMany($plan);
    }

    /**
     * Insère des lignes explicites (comptes d'administration, référentiels...).
     *
     * @param list<array<string, mixed>> $rows
     * @return int Nombre de lignes insérées.
     */
    public function insert(array $rows): int
    {
        return (new CrudService($this->config))->createMany($rows);
    }

    /**
     * Génère $count lignes avec votre propre générateur.
     *
     * @param Closure(Faker, int): array<string, mixed> $factory Reçoit le Faker et l'index (1..$count).
     * @return int Nombre de lignes insérées.
     */
    public function using(int $count, Closure $factory): int
    {
        $faker = $this->makeFaker();
        $service = new CrudService($this->config);
        $inserted = 0;
        $batch = [];

        for ($i = 1; $i <= $count; $i++) {
            $batch[] = $factory($faker, $i);

            if (count($batch) === 500) {
                $inserted += $service->createMany($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $inserted += $service->createMany($batch);
        }

        return $inserted;
    }

    /**
     * Vide la table puis la remplit. DESTRUCTIF : $confirm = true obligatoire.
     * $truncate = true utilise TRUNCATE (auto-incrément remis à zéro) au lieu de DELETE.
     */
    public function reseed(int $count = 10, bool $confirm = false, bool $truncate = false): SeedReport
    {
        $purger = new CrudPurger($this->config);

        if ($truncate) {
            $purger->truncate($confirm);
        } else {
            $purger->deleteAll($confirm);
        }

        return $this->seed($count);
    }

    // --- Interne ----------------------------------------------------------------------------------------------------

    private function auto(): AutoSeeder
    {
        $auto = new AutoSeeder($this->config->connection(), $this->config->grammar(), $this->faker);

        if ($this->locale !== null) {
            $auto->locale($this->locale);
        }

        $auto->nullRate($this->nullRate)
            ->useDefaults($this->useSqlDefaults)
            ->parentRows($this->parentRows);

        if ($this->excludedTables !== []) {
            $auto->exclude(...$this->excludedTables);
        }

        $own = $this->config->table();

        // Les surcharges explicites (with()) l'emportent sur celles déduites de la configuration.
        $auto->override($own, [...$this->derivedOverrides(), ...($this->overrides[$own] ?? [])]);

        foreach ($this->overrides as $table => $columns) {
            if ($table !== $own) {
                $auto->override($table, $columns);
            }
        }

        return $auto;
    }

    /**
     * Surcharges déduites de la configuration CRUD : defaults() et soft delete.
     *
     * @return array<string, mixed>
     */
    private function derivedOverrides(): array
    {
        $derived = [];

        if ($this->useConfigDefaults) {
            foreach ($this->config->getDefaults() as $field => $default) {
                $derived[$field] = static fn (Faker $faker, array $row): mixed => $default instanceof Closure
                    ? $default()
                    : $default;
            }
        }

        // Sans cela, AutoSeeder remplirait la colonne système au hasard : lignes générées en lecture seule.
        // Un seed ne crée jamais d'enregistrement système (with(['is_system' => 1]) ou insert() pour en créer).
        if ($this->config->hasSystem()) {
            $derived[(string) $this->config->systemColumn()] = static fn (Faker $faker, array $row): int => 0;
        }

        if ($this->config->usesSoftDeletes()) {
            $rate = $this->trashedRate;

            // Sans cela, AutoSeeder remplirait deleted_at (colonne nullable) et la plupart des lignes seraient « supprimées ».
            $derived[$this->config->deletedAtColumn()] = static fn (Faker $faker, array $row): ?string => $rate > 0.0
                && $faker->random()->chance($rate)
                    ? date('Y-m-d H:i:s', time() - random_int(0, 30 * 86400))
                    : null;
        }

        return $derived;
    }

    private function makeFaker(): Faker
    {
        if ($this->faker !== null) {
            return $this->faker;
        }

        return $this->locale !== null ? new Faker($this->locale) : new Faker();
    }
}
