<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\WebsocketSettingsService;
use Core\Database\Model;
use Core\Exceptions\Http\FailedProcessingException;
use DateTimeImmutable;
use DateTimeInterface;
use Core\Support\Date as SupportDate;

/**
 * Contenu d'une notification (type + payload). Indépendant de ses
 * destinataires : voir NotificationReceiver pour le lien vers les
 * utilisateurs et l'état de lecture par destinataire.
 */

/**
 * Contenu d'une notification (type + payload).
 *
 * Principe : fan-out à l'écriture. À l'envoi (send() / dispatch()), les
 * audiences (utilisateurs, rôles, groupes, broadcast) sont résolues en liste
 * d'utilisateurs et une ligne `notification_receivers` est créée pour chacun.
 * Toute la lecture (liste, badge, lu / non lu, suppression) ne dépend ensuite
 * que de cette table : les rôles et groupes n'interviennent plus.
 *
 * Conséquence voulue : un utilisateur qui rejoint un groupe / reçoit un rôle
 * après l'envoi ne voit pas la notification ; celui qui la quitte la garde.
 */
final class Notification extends Model
{
    private const DATETIME = 'Y-m-d H:i:s';

    protected static string $table = 'notifications';

    /**
     * Attributs à décoder/encoder automatiquement en JSON.
     *
     * @var list<string>
     */
    protected static array $jsonAttributes = ['data'];

    // ============================================
    // ENVOI
    // ============================================

    /**
     * Crée une notification et l'envoie (immédiatement, ou plus tard si
     * $scheduledAt est dans le futur : voir dispatchDue()).
     *
     * @param array<string, mixed> $data       title, message, url…
     * @param list<Audience>       $audiences  au moins une
     * @param int|null             $createdBy  null = notification système ; exclu des destinataires
     */
    public static function send(
        string $type,
        array $data,
        array $audiences,
        ?int $createdBy = null,
        ?DateTimeInterface $scheduledAt = null,
        ?DateTimeInterface $expiresAt = null,
    ): static {
        if ($audiences === []) {
            throw new FailedProcessingException('Une notification doit avoir au moins une audience.');
        }

        foreach ($audiences as $audience) {
            if (!$audience instanceof Audience) {
                throw new FailedProcessingException('Chaque audience doit être créée via Audience::user/role/group/broadcast().');
            }
        }
        /**
         * @var static $notification
         */
        $notification = null;

        static::table()->transactionOrThrow(function () use (&$notification, $type, $data, $audiences, $createdBy, $scheduledAt, $expiresAt,): void {
            $notification = static::create([
                'type' => $type,
                'data' => json_encode($data, JSON_THROW_ON_ERROR),
                'created_by' => $createdBy,
                'scheduled_at' => $scheduledAt?->format(self::DATETIME),
                'expires_at' => $expiresAt?->format(self::DATETIME),
            ]);

            NotificationAudience::createManyForNotification(
                (int) $notification->getKey(),
                $audiences
            );
        });

        if ($scheduledAt === null || $scheduledAt <= new DateTimeImmutable()) {
            $notification->dispatch();
        }

        return $notification;
    }

    /**
     * Génère les destinataires et marque la notification comme envoyée.
     * Idempotent : sans effet si déjà envoyée.
     *
     * @return int nombre de destinataires créés
     */
    public function dispatch(): int
    {
        if ($this->getAttribute('sent_at') !== null) {
            return 0;
        }

        $notificationId = (int) $this->getKey();
        $userIds = $this->resolveUserIds();
        $now = date(self::DATETIME);

        static::table()->transactionOrThrow(function () use ($notificationId, $userIds, $now): void {
            NotificationReceiver::createManyForNotification($notificationId, $userIds);

            $this->update(['sent_at' => $now]);
        });

        $this->publishRealtime($notificationId);

        return count($userIds);
    }

