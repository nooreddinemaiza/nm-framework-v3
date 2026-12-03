<?php

declare(strict_types=1);

namespace Core\Notification;

use Throwable;

final class NotificationException extends \Core\Exceptions\Http\HttpException
{
    public function __construct(
        string $message = "Une erreur est survenue lors du traitement de la notification!",
        ?Throwable $previous = null,
        array $errors = []
    ) {
        parent::__construct(
            403,
            $message,
            previous: $previous,
            errors: $errors
        );
    }
}
