<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\QueryBuilder;
use DateTimeImmutable;

/**
 * Purge de données d'un modèle : corbeille, anciennes lignes, conservation
 * des N dernières, vidage de table.
 *
 *   $purge = Crud::for(Log::class)->purge();
 *
 *   $purge->dryRun()->olderThan(90);          // combien seraient supprimées ? (rien n'est supprimé)
 *   $purge->olderThan(90);                    // suppression réelle des lignes de + de 90 jours
 *   $purge->trashed(30);                      // vide la corbeille (soft delete > 30 jours)
 *   $purge->keepLatest(1000);                 // ne garde que les 1000 plus récentes
 *   $purge->matching(fn ($q) => $q->where('level', '=', 'debug'));
 *   $purge->truncate(confirm: true);
 *
 * Toutes les méthodes retournent le nombre de lignes supprimées (ou, en mode
 * dryRun(), le nombre de lignes qui SERAIENT supprimées).
 *
 * Garde-fous :
 *  - une purge sans condition WHERE est refusée (utiliser deleteAll() / truncate()
 *    avec confirm: true) ;
 *  - suppression par lots (batchSize) pour limiter la durée des verrous ;
 *  - les lots ne sont PAS encapsulés dans une seule transaction : une purge
 *    interrompue a supprimé les lots précédents.
 *  - pas de hooks par ligne (les modèles ne sont pas instanciés) ; si un CrudAudit est
 *    fourni, chaque ligne supprimée est journalisée (action « purged ») ;
 *  - ENREGISTREMENTS SYSTÈME (colonne is_system) : toutes les purges ciblées les épargnent ;
 *    deleteAll() et truncate() sont refusés tant que la table en contient (ils ne peuvent
 *    pas les épargner).
 */
final class CrudPurger
{
    private bool $dryRun = false;

    private int $batchSize = 1000;

    public function __construct(
        private readonly CrudConfig $config,
        private readonly ?CrudAudit $audit = null,
    ) {
    }

    // --- Options (retournent une copie) ---------------------------------------------------------------------

    /** Simule : compte sans supprimer. */
    public function dryRun(bool $dryRun = true): self
    {
        $clone = clone $this;
        $clone->dryRun = $dryRun;

        return $clone;
    }

    public function batchSize(int $size): self
    {
        $clone = clone $this;
        $clone->batchSize = max(1, $size);

        return $clone;
    }

    // --- Purges ciblées -----------------------------------------------------------------------------------------

    /**
     * Supprime définitivement les lignes en corbeille (soft delete).
     * $olderThanDays : uniquement celles supprimées depuis plus de N jours ; null = toute la corbeille.
     */
    public function trashed(?int $olderThanDays = null): int
    {
        $this->assertSoftDeletes();
        $column = $this->config->deletedAtColumn();
        $cutoff = $olderThanDays !== null && $olderThanDays > 0 ? $this->cutoff($olderThanDays) : null;

        return $this->purge(
            static function (QueryBuilder $query) use ($column, $cutoff): void {
                $query->whereNotNull($column);

                if ($cutoff !== null) {
                    $query->where($column, '<', $cutoff);
                }
            },
            soft: false,
            withTrashed: true
        );
    }

    /** Alias de trashed(). */
    public function emptyTrash(?int $olderThanDays = null): int
    {
        return $this->trashed($olderThanDays);
    }

    /**
     * Supprime les lignes plus anciennes que $days jours (colonne created_at par défaut).
     *
     * @param bool $soft true : soft delete au lieu d'une suppression réelle (modèle avec soft delete).
     * @param Closure(QueryBuilder): mixed|null $scope Restriction supplémentaire.
     */
    public function olderThan(int $days, ?string $dateColumn = null, bool $soft = false, ?Closure $scope = null): int
    {
        return $this->before($this->cutoff(max(0, $days)), $dateColumn, $soft, $scope);
    }

