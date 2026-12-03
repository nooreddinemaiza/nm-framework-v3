<?php

declare(strict_types=1);

namespace Core\Notification\Channels;

use Core\Mail\MailerInterface;
use Core\Notification\ChannelInterface;
use Core\Notification\Notification;
use Core\Notification\NotificationException;

final class MailChannel implements ChannelInterface
{
    public function __construct(private readonly MailerInterface $mailer)
    {
    }

    public function send(object $notifiable, Notification $notification): void
    {
        $mailable = $notification->toMail($notifiable);

        if ($mailable === null) {
            throw new NotificationException(
                sprintf('%s::toMail() doit retourner un Mailable pour être envoyée via le canal "mail".', $notification::class)
            );
        }

        $this->mailer->send($mailable);
    }
}
