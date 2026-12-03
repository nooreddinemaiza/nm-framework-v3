<?php

declare(strict_types=1);

namespace Core\View;

use Closure;

/**
 * Implémentée par les moteurs de vue capables de résoudre des inclusions
 * (@include, @each) et des composants par nom en dot-notation, via la
 * ViewFactory qui les orchestre.
 */
interface SupportsIncludes
{
    public function setIncludeRenderer(Closure $renderer): void;

    public function setViewFactory(ViewFactory $factory): void;
}