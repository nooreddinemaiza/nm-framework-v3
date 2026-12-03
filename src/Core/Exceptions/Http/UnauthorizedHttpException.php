<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class UnauthorizedHttpException extends HttpException
{
    public function __construct(string $message = 'Authentification requise.', ?Throwable $previous = null)
    {
        parent::__construct(401, $message, previous: $previous);
    }
}
