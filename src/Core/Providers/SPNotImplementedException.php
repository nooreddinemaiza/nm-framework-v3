<?php

declare(strict_types=1);

namespace Core\Providers;


use Core\Exceptions\Http\HttpException;
use Throwable;

final class SPNotImplementedException extends HttpException
{
    public function __construct(string $message = 'Service provider not implemented', ?Throwable $previous = null)
    {
        parent::__construct(500, $message, previous: $previous);
    }
}
