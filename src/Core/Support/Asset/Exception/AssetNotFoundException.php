<?php

declare(strict_types=1);

namespace Core\Support\Asset\Exception;

use Core\Exceptions\Http\HttpException;
use Throwable;

final class AssetNotFoundException extends HttpException
{
    public function __construct(string $message = 'Ressource introuvable.', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, previous: $previous);
    }

}
