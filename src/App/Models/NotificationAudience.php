<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Audience d'une notification (utilisateur, rôle, groupe ou broadcast).
 * Voir Audience pour la création côté appelant.
 */
final class NotificationAudience extends Model
{
    protected static string $table = 'notification_audiences';

    // La table n'a pas created_at / updated_at.
    protected static bool $timestamps = false;

    /**
     * @param list<Audience> $audiences
     */
    public static function createManyForNotification(int $notificationId, array $audiences): int
    {
        if ($audiences === []) {
            return 0;
        }

        $rows = [];
        $seen = [];

        foreach ($audiences as $audience) {
            if (!$audience instanceof Audience) {
                throw new \InvalidArgumentException('Each notification audience must be an Audience instance.');
            }

            $key = $audience->type . ':' . ($audience->id ?? '');
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $rows[] = [
                'notification_id' => $notificationId,
                'audience_type' => $audience->type,
                'audience_id' => $audience->id,
            ];
        }

        return $rows === [] ? 0 : static::table()->insertMany($rows);
    }

    public function type(): string
    {
        return (string) $this->getAttribute('audience_type');
    }

    public function targetId(): ?int
    {
        $id = $this->getAttribute('audience_id');

        return $id === null ? null : (int) $id;
    }
}