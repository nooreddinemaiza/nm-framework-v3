<?php

declare(strict_types=1);

namespace Core\Mail;

use Core\Exceptions\Http\HttpException;
use Throwable;

class MailException extends HttpException
{
    public function __construct(string $message = 'Erreur inatendue.', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, previous: $previous);
    }
}
