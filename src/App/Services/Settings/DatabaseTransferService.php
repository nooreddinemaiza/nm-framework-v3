<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Services\Installation\InstallationService;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;
use PDO;
use Throwable;

/**
 * Responsabilité unique : préparer une NOUVELLE base lorsque la connexion
 * change (initialisation vierge ou transfert des données sensibles).
 *
 * Garanties :
 *  - l'ancienne base n'est jamais modifiée ni supprimée ;
 *  - le .env n'est écrit par l'appelant qu'après le succès de cette étape ;
 *  - une table cible déjà remplie bloque le transfert (on n'écrase pas
 *    les données d'une autre application).
 */
final class DatabaseTransferService
{
    /**
     * Tables copiées telles quelles, DANS L'ORDRE des dépendances
     * (clés étrangères). Elles contiennent les comptes ET les données
     * issues des seeders (rôles, permissions…) : à compléter avec toute
     * autre table seedée ou sensible de l'application.
     */
    public const TABLES = ['roles', 'users', 'role_user'];

    /** Table dont la présence prouve qu'une base a déjà été initialisée. */
    private const SENTINEL_TABLE = 'users';

    public function __construct(private readonly InstallationService $installer)
    {
    }

    /**
     * Base vierge : migrations + seeders sur la cible.
     *
     * @param array<string, string> $target
     */
    public function initialize(array $target): void
    {
        $this->installer->migrate($target);
        $this->installer->seed($this->installer->connectionFor($target));
    }

    /**
     * Reprise d'une base existante : elle doit déjà contenir le schéma.
     *
     * @param array<string, string> $target
     */
    public function assertInitialized(array $target): void
    {
        try {
            $pdo = $this->pdo($target);
            $pdo->query('SELECT 1 FROM ' . $this->quote((string) $target['DB_DRIVER'], self::SENTINEL_TABLE) . ' LIMIT 1');
        } catch (Throwable) {
            throw new InputErrorException(errors: [
                'strategy' => "La base cible ne semble pas initialisée (table « " . self::SENTINEL_TABLE . " » introuvable). "
                    . 'Choisissez « Transférer » ou « Réinitialiser ».',
            ]);
        }
    }

    /**
     * Migre la cible puis copie les tables sensibles depuis la source.
     *
     * @param array<string, string> $source réglages de la base actuelle
     * @param array<string, string> $target réglages de la nouvelle base
     * @return array<string, int> nombre de lignes copiées par table
     */
    public function run(array $source, array $target, bool $reseed = false): array
    {
        $this->installer->migrate($target);

        $from = $this->pdo($source);
        $to = $this->pdo($target);
        $driver = (string) $target['DB_DRIVER'];

        $this->foreignKeys($to, $driver, false);
        $copied = [];
        try {
            foreach (self::TABLES as $table) {
                $copied[$table] = $this->copyTable($from, $to, (string) $source['DB_DRIVER'], $driver, $table);
            }
        } finally {
            $this->foreignKeys($to, $driver, true);
        }

        if ($driver === 'pgsql') {
            $this->realignSequences($to);
        }

        if ($reseed) {
            // Les seeders sont idempotents (upsert) : sans danger après la copie.
            $this->installer->seed($this->installer->connectionFor($target));
        }

        return $copied;
    }

    private function copyTable(PDO $from, PDO $to, string $fromDriver, string $toDriver, string $table): int
    {
        try {
            $rows = $from->query('SELECT * FROM ' . $this->quote($fromDriver, $table));
        } catch (Throwable) {
            return 0; // table absente de la source : rien à copier
        }

        $target = $this->quote($toDriver, $table);
        if ((int) $to->query("SELECT COUNT(*) FROM {$target}")->fetchColumn() > 0) {
            throw new FailedProcessingException(
                "La table « {$table} » de la base cible contient déjà des données : transfert annulé, rien n'a été modifié."
            );
        }

        $count = 0;
        $insert = null;
        $to->beginTransaction();
        try {
            while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
                $insert ??= $to->prepare(sprintf(
                    'INSERT INTO %s (%s) VALUES (%s)',
                    $target,
                    implode(', ', array_map(fn(string $c): string => $this->quote($toDriver, $c), array_keys($row))),
                    implode(', ', array_fill(0, count($row), '?')),
                ));
                $insert->execute(array_values($row));
                $count++;
            }
            $to->commit();
        } catch (Throwable $e) {
            if ($to->inTransaction()) {
                $to->rollBack();
            }
            throw new FailedProcessingException("Le transfert de la table « {$table} » a échoué : " . $e->getMessage());
        }

        return $count;
    }

    private function foreignKeys(PDO $pdo, string $driver, bool $enabled): void
    {
        if ($driver === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=' . ($enabled ? '1' : '0'));
        }
        // pgsql et sqlite : l'ordre de TABLES suffit.
    }

    /** PostgreSQL : après insertion d'identifiants explicites, la séquence doit repartir du maximum. */
    private function realignSequences(PDO $pdo): void
    {
        foreach (self::TABLES as $table) {
            try {
                $t = $this->quote('pgsql', $table);
                $pdo->query("SELECT setval(pg_get_serial_sequence('{$t}', 'id'), (SELECT COALESCE(MAX(id), 1) FROM {$t}))");
            } catch (Throwable) {
                // table sans colonne « id » auto-incrémentée : rien à faire
            }
        }
    }

    /** @param array<string, string> $settings */
    private function pdo(array $settings): PDO
    {
        $d = $this->installer->dsn((string) $settings['DB_DRIVER'], $settings);

        return new PDO($d['dsn'], $d['username'], $d['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    private function quote(string $driver, string $identifier): string
    {
        return $driver === 'mysql'
            ? '`' . str_replace('`', '``', $identifier) . '`'
            : '"' . str_replace('"', '""', $identifier) . '"';
    }
}