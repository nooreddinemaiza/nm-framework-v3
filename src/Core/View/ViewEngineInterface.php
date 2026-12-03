<?php

declare(strict_types=1);

namespace Core\View;

interface ViewEngineInterface
{
    /**
     * Indique si ce moteur sait rendre le fichier donné (généralement basé sur l'extension).
     */
    public function canRender(string $path): bool;

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $path, array $data = []): string;
}
