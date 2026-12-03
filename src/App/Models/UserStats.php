<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Compteurs agrégés transverses (utilisateurs, rôles, sessions, connexions).
 *
 * Volontairement PAS un Model : ces statistiques croisent plusieurs tables
 * et n'appartiennent à aucune table unique. Chaque méthode fait 1 requête
 * d'agrégation (COUNT), jamais un chargement de collection à compter en PHP.
 */
final class UserStats
{

    /** @var array<int, ?int> */
    private static array $viewerLevelCache = [];

    private static function viewerLevel(int $viewerId): ?int
    {
        if (!array_key_exists($viewerId, self::$viewerLevelCache)) {
            $levels = Role::table(Role::getTable() . ' as r')
                ->join(RoleUser::getTable() . ' as ru', 'ru.role_id', '=', 'r.id')
                ->where('ru.user_id', '=', $viewerId)
                ->pluck('r.level');

            self::$viewerLevelCache[$viewerId] = $levels ? (int) max($levels) : null;
        }
        return self::$viewerLevelCache[$viewerId];
    }

    private static function hasActiveFilters(array $filters): bool
    {
        return isset($filters['viewer_id'])
            || trim((string) ($filters['search'] ?? '')) !== ''
            || !empty($filters['date_from'])
            || !empty($filters['date_to']);
    }
    /////////////////////////////////////
    private static function filteredUserQuery(array $filters = [])
    {

        $query = User::table(User::getTable() . ' as u')
            ->leftJoin(RoleUser::getTable() . ' as ru', 'ru.user_id', '=', 'u.id')
            ->leftJoin(Role::getTable() . ' as r', 'ru.role_id', '=', 'r.id');

        // Périmètre : uniquement les subordonnés du viewer
        if (isset($filters['viewer_id'])) {
            $level = self::viewerLevel((int) $filters['viewer_id']);

            if ($level === null) {
                $query->whereRaw('1 = 0'); // viewer sans rôle : rien à voir
            } else {
                $level = (int) $level; // cast entier : pas d'injection possible
                $query->whereRaw(
                    'NOT EXISTS (
                    SELECT 1
                    FROM ' . RoleUser::getTable() . ' x_ru
                    JOIN ' . Role::getTable() . ' x_r ON x_r.id = x_ru.role_id
                    WHERE x_ru.user_id = u.id AND x_r.level >= ' . $level . '
                )'
                );
            }
        }

        if (!empty($filters['date_from'])) {
            $query->where('u.created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }

        if (!empty($filters['date_to'])) {
            $query->where('u.created_at', '<=', $filters['date_to'] . ' 23:59:59');
        }

        return $query;
    }

    // ============================================
    // UTILISATEURS
    // ============================================

    public static function total(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->count()
            : User::table()->count();
    }

    public static function active(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->where('u.is_active', '=', 1)->count()
            : User::where('is_active', '=', 1)->count();
    }

    public static function inactive(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->where('u.is_active', '=', 0)->count()
            : User::where('is_active', '=', 0)->count();
    }

    public static function verified(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->whereNotNull('u.email_verified_at')->count()
            : User::table()->whereNotNull('email_verified_at')->count();
    }

    public static function unverified(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->whereNull('u.email_verified_at')->count()
            : User::table()->whereNull('email_verified_at')->count();
    }

    public static function locked(array $filters = []): int
    {
        $now = date('Y-m-d H:i:s');
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->where('u.locked_until', '>', $now)->count()
            : User::where('locked_until', '>', $now)->count();
    }

    public static function twoFactorEnabled(array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->where('u.two_factor_enabled', '=', 1)->count()
            : User::where('two_factor_enabled', '=', 1)->count();
    }

    public static function registeredSince(string $since, array $filters = []): int
    {
        return self::hasActiveFilters($filters)
            ? self::filteredUserQuery($filters)->where('u.created_at', '>=', $since)->count()
            : User::where('created_at', '>=', $since)->count();
    }

    public static function registeredToday(array $filters = []): int
    {
        return self::registeredSince(date('Y-m-d 00:00:00'), $filters);
    }

    public static function registeredThisWeek(array $filters = []): int
    {
        return self::registeredSince(date('Y-m-d 00:00:00', strtotime('monday this week')), $filters);
    }

    public static function registeredThisMonth(array $filters = []): int
    {
        return self::registeredSince(date('Y-m-01 00:00:00'), $filters);
    }

    // ============================================
    // RÔLES
    // ============================================

    public static function byRole(array $filters = []): array
    {
        if (!self::hasActiveFilters($filters)) {
            $counts = [];
            foreach (Role::all() as $role) {
                $counts[$role->getSlug()] = [
                    'count' => $role->userCount(),
                    'name' => $role->getAttribute('name'),
                ];
            }
            return $counts;
        }

        $rows = self::filteredUserQuery($filters)
            ->select('r.slug as slug', 'r.name as name')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $slug = $row->slug ?? '_none';
            if (!isset($counts[$slug])) {
                $counts[$slug] = [
                    'count' => 0,
                    'name' => $row->name ?? 'Sans rôle',
                ];
            }
            $counts[$slug]['count']++;
        }
        return $counts;
    }

