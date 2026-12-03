<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

use Core\Database\Connection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Règles stockées en base. N'utilise que select/selectOne de Connection.
 *
 * Une règle est EFFECTIVE si elle est activée (enabled = 1) ET si son organisation est
 * active (status = 'active') : désactiver une organisation coupe donc ses règles à chaud.
 *
 * Politique d'échec (fail-closed) :
 *  - règle "allow" invalide : ignorée et signalée (lastErrors) ; ignorer un allow ne peut
 *    qu'ENLEVER des accès ;
 *  - toute autre règle invalide (deny, effet inconnu/mal saisi) : le chargement ÉCHOUE.
 *    Ignorer un deny ouvrirait un accès. Le moteur conserve alors les dernières règles
 *    valides (ou refuse de démarrer s'il n'en a pas encore) ;
 *  - plus de MAX_RULES règles effectives : le chargement échoue (pas de troncature silencieuse).
 *
 * Validez à l'ÉCRITURE avec validateRow() : une règle invalide ne doit jamais être enregistrée.
 */
final class DatabaseRuleRepository implements RuleRepositoryInterface
{
    private const TABLE = 'realtime_channel_rules';
    private const ORG_TABLE = 'realtime_organizations';
    private const MAX_RULES = 5000;

    private const EFFECTIVE_FROM = ' FROM ' . self::TABLE . ' r INNER JOIN ' . self::ORG_TABLE . ' o ON o.id = r.organization_id';
    private const EFFECTIVE_WHERE = " WHERE r.enabled = 1 AND o.status = 'active'";

    /** @var list<string> */
    private array $errors = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * À appeler avant tout INSERT/UPDATE d'une règle (contrôleur d'administration).
     *
     * @param array<string, mixed> $row
     * @throws InvalidArgumentException si la règle est invalide
     */
    public static function validateRow(array $row): ChannelRule
    {
        return ChannelRule::fromRow($row);
    }

    /**
     * Empreinte de l'ensemble EFFECTIF (règles activées d'organisations actives) : elle change
     * quand une règle est ajoutée, supprimée, modifiée (updated_at), activée/désactivée, ou
     * quand une organisation est activée/désactivée.
     */
    public function fingerprint(): string
    {
        $row = $this->connection->selectOne(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(r.id), 0) AS ids, COALESCE(MAX(r.id), 0) AS max_id,'
            . ' MAX(r.updated_at) AS r_upd, MAX(o.updated_at) AS o_upd'
            . self::EFFECTIVE_FROM . self::EFFECTIVE_WHERE,
            []
        );

        return implode(':', [
            $row['cnt'] ?? 0,
            $row['ids'] ?? 0,
            $row['max_id'] ?? 0,
            $row['r_upd'] ?? '',
            $row['o_upd'] ?? '',
        ]);
    }

    public function all(): array
    {
        $this->errors = [];

        // UNE requête (au lieu d'une par règle) : ne bloque pas la boucle d'événements.
        $rows = $this->connection->select(
            'SELECT r.*' . self::EFFECTIVE_FROM . self::EFFECTIVE_WHERE
            . ' ORDER BY r.id ASC LIMIT ' . (self::MAX_RULES + 1),
            []
        );

        if (count($rows) > self::MAX_RULES) {
            throw new RuntimeException('Plus de ' . self::MAX_RULES . ' règles effectives : chargement refusé (aucune troncature silencieuse).');
        }

        $rules = [];

        foreach ($rows as $row) {
            try {
                $rules[] = ChannelRule::fromRow($row);
            } catch (InvalidArgumentException $e) {
                $message = 'Règle #' . ($row['id'] ?? '?') . ' invalide : ' . $e->getMessage();

                if (($row['effect'] ?? null) === 'allow') {
                    $this->errors[] = $message . ' (ignorée)';   // ignorer un allow est sans danger

                    continue;
                }

                throw new RuntimeException($message . ' — chargement refusé : ignorer cette règle pourrait ouvrir un accès.', 0, $e);
            }
        }

        return $rules;
    }

    public function lastErrors(): array
    {
        return $this->errors;
    }
}