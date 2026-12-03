<?php

declare(strict_types=1);

namespace Core\Database\Crud;

use Closure;
use Core\Database\Connection;
use Core\Database\Model;
use Core\Database\Paginator;
use Core\Database\QueryBuilder;
use PDO;
use Throwable;
use WeakMap;

/**
 * Journal d'audit d'un modèle : qui a fait quoi, quand, avec le diff avant/après.
 *
 * Activation (une fois par modèle) :
 *
 *   Crud::for(User::class)->audit();
 *
 * Création de la table (une fois, p. ex. dans une migration ou au déploiement) :
 *
 *   CrudAudit::install($connection);               // ou CrudAudit::schema('mysql') pour le SQL
 *
 * Identité de l'auteur (une fois, au bootstrap ou dans le contrôleur) :
 *
 *   CrudAudit::actorUsing(fn (): array => ['id' => $user->id, 'label' => $user->email, 'ip' => $ip]);
 *
 * Ce qui est journalisé (une ligne par enregistrement concerné) :
 *   created | updated | deleted | restored | force_deleted   (opérations « modèle », via hooks)
 *   bulk_updated | bulk_deleted | bulk_restored | bulk_force_deleted | adjusted | purged
 *                                                              (opérations en masse, sans hooks)
 *
 * Format de la colonne « changes » (JSON) :
 *   created / deleted / restored / force_deleted : {"snapshot": {champ: valeur, ...}}
 *   updated  : {"fields": {champ: {"from": ancienne, "to": nouvelle}}}
 *   bulk_updated : {"bulk": true, "values": {champ: valeur}}   (les anciennes valeurs ne sont pas lues)
 *   adjusted : {"field": "stock", "delta": -3}
 *
 * Sécurité : les champs exclus (mots de passe...) et attributs $hidden ne sont JAMAIS
 * enregistrés en clair ; un champ exclu modifié apparaît comme « ••••••••».
 *
 * Fiabilité : par défaut une erreur d'écriture du journal est consignée (error_log) mais
 * n'annule pas l'opération métier. CrudAudit::strict() inverse ce comportement.
 *
 * Limite : une opération en masse n'enregistre que ce qu'elle connaît (identifiants et
 * valeurs appliquées), pas l'état précédent de chaque ligne.
 */
final class CrudAudit
{
    public const MASK = '••••••••';

    private const MAX_VALUE_LENGTH = 1000;

    private const INSERT_CHUNK = 100;

    private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    private static string $table = 'crud_audit_logs';

    private static ?Closure $actor = null;

    private static bool $strict = false;

    /** @var WeakMap<Model, array{snapshot: array<string, mixed>, masked: list<string>}> */
    private WeakMap $before;

    /** @var WeakMap<Model, true> */
    private WeakMap $forced;

    public function __construct(private readonly CrudConfig $config)
    {
        $this->before = new WeakMap();
        $this->forced = new WeakMap();
    }
    /**
     * Une entrée du journal d'un enregistrement (null si introuvable).
     *
     * @return array<string, mixed>|null
     */
    public function entry(int|string $recordId, int|string $entryId): ?array
    {
        $rows = $this->query()
            ->where('resource', '=', $this->config->table())
            ->where('record_id', '=', (string) $recordId)
            ->where('id', '=', $entryId)
            ->limit(1)
            ->get();

        return $rows === [] ? null : $this->present($rows[0]);
    }
    // --- Configuration globale ---------------------------------------------------------------------------

    public static function useTable(string $table): void
    {
        if (preg_match(self::IDENTIFIER, $table) !== 1) {
            throw CrudException::notSupported("Nom de table d'audit invalide : {$table}.");
        }

        self::$table = $table;
    }

    public static function table(): string
    {
        return self::$table;
    }

    /**
     * @param Closure(): (array{id?: int|string|null, label?: string|null, ip?: string|null}|null)|null $resolver
     */
    public static function actorUsing(?Closure $resolver): void
    {
        self::$actor = $resolver;
    }

    /** true : une erreur d'écriture du journal fait échouer l'opération (exception CrudException). */
    public static function strict(bool $strict = true): void
    {
        self::$strict = $strict;
    }

    // --- Installation -----------------------------------------------------------------------------------------

