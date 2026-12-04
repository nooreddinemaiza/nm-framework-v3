<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoload/Autoload.php';

use Core\Database\Grammar\MySqlGrammar;
use Core\Database\Grammar\PostgresGrammar;
use Core\Database\Grammar\SqliteGrammar;
use Core\Database\Connection;
use Core\Database\QueryBuilder;

$cases = [
    [new MySqlGrammar(), '`groups` AS `g`'],
    [new SqliteGrammar(), '"groups" AS "g"'],
    [new PostgresGrammar(), '"groups" AS "g"'],
];

foreach ($cases as [$grammar, $expected]) {
    $actual = $grammar->wrapIdentifier('groups as g');
    if ($actual !== $expected) {
        throw new RuntimeException("Expected [{$expected}], got [{$actual}].");
    }

    $sql = $grammar->compileSelect('groups as g', [], [], [], [], null, [], null, null);
    if (!str_contains($sql, ' FROM ' . $expected)) {
        throw new RuntimeException("Aliased source table was not quoted in SQL: {$sql}");
    }
}

$groupRequestCounts = (new QueryBuilder(new Connection('sqlite::memory:'), new SqliteGrammar()))
    ->table('group_join_requests')
    ->select('group_id')
    ->selectRaw('COUNT(*) as aggregate')
    ->groupBy('group_id')
    ->toSql();

if (str_contains($groupRequestCounts, 'SELECT *') || !str_contains($groupRequestCounts, '"group_id", COUNT(*) as aggregate')) {
    throw new RuntimeException("Grouped request-count query should select only its grouping key and aggregate: {$groupRequestCounts}");
}

echo 'Database grammar alias tests passed.' . PHP_EOL;
