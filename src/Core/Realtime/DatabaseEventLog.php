<?php

declare(strict_types=1);

namespace Core\Realtime;

use Core\Database\Connection;
use InvalidArgumentException;
use TypeError;
use UnexpectedValueException;

/**
 * Implémentation SQL (SQLite/MySQL/Postgres). Le payload est du texte brut (idéalement du
 * JSON) : jamais de serialize().
 *
 * ÉCRITURE : appendMany() regroupe les événements en INSERT multi-lignes (450 lignes ou
 * 1 Mio par requête au maximum) : 1000 destinataires = 3 requêtes au lieu de 1000.
 *
 * LECTURE : si Connection expose un select(sql, bindings) multi-lignes (détecté
 * automatiquement, ou forcé via $bulkRead), since() lit tout un lot en UNE requête ;
 * sinon repli sur selectOne, une requête par événement.
 */
final class DatabaseEventLog implements EventLogInterface
{
    private const TABLE = 'realtime_events';

    private bool $bulkUnusable = false;

    /** Plafond d'un appel appendMany() (protège la mémoire). */
    public const MAX_BATCH = 50000;
    private const ROWS_PER_STATEMENT = 450;      // 2 paramètres par ligne : sous la limite historique de 999 variables
    private const BYTES_PER_STATEMENT = 1048576;  // reste très en dessous de max_allowed_packet

    /**
     * @param bool|null $bulkRead null = détection automatique de Connection::select()
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?bool $bulkRead = null,
    ) {
    }
    public function append(string $channel, string $payload): void
    {
        ChannelName::assertValid($channel);

        $this->connection->insert(
            'INSERT INTO ' . self::TABLE . ' (channel, payload, created_at) VALUES (?, ?, ?)',
            [$channel, $payload, time()]
        );
    }

    public function appendMany(iterable $events): void
    {
        $rows = [];

        foreach ($events as $event) {
            if (count($rows) >= self::MAX_BATCH) {
                throw new InvalidArgumentException('Lot trop grand (max ' . self::MAX_BATCH . ' événements par appel).');
            }

            $channel = $event['channel'] ?? null;
            $payload = $event['payload'] ?? null;

            if (!is_string($channel) || !is_string($payload)) {
                throw new InvalidArgumentException('Chaque événement doit avoir un "channel" et un "payload" de type chaîne.');
            }

            ChannelName::assertValid($channel);   // tout est validé AVANT la première écriture
            $rows[] = [$channel, $payload];
        }

        $now = time();
        $chunk = [];
        $bytes = 0;

        foreach ($rows as $row) {
            $size = strlen($row[0]) + strlen($row[1]);

            if ($chunk !== [] && (count($chunk) >= self::ROWS_PER_STATEMENT || $bytes + $size > self::BYTES_PER_STATEMENT)) {
                $this->insertChunk($chunk, $now);
                $chunk = [];
                $bytes = 0;
            }

            $chunk[] = $row;
            $bytes += $size;
        }

        if ($chunk !== []) {
            $this->insertChunk($chunk, $now);
        }
    }

    public function since(int $afterId, int $limit = 100, ?string $channel = null): array
    {
        $limit = max(1, min($limit, 1000));

        if (!$this->bulkUnusable && ($this->bulkRead ?? method_exists($this->connection, 'select'))) {
            $sql = 'SELECT id, channel, payload FROM ' . self::TABLE . ' WHERE id > ?';
            $bindings = [$afterId];

            if ($channel !== null) {
                $sql .= ' AND channel = ?';
                $bindings[] = $channel;
            }

            try {
                $rows = $this->connection->select($sql . ' ORDER BY id ASC LIMIT ' . $limit, $bindings);

                if (!is_iterable($rows)) {
                    throw new UnexpectedValueException('select() ne retourne pas de lignes.');
                }

                $events = [];

                foreach ($rows as $row) {
                    $row = (array) $row;

                    if (!isset($row['id'], $row['channel'], $row['payload'])) {
                        throw new UnexpectedValueException('Format de ligne inattendu.');
                    }

                    $events[] = ['id' => (int) $row['id'], 'channel' => (string) $row['channel'], 'payload' => (string) $row['payload']];
                }

                return $events;
            } catch (TypeError | UnexpectedValueException) {
                // Le select() de Connection n'a pas la forme (sql, bindings) -> lignes : on
                // abandonne définitivement la lecture groupée et on repasse sur selectOne.
                // (Les erreurs SQL, elles, ne sont jamais avalées.)
                $this->bulkUnusable = true;
            }
        }

        $events = [];
        $cursor = $afterId;

        while (count($events) < $limit) {
            $sql = 'SELECT id, channel, payload FROM ' . self::TABLE . ' WHERE id > ?';
            $bindings = [$cursor];

            if ($channel !== null) {
                $sql .= ' AND channel = ?';
                $bindings[] = $channel;
            }

            $row = $this->connection->selectOne($sql . ' ORDER BY id ASC LIMIT 1', $bindings);

            if ($row === null) {
                break;
            }

            $cursor = (int) $row['id'];
            $events[] = ['id' => $cursor, 'channel' => (string) $row['channel'], 'payload' => (string) $row['payload']];
        }

        return $events;
    }

    /** @param list<array{0: string, 1: string}> $chunk */
    private function insertChunk(array $chunk, int $now): void
    {
        $bindings = [];

        foreach ($chunk as [$channel, $payload]) {
            $bindings[] = $channel;
            $bindings[] = $payload;
        }

        // $now est un entier généré ici : le littéral est sûr et économise un paramètre par ligne.
        $this->connection->insert(
            'INSERT INTO ' . self::TABLE . ' (channel, payload, created_at) VALUES '
            . implode(', ', array_fill(0, count($chunk), '(?, ?, ' . $now . ')')),
            $bindings
        );
    }

    public function latestId(): int
    {
        $row = $this->connection->selectOne('SELECT MAX(id) AS aggregate FROM ' . self::TABLE, []);

        return (int) ($row['aggregate'] ?? 0);
    }

    public function purge(int $seconds): void
    {
        $this->connection->delete('DELETE FROM ' . self::TABLE . ' WHERE created_at < ?', [time() - $seconds]);
    }
}
