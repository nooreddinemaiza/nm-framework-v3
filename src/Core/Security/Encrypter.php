<?php

declare(strict_types=1);

namespace Core\Security;

use InvalidArgumentException;

final class Encrypter
{
    private const CIPHER = 'aes-256-gcm';

    private const TAG_LENGTH = 16;

    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== 32) {
            throw new InvalidArgumentException('La clé de chiffrement doit faire exactement 32 octets (256 bits).');
        }
    }

    public static function generateKey(): string
    {
        return random_bytes(32);
    }

    /**
     * Retourne un payload base64 auto-contenu (IV + tag d'authentification + texte chiffré).
     */
    public function encrypt(string $plaintext): string
    {
        $iv  = random_bytes(openssl_cipher_iv_length(self::CIPHER));
        $tag = '';

        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($ciphertext === false) {
            throw new EncryptionException('Échec du chiffrement.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public function decrypt(string $payload): string
    {
        $decoded = base64_decode($payload, true);

        if ($decoded === false) {
            throw new EncryptionException('Payload chiffré invalide (base64 malformé).');
        }

        $ivLength = openssl_cipher_iv_length(self::CIPHER);

        if (strlen($decoded) < $ivLength + self::TAG_LENGTH) {
            throw new EncryptionException('Payload chiffré tronqué.');
        }

        $iv         = substr($decoded, 0, $ivLength);
        $tag        = substr($decoded, $ivLength, self::TAG_LENGTH);
        $ciphertext = substr($decoded, $ivLength + self::TAG_LENGTH);

        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($plaintext === false) {
            throw new EncryptionException('Échec du déchiffrement : clé invalide ou données altérées.');
        }

        return $plaintext;
    }
}