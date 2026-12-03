<?php

declare(strict_types=1);

namespace Core\Security;

use Closure;
use Core\Http\Request;
use Core\Http\Response;
use InvalidArgumentException;

/**
 * Ticket HMAC à courte durée de vie pour authentifier un handshake WebSocket/SSE sans
 * partager la session PHP avec le serveur temps réel.
 *
 * Flux : une route HTTP authentifiée par session appelle issue() ; le client ouvre
 * `wss://.../ws?ticket=...` ; le guard du serveur vérifie la signature (aucun accès à la
 * session ni à la base). Le ticket est lié à une "audience" (ex: "ws") et expire vite
 * (30 s par défaut), ce qui limite l'impact de sa présence dans les logs d'accès.
 * Un rejeu dans la fenêtre de validité reste possible : pour l'interdire, ajouter un
 * magasin de nonces partagé.
 */
final class RealtimeTicket
{
    public function __construct(
        private readonly string $secret,
        private readonly int $defaultTtl = 30,
    ) {
        if (strlen($secret) < 32) {
            throw new InvalidArgumentException('Le secret du ticket doit faire au moins 32 octets.');
        }
    }

    public function issue(string|int $userId, string $audience, ?int $ttl = null): string
    {
        $payload = self::b64(json_encode([
            'sub' => $userId,
            'aud' => $audience,
            'exp' => time() + ($ttl ?? $this->defaultTtl),
            'n'   => bin2hex(random_bytes(8)),
        ], JSON_THROW_ON_ERROR));

        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $this->secret, true));
    }

    /** @return string|int|null L'identifiant utilisateur, ou null si le ticket est invalide/expiré. */
    public function verify(string $token, string $audience): string|int|null
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2 || strlen($token) > 1024) {
            return null;
        }

        $expected = self::b64(hash_hmac('sha256', $parts[0], $this->secret, true));

        if (!hash_equals($expected, $parts[1])) {
            return null;
        }

        $data = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);

        if (!is_array($data) || ($data['aud'] ?? null) !== $audience
            || !is_int($data['exp'] ?? null) || $data['exp'] < time()
            || !(is_int($data['sub'] ?? null) || is_string($data['sub'] ?? null))
        ) {
            return null;
        }

        return $data['sub'];
    }

    /**
     * Guard prêt à l'emploi pour StreamSelectServer : pose l'attribut "user_id" ou refuse en 401.
     *
     * @return Closure(Request): ?Response
     */
    public function guard(string $audience, string $param = 'ticket'): Closure
    {
        return function (Request $request) use ($audience, $param): ?Response {
            $token = $request->query($param);
            $user  = is_string($token) ? $this->verify($token, $audience) : null;

            if ($user === null) {
                return new Response('Unauthorized', 401, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }

            $request->setAttribute('user_id', $user);

            return null;
        };
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
