<?php

declare(strict_types=1);

namespace Core\Database;

use RuntimeException;

final class TransactionRollbackOnlyException extends RuntimeException
{
}
