<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Exceptions\Http\HttpException;

final class RouteNotFoundException extends HttpException
{
}