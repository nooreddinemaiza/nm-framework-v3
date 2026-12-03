<?php

declare(strict_types=1);

namespace Core\QrCode\Encoding;

/**
 * Tampon de bits à taille variable, utilisé pour construire le flux de
 * données d'un QR code (indicateurs de mode, compteurs de caractères,
 * données encodées, terminateur, bourrage). Stocke un bit par entrée pour
 * rester simple et lisible ; ce n'est pas le chemin chaud du système
 * (le chemin chaud est Reed-Solomon / placement de la matrice).
 */
final class BitBuffer
{
    /** @var int[] Un élément par bit (0 ou 1). */
    private array $bits = [];

    /**
     * Ajoute les $length bits de poids faible de $value, en partant du bit
     * de poids fort (big-endian), comme l'exige la norme ISO/IEC 18004.
     */
    public function appendBits(int $value, int $length): self
    {
        if ($length < 0) {
            throw new \InvalidArgumentException('La longueur en bits ne peut pas être négative.');
        }
        if ($length > 0 && ($value >> $length) !== 0) {
            throw new \InvalidArgumentException(sprintf(
                'La valeur %d dépasse %d bits.',
                $value,
                $length
            ));
        }

        for ($i = $length - 1; $i >= 0; $i--) {
            $this->bits[] = ($value >> $i) & 1;
        }

        return $this;
    }

    public function length(): int
    {
        return count($this->bits);
    }

    /**
     * Complète le tampon avec des zéros jusqu'au prochain multiple de 8 bits.
     */
    public function padToByteBoundary(): self
    {
        $remainder = $this->length() % 8;
        if ($remainder !== 0) {
            $this->appendBits(0, 8 - $remainder);
        }

        return $this;
    }

    /**
     * Empile des octets de bourrage alternés (0xEC, 0x11 — valeurs imposées
     * par la norme) jusqu'à atteindre $targetBits bits.
     */
    public function fillWithPaddingBytes(int $targetBits): self
    {
        $pad = [0xEC, 0x11];
        $i = 0;
        while ($this->length() < $targetBits) {
            $this->appendBits($pad[$i % 2], 8);
            $i++;
        }

        return $this;
    }

    /**
     * @return int[] Les codewords (octets 0-255) obtenus en regroupant les
     *               bits par paquets de 8, complétés par des zéros si besoin.
     */
    public function toCodewords(): array
    {
        $codewords = [];
        $byte = 0;
        $bitsInByte = 0;

        foreach ($this->bits as $bit) {
            $byte = ($byte << 1) | $bit;
            $bitsInByte++;
            if ($bitsInByte === 8) {
                $codewords[] = $byte;
                $byte = 0;
                $bitsInByte = 0;
            }
        }

        if ($bitsInByte > 0) {
            $codewords[] = $byte << (8 - $bitsInByte);
        }

        return $codewords;
    }

    /** @return int[] */
    public function bits(): array
    {
        return $this->bits;
    }
}