<?php

declare(strict_types=1);

namespace Core\Notification;

final class NotificationManager
{
    /** @var array<string, ChannelInterface> */
    private array $channels = [];

    public function extend(string $name, ChannelInterface $channel): void
    {
        $this->channels[$name] = $channel;
    }

    public function send(object $notifiable, Notification $notification): void
    {
        foreach ($notification->via($notifiable) as $channelName) {
            $this->channel($channelName)->send($notifiable, $notification);
        }
    }

    /**
     * @param list<object> $notifiables
     */
    public function sendToMany(array $notifiables, Notification $notification): void
    {
        foreach ($notifiables as $notifiable) {
            $this->send($notifiable, $notification);
        }
    }

    private function channel(string $name): ChannelInterface
    {
        if (!isset($this->channels[$name])) {
            throw new NotificationException("Aucun canal de notification nommé [{$name}] n'est enregistré.");
        }

        return $this->channels[$name];
    }
}
