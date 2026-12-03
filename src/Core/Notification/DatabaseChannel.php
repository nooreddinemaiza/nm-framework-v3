<?php

declare(strict_types=1);

namespace Core\Notification\Channels;

use Core\Database\Connection;
use Core\Database\Model;
use Core\Database\Schema\Blueprint;
use Core\Database\Schema\SchemaBuilderInterface;
use Core\Notification\ChannelInterface;
use Core\Notification\Notification;
use Core\Notification\NotificationException;
use JsonException;

final class DatabaseChannel implements ChannelInterface
{
    private const TABLE = 'notifications';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Crée la table de stockage des notifications si elle n'existe pas déjà.
     */
    public static function createTable(SchemaBuilderInterface $schema): void
    {
        if ($schema->hasTable(self::TABLE)) {
            return;
        }

        $schema->create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->string('notifiable_type');
            $table->integer('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function send(object $notifiable, Notification $notification): void
    {
        if (!$notifiable instanceof Model) {
            throw new NotificationException(
                'DatabaseChannel requiert un $notifiable qui étend Core\Database\Model (pour son type et sa clé primaire).'
            );
        }

        try {
            $data = json_encode($notification->toArray($notifiable), JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new NotificationException('Impossible de sérialiser la notification en JSON : ' . $e->getMessage(), previous: $e);
        }

        $this->connection->insert(
            'INSERT INTO ' . self::TABLE . ' (type, notifiable_type, notifiable_id, data, created_at) VALUES (?, ?, ?, ?, ?)',
            [$notification::class, $notifiable::class, $notifiable->getKey(), $data, gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function for(Model $notifiable): array
    {
        $rows = $this->connection->select(
            'SELECT * FROM ' . self::TABLE . ' WHERE notifiable_type = ? AND notifiable_id = ? ORDER BY id DESC',
            [$notifiable::class, $notifiable->getKey()]
        );

        return array_map(static function (array $row): array {
            $row['data'] = json_decode((string) $row['data'], true);

            return $row;
        }, $rows);
    }

    public function markAsRead(int $notificationId): void
    {
        $this->connection->update(
            'UPDATE ' . self::TABLE . ' SET read_at = ? WHERE id = ?',
            [gmdate('Y-m-d H:i:s'), $notificationId]
        );
    }
}
