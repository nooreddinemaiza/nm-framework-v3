<?php

declare(strict_types=1);

namespace Core\Security\Auth\TwoFactor;

use Core\Exceptions\Http\HttpException;

final class TwoFactorUnavailableException extends HttpException
{
    public function __construct(string $message = 'Le service de double authentification est indisponible.', ?\Throwable $previous = null)
    {
        parent::__construct(301, $message, previous: $previous);
    }
}
