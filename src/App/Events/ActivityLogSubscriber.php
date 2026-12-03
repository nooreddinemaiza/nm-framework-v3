<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Notification;
use App\Models\User;
use Core\Debug\Debug;
use Core\Events\EventSubscriberInterface;

final class ActivityLogSubscriber implements EventSubscriberInterface
{
    public static function subscribedEvents(): array
    {
        return [
            UserCreated::class => ['onUserCreated',],
            UserUpdated::class => ['onUserUpdated',],
            UserDeleted::class => ['onUserDeleted'],
        ];
    }

    public function onUserCreated(UserCreated $user): void
    {
        $user = $user->getCreated();
        $userId = $user->getKey();
        Notification::send('system', [
            'title' => 'Compte créé avec succès',
            'message' => 'Votre compte a été créé avec succès et est prêt à être utilisé. Veuillez vérifier votre adresse email afin de sécuriser votre compte.',
        ], [Audience::user($userId)]);
        $request = \Core\Http\Request::fromGlobals();
        Activity::record(
            user_id: app()->session()->getUserId(),
            action: "Création de compte '" . $user->getName(),
            ip_address: $request->getClientIp(),
            user_agent: $request->header("User-Agent")
        );
    }
    public function onUserUpdated(UserUpdated $userUpdated): void
    {
        $user_id = $userUpdated->getId();
        $request = \Core\Http\Request::fromGlobals();
        Activity::record(
            user_id: app()->session()->getUserId(),
            action: "Modifications appliquées sur le compte ID: {$user_id}",
            ip_address: $request->getClientIp(),
            user_agent: $request->header("User-Agent")
        );
    }
    public function onUserDeleted(UserDeleted $event): void
    { /* ... */
    }
    public function notifyAdmins(UserDeleted $event): void
    { /* ... */
    }
}