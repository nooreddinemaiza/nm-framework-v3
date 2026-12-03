<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;
use DateTimeImmutable;

/**
 * Lien entre une notification et UN destinataire, avec son état propre :
 * `read_at` (lu) et `deleted_at` (masqué). Une ligne est générée par
 * utilisateur à l'envoi (voir Notification::dispatch()).
 *
 * Toutes les méthodes d'écriture statiques filtrent sur user_id : un
 * utilisateur ne peut jamais toucher aux lignes d'un autre.
 */
final class NotificationReceiver extends Model
{
    private const DATETIME = 'Y-m-d H:i:s';

    protected static string $table = 'notification_receivers';

    /**
     * @param list<int|string> $ids
     * @return list<int>
     */
    private static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /**
     * Crée les destinataires d'une notification en un minimum de requêtes.
     *
     * @param list<int|string> $userIds
     */
    public static function createManyForNotification(int $notificationId, array $userIds): int
    {
        $userIds = static::cleanIds($userIds);

        if ($userIds === []) {
            return 0;
        }

        $now = (new DateTimeImmutable())->format(self::DATETIME);
        $rows = array_map(
            static fn(int $userId): array => [
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $userIds
        );

        return static::table()->insertMany($rows);
    }

    /**
     * Ligne d'un utilisateur, par id de receiver. null si elle n'existe pas,
     * appartient à quelqu'un d'autre ou a été masquée.
     */
    public static function findForUser(int|string $id, int|string $userId): ?static
    {
        /** @var static|null $receiver */
        $receiver = static::where('id', '=', $id)
            ->where('user_id', '=', $userId)
            ->whereNull('deleted_at')
            ->first();

        return $receiver;
    }

    /**
     * Marque comme lues les lignes données (de cet utilisateur uniquement).
     *
     * @param list<int|string> $ids ids de receivers
     * @return int lignes modifiées
     */
    public static function markRead(array $ids, int|string $userId): int
    {
        $ids = static::cleanIds($ids);

        if ($ids === []) {
            return 0;
        }

        return static::where('user_id', '=', $userId)
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->whereNull('read_at')
            ->update(['read_at' => (new DateTimeImmutable())->format(self::DATETIME)]);
    }

    /**
     * Tout marquer comme lu : un seul UPDATE.
     */
    public static function readAll(int|string $userId): int
    {
        return static::where('user_id', '=', $userId)
            ->whereNull('deleted_at')
            ->whereNull('read_at')
            ->update(['read_at' => (new DateTimeImmutable())->format(self::DATETIME)]);
    }

    /**
     * Masque des notifications pour cet utilisateur (soft delete via deleted_at).
     *
     * @param list<int|string> $ids ids de receivers
     * @return int lignes masquées
     */
    public static function dismiss(array $ids, int|string $userId): int
    {
        $ids = static::cleanIds($ids);

        if ($ids === []) {
            return 0;
        }

        return static::where('user_id', '=', $userId)
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => (new DateTimeImmutable())->format(self::DATETIME)]);
    }

    public function belongsTo(int|string $userId): bool
    {
        return (string) $this->getAttribute('user_id') === (string) $userId;
    }

    public function isRead(): bool
    {
        return $this->getAttribute('read_at') !== null;
    }

    public function isUnread(): bool
    {
        return !$this->isRead();
    }

    public function markAsRead(): bool
    {
        if ($this->isRead()) {
            return true;
        }

        return $this->update(['read_at' => (new DateTimeImmutable())->format(self::DATETIME)]);
    }

    public function markAsUnread(): bool
    {
        if ($this->isUnread()) {
            return true;
        }

        return $this->update(['read_at' => null]);
    }

    /**
     * Charge la notification (type + data) liée à ce destinataire.
     */
    public function notification(): ?Notification
    {
        /** @var Notification|null $notification */
        $notification = Notification::find($this->getAttribute('notification_id'));

        return $notification;
    }
}