<?php

declare(strict_types=1);

namespace Core\Events;

interface ListenerInterface
{
    public function handle(object $event): void;
}
