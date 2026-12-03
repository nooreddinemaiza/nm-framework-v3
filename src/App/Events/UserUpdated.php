<?php

declare(strict_types=1);

namespace App\Events;

use Core\Events\Event;

final class UserUpdated extends Event
{
    public function __construct(
        private readonly string|int $id
    ) {

    }
    public function getId(): string|int
    {
        return $this->id;
    }
}