<?php

declare(strict_types=1);

namespace Core\Security\Auth\Jwt;

use Core\Security\Encrypter;
use Core\Security\Jwt\JwtException;
use JsonException;

/**
 * Implémentation native, volontairement limitée à HS256 : c'est le seul algorithme
 * implémentable avec les extensions PHP de base (hash_hmac), sans dépendance
 * Composer. Pour RS256/ES256 (clés asymétriques), passer par un adapter Bridge
 * autour de firebase/php-jwt si ce besoin se présente.
 */
final class JwtManager
{
    private const ALGORITHM = 'HS256';
    private string $key;

    public function __construct(
        ?string $key = null,
        private readonly int $defaultTtlSeconds = 3600,
    ) {
        $this->key = $key ?? Encrypter::generateKey();
    }

    /**
     * @param array<string, mixed> $claims Fusionnés avec iat/exp générés automatiquement.
     */
    public function encode(array $claims, ?int $ttlSeconds = null): string
    {
        $now = time();

        $header  = ['typ' => 'JWT', 'alg' => self::ALGORITHM];
        $payload = [...$claims, 'iat' => $now, 'exp' => $now + ($ttlSeconds ?? $this->defaultTtlSeconds)];

        $segments = [
            $this->base64UrlEncode($this->jsonEncode($header)),
            $this->base64UrlEncode($this->jsonEncode($payload)),
        ];

        $segments[] = $this->base64UrlEncode($this->sign(implode('.', $segments)));

        return implode('.', $segments);
    }

    /**
     * @return array<string, mixed>
     * @throws JwtException Format invalide, signature invalide, ou token expiré.
     */
    public function decode(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new JwtException('Format de token invalide : 3 segments attendus (header.payload.signature).');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $expected = $this->sign($encodedHeader . '.' . $encodedPayload);
        $actual   = $this->base64UrlDecode($encodedSignature);

        if (!hash_equals($expected, $actual)) {
            throw new JwtException('Signature invalide.');
        }

        $payload = json_decode($this->base64UrlDecode($encodedPayload), true);

        if (!is_array($payload)) {
            throw new JwtException('Payload JSON invalide.');
        }

        if (isset($payload['exp']) && time() >= (int) $payload['exp']) {
            throw new JwtException('Token expiré.');
        }

        return $payload;
    }

    private function sign(string $data): string
    {
        return hash_hmac('sha256', $data, $this->key, binary: true);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonEncode(array $data): string
    {
        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new JwtException('Impossible d\'encoder les claims en JSON : ' . $e->getMessage(), previous: $e);
        }
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        $padded    = $remainder === 0 ? $data : $data . str_repeat('=', 4 - $remainder);

        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        if ($decoded === false) {
            throw new JwtException('Segment base64url invalide.');
        }

        return $decoded;
    }
}