    private function publishRealtime(int $notificationId): void
    {
        if (!(new WebsocketSettingsService(app()->environment()))->isAvailable()) {
            return;
        }

        $receivers = NotificationReceiver::where('notification_id', '=', $notificationId)
            ->select('id', 'user_id', 'created_at')
            ->get();
        if ($receivers === []) {
            return;
        }

        $receiverIds = array_fill_keys(array_map(
            static fn(NotificationReceiver $receiver): int => (int) $receiver->getAttribute('user_id'),
            $receivers
        ), true);

        $audiences = $this->audiences();
        $sharedChannels = [];
        $sharedOnly = $audiences !== [];

        foreach ($audiences as $audience) {
            $type = $audience->type();
            $targetId = $audience->targetId();

            // Audience USER / BROADCAST (ou cible manquante) : on retombe sur un canal par utilisateur.
            if ($targetId === null || !in_array($type, [Audience::GROUP, Audience::ROLE], true)) {
                $sharedOnly = false;
                continue;
            }

            $memberIds = $type === Audience::GROUP
                ? GroupUser::userIdsForGroup($targetId)
                : array_map(
                    'intval',
                    RoleUser::table()->where('role_id', '=', $targetId)->pluck('user_id'),
                );

            // On ne publie sur le canal que s'il reste au moins un destinataire dans le groupe / rôle
            // (le créateur est exclu des receivers).
            if (array_intersect($memberIds, array_keys($receiverIds)) !== []) {
                $prefix = $type === Audience::GROUP ? 'notifications.group.' : 'notifications.role.';
                $sharedChannels[$prefix . $targetId] = true;
            }
        }

        $channels = [];

        if ($sharedOnly) {
            $channels = array_keys($sharedChannels);
        } else {
            foreach ($receivers as $receiver) {
                $channels[] = 'notifications.' . $receiver->getAttribute('user_id');
            }
        }

        if ($channels === []) {
            return;
        }

        $data = $this->getAttribute('data', []);

        $item = new \stdClass();
        $item->id = $this->getAttribute('id');
        $item->type = $this->getAttribute('type');
        $item->time = SupportDate::diffForHumans($this->getAttribute('created_at', date(SupportDate::FORMAT_DATETIME)));
        $item->title = $data['title'] ?? null;
        $item->message = $data['message'] ?? $data['content'] ?? null;
        $item->url = $data['url'] ?? null;
        $item->read = $this->getAttribute('read_at') !== null;

        $payload = json_encode([
            'type' => 'notification',
            'dedupe_id' => $notificationId,
            'data' => $item,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        app()->get('logCaster')->publishMany($channels, $payload);
    }

    /**
     * À appeler depuis un cron : envoie les notifications planifiées échues.
     *
     * @return int nombre de notifications envoyées
     */
    public static function dispatchDue(): int
    {
        $now = date(self::DATETIME);

        /** @var list<static> $due */
        $due = static::table()
            ->whereNull('sent_at')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($now) {
                $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $now);
            })
            ->get();

        $sent = 0;
        foreach ($due as $notification) {
            $notification->dispatch();
            $sent++;
        }

        return $sent;
    }

    /**
     * @return list<NotificationAudience>
     */
    public function audiences(): array
    {
        /** @var list<NotificationAudience> $audiences */
        $audiences = NotificationAudience::where('notification_id', '=', $this->getKey())->get();

        return $audiences;
    }

    /**
     * Résout toutes les audiences en ids d'utilisateurs uniques, hors créateur.
     *
     * @return list<int>
     */
    public function resolveUserIds(): array
    {
        $ids = [];

        foreach ($this->audiences() as $audience) {
            $targetId = $audience->targetId();

            $resolved = match ($audience->type()) {
                Audience::USER => $targetId === null ? [] : [$targetId],
                Audience::ROLE => array_map(
                    'intval',
                    RoleUser::table()->where('role_id', '=', $targetId)->pluck('user_id'),
                ),
                Audience::GROUP => $targetId === null ? [] : GroupUser::userIdsForGroup($targetId),
                Audience::BROADCAST => array_map(
                    'intval',
                    User::table()->where('is_active', '=', 1)->pluck('id'),
                ),
                default => [],
            };

            $ids = array_merge($ids, $resolved);
        }

        $creatorId = $this->getAttribute('created_by');
        $ids = array_unique($ids);

        if ($creatorId !== null) {
            $ids = array_diff($ids, [(int) $creatorId]);
        }

        return array_values($ids);
    }

    /**
     * @return list<NotificationReceiver>
     */
    public function receivers(): array
    {
        /** @var list<NotificationReceiver> $receivers */
        $receivers = NotificationReceiver::where('notification_id', '=', $this->getKey())->get();

        return $receivers;
    }

    // ============================================
    // BOÎTE DE RÉCEPTION D'UN UTILISATEUR
    // ============================================

    /**
     * Requête de base commune à la liste, à la pagination et au badge :
     * notifications envoyées, non expirées, non masquées, de CET utilisateur.
     * INNER JOIN filtré sur user_id : plus de lignes d'autres destinataires.
     */
    private static function inboxBase(int|string $userId)
    {
        $now = date(self::DATETIME);

        return static::table(static::getTable() . ' as n')
            ->join(NotificationReceiver::getTable() . ' as nr', 'nr.notification_id', '=', 'n.id')
            ->where('nr.user_id', '=', $userId)
            ->whereNull('nr.deleted_at')
            ->whereNull('n.deleted_at')
            ->whereNotNull('n.sent_at')
            ->where(function ($q) use ($now) {
                $q->whereNull('n.expires_at')->orWhere('n.expires_at', '>', $now);
            });
    }

