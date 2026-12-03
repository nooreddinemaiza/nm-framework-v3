<?php

declare(strict_types=1);

namespace Core\Notification;

interface ChannelInterface
{
    public function send(object $notifiable, Notification $notification): void;
}
