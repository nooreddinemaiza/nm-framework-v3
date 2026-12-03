<?php

declare(strict_types=1);

namespace Core\Security;

interface TokenGeneratorInterface
{
    /**
     * @param int $length Nombre d'octets aléatoires (le token hex fait 2x cette longueur).
     */
    public function generate(int $length = 32): string;

    /**
     * Variante compacte, adaptée aux URLs (base64 URL-safe, sans padding).
     */
    public function generateUrlSafe(int $length = 32): string;
}