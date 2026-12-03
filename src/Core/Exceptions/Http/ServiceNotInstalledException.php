<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class ServiceNotInstalledException extends HttpException
{
    public function __construct(string $message = 'Service non intallé!', ?Throwable $previous = null)
    {
        parent::__construct(424, $message, previous: $previous);
    }
}
