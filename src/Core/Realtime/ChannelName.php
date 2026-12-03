<?php

declare(strict_types=1);

namespace Core\Realtime;

use InvalidArgumentException;

final class ChannelName
{
    // ChannelName
    public static function isValid(string $channel): bool
    {
        return strlen($channel) <= 128
            && preg_match('/^[A-Za-z0-9:_-]+(?:\.[A-Za-z0-9:_-]+)*$/D', $channel) === 1;
    }

    public static function assertValid(string $channel): void
    {
        if (!self::isValid($channel)) {
            throw new InvalidArgumentException('Nom de canal invalide.');
        }
    }

    /**
     * Noms de canaux personnels pour une liste d'utilisateurs ("user.42", …), validés et dédoublonnés.
     *
     * @param iterable<string|int> $userIds
     * @return list<string>
     */
    public static function forUsers(iterable $userIds, string $prefix = 'user.'): array
    {
        $channels = [];

        foreach ($userIds as $id) {
            $channel = $prefix . $id;
            self::assertValid($channel);
            $channels[$channel] = true;
        }

        return array_map('strval', array_keys($channels));
    }
}
