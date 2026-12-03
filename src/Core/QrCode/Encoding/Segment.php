<?php

declare(strict_types=1);

namespace Core\QrCode\Encoding;

/**
 * Segment de données immuable : un mode d'encodage, un nombre de
 * caractères d'origine, et les bits déjà encodés pour ce mode.
 *
 * Un QR code peut en théorie enchaîner plusieurs segments de modes
 * différents (ex : préfixe alphanumérique + suite en byte) pour optimiser
 * la taille, mais ce système reste volontairement simple : un seul segment
 * par QR code, avec sélection automatique du mode le plus compact.
 * L'API bas niveau (encodeSegments) reste ouverte à une évolution future
 * multi-segments sans rupture de compatibilité.
 */
final class Segment
{
    /** @param int[] $bits */
    private function __construct(
        public readonly Mode $mode,
        public readonly int $numChars,
        private readonly array $bits,
    ) {}

    public static function numeric(string $digits): self
    {
        $buffer = new BitBuffer();
        $chunks = str_split($digits, 3);

        foreach ($chunks as $chunk) {
            $len = strlen($chunk);
            $bitLength = match ($len) {
                3 => 10,
                2 => 7,
                1 => 4,
                default => 0,
            };
            $buffer->appendBits((int) $chunk, $bitLength);
        }

        return new self(Mode::NUMERIC, strlen($digits), $buffer->bits());
    }

    public static function alphanumeric(string $text): self
    {
        $buffer = new BitBuffer();
        $chars = str_split($text);
        $count = count($chars);

        for ($i = 0; $i < $count; $i += 2) {
            if ($i + 1 < $count) {
                $value = Alphanumeric::valueOf($chars[$i]) * 45 + Alphanumeric::valueOf($chars[$i + 1]);
                $buffer->appendBits($value, 11);
            } else {
                $buffer->appendBits(Alphanumeric::valueOf($chars[$i]), 6);
            }
        }

        return new self(Mode::ALPHANUMERIC, $count, $buffer->bits());
    }

    public static function byte(string $data): self
    {
        $buffer = new BitBuffer();
        $length = strlen($data); // octets bruts (la chaîne doit déjà être en UTF-8)

        for ($i = 0; $i < $length; $i++) {
            $buffer->appendBits(ord($data[$i]), 8);
        }

        return new self(Mode::BYTE, $length, $buffer->bits());
    }

    /**
     * Construit le segment le plus compact représentant intégralement $text,
     * en choisissant automatiquement Numeric > Alphanumeric > Byte.
     */
    public static function fromText(string $text): self
    {
        return match (Mode::detect($text)) {
            Mode::NUMERIC      => self::numeric($text),
            Mode::ALPHANUMERIC => self::alphanumeric($text),
            Mode::BYTE         => self::byte($text),
        };
    }

    /** Nombre total de bits : indicateur de mode + compteur + données. */
    public function totalBits(int $version): int
    {
        return 4 + $this->mode->charCountBits($version) + count($this->bits);
    }

    public function writeTo(BitBuffer $buffer, int $version): void
    {
        $buffer->appendBits($this->mode->value, 4);
        $buffer->appendBits($this->numChars, $this->mode->charCountBits($version));
        foreach ($this->bits as $bit) {
            $buffer->appendBits($bit, 1);
        }
    }
}