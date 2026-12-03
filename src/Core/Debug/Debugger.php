<?php

declare(strict_types=1);

namespace Core\Debug;

use Throwable;

final class Debugger
{
    public function __construct(
        private readonly bool $enabled,
        private readonly ErrorPageRenderer $renderer = new ErrorPageRenderer(),
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Rend la page détaillée si le debug est activé, sinon un message générique
     * ne révélant jamais le message réel, le fichier, la ligne ou la trace.
     */
    public function render(Throwable $exception): string
    {
        if ($this->enabled) {
            return $this->renderer->render($exception);
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="fr">
        <head><meta charset="UTF-8"><title>Erreur</title></head>
        <body style="font-family: sans-serif; text-align: center; padding: 4rem;">
            <h1>Une erreur est survenue</h1>
        </body>
        </html>
        HTML;
    }
}