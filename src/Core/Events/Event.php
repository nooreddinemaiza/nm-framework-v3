<?php

declare(strict_types=1);

namespace Core\Events;

/**
 * Optionnelle : n'importe quel objet peut être dispatché comme événement.
 * Hériter de cette classe permet en plus d'arrêter la propagation aux listeners
 * suivants (ex: un listener de validation qui invalide l'événement pour les autres).
 */
abstract class Event
{
    private bool $propagationStopped = false;

    public function stopPropagation(): void
    {
        $this->propagationStopped = true;
    }

    public function isPropagationStopped(): bool
    {
        return $this->propagationStopped;
    }
}
