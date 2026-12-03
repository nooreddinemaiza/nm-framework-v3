<?php

declare(strict_types=1);

namespace Core\Security;

interface HasherInterface
{
    public function hash(string $value): string;

    public function verify(string $value, string $hash): bool;

    /**
     * Indique si un hash existant devrait être régénéré (algorithme ou coût obsolète) —
     * à appeler juste après un verify() réussi, avant de réutiliser le mot de passe en clair.
     */
    public function needsRehash(string $hash): bool;
}