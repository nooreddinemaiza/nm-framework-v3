<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class GateException extends HttpException
{
    public function __construct(string $message = "Vous n'avez pas les droits pour pursuivre cette action!", ?Throwable $previous = null, array $errors = [])
    {
        parent::__construct(403, $message, previous: $previous, errors: $errors);
    }
}
