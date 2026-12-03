<?php

declare(strict_types=1);

namespace Core\Routing;

use Closure;

/**
 * Contrat d'exécution d'une action de route.
 *
 * Le Router ne dépend plus du Container concret pour appeler un contrôleur :
 * on peut brancher un autre conteneur, un invoker de test, ou un runtime
 * long-vie (Swoole, RoadRunner) sans toucher au routage.
 */
interface ActionInvokerInterface
{
    /**
     * @param Closure|string|array<int|string, mixed> $action
     * @param array<string, mixed> $parameters Paramètres de route déjà extraits.
     */
    public function invoke(Closure|string|array $action, array $parameters): mixed;
}