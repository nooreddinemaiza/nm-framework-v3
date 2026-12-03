<?php

declare(strict_types=1);

namespace Core\Security;

final class TokenGenerator implements TokenGeneratorInterface
{
    /**
     * @param int $length Nombre d'octets aléatoires (le token hex fait 2x cette longueur).
     */
    public function generate(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Variante compacte, adaptée aux URLs (base64 URL-safe, sans padding).
     */
    public function generateUrlSafe(int $length = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($length)), '+/', '-_'), '=');
    }
}