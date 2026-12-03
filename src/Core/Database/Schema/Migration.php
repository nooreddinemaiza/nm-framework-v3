<?php

declare(strict_types=1);

namespace Core\Database\Schema;

abstract class Migration
{
    abstract public function up(SchemaBuilderInterface $schema): void;

    abstract public function down(SchemaBuilderInterface $schema): void;
}
