<?php

declare(strict_types=1);

namespace Core\View;

use Core\View\Asset\AssetManager;
use Core\View\Meta\MetaManager;
use Core\View\Stack\StackManager;

/**
 * Implémentée par les moteurs de vue capables d'exposer aux templates les
 * gestionnaires d'état partagé de la page (méta-données, assets CSS/JS,
 * piles @push/@stack). ViewFactory s'en sert pour brancher ces
 * gestionnaires sur chaque moteur compatible sans dépendre de son type
 * concret.
 */
interface SupportsPageState
{
    public function setMetaManager(MetaManager $meta): void;

    public function setAssetManager(AssetManager $assets): void;

    public function setStackManager(StackManager $stacks): void;
}