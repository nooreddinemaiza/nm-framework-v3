<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Throwable;

final class NotFoundHttpException extends HttpException
{
    public function __construct(string $message = 'Page introuvable.', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, previous: $previous);
    }
}
