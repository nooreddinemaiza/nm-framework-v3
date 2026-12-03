<?php

declare(strict_types=1);

namespace Core\Http\Cookie;


/**
 * Représente un cookie HTTP individuel.
 */
final class Cookie
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires = 0,
        public readonly string $path = '/',
        public readonly string $domain = '',
        public readonly bool $secure = false,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax'
    ) {
        // Validation de sameSite
        $validSameSite = ['Lax', 'Strict', 'None'];
        if (!in_array($sameSite, $validSameSite, true)) {
            throw new \InvalidArgumentException(
                "Invalid SameSite value. Must be one of: " . implode(', ', $validSameSite)
            );
        }
    }

    /**
     * Génère la valeur du header Set-Cookie.
     */
    public function toHeaderValue(): string
    {
        $parts = [
            $this->name . '=' . $this->value,
        ];

        if ($this->expires > 0) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s', $this->expires) . ' GMT';
            $parts[] = 'Max-Age=' . ($this->expires - time());
        }

        if ($this->path !== '') {
            $parts[] = 'Path=' . $this->path;
        }

        if ($this->domain !== '') {
            $parts[] = 'Domain=' . $this->domain;
        }

        if ($this->secure) {
            $parts[] = 'Secure';
        }

        if ($this->httpOnly) {
            $parts[] = 'HttpOnly';
        }

        if ($this->sameSite !== '') {
            $parts[] = 'SameSite=' . $this->sameSite;
        }

        return implode('; ', $parts);
    }
}