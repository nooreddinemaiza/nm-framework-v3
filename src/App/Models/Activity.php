<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use Core\Database\Paginator;

final class Activity extends Model
{
    protected static string $table = 'activity_logs';

    public static function record(
        string $action,
        ?string $properties = null,
        ?int $user_id = null,
        ?string $ip_address = null,
        ?string $user_agent = null,
    ): static {
        return static::create([
            'user_id' => $user_id,
            'action' => $action,
            'properties' => $properties,
            'ip_address' => $ip_address,
            'user_agent' => $user_agent,
        ]);
    }
    public static function paginate(\Core\Support\Data\Data $body, int|string $user_id): Paginator
    {

        $page = isset($body['page']) ? max(1, (int) $body['page']) : 1;
        $perPage = isset($body['per_page']) ? min(100, max(1, (int) $body['per_page'])) : 10;
        $search = trim((string) ($body['search'] ?? ''));
        $dateFrom = $body['date_from'] ?? null;
        $dateTo = $body['date_to'] ?? null;
        $sortBy = $body['sort_by'] ?? 'created_at';
        $sortDir = $body['sort_dir'] ?? 'desc';

        $baseQuery = Activity::where('user_id', '=', $user_id);

        // --- Requête normale (il y a du nouveau, ou premier chargement) ---
        $query = clone $baseQuery;

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'LIKE', "%{$search}%")
                    ->orWhere('ip_address', 'LIKE', "%{$search}%")
                    ->orWhere('user_agent', 'LIKE', "%{$search}%");
            });
        }

        if ($dateFrom) {
            $query->where('created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('created_at', '<=', $dateTo . ' 23:59:59');
        }

        $query->orderBy($sortBy, $sortDir);

        $paginated = $query->paginate($page, $perPage);
        return $paginated;
    }

}
