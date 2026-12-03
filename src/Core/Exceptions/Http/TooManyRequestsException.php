<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

final class TooManyRequestsException extends HttpException
{
    public function __construct(?int $retryAfterSeconds = null, string $message = 'Trop de requêtes, veuillez réessayer plus tard.')
    {
        $headers = $retryAfterSeconds !== null ? ['Retry-After' => (string) $retryAfterSeconds] : [];

        parent::__construct(429, $message, $headers);
    }
}
