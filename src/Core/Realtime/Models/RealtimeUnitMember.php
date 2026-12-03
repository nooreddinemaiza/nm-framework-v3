<?php

declare(strict_types=1);

namespace Core\Realtime\Models;

use Core\Database\Model;

/**
 * Modèle pivot représentant l'appartenance d'un utilisateur à une unité.
 *
 * Table : realtime_unit_members
 *
 * @property int    $id
 * @property int    $unit_id
 * @property int    $user_id
 * @property string $created_at
 * @property string $updated_at
 */
final class RealtimeUnitMember extends Model
{
    protected static string $table = 'realtime_unit_members';

    protected static string $primaryKey = 'id';

    protected static bool $timestamps = true;

    protected static bool $softDeletes = false;

    // ============================================
    // RELATIONS
    // ============================================

    /**
     * Unité associée.
     */
    public function unit(): ?RealtimeUnit
    {
        /** @var RealtimeUnit|null $unit */
        $unit = RealtimeUnit::find((int) $this->unit_id);

        return $unit;
    }

    // ============================================
    // SCOPES / HELPERS
    // ============================================

    /**
     * Adhésions d'un utilisateur.
     *
     * @return list<static>
     */
    public static function forUser(int $userId): array
    {
        /** @var list<static> $members */
        $members = static::where('user_id', '=', $userId)->get();

        return $members;
    }

    /**
     * Membres d'une unité.
     *
     * @return list<static>
     */
    public static function forUnit(int $unitId): array
    {
        /** @var list<static> $members */
        $members = static::where('unit_id', '=', $unitId)->get();

        return $members;
    }

    /**
     * Vérifie l'existence d'une adhésion.
     */
    public static function existsFor(int $unitId, int $userId): bool
    {
        return static::where('unit_id', '=', $unitId)
            ->where('user_id', '=', $userId)
            ->exists();
    }

    /**
     * Attache un utilisateur à une unité (idempotent).
     */
    public static function attach(int $unitId, int $userId): bool
    {
        if (static::existsFor($unitId, $userId)) {
            return false;
        }

        static::create([
            'unit_id' => $unitId,
            'user_id' => $userId,
        ]);

        return true;
    }

    /**
     * Détache un utilisateur d'une unité.
     */
    public static function detach(int $unitId, int $userId): bool
    {
        $deleted = static::where('unit_id', '=', $unitId)
            ->where('user_id', '=', $userId)
            ->delete();

        return $deleted > 0;
    }
}