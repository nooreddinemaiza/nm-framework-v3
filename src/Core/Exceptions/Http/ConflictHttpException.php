<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class ConflictHttpException extends HttpException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(string $message = 'La ressource a été modifiée par une autre opération.', array $errors = [], ?Throwable $previous = null)
    {
        parent::__construct(409, $message, previous: $previous, errors: $errors);
    }
}
