<?php

declare(strict_types=1);

namespace Core\Queue\Security;

final class PayloadSigner
{
    public function __construct(private readonly string $key)
    {
        if (strlen($key) < 32) {
            throw new \InvalidArgumentException('La clé HMAC de la queue doit faire au moins 32 octets.');
        }
    }

    public function sign(string $data): string
    {
        return hash_hmac('sha256', $data, $this->key);
    }

    public function verify(string $data, string $signature): bool
    {
        return hash_equals($this->sign($data), $signature);
    }
}