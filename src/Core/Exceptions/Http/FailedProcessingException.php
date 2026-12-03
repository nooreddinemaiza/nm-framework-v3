<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class FailedProcessingException extends HttpException
{
    public function __construct(string $message = 'Une erreur est survenue lors du traitement des données, veuillez réessayer plus tard!', ?Throwable $previous = null, array $errors = [])
    {
        parent::__construct(500, $message, previous: $previous, errors: $errors);
    }
}
