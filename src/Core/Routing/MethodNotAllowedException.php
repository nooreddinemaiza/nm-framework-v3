<?php

declare(strict_types=1);

namespace Core\Routing;

use RuntimeException;

final class MethodNotAllowedException extends RuntimeException
{
    /**
     * @param list<string> $allowedMethods Méthodes HTTP valides pour ce chemin,
     *        destinées à remplir l'entête `Allow` d'une réponse 405.
     */
    public function __construct(private readonly array $allowedMethods, string $message = '')
    {
        parent::__construct($message !== '' ? $message : 'Méthode HTTP non autorisée pour cette route.');
    }

    /**
     * @return list<string>
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }
}