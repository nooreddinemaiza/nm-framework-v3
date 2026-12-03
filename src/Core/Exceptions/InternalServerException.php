<?php

declare(strict_types=1);

namespace Core\Exceptions;

use Core\Exceptions\Http\HttpException;
use Throwable;

final class InternalServerException extends HttpException
{
    public function __construct(string $message = 'Une erreur est survenue, Veuillez essayer ulterieurement!', ?Throwable $previous = null)
    {
        parent::__construct(403, $message, previous: $previous);
    }
}
