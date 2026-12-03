<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Contrat commun à tous les nœuds de navigation.
 */
interface NavNode
{
    public function key(): string;

    public function label(): string;

    /** Icône (nom logique résolu plus tard par le composant). */
    public function icon(): ?string;

    /** Visibilité : un nœud masqué est retiré de l'arbre final. */
    public function isHidden(): bool;

    /** Badge éventuel (texte, variante). */
    public function badge(): ?NavBadge;

    /** Marque le nœud comme actif (ou non) selon la clé active. */
    public function isActive(?string $active): bool;
}