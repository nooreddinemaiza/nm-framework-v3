<?php

declare(strict_types=1);

namespace Core\Database\Schema;

/**
 * Optional capability for trusted, engine-specific migration DDL.
 * Kept separate so existing SchemaBuilderInterface implementations remain valid.
 */
interface RawSchemaBuilderInterface extends SchemaBuilderInterface
{
    /** @param string|list<string> $sql */
    public function raw(string|array $sql): void;
}
