<?php

declare(strict_types=1);

namespace Core\Validation;

interface DefaultValueRuleInterface extends RuleInterface
{
    public function defaultValue(): mixed;
}
