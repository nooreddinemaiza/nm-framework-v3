<?php

declare(strict_types=1);

namespace Core\Container;

use Throwable;

/**
 * Marqueur d'exception liée au container.
 *
 * Signature volontairement compatible avec Psr\Container\ContainerExceptionInterface
 * sans dépendre du package psr/container. Si le projet installe psr/container,
 * un adapter dans Core\Bridge pourra faire le pont sans changer ce contrat.
 */
interface ContainerExceptionInterface extends Throwable
{
}
