<?php

declare(strict_types=1);

namespace Core\Database;

enum TimeUnit: string
{
    case SECOND = 's';
    case MINUTE = 'i';
    case HOUR   = 'h';
    case DAY    = 'd';
    case MONTH  = 'm';
    case YEAR   = 'y';
}