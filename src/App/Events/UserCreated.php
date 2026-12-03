<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Core\Events\Event;

final class UserCreated extends Event
{
    public function __construct(
        private readonly User $user
    ) {

    }
    public function getCreated(): User
    {
        return $this->user;
    }
}