    public static function forRole(string $slug, array $filters = []): int
    {
        if (!self::hasActiveFilters($filters)) {
            $role = Role::findBySlug($slug);
            return $role?->userCount() ?? 0;
        }
        return self::filteredUserQuery($filters)->where('r.slug', '=', $slug)->count();
    }

    public static function withoutAnyRole(array $filters = []): int
    {
        if (!self::hasActiveFilters($filters)) {
            $assignedUserIds = array_unique(array_map(
                static fn(RoleUser $pivot): mixed => $pivot->getAttribute('user_id'),
                RoleUser::table()->get(),
            ));
            return self::total() - count($assignedUserIds);
        }
        return self::filteredUserQuery($filters)->whereNull('ru.role_id')->count();
    }

    // ============================================
    // SESSIONS / CONNEXIONS ACTIVES
    // ============================================

    public static function activeSessions(array $filters = []): int
    {
        $now = date('Y-m-d H:i:s');
        if (!self::hasActiveFilters($filters)) {
            return UserSession::table()
                ->whereNull('revoked_at')
                ->where('expires_at', '>', $now)
                ->count();
        }
        return self::filteredUserQuery($filters)
            ->join(UserSession::getTable() . ' as s', 's.user_id', '=', 'u.id')
            ->whereNull('s.revoked_at')
            ->where('s.expires_at', '>', $now)
            ->count();
    }

    public static function onlineUsers(array $filters = []): int
    {
        $now = date('Y-m-d H:i:s');
        if (!self::hasActiveFilters($filters)) {
            $userIds = UserSession::table()
                ->whereNull('revoked_at')
                ->where('expires_at', '>', $now)
                ->pluck('user_id');
            return count(array_unique($userIds));
        }
        $userIds = self::filteredUserQuery($filters)
            ->join(UserSession::getTable() . ' as s', 's.user_id', '=', 'u.id')
            ->whereNull('s.revoked_at')
            ->where('s.expires_at', '>', $now)
            ->pluck('u.id');
        return count(array_unique($userIds));
    }

    // ============================================
    // JOURNAL DE CONNEXION
    // ============================================

    public static function loginAttemptsSince(string $since, array $filters = []): int
    {
        if (!self::hasActiveFilters($filters)) {
            return LoginLog::where('attempted_at', '>=', $since)->count();
        }
        return self::filteredUserQuery($filters)
            ->join(LoginLog::getTable() . ' as l', 'l.user_id', '=', 'u.id')
            ->where('l.attempted_at', '>=', $since)
            ->count();
    }

    public static function loginSuccessesSince(string $since, array $filters = []): int
    {
        if (!self::hasActiveFilters($filters)) {
            return LoginLog::where('attempted_at', '>=', $since)->where('successful', '=', 1)->count();
        }
        return self::filteredUserQuery($filters)
            ->join(LoginLog::getTable() . ' as l', 'l.user_id', '=', 'u.id')
            ->where('l.attempted_at', '>=', $since)
            ->where('l.successful', '=', 1)
            ->count();
    }

    public static function loginFailuresSince(string $since, array $filters = []): int
    {
        if (!self::hasActiveFilters($filters)) {
            return LoginLog::where('attempted_at', '>=', $since)->where('successful', '=', 0)->count();
        }
        return self::filteredUserQuery($filters)
            ->join(LoginLog::getTable() . ' as l', 'l.user_id', '=', 'u.id')
            ->where('l.attempted_at', '>=', $since)
            ->where('l.successful', '=', 0)
            ->count();
    }

    public static function loginSuccessesToday(array $filters = []): int
    {
        return self::loginSuccessesSince(date('Y-m-d 00:00:00'), $filters);
    }

    public static function loginFailuresToday(array $filters = []): int
    {
        return self::loginFailuresSince(date('Y-m-d 00:00:00'), $filters);
    }

    // ============================================
    // TABLEAU DE BORD
    // ============================================

    public static function summary(array $filters = []): array
    {
        return [
            'users' => [
                'total' => self::total($filters),
                'active' => self::active($filters),
                'verified' => self::verified($filters),
                'locked' => self::locked($filters),
                'two_factor_enabled' => self::twoFactorEnabled($filters),
                'registered_today' => self::registeredToday($filters),
                'registered_this_week' => self::registeredThisWeek($filters),
            ],
            'roles' => self::byRole($filters),
            'sessions' => [
                'active_sessions' => self::activeSessions($filters),
                'online_users' => self::onlineUsers($filters),
            ],
            'logins' => [
                'successes_today' => self::loginSuccessesToday($filters),
                'failures_today' => self::loginFailuresToday($filters),
            ],
        ];
    }
}