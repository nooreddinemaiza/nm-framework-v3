<?php

declare(strict_types=1);

namespace Core\WebSocket\Protocol;

use RuntimeException;

/** Violation du protocole WebSocket ; $closeCode est le code de fermeture à envoyer au pair. */
final class ProtocolException extends RuntimeException
{
    public function __construct(public readonly int $closeCode, string $message)
    {
        parent::__construct($message);
    }
}
