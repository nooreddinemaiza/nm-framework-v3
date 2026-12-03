<?php

declare(strict_types=1);

namespace Core\Container;

/**
 * Levée quand `get()`/`make()` cible une entrée totalement inconnue du container
 * (à distinguer de BindingResolutionException, levée quand l'entrée est connue
 * mais que ses dépendances ne peuvent pas être résolues).
 */
interface NotFoundExceptionInterface extends ContainerExceptionInterface
{
}
