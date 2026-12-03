<?php

declare(strict_types=1);

namespace App\Events;

use Core\Events\Event;

final class UserDeleted extends Event
{
    public function __construct(
        public readonly int $userId,
    ) {

    }
}