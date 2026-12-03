<?php

declare(strict_types=1);

namespace Core\Realtime\Access;
use \App\Models\Group;
interface GroupProviderInterface
{
    public static function findBySlug(string $slug): ?static;
    public function hasMember(\App\Models\User|int $user): bool;
    public static function find(int|string $id): ?static;
}
