<?php

declare(strict_types=1);

namespace Core\Realtime\Models;

use Core\Database\Model;

final class RealtimeChannelRule extends Model
{
    protected static string $table = 'realtime_channel_rules';

    public static function getByPattern(string $pattern): ?static
    {
        return static::where('pattern', '=', $pattern)->first() ?? null;
    }
    public function channelId(): int
    {
        return (int) $this->getAttribute("organization_id");
    }

    public function isEnabled(): bool
    {
        return (bool) $this->getAttribute("enabled");
    }
    public function isSystem(): bool
    {
        return (bool) $this->getAttribute("is_system");
    }
    public function autoSub(): bool
    {
        return (bool) $this->getAttribute("auto_subscribe");
    }
    public function isAuthorized(): bool
    {
        return $this->getAttribute("effect") === "allow";
    }

    public function isFor(string $type): bool
    {
        return $this->getAttribute("action") === $type;
    }

    /**
     * Change le statut de l'organisation.
     */
    public function setStatus(bool $status): bool
    {
        return $this->update(['enabled' => (int) $status]);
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

        $query = static::table(self::getTable() . ' as r')
            ->leftJoin(RealtimeOrganization::getTable() . ' as c', 'r.organization_id', '=', 'c.id')
            ->select(
                'r.id',
                'r.name',
                'r.pattern',
                'r.action',
                'r.effect',
                'r.subject_type',
                'r.subject_value',
                'r.subject_param',
                'r.auto_subscribe',
                'r.enabled',
                'r.created_at',
                'r.organization_id',
                'c.slug as channel',
            );
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('c.slug', 'LIKE', "%{$search}%")
                    ->orWhere('c.name', 'LIKE', "%{$search}%")
                    ->orWhere('r.name', 'LIKE', "%{$search}%")
                    ->orWhere('r.id', 'LIKE', "%{$search}%")
                    ->orWhere('r.effect', 'LIKE', "%{$search}%")
                ;
            });
        }
        if ($body['status'] !== null) {

            $query->where('r.enabled', '=', (int) $body['status']);
        }

        if ($dateFrom) {
            $query->where('r.created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('r.created_at', '<=', $dateTo . ' 23:59:59');
        }

        $query->orderBy($sortBy, $sortDir);
        $paginated = $query->paginate($page, $perPage);
        return $paginated;
    }
}
