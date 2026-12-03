<?php

declare(strict_types=1);

namespace Core\Events;

interface EventSubscriberInterface
{
    /**
     * @return array<class-string, string|list<string>> Classe d'événement => nom de
     *         méthode (ou liste de noms de méthodes) à appeler sur CETTE classe.
     */
    public static function subscribedEvents(): array;
}