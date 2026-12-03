<?php

declare(strict_types=1);

namespace Core\View\Cache;

interface TemplateCacheInterface
{
    /**
     * Indique si le cache est activé.
     */
    public function enabled(): bool;

    /**
     * Retourne le fichier compilé correspondant.
     */
    public function path(string $template): string;

    /**
     * Vérifie que le template compilé est valide.
     */
    public function isFresh(string $template): bool;

    /**
     * Enregistre le template compilé et retourne le chemin utilisable
     * immédiatement pour le require (fichier réel ou temporaire).
     */
    public function store(string $template, string $compiled): string;

    /**
     * Supprime le cache d'un template.
     */
    public function forget(string $template): bool;

    /**
     * Vide entièrement le cache.
     */
    public function clear(): bool;
}
