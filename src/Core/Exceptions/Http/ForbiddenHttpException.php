<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class ForbiddenHttpException extends HttpException
{
    public function __construct(string $message = 'Accès interdit.', ?Throwable $previous = null)
    {
        parent::__construct(403, $message, previous: $previous);
    }
}
