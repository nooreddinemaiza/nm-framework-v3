<?php

declare(strict_types=1);

namespace Core\Realtime\Models;

use Core\Database\Model;
use Core\Database\QueryBuilder;

/**
 * Modèle représentant une unité (guichet / service) temps réel.
 *
 * Table : realtime_units
 *
 * @property int         $id
 * @property int         $organization_id
 * @property string      $type
 * @property string      $status
 * @property int|null    $created_by
 * @property array|null  $metadata
 * @property string      $created_at
 * @property string      $updated_at
 */
final class RealtimeUnit extends Model
{
    protected static string $table = 'realtime_units';

    protected static string $primaryKey = 'id';

    protected static bool $timestamps = true;

    protected static bool $softDeletes = false;

    /**
     * @var list<string>
     */
    protected static array $jsonColumns = ['metadata'];

    public const STATUS_ACTIVE   = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_BUSY     = 'busy';

    // ============================================
    // RELATIONS
    // ============================================

    /**
     * Organisation propriétaire.
     */
    public function organization(): ?RealtimeOrganization
    {
        /** @var RealtimeOrganization|null $org */
        $org = RealtimeOrganization::find((int) $this->organization_id);

        return $org;
    }

    /**
     * Membres de cette unité.
     *
     * @return list<RealtimeUnitMember>
     */
    public function members(): array
    {
        /** @var list<RealtimeUnitMember> $members */
        $members = RealtimeUnitMember::where('unit_id', '=', $this->getKey())->get();

        return $members;
    }

    /**
     * QueryBuilder pour les membres de cette unité.
     */
    public function membersQuery(): QueryBuilder
    {
        return RealtimeUnitMember::where('unit_id', '=', $this->getKey());
    }

    /**
     * Tickets assignés à cette unité.
     *
     * @return list<RealtimeQueueTicket>
     */
    public function tickets(): array
    {
        /** @var list<RealtimeQueueTicket> $tickets */
        $tickets = RealtimeQueueTicket::where('unit_id', '=', $this->getKey())->get();

        return $tickets;
    }

    /**
     * QueryBuilder pour les tickets de cette unité.
     */
    public function ticketsQuery(): QueryBuilder
    {
        return RealtimeQueueTicket::where('unit_id', '=', $this->getKey());
    }

    // ============================================
    // SCOPES / HELPERS
    // ============================================

    /**
     * Unités d'une organisation.
     *
     * @return list<static>
     */
    public static function forOrganization(int $organizationId): array
    {
        /** @var list<static> $units */
        $units = static::where('organization_id', '=', $organizationId)->get();

        return $units;
    }

    /**
     * Unités par type.
     *
     * @return list<static>
     */
    public static function byType(string $type): array
    {
        /** @var list<static> $units */
        $units = static::where('type', '=', $type)->get();

        return $units;
    }

    /**
     * Unités actives.
     *
     * @return list<static>
     */
    public static function active(): array
    {
        /** @var list<static> $units */
        $units = static::where('status', '=', self::STATUS_ACTIVE)->get();

        return $units;
    }

    /**
     * Unités créées par un utilisateur donné.
     *
     * @return list<static>
     */
    public static function createdBy(int $userId): array
    {
        /** @var list<static> $units */
        $units = static::where('created_by', '=', $userId)->get();

        return $units;
    }

    /**
     * Vérifie si un utilisateur est membre.
     */
    public function hasMember(int $userId): bool
    {
        return RealtimeUnitMember::where('unit_id', '=', $this->getKey())
            ->where('user_id', '=', $userId)
            ->exists();
    }

    /**
     * Ajoute un membre (idempotent).
     */
    public function addMember(int $userId): bool
    {
        return RealtimeUnitMember::attach((int) $this->getKey(), $userId);
    }

    /**
     * Retire un membre.
     */
    public function removeMember(int $userId): bool
    {
        return RealtimeUnitMember::detach((int) $this->getKey(), $userId);
    }

    /**
     * Change le statut.
     */
    public function setStatus(string $status): bool
    {
        return $this->update(['status' => $status]);
    }

    /**
     * Récupère une valeur de metadata.
     */
    public function getMetadata(string $key, mixed $default = null): mixed
    {
        $metadata = $this->metadata ?? [];

        return $metadata[$key] ?? $default;
    }

    /**
     * Définit une valeur de metadata.
     */
    public function setMetadata(string $key, mixed $value): bool
    {
        $metadata = $this->metadata ?? [];
        $metadata[$key] = $value;

        return $this->update(['metadata' => $metadata]);
    }

    /**
     * Nombre de tickets en cours pour cette unité.
     */
    public function activeTicketCount(): int
    {
        return (int) RealtimeQueueTicket::where('unit_id', '=', $this->getKey())
            ->whereIn('status', [
                RealtimeQueueTicket::STATUS_PENDING,
                RealtimeQueueTicket::STATUS_CALLED,
            ])
            ->count();
    }
}