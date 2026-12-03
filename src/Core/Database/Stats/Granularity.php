<?php

declare(strict_types=1);

namespace Core\Database\Stats;

enum Granularity: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
}
