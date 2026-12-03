<?php

declare(strict_types=1);

namespace Core\Realtime\Access;

interface RuleRepositoryInterface
{
    /**
     * Empreinte très peu coûteuse de l'état de la table (une seule requête). Elle change
     * quand une règle est ajoutée, supprimée, modifiée ou (dés)activée.
     */
    public function fingerprint(): string;

    /**
     * Règles ACTIVES et valides. Les lignes invalides sont ignorées et décrites par lastErrors().
     *
     * @return list<ChannelRule>
     */
    public function all(): array;

    /** @return list<string> Problèmes rencontrés lors du dernier all(). */
    public function lastErrors(): array;
}
