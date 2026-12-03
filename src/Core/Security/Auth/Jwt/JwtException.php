<?php

declare(strict_types=1);

namespace Core\Security\Jwt;

use Core\Exceptions\Http\HttpException;
use JsonException;

/**
 * Implémentation native, volontairement limitée à HS256 : c'est le seul algorithme
 * implémentable avec les extensions PHP de base (hash_hmac), sans dépendance
 * Composer. Pour RS256/ES256 (clés asymétriques), passer par un adapter Bridge
 * autour de firebase/php-jwt si ce besoin se présente.
 */
final class JwtException extends HttpException
{
    public function __construct(string $message = '.', ?\Throwable $previous = null)
    {
        parent::__construct(404, $message, previous: $previous);
    }
}
