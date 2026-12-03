<?php

declare(strict_types=1);

namespace Core\Http;

use InvalidArgumentException;

final class RedirectResponse extends Response
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(string $targetUrl, int $statusCode = 302, array $headers = [])
    {
        if ($statusCode < 300 || $statusCode >= 400) {
            throw new InvalidArgumentException(
                "Le code de statut d'une redirection doit être compris entre 300 et 399, {$statusCode} donné."
            );
        }

        parent::__construct('', $statusCode, $headers);
        $this->withHeader('Location', $targetUrl);
    }

    public function getTargetUrl(): string
    {
        return $this->headers->get('Location') ?? '';
    }
}