<?php

declare(strict_types=1);

namespace Core\Notification;

use Core\Mail\Mailable;

abstract class Notification
{
    /**
     * @return list<string> Noms des canaux à utiliser pour ce $notifiable (ex: ['mail', 'database']).
     */
    abstract public function via(object $notifiable): array;

    /**
     * À surcharger si 'mail' fait partie des canaux retournés par via(). Le Mailable
     * retourné doit déjà avoir son destinataire configuré (->to(...)).
     */
    public function toMail(object $notifiable): ?Mailable
    {
        return null;
    }

    /**
     * À surcharger si 'database' fait partie des canaux retournés par via().
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
