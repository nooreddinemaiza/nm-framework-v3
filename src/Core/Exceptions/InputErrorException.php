<?php

declare(strict_types=1);

namespace Core\Exceptions;

use Core\Exceptions\Http\HttpException;


class InputErrorException extends HttpException
{
    public function __construct(
        string $message = "Données invalides!",
        array $errors = [],
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($code, $message, previous: $previous, errors: $errors);
    }
}
