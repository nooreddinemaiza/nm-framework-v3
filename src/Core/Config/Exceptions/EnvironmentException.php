<?php

declare(strict_types=1);

namespace Core\Config\Exceptions;

use RuntimeException;

/**
 * Exception racine : catcher celle-ci suffit à intercepter
 * toutes les erreurs émises par le module Environment.
 */
class EnvironmentException extends RuntimeException
{
}
