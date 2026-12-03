<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Exceptions\ExceptionHandlerInterface;
use Throwable;

/**
 * Orchestre le cycle Request -> Response.
 *
 * Ne connaît volontairement PAS le Router ni le MiddlewarePipeline en dur : il reçoit
 * n'importe quel RequestHandlerInterface. Quand le module Routing sera construit, le
 * Router (entouré du MiddlewarePipeline) sera injecté ici sans que cette classe change.
 */
final class HttpKernel
{
    public function __construct(
        private readonly RequestHandlerInterface $handler,
        private readonly ?ExceptionHandlerInterface $exceptionHandler = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->handler->handle($request);
        } catch (Throwable $e) {
            return $this->renderException($request, $e);
        }
    }

    private function renderException(Request $request, Throwable $e): Response
    {
        if ($this->exceptionHandler !== null) {
            return $this->exceptionHandler->render($request, $e);
        }
        // Filet de sécurité tant qu'aucun ExceptionHandler n'est branché : jamais de
        // détail d'erreur exposé au client par défaut (message/trace/fichier/ligne).
        return new Response('Internal Server Error', 500);
    }
}