    /**
     * Colonnes renvoyées. `id` est l'id du RECEIVER (nr.id) : c'est lui que le
     * front renvoie pour marquer comme lu / supprimer, et il est toujours
     * vérifié contre l'utilisateur de la session.
     *
     * @return list<string>
     */
    private static function inboxColumns(): array
    {
        return [
            'nr.id as id',
            'n.id as notification_id',
            'nr.read_at as `read`',
            'nr.created_at as time',
            'n.type',
            'n.data',
        ];
    }

    public static function unreadCountFor(int|string $userId): int
    {
        return static::inboxBase($userId)->whereNull('nr.read_at')->count();
    }

    /**
     * Dernières notifications + compteur de non lues (menu déroulant / cloche).
     *
     * @return array{notifications: list<static>, unreadCount: int}
     */
    public static function inboxFor(int|string $userId, int $limit = 10): array
    {
        if ($limit <= 0 || $limit > 100) {
            $limit = 10;
        }

        $items = static::inboxBase($userId)
            ->select(...static::inboxColumns())
            ->orderBy('nr.created_at', 'desc')
            ->limit($limit)
            ->get();

        return [
            'notifications' => $items,
            'unreadCount' => static::unreadCountFor($userId),
        ];
    }

    /**
     * Page « toutes les notifications ».
     *
     * @param 'all'|'read'|'unread' $status
     */
    public static function paginateFor(
        int|string $userId,
        int $page,
        int $perPage = 10,
        string $status = 'all',
        string $sortDir = 'DESC',
        ?string $search = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        $query = static::inboxBase($userId)->select(...static::inboxColumns());

        if ($status === 'read') {
            $query->whereNotNull('nr.read_at');
        } elseif ($status === 'unread') {
            $query->whereNull('nr.read_at');
        }

        if ($search !== null && $search !== '') {
            $query->where('n.data', 'LIKE', "%{$search}%");
        }

        if ($dateFrom) {
            $query->where('nr.created_at', '>=', $dateFrom . ' 00:00:00');
        }

        if ($dateTo) {
            $query->where('nr.created_at', '<=', $dateTo . ' 23:59:59');
        }

        $query->orderBy('nr.created_at', strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC');

        $paginated = $query->paginate($page, $perPage);

        return [
            'data' => $paginated->items(),
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ];
    }

    /**
     * Notifications reçues par CET utilisateur et adressées à un groupe donné.
     *
     * @return array{data: list<static>, meta: array<string, int>}
     */
    public static function paginateForGroup(
        int|string $userId,
        int $groupId,
        int $page = 1,
        int $perPage = 15,
    ): array {
        $received = array_map(
            'intval',
            static::inboxBase($userId)
                ->select('n.id')
                ->orderBy('nr.created_at', 'DESC')
                ->limit(500)
                ->pluck('n.id')
        );

        $notificationIds = [];
        if ($received !== []) {
            foreach (NotificationAudience::table()->whereIn('notification_id', $received)->get() as $audience) {
                if ($audience->type() === Audience::GROUP && $audience->targetId() === $groupId) {
                    $notificationIds[] = (int) $audience->getAttribute('notification_id');
                }
            }
            $notificationIds = array_values(array_unique($notificationIds));
        }

        if ($notificationIds === []) {
            return [
                'data' => [],
                'meta' => ['total' => 0, 'per_page' => $perPage, 'current_page' => 1, 'last_page' => 1],
            ];
        }

        $paginated = static::inboxBase($userId)
            ->select(...static::inboxColumns())
            ->whereIn('n.id', $notificationIds)
            ->orderBy('nr.created_at', 'DESC')
            ->paginate($page, $perPage);

        return [
            'data' => $paginated->items(),
            'meta' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ];
    }

    /**
     * Encode automatiquement en JSON les attributs listés dans $jsonAttributes
     * quand on leur assigne un tableau.
     */
    public function setAttribute(string $key, mixed $value): static
    {
        if (in_array($key, static::$jsonAttributes, true) && is_array($value)) {
            $value = json_encode($value, JSON_THROW_ON_ERROR);
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        foreach (static::$jsonAttributes as $jsonKey) {
            if (array_key_exists($jsonKey, $attributes) && is_string($attributes[$jsonKey])) {
                $decoded = json_decode($attributes[$jsonKey], true);
                $attributes[$jsonKey] = is_array($decoded) ? $decoded : [];
            }
        }

        return $attributes;
    }
}
