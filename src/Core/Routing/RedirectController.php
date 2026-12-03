<?php

declare(strict_types=1);

namespace Core\Routing;

use LogicException;

/**
 * Action "fantôme" des routes créées par Router::redirect() : une chaîne [classe, méthode]
 * est cachable (contrairement à une closure). La redirection réelle est produite par le Router
 * à partir des métadonnées de la route ; ce contrôleur n'est jamais appelé.
 */
final class RedirectController
{
    public function __invoke(): never
    {
        throw new LogicException('Les redirections sont traitées par le Router, pas par ce contrôleur.');
    }
}