<?php

declare(strict_types=1);

namespace Core\Security;

final class Signer
{
    public function __construct(
        private readonly string $key,
        private readonly string $algo = 'sha256',
    ) {
    }

    public function sign(string $value): string
    {
        return hash_hmac($this->algo, $value, $this->key);
    }

    public function verify(string $value, string $signature): bool
    {
        return hash_equals($this->sign($value), $signature);
    }

    /**
     * Concatène la valeur et sa signature en une seule chaîne transportable
     * (ex: pour une URL signée : "valeur.signature").
     */
    public function signValue(string $value): string
    {
        return $value . '.' . $this->sign($value);
    }

    /**
     * Vérifie une chaîne "valeur.signature" et retourne la valeur si elle est intacte,
     * ou false si la signature est invalide ou le format incorrect.
     */
    public function verifySignedValue(string $signedValue): string|false
    {
        $pos = strrpos($signedValue, '.');

        if ($pos === false) {
            return false;
        }

        $value     = substr($signedValue, 0, $pos);
        $signature = substr($signedValue, $pos + 1);

        return $this->verify($value, $signature) ? $value : false;
    }
}