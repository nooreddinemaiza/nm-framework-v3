<?php

declare(strict_types=1);

namespace Core\Database;

use Core\Database\Grammar\GrammarInterface;

abstract class Seeder
{
    public function __construct(
        protected readonly Connection $connection,
        protected readonly GrammarInterface $grammar,
    ) {
    }

    abstract public function run(): void;

    protected function table(string $name): QueryBuilder
    {
        return (new QueryBuilder($this->connection, $this->grammar))->table($name);
    }
}
