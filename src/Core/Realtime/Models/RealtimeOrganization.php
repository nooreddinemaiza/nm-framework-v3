<?php

declare(strict_types=1);

namespace Core\Realtime\Models;

use Core\Database\Model;
use Core\Database\QueryBuilder;
use Core\Debug\Debug;

/**
 * Modèle représentant une organisation temps réel.
 *
 * Table : realtime_organizations
 *
 * @property int         $id
 * @property string      $slug
 * @property string      $name
 * @property string|null $description
 * @property string      $status
 * @property string      $created_at
 * @property string      $updated_at
 */
final class RealtimeOrganization extends Model
{
    protected static string $table = 'realtime_organizations';

    protected static string $primaryKey = 'id';

    protected static bool $timestamps = true;

    protected static bool $softDeletes = false;

    public function isJoinable(): bool
    {
        return $this->status === 'active';
    }
    // ============================================
    // SCOPES / HELPERS
    // ============================================

    /**
     * Récupère une organisation par son slug.
     */
    public static function findBySlug(string $slug): ?static
    {
        /** @var static|null $org */
        $org = static::where('slug', '=', $slug)->first();

        return $org;
    }

    /**
     * Toutes les canaux avec un statut donné.
     *
     * @return list<static>
     */
    public static function byStatus(string $status): array
    {
        /** @var list<static> $orgs */
        $orgs = static::where('status', '=', $status)->get();

        return $orgs;
    }

    /**
     * canaux qui acceptent encore des adhésions.
     *
     * @return list<static>
     */
    public static function joinable(): array
    {
        return static::byStatus('active');
    }
    /**
     * Change le statut de l'organisation.
     */
    public function setStatus(string $status): bool
    {
        return $this->update(['status' => $status]);
    }
    public static function slugs(): array
    {
        return static::table()->select('id', 'name as label', 'slug as value')->get() ?? [];
    }
    public static function hasActive(): bool
    {
        return static::where('status', '=', 'active')->first() !== null;
    }
    public static function paginate(\Core\Support\Data\Data $body): \Core\Database\Paginator
    {
        $page = isset($body['page']) ? max(1, (int) $body['page']) : 1;
        $perPage = isset($body['per_page']) ? min(100, max(1, (int) $body['per_page'])) : 10;
        $search = trim((string) ($body['search'] ?? ''));
        $dateFrom = $body['date_from'] ?? null;
        $dateTo = $body['date_to'] ?? null;

        $sortBy = $body['sort_by'] ?? 'id';

        $sortDir = $body['sort_dir'] ?? 'desc';
        $baseQuery = static::table(self::getTable() . ' as o')
            // ->leftJoin(RealtimeQueue::getTable() . ' as q', 'o.id', '=', 'q.organization_id')
            ->leftJoin(RealtimeChannelRule::getTable() . ' as r', 'o.id', '=', 'r.organization_id')
            ->select(
                'o.id',
                'o.name',
                'o.slug',
                'o.description',
                'o.status',
                'o.created_at',
                // 'COUNT(DISTINCT q.id) AS children',
                'COUNT(DISTINCT r.id) AS rules',
            );
        $query = clone $baseQuery;
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('o.name', 'LIKE', "%{$search}%")
                    ->orWhere('o.slug', 'LIKE', "%{$search}%")
                    ->orWhere('o.description', 'LIKE', "%{$search}%")
                ;
            });
        }
        if ($body['status'] !== '' && $body['status'] !== 'all') {

            $query->where('o.status', '=', $body['status']);

        }

        if ($dateFrom) {
            $query->where('o.created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('o.created_at', '<=', $dateTo . ' 23:59:59');
        }

        $allowed = ['id', 'name', 'pattern', 'effect', 'enabled', 'created_at'];
        $sortBy = in_array($body['sort_by'] ?? '', $allowed, true) ? 'r.' . $body['sort_by'] : 'r.id';
        $sortDir = strtolower((string) ($body['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->groupBy(
            'o.id',
            'o.name',
            'o.slug',
            'o.description',
            'o.status',
            'o.created_at',
        );
        $paginated = $query->paginate($page, $perPage);
        return $paginated;
    }

}