    /**
     * Instructions SQL de création de la table (idempotentes) pour un pilote.
     *
     * @return list<string>
     */
    public static function schema(string $driver, ?string $table = null): array
    {
        $table ??= self::$table;

        if (preg_match(self::IDENTIFIER, $table) !== 1) {
            throw CrudException::notSupported("Nom de table d'audit invalide : {$table}.");
        }

        return match ($driver) {
            'mysql' => [
                "CREATE TABLE IF NOT EXISTS `{$table}` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `resource` VARCHAR(128) NOT NULL,
                    `record_id` VARCHAR(64) NOT NULL,
                    `action` VARCHAR(32) NOT NULL,
                    `actor_id` VARCHAR(64) NULL,
                    `actor_label` VARCHAR(191) NULL,
                    `ip` VARCHAR(45) NULL,
                    `changes` MEDIUMTEXT NULL,
                    `created_at` DATETIME NOT NULL,
                    INDEX `idx_{$table}_record` (`resource`, `record_id`, `id`),
                    INDEX `idx_{$table}_actor` (`actor_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            ],
            'pgsql' => [
                "CREATE TABLE IF NOT EXISTS \"{$table}\" (
                    \"id\" BIGSERIAL PRIMARY KEY,
                    \"resource\" VARCHAR(128) NOT NULL,
                    \"record_id\" VARCHAR(64) NOT NULL,
                    \"action\" VARCHAR(32) NOT NULL,
                    \"actor_id\" VARCHAR(64) NULL,
                    \"actor_label\" VARCHAR(191) NULL,
                    \"ip\" VARCHAR(45) NULL,
                    \"changes\" TEXT NULL,
                    \"created_at\" TIMESTAMP NOT NULL
                )",
                "CREATE INDEX IF NOT EXISTS \"idx_{$table}_record\" ON \"{$table}\" (\"resource\", \"record_id\", \"id\")",
                "CREATE INDEX IF NOT EXISTS \"idx_{$table}_actor\" ON \"{$table}\" (\"actor_id\")",
            ],
            'sqlite' => [
                "CREATE TABLE IF NOT EXISTS \"{$table}\" (
                    \"id\" INTEGER PRIMARY KEY AUTOINCREMENT,
                    \"resource\" VARCHAR(128) NOT NULL,
                    \"record_id\" VARCHAR(64) NOT NULL,
                    \"action\" VARCHAR(32) NOT NULL,
                    \"actor_id\" VARCHAR(64) NULL,
                    \"actor_label\" VARCHAR(191) NULL,
                    \"ip\" VARCHAR(45) NULL,
                    \"changes\" TEXT NULL,
                    \"created_at\" DATETIME NOT NULL
                )",
                "CREATE INDEX IF NOT EXISTS \"idx_{$table}_record\" ON \"{$table}\" (\"resource\", \"record_id\", \"id\")",
                "CREATE INDEX IF NOT EXISTS \"idx_{$table}_actor\" ON \"{$table}\" (\"actor_id\")",
            ],
            default => throw CrudException::notSupported("Pilote non pris en charge pour le journal d'audit : {$driver}."),
        };
    }

    /**
     * Crée la table d'audit si elle n'existe pas.
     */
    public static function install(Connection $connection, ?string $table = null): void
    {
        $pdo = $connection->getPdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        foreach (self::schema($driver, $table) as $statement) {
            $pdo->exec($statement);
        }
    }

    // --- Branchement sur CrudService ---------------------------------------------------------------------------

    /**
     * Enregistre les hooks created / updated / deleted / restored sur le service.
     */
    public function register(CrudService $crud): void
    {
        $excluded = $this->config->getExcluded();

        $crud->on('created', function (Model $model): void {
            $this->write('created', $model->getKey(), ['snapshot' => $this->snapshot($model)]);
        });

        $crud->on('updating', function (array $data, ?Model $model) use ($excluded): ?array {
            if ($model !== null) {
                $this->before[$model] = [
                    'snapshot' => $this->snapshot($model),
                    'masked'   => array_values(array_intersect(array_keys($data), $excluded)),
                ];
            }

            return null; // Données inchangées.
        });

        $crud->on('updated', function (Model $model): void {
            $this->recordUpdate($model);
        });

        $crud->on('deleting', function (Model $model): ?bool {
            $this->before[$model] = ['snapshot' => $this->snapshot($model), 'masked' => []];

            return null;
        });

        $crud->on('deleted', function (Model $model): void {
            $force = isset($this->forced[$model]);
            $this->write($force ? 'force_deleted' : 'deleted', $model->getKey(), [
                'snapshot' => $this->before[$model]['snapshot'] ?? $this->snapshot($model),
            ]);
            unset($this->before[$model], $this->forced[$model]);
        });

        $crud->on('restored', function (Model $model): void {
            $this->write('restored', $model->getKey(), []);
        });
    }

    /**
     * Appelé par CrudService::forceDelete() : distingue la suppression réelle de la corbeille.
     */
    public function markForce(Model $model): void
    {
        $this->forced[$model] = true;
    }

    /**
     * Journalise une opération en masse (une ligne par identifiant).
     *
     * @param list<int|string> $ids
     * @param array<string, mixed> $payload Contenu de « changes » (ex. ['bulk' => true, 'values' => [...]]).
     */
    public function recordBulk(string $action, array $ids, array $payload = []): void
    {
        if ($ids === []) {
            return;
        }

        if (isset($payload['values']) && is_array($payload['values'])) {
            $payload['values'] = $this->maskExcluded($this->clipAll($payload['values']));
        }

        $json = $this->encode($payload);
        $actor = $this->actor();
        $now = $this->config->now();
        $rows = [];

        foreach ($ids as $id) {
            $rows[] = $this->row($action, $id, $json, $actor, $now);
        }

        try {
            foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
                $this->query()->insertMany($chunk);
            }
        } catch (Throwable $e) {
            $this->fail($e);
        }
    }

    // --- Lecture ---------------------------------------------------------------------------------------------------

    /**
     * Historique d'un enregistrement, du plus récent au plus ancien.
     */
    public function history(int|string $recordId, int $page = 1, int $perPage = 20): Paginator
    {
        $paginator = $this->query()
            ->where('resource', '=', $this->config->table())
            ->where('record_id', '=', (string) $recordId)
            ->orderBy('id', 'DESC')
            ->paginate(max(1, $page), max(1, min($perPage, 100)));

        return $paginator->map(fn(array $row): array => $this->present($row));
    }

    // --- Interne ----------------------------------------------------------------------------------------------------

    private function recordUpdate(Model $model): void
    {
        $memo = $this->before[$model] ?? null;
        unset($this->before[$model]);

        if ($memo === null) {
            return;
        }

        $after = $this->snapshot($model);
        $ignored = $this->config->usesTimestamps() ? [$this->config->updatedAtColumn()] : [];
        $fields = [];

        foreach (array_unique([...array_keys($memo['snapshot']), ...array_keys($after)]) as $field) {
            if (in_array($field, $ignored, true)) {
                continue;
            }

            $from = $memo['snapshot'][$field] ?? null;
            $to = $after[$field] ?? null;

            if (!$this->same($from, $to)) {
                $fields[$field] = ['from' => $this->clip($from), 'to' => $this->clip($to)];
            }
        }

        foreach ($memo['masked'] as $field) {
            $fields[$field] = ['from' => self::MASK, 'to' => self::MASK];
        }

        if ($fields === []) {
            return; // Mise à jour sans effet : rien à journaliser.
        }

        $this->write('updated', $model->getKey(), ['fields' => $fields]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Model $model): array
    {
        return $this->clipAll($this->config->present($model));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function clipAll(array $values): array
    {
        return array_map(fn(mixed $value): mixed => $this->clip($value), $values);
    }

    private function clip(mixed $value): mixed
    {
        if (is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            return mb_substr($value, 0, self::MAX_VALUE_LENGTH) . '…';
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function maskExcluded(array $values): array
    {
        foreach ($this->config->getExcluded() as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = self::MASK;
            }
        }

        return $values;
    }

    private function same(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        return is_scalar($a) && is_scalar($b) && (string) $a === (string) $b;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function write(string $action, mixed $recordId, array $payload): void
    {
        if ($recordId === null || $recordId === '') {
            return;
        }

        try {
            $this->query()->insert(
                $this->row($action, $recordId, $this->encode($payload), $this->actor(), $this->config->now())
            );
        } catch (Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * @param array{id: ?string, label: ?string, ip: ?string} $actor
     * @return array<string, mixed>
     */
    private function row(string $action, mixed $recordId, string $json, array $actor, string $now): array
    {
        return [
            'resource'    => $this->config->table(),
            'record_id'   => (string) $recordId,
            'action'      => $action,
            'actor_id'    => $actor['id'],
            'actor_label' => $actor['label'],
            'ip'          => $actor['ip'],
            'changes'     => $json,
            'created_at'  => $now,
        ];
    }

    /**
     * @return array{id: ?string, label: ?string, ip: ?string}
     */
    private function actor(): array
    {
        $info = [];

        if (self::$actor !== null) {
            try {
                $info = (array) ((self::$actor)() ?? []);
            } catch (Throwable) {
                $info = [];
            }
        }

        $label = isset($info['label']) ? mb_substr((string) $info['label'], 0, 191) : null;
        $ip = $info['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null);

        return [
            'id'    => isset($info['id']) ? mb_substr((string) $info['id'], 0, 64) : null,
            'label' => $label === '' ? null : $label,
            'ip'    => $ip === null ? null : mb_substr((string) $ip, 0, 45),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $decoded = json_decode((string) ($row['changes'] ?? ''), true);

        return [
            'id'          => $row['id'] ?? null,
            'action'      => (string) ($row['action'] ?? ''),
            'actor_id'    => $row['actor_id'] ?? null,
            'actor_label' => $row['actor_label'] ?? null,
            'ip'          => $row['ip'] ?? null,
            'created_at'  => $row['created_at'] ?? null,
            'data'        => is_array($decoded) ? $decoded : [],
        ];
    }

    private function query(): QueryBuilder
    {
        return (new QueryBuilder($this->config->connection(), $this->config->grammar()))->table(self::$table);
    }

    private function fail(Throwable $e): void
    {
        if (self::$strict) {
            throw new CrudException("Journal d'audit indisponible : " . $e->getMessage(), [], CrudException::KIND_ERROR);
        }

        error_log("[CrudAudit] écriture impossible ({$this->config->table()}) : " . $e->getMessage());
    }
}
