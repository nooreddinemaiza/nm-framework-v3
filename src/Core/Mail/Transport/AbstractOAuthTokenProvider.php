<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Mutualise le cache d'access token (en mémoire, pour la durée de la requête HTTP courante)
 * et l'appel POST x-www-form-urlencoded utilisé par les endpoints OAuth2 "refresh_token"
 * de Google et Microsoft. Aucune dépendance externe : simple stream context PHP natif.
 *
 * Pour un cache persistant entre requêtes (recommandé en prod, pour éviter de rafraîchir
 * le token à chaque email), injecter un cache (Redis, fichier...) via une sous-classe ou
 * un décorateur implémentant OAuthTokenProviderInterface.
 */
abstract class AbstractOAuthTokenProvider implements OAuthTokenProviderInterface
{
    private ?string $cachedToken = null;

    private int $expiresAt = 0;

    public function getAccessToken(): string
    {
        // Marge de 30s pour éviter d'utiliser un token expiré pile au moment de l'envoi.
        if ($this->cachedToken !== null && time() < ($this->expiresAt - 30)) {
            return $this->cachedToken;
        }

        [$token, $ttlSeconds] = $this->refresh();

        $this->cachedToken = $token;
        $this->expiresAt   = time() + $ttlSeconds;

        return $token;
    }

    /**
     * @return array{0: string, 1: int} [access_token, expires_in_seconds]
     */
    abstract protected function refresh(): array;

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    protected function postForm(string $url, array $fields, int $timeoutSeconds = 15): array
    {
        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content'       => http_build_query($fields),
                'timeout'       => $timeoutSeconds,
                'ignore_errors' => true, // on veut lire le body même sur 4xx/5xx pour le message d'erreur
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $context);

        if ($raw === false) {
            throw new MailException("Impossible de contacter le fournisseur OAuth2 [{$url}].");
        }

        $status = 0;

        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $header, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded) || $status >= 400) {
            throw new MailException("Réponse OAuth2 invalide (HTTP {$status}) lors du rafraîchissement du token.");
        }

        return $decoded;
    }
}
