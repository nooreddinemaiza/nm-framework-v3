<?php

declare(strict_types=1);

namespace Core\WebSocket\Protocol;

/**
 * Message logique (données complètes après réassemblage) ou trame de contrôle.
 * Contient aussi l'encodage des trames SORTANTES (serveur => client, jamais masquées).
 */
final class Frame
{
    public const CONTINUATION = 0x0;
    public const TEXT         = 0x1;
    public const BINARY       = 0x2;
    public const CLOSE        = 0x8;
    public const PING         = 0x9;
    public const PONG         = 0xA;

    public function __construct(
        public readonly int $opcode,
        public readonly string $payload,
    ) {
    }

    public function isControl(): bool
    {
        return $this->opcode >= 0x8;
    }

    public static function encode(int $opcode, string $payload = '', bool $fin = true): string
    {
        $len    = strlen($payload);
        $header = chr(($fin ? 0x80 : 0x00) | $opcode);

        if ($len < 126) {
            $header .= chr($len);
        } elseif ($len < 65536) {
            $header .= chr(126) . pack('n', $len);
        } else {
            $header .= chr(127) . pack('J', $len);
        }

        return $header . $payload;
    }

    public static function close(int $code, string $reason = ''): string
    {
        // Une trame de contrôle porte 125 octets au plus : 2 pour le code + 123 de raison.
        $reason = substr($reason, 0, 123);

        // Ne pas couper un caractère UTF-8 en deux.
        while ($reason !== '' && preg_match('//u', $reason) !== 1) {
            $reason = substr($reason, 0, -1);
        }

        return self::encode(self::CLOSE, pack('n', $code) . $reason);
    }

    /** Codes de fermeture autorisés sur le fil (RFC 6455 §7.4). */
    public static function isValidCloseCode(int $code): bool
    {
        return ($code >= 1000 && $code <= 1003)
            || ($code >= 1007 && $code <= 1014)
            || ($code >= 3000 && $code <= 4999);
    }
}
