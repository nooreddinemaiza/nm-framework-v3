<?php

declare(strict_types=1);

namespace Core\View;

/**
 * Métadonnées de boucle exposées automatiquement sous la variable $loop à
 * l'intérieur de tout bloc @foreach ... @endforeach compilé.
 *
 * Immuable : chaque itération produit une nouvelle instance (via
 * TemplateEngine::stepLoop() / PhpEngine::stepLoop()) plutôt que de muter un
 * objet partagé, pour que $loop->parent conserve un instantané figé de
 * l'itération du parent au moment où la boucle enfant a démarré.
 */
final class Loop
{
    public function __construct(
        /** Position dans la boucle, base 0. */
        public readonly int $index,
        /** Position dans la boucle, base 1 (index + 1). */
        public readonly int $iteration,
        /** Nombre total d'éléments, ou null si inconnu (itérable non dénombrable). */
        public readonly ?int $count,
        public readonly bool $first,
        /**
         * false si $count est inconnu : impossible de savoir à l'avance
         * qu'on est sur le dernier élément d'un itérable non dénombrable
         * (ex: Generator) sans le consommer en avance.
         */
        public readonly bool $last,
        /** Profondeur d'imbrication, base 1 (1 = boucle de premier niveau). */
        public readonly int $depth,
        public readonly ?self $parent = null,
    ) {
    }

    public function even(): bool
    {
        return $this->iteration % 2 === 0;
    }

    public function odd(): bool
    {
        return !$this->even();
    }

    /**
     * Nombre d'éléments restants après l'itération courante, ou null si
     * $count est inconnu.
     */
    public function remaining(): ?int
    {
        return $this->count !== null ? max(0, $this->count - $this->iteration) : null;
    }
}