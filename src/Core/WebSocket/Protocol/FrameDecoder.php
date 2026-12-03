<?php

declare(strict_types=1);

namespace Core\WebSocket\Protocol;

/**
 * Décodeur de trames CLIENT => SERVEUR, incrémental et strict (RFC 6455).
 *
 * Il rejette dès l'en-tête (avant de bufferiser le contenu) toute trame trop grande, et
 * lève une ProtocolException portant le code de fermeture adéquat :
 *   1002 erreur de protocole, 1007 UTF-8 invalide, 1009 message trop gros.
 */
final class FrameDecoder
{
    private string $buffer = '';
    private ?int $fragmentOpcode = null;
    private string $fragmentBuffer = '';

    public function __construct(private readonly int $maxMessageSize = 65536)
    {
    }

    /**
     * @return list<Frame> Messages complets (texte/binaire) et trames de contrôle.
     * @throws ProtocolException
     */
    public function feed(string $bytes): array
    {
        $this->buffer .= $bytes;
        $out = [];

        while (($frame = $this->readFrame()) !== null) {
            [$fin, $opcode, $payload] = $frame;

            if ($opcode >= 0x8) {
                $out[] = $this->control($opcode, $payload);
                continue;
            }

            $message = $this->data($fin, $opcode, $payload);

            if ($message !== null) {
                $out[] = $message;
            }
        }

        return $out;
    }

    /**
     * @return array{bool, int, string}|null
     */
    private function readFrame(): ?array
    {
        $available = strlen($this->buffer);

        if ($available < 2) {
            return null;
        }

        $b0     = ord($this->buffer[0]);
        $b1     = ord($this->buffer[1]);
        $fin    = ($b0 & 0x80) !== 0;
        $opcode = $b0 & 0x0F;

        if (($b0 & 0x70) !== 0) {
            throw new ProtocolException(1002, 'Bits RSV non négociés.');
        }

        if (($opcode >= 0x3 && $opcode <= 0x7) || $opcode > 0xA) {
            throw new ProtocolException(1002, 'Opcode réservé.');
        }

        if (($b1 & 0x80) === 0) {
            throw new ProtocolException(1002, 'Trame client non masquée.');
        }

        $len    = $b1 & 0x7F;
        $offset = 2;

        if ($len === 126) {
            if ($available < 4) {
                return null;
            }
            $len    = unpack('n', substr($this->buffer, 2, 2))[1];
            $offset = 4;
        } elseif ($len === 127) {
            if ($available < 10) {
                return null;
            }
            $hi = unpack('N', substr($this->buffer, 2, 4))[1];
            if (($hi & 0x80000000) !== 0) {
                throw new ProtocolException(1002, 'Longueur 64 bits invalide.');
            }
            $len    = unpack('J', substr($this->buffer, 2, 8))[1];
            $offset = 10;
        }

        if ($opcode >= 0x8 && (!$fin || $len > 125)) {
            throw new ProtocolException(1002, 'Trame de contrôle invalide.');
        }

        // Rejet précoce : on ne bufferise jamais une trame au-delà de la limite.
        if ($len > $this->maxMessageSize) {
            throw new ProtocolException(1009, 'Message trop volumineux.');
        }

        if ($available < $offset + 4 + $len) {
            return null;
        }

        $mask    = substr($this->buffer, $offset, 4);
        $payload = substr($this->buffer, $offset + 4, $len);
        $this->buffer = substr($this->buffer, $offset + 4 + $len);

        if ($len > 0) {
            $payload ^= str_repeat($mask, intdiv($len + 3, 4));
        }

        return [$fin, $opcode, $payload];
    }

    private function data(bool $fin, int $opcode, string $payload): ?Frame
    {
        if ($opcode === Frame::CONTINUATION) {
            if ($this->fragmentOpcode === null) {
                throw new ProtocolException(1002, 'Continuation sans message en cours.');
            }

            $this->fragmentBuffer .= $payload;

            if (strlen($this->fragmentBuffer) > $this->maxMessageSize) {
                throw new ProtocolException(1009, 'Message fragmenté trop volumineux.');
            }

            if (!$fin) {
                return null;
            }

            $opcode  = $this->fragmentOpcode;
            $payload = $this->fragmentBuffer;
            $this->fragmentOpcode = null;
            $this->fragmentBuffer = '';
        } else {
            if ($this->fragmentOpcode !== null) {
                throw new ProtocolException(1002, 'Nouveau message avant la fin du précédent.');
            }

            if (!$fin) {
                $this->fragmentOpcode = $opcode;
                $this->fragmentBuffer = $payload;

                return null;
            }
        }

        if ($opcode === Frame::TEXT && preg_match('//u', $payload) !== 1) {
            throw new ProtocolException(1007, 'Texte UTF-8 invalide.');
        }

        return new Frame($opcode, $payload);
    }

    private function control(int $opcode, string $payload): Frame
    {
        if ($opcode === Frame::CLOSE) {
            $len = strlen($payload);

            if ($len === 1) {
                throw new ProtocolException(1002, 'Trame close invalide.');
            }

            if ($len >= 2) {
                $code = unpack('n', substr($payload, 0, 2))[1];

                if (!Frame::isValidCloseCode($code)) {
                    throw new ProtocolException(1002, 'Code de fermeture invalide.');
                }

                if (preg_match('//u', substr($payload, 2)) !== 1) {
                    throw new ProtocolException(1007, 'Raison de fermeture non UTF-8.');
                }
            }
        }

        return new Frame($opcode, $payload);
    }
}
