<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

/**
 * Mode de chiffrement de la connexion SMTP sortante.
 */
enum Encryption: string
{
    case None = 'none';
    case Tls  = 'tls'; // STARTTLS explicite : connexion en clair puis upgrade TLS (port 587 en général)
    case Ssl  = 'ssl'; // TLS implicite dès l'ouverture du socket (port 465 en général)

    public function defaultPort(): int
    {
        return match ($this) {
            self::None => 25,
            self::Tls  => 587,
            self::Ssl  => 465,
        };
    }
}
