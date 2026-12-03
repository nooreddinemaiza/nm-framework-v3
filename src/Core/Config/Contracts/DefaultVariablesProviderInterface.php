<?php

declare(strict_types=1);

namespace Core\Config\Contracts;

/**
 * Contrat de fourniture des variables par défaut lors de la création
 * initiale du fichier .env. Un projet peut fournir sa propre implémentation
 * (ex : ajouter des blocs Redis, Queue, S3...) sans toucher à Environment.
 */
interface DefaultVariablesProviderInterface
{
    /**
     * @return array<string, string>
     */
    public function defaults(?array $keys = []): array;
}