    /**
     * Supprime les lignes dont $dateColumn est antérieure à $datetime (format « Y-m-d H:i:s »).
     *
     * @param Closure(QueryBuilder): mixed|null $scope
     */
    public function before(string $datetime, ?string $dateColumn = null, bool $soft = false, ?Closure $scope = null): int
    {
        $column = $this->dateColumn($dateColumn);

        return $this->purge(
            static function (QueryBuilder $query) use ($column, $datetime, $scope): void {
                if ($scope !== null) {
                    $scope($query);
                }

                $query->where($column, '<', $datetime);
            },
            soft: $soft,
            withTrashed: !$soft && $this->config->usesSoftDeletes()
        );
    }

    /**
     * Supprime les lignes correspondant à une portée libre construite avec le QueryBuilder.
     *
     *   $purge->matching(fn (QueryBuilder $q) => $q->where('status', '=', 'expired'));
     *
     * @param Closure(QueryBuilder): mixed $scope
     */
    public function matching(Closure $scope, bool $soft = false, bool $includeTrashed = false): int
    {
        return $this->purge($scope, $soft, $includeTrashed && !$soft);
    }

    /**
     * Ne conserve que les $keep dernières lignes (selon $orderColumn, clé primaire par défaut)
     * et supprime les autres. Avec une colonne de date, deux lignes de même valeur à la
     * frontière sont supprimées ensemble : préférez la clé primaire pour un résultat exact.
     *
     * @param Closure(QueryBuilder): mixed|null $scope Ne considère que les lignes de cette portée.
     */
    public function keepLatest(int $keep, ?string $orderColumn = null, ?Closure $scope = null, bool $soft = false): int
    {
        if ($keep < 1) {
            throw CrudException::unsafe('keepLatest(0) supprimerait tout : utilisez deleteAll() ou truncate().');
        }

        $column = $orderColumn ?? $this->config->primaryKey();

        if (!$this->config->isSortable($column)) {
            throw CrudException::invalidField($this->config->modelName(), $column, 'colonne de tri non autorisée');
        }

        $probe = $this->config->newQuery();

        if ($scope !== null) {
            $scope($probe);
        }

        $boundary = $probe->select($column)->orderBy($column, 'DESC')->offset($keep)->limit(1)->get();

        if ($boundary === []) {
            return 0; // Moins de $keep lignes : rien à purger.
        }

        $threshold = $boundary[0];

        return $this->purge(
            static function (QueryBuilder $query) use ($column, $threshold, $scope): void {
                if ($scope !== null) {
                    $scope($query);
                }

                $query->where($column, '<=', $threshold);
            },
            soft: $soft,
            withTrashed: !$soft && $this->config->usesSoftDeletes()
        );
    }

    // --- Purges globales (confirmation obligatoire) ------------------------------------------------------------------

    /**
     * Supprime TOUTES les lignes (DELETE, auto-incrément conservé), corbeille comprise.
     */
    public function deleteAll(bool $confirm = false): int
    {
        $this->assertConfirmed($confirm, 'deleteAll()');
        $this->assertNoSystemRows('deleteAll()');
        $count = $this->config->newRawQuery(true)->count();

        if ($this->dryRun || $count === 0) {
            return $count;
        }

        $this->config->newQuery()->forceDeleteAll(true);

        return $count;
    }

    /**
     * Vide la table. MySQL / PostgreSQL : TRUNCATE (réinitialise l'auto-incrément ;
     * échoue si des clés étrangères pointent vers la table). SQLite n'a pas de
     * TRUNCATE : DELETE FROM est utilisé à la place (compteur non réinitialisé).
     */
    public function truncate(bool $confirm = false): int
    {
        $this->assertConfirmed($confirm, 'truncate()');
        $this->assertNoSystemRows('truncate()');
        $count = $this->config->newRawQuery(true)->count();

        if ($this->dryRun) {
            return $count;
        }

        $query = $this->config->newQuery();

        if ($this->config->driver() === 'sqlite') {
            $query->forceDeleteAll(true);
        } else {
            $query->truncate(true);
        }

        return $count;
    }

    // --- Interne ------------------------------------------------------------------------------------------------------------------

    /**
     * @param Closure(QueryBuilder): mixed $scope
     */
    private function purge(Closure $scope, bool $soft, bool $withTrashed): int
    {
        if ($soft) {
            $this->assertSoftDeletes();
        }

        $matched = $this->scoped($scope, $withTrashed)->count();

        if ($this->dryRun || $matched === 0) {
            return $matched;
        }

        $primaryKey = $this->config->primaryKey();
        $deleted = 0;

        do {
            /** @var list<int|string> $ids */
            $ids = $this->scoped($scope, $withTrashed)
                ->select($primaryKey)
                ->orderBy($primaryKey, 'ASC')
                ->limit($this->batchSize)
                ->get();

            if ($ids === []) {
                break;
            }

            $target = $this->config->newQuery();

            if ($withTrashed && $this->config->usesSoftDeletes()) {
                $target->withTrashed();
            }

            $target->whereIn($primaryKey, $ids);
            $affected = $soft ? $target->delete() : $target->forceDelete();
            $deleted += $affected;

            if ($affected > 0) {
                $this->audit?->recordBulk('purged', array_values($ids), ['soft' => $soft]);
            }

            // Rien de supprimé alors que des lignes correspondent : on s'arrête (évite une boucle infinie).
            if ($affected === 0) {
                break;
            }
        } while (count($ids) === $this->batchSize);

        return $deleted;
    }

    /**
     * @param Closure(QueryBuilder): mixed $scope
     */
    private function scoped(Closure $scope, bool $withTrashed): QueryBuilder
    {
        $query = $this->config->newQuery();

        if ($withTrashed && $this->config->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $scope($query);

        if ($query->getWhereBuilder()->getWheres() === []) {
            throw CrudException::unsafe('Purge sans condition refusée : utilisez deleteAll() ou truncate().');
        }

        // Après le contrôle ci-dessus (sinon l'exclusion compterait comme une « condition »).
        $this->config->excludeSystem($query);

        return $query;
    }

    private function cutoff(int $days): string
    {
        return (new DateTimeImmutable("-{$days} days"))->format('Y-m-d H:i:s');
    }

    private function dateColumn(?string $column): string
    {
        if ($column !== null) {
            if (!$this->config->isFilterable($column)) {
                throw CrudException::invalidField($this->config->modelName(), $column, 'colonne de date non autorisée');
            }

            return $column;
        }

        if (!$this->config->usesTimestamps()) {
            throw CrudException::notSupported(
                $this->config->modelName() . " n'a pas de timestamps : précisez la colonne de date."
            );
        }

        return $this->config->createdAtColumn();
    }

    private function assertSoftDeletes(): void
    {
        if (!$this->config->usesSoftDeletes()) {
            throw CrudException::notSupported(
                $this->config->modelName() . " n'utilise pas le soft delete."
            );
        }
    }

    private function assertNoSystemRows(string $operation): void
    {
        if (!$this->config->hasSystem()) {
            return;
        }

        $query = $this->config->newRawQuery(true);
        $this->config->onlySystem($query);

        if ($query->exists()) {
            throw new CrudException(
                "{$operation} refusé : {$this->config->table()} contient des enregistrements système. "
                . 'Utilisez olderThan() / keepLatest() / matching() : les lignes système sont épargnées.',
                [],
                CrudException::KIND_SYSTEM
            );
        }
    }

    private function assertConfirmed(bool $confirm, string $operation): void
    {
        if (!$confirm) {
            throw CrudException::unsafe("{$operation} supprimerait toutes les lignes de {$this->config->table()}.");
        }
    }
}
