<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class BadHttpRequestException extends HttpException
{
    public function __construct(string $message = 'Authentification requise.', ?Throwable $previous = null)
    {
        parent::__construct(308, $message, previous: $previous);
    }
}
