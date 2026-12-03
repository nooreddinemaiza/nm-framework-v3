<?php

declare(strict_types=1);

namespace Core\Security;

use RuntimeException;

final class Hasher implements HasherInterface
{
    /**
     * @param array<string, int> $options Options natives password_hash (memory_cost, time_cost, threads...).
     */
    public function __construct(
        private readonly string $algorithm = PASSWORD_ARGON2ID,
        private readonly array $options = [],
    ) {
    }

    public function hash(string $value): string
    {
        $hash = password_hash($value, $this->algorithm, $this->options);

        if ($hash === false) {
            throw new RuntimeException('Échec du hashage du mot de passe.');
        }

        return $hash;
    }

    public function verify(string $value, string $hash): bool
    {
        return password_verify($value, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }

    /**
     * 
     * @param string|int $plainToken
     * @return array{hash: string, plain: string}
     */
    public static function hashedToken(
        ?string $plainToken = null,
        string $algorithm = PASSWORD_ARGON2ID,
        array $options = []
    ): array {
        if (!$plainToken) {
            /**
             * @var ValidationCodeGenerator $generator
             */
            $generator = new ValidationCodeGenerator();
            $plainToken = $generator->generateNumeric();
        }
        $hash = self::hashToken($plainToken, $algorithm, $options);
        return [
            'plain' => $plainToken,
            'hash' => $hash,
        ];
    }
    public static function hashToken(
        string $plainToken,
        string $algorithm = PASSWORD_ARGON2ID,
        array $options = []
    ): string {
        /**
         * @var Hasher $hasher
         */
        $hasher = new Hasher($algorithm, $options);
        $hash = $hasher->hash($plainToken);
        return $hash;
    }
}