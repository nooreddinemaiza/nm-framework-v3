<?php

declare(strict_types=1);

namespace Core\Database\Stats;

enum Aggregate: string
{
    case Count = 'count';
    case CountDistinct = 'countDistinct';
    case Sum = 'sum';
    case Avg = 'avg';
    case Min = 'min';
    case Max = 'max';
}
