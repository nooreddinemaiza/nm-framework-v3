<?php

declare(strict_types=1);

namespace Core\Container;

use RuntimeException;

final class EntryNotFoundException extends RuntimeException implements NotFoundExceptionInterface
{